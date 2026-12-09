<?php
declare(strict_types=1);
namespace app\cms\cache;

/** Owned by one request; never a worker singleton. */
final class MemoryStorage implements StorageInterface
{
    private const MAX_BYTES = 2 * 1024 * 1024;
    private const MAX_ENTRIES = 256;
    private array $values = [];
    private int $bytes = 0;

    public function contains(string $key): bool
    {
        if (!isset($this->values[$key])) return false;
        if ($this->values[$key]['expires'] > time()) return true;
        $this->forget($key);
        return false;
    }

    public function read(string $key): ?string
    {
        return $this->contains($key) ? $this->values[$key]['bytes'] : null;
    }

    public function write(string $key, string $bytes, int $ttl = 0): void
    {
        $this->remember($key, $bytes, CacheLimits::ttl($ttl));
    }

    public function remove(string $key): bool
    {
        $this->remember($key, null, CacheLimits::ttl(0));
        return true;
    }

    private function remember(string $key, ?string $bytes, int $ttl): void
    {
        $this->forget($key);
        $size = $bytes === null ? 0 : strlen($bytes);
        if (count($this->values) >= self::MAX_ENTRIES || $this->bytes + $size > self::MAX_BYTES) return;
        $this->values[$key] = ['bytes' => $bytes, 'expires' => time() + $ttl, 'size' => $size];
        $this->bytes += $size;
    }

    private function forget(string $key): void
    {
        $this->bytes -= $this->values[$key]['size'] ?? 0;
        unset($this->values[$key]);
    }
}
