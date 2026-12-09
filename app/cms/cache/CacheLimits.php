<?php
declare(strict_types=1);
namespace app\cms\cache;

use app\cms\config\DeploymentConfig;

final class CacheLimits
{
    public const PARTITIONS = 32;
    public const PARTITION_ENTRIES = 128;
    public const ENTRY_BYTES = 512 * 1024;

    public static function partition(string $digest): int
    {
        return hexdec(substr($digest, 0, 2)) % self::PARTITIONS;
    }

    public static function partitionBytes(string $backend): int
    {
        return intdiv(DeploymentConfig::get('cache.' . $backend . '_max_bytes'), self::PARTITIONS);
    }

    public static function ttl(int $seconds): int
    {
        return $seconds > 0 ? min($seconds, 86400) : 3600;
    }
}
