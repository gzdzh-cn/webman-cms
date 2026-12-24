<?php
declare(strict_types=1);
namespace app\cms\cache;

use app\cms\Paths;
use app\cms\security\RuntimeFiles;

final class FileStorage implements StorageInterface
{
    public const DIRECTORY = 'cms/cache-store/v3';
    private const HEADER_BYTES = 29;

    private function directory(int $partition): string
    {
        return Paths::runtime(self::DIRECTORY . sprintf('/%02d', $partition));
    }

    private function path(string $digest): string
    {
        return $this->directory(CacheLimits::partition($digest)) . '/' . $digest . '.cache';
    }

    public function read(string $key): ?string
    {
        $path = $this->path(hash('sha256', $key));
        if (!is_file($path)) return null;
        $raw = RuntimeFiles::read($path, CacheLimits::ENTRY_BYTES + self::HEADER_BYTES);
        $header = self::header($raw);
        if ($header === null || $header['expires'] <= time()) return null;
        // A lock-free reader must not delete a fresh atomic replacement.
        return substr($raw, self::HEADER_BYTES);
    }

    public function write(string $key, string $bytes, int $ttl = 0): void
    {
        $digest = hash('sha256', $key);
        $path = $this->path($digest);
        $limit = CacheLimits::partitionBytes('file');
        $admissible = strlen($bytes) <= CacheLimits::ENTRY_BYTES && strlen($bytes) + self::HEADER_BYTES <= $limit;
        $this->locked(CacheLimits::partition($digest), $admissible, true, function (string $directory) use ($path, $bytes, $ttl, $limit, $admissible): bool {
            if (!$admissible) return RuntimeFiles::remove($path);
            $now = microtime(true);
            $payload = sprintf("%010d %017.6F\n", (int)$now + CacheLimits::ttl($ttl), $now) . $bytes;
            $entries = $this->liveEntries($directory, (int)$now);
            unset($entries[$path]);
            RuntimeFiles::write($path, $payload, function (array $stat) use ($entries, $limit, $path): bool {
                $size = self::charge($stat);
                if ($size > $limit) {
                    RuntimeFiles::remove($path);
                    return false;
                }
                return $this->fit($entries, $limit - $size, CacheLimits::PARTITION_ENTRIES - 1);
            });
            return true;
        });
    }

    public function remove(string $key): bool
    {
        $digest = hash('sha256', $key);
        return $this->locked(CacheLimits::partition($digest), false, false, fn(): bool => RuntimeFiles::remove($this->path($digest)));
    }

    public function collect(int $partition): void
    {
        $this->locked($partition, false, true, function (string $directory): bool {
            return $this->fit($this->liveEntries($directory, time()), CacheLimits::partitionBytes('file'), CacheLimits::PARTITION_ENTRIES);
        });
    }

    private function locked(int $partition, bool $create, bool $nonblocking, callable $operation): bool
    {
        $directory = $this->directory($partition);
        if (!$create && !is_dir($directory)) return true;
        Paths::ensureDirectory($directory);
        $lock = $directory . '/.lock';
        RuntimeFiles::path($lock);
        $handle = @fopen($lock, 'c+b');
        if (!$handle) throw new \RuntimeException('无法打开文件缓存分区锁');
        try {
            $opened = fstat($handle);
            clearstatcache(true, $lock);
            $actual = lstat($lock);
            if (!$opened || !$actual || $opened['nlink'] !== 1 || is_link($lock)
                || $opened['ino'] !== $actual['ino'] || $opened['dev'] !== $actual['dev']
                || ($opened['mode'] & 0170000) !== 0100000 || !chmod($lock, 0600)) {
                throw new \RuntimeException('无效的文件缓存分区锁');
            }
            if (!flock($handle, LOCK_EX | ($nonblocking ? LOCK_NB : 0), $wouldBlock)) {
                if ($wouldBlock) return false;
                throw new \RuntimeException('无法锁定文件缓存分区');
            }
            return $operation($directory);
        } finally {
            fclose($handle);
        }
    }

    private function liveEntries(string $directory, int $now): array
    {
        $entries = [];
        foreach (new \DirectoryIterator($directory) as $file) {
            $name = $file->getFilename();
            $staging = preg_match('/^\.secure-[a-f0-9]{48}$/D', $name);
            if (!$staging && !preg_match('/^[a-f0-9]{64}\.cache$/D', $name)) continue;
            $path = $file->getPathname();
            clearstatcache(true, $path);
            $stat = lstat($path);
            if (!$stat || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1) continue;
            // A staged file left by a terminated worker is safe to remove under its partition lock.
            $header = $staging ? null : self::lockedHeader($path, $stat);
            if (($header === null || $header['expires'] <= $now) && RuntimeFiles::remove($path)) continue;
            $entries[$path] = ['charge' => self::charge($stat), 'written' => $header['written'] ?? ''];
        }
        return $entries;
    }

    /**
     * liveEntries already holds the validated partition lock and checked the
     * basename and lstat. Bind the open descriptor to that same regular file
     * before reading, without walking every parent again for every entry.
     */
    private static function lockedHeader(string $path, array $expected): ?array
    {
        $handle = @fopen($path, 'rb');
        if (!$handle) return null;
        try {
            $opened = fstat($handle);
            if (!$opened || $opened['dev'] !== $expected['dev'] || $opened['ino'] !== $expected['ino']
                || $opened['nlink'] !== 1 || ($opened['mode'] & 0170000) !== 0100000) {
                throw new \RuntimeException('缓存文件在分区检查期间发生变化');
            }
            $bytes = fread($handle, self::HEADER_BYTES);
            return is_string($bytes) ? self::header($bytes) : null;
        } finally {
            fclose($handle);
        }
    }

    private function fit(array $entries, int $bytes, int $count): bool
    {
        $used = array_sum(array_column($entries, 'charge'));
        $remaining = count($entries);
        if ($used <= $bytes && $remaining <= $count) return true;
        uasort($entries, static fn(array $left, array $right): int => strcmp($left['written'], $right['written']));
        foreach ($entries as $path => $entry) {
            if (!RuntimeFiles::remove($path)) continue;
            $used -= $entry['charge'];
            $remaining--;
            if ($used <= $bytes && $remaining <= $count) return true;
        }
        return false;
    }

    private static function header(?string $raw): ?array
    {
        if ($raw === null || !preg_match('/^([0-9]{10}) ([0-9]{10}\.[0-9]{6})\n/', $raw, $match)) return null;
        return ['expires' => (int)$match[1], 'written' => $match[2]];
    }

    private static function charge(array $stat): int
    {
        return max($stat['size'], ($stat['blocks'] ?? 0) * 512);
    }
}
