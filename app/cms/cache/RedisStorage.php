<?php
declare(strict_types=1);
namespace app\cms\cache;

final class RedisStorage implements StorageInterface
{
    // Payloads and their ordered index share one hash. Expiry or eviction of
    // the Redis key cannot leave a detached index or unaccounted payloads.
    private const MUTATE = <<<'LUA'
local bucket = KEYS[1]
local field, bytes = ARGV[1], ARGV[2]
local now, ttl = tonumber(ARGV[3]), tonumber(ARGV[4])
local limit, maxEntries = tonumber(ARGV[5]), tonumber(ARGV[6])
local index = {}
local stored = redis.call('HGET', bucket, 'index')
local fields = redis.call('HLEN', bucket)
if stored then
    local decoded, value = pcall(cjson.decode, stored)
    if decoded and type(value) == 'table' and fields == #value + 1 and #value <= maxEntries then
        index = value
    else
        redis.call('DEL', bucket)
    end
elseif fields > 0 then
    redis.call('DEL', bucket)
end

local live, discard = {}, {}
local used = 0
for _, entry in ipairs(index) do
    if entry[1] == field or entry[2] <= now then
        discard[#discard + 1] = entry[1]
    else
        live[#live + 1] = entry
        used = used + entry[3]
    end
end

-- Include the field name, expiration header and its index overhead.
local cost = #bytes + 256
local admit = ttl > 0 and cost <= limit
local first = 1
while first <= #live and (used + (admit and cost or 0) > limit
        or #live - first + 1 + (admit and 1 or 0) > maxEntries) do
    local oldest = live[first]
    discard[#discard + 1] = oldest[1]
    used = used - oldest[3]
    first = first + 1
end
if #discard > 0 then redis.call('HDEL', bucket, unpack(discard)) end

local nextIndex, expiry = {}, 0
for i = first, #live do
    local entry = live[i]
    nextIndex[#nextIndex + 1] = entry
    expiry = math.max(expiry, entry[2])
end
if admit then
    local deadline = now + ttl
    nextIndex[#nextIndex + 1] = {field, deadline, cost}
    expiry = math.max(expiry, deadline)
    redis.call('HSET', bucket, 'index', cjson.encode(nextIndex), field, deadline .. '\n' .. bytes)
elseif #nextIndex > 0 then
    redis.call('HSET', bucket, 'index', cjson.encode(nextIndex))
else
    redis.call('DEL', bucket)
    return 0
end
redis.call('EXPIRE', bucket, expiry - now)
return admit and 1 or 0
LUA;

    public function __construct(private string $namespace) {}

    private function bucket(string $digest): string
    {
        return RedisConnection::key('cache:storage-v3:' . $this->namespace . ':' . CacheLimits::partition($digest));
    }

    public function read(string $key): ?string
    {
        $digest = hash('sha256', $key);
        $client = RedisConnection::client();
        $client->clearLastError();
        $raw = $client->hGet($this->bucket($digest), $digest);
        if ($raw === false && $client->getLastError() === null) return null;
        if (!is_string($raw)) throw new \RuntimeException('Redis 缓存读取失败');
        $separator = strpos($raw, "\n");
        if ($separator === false || $separator > 12 || !ctype_digit(substr($raw, 0, $separator))
            || (int)substr($raw, 0, $separator) <= time()
            || strlen($raw) - $separator - 1 > CacheLimits::ENTRY_BYTES) return null;
        return substr($raw, $separator + 1);
    }

    public function write(string $key, string $bytes, int $ttl = 0): void
    {
        $digest = hash('sha256', $key);
        $admissible = strlen($bytes) <= CacheLimits::ENTRY_BYTES;
        self::mutate(RedisConnection::client(), $this->bucket($digest), $digest, $admissible ? $bytes : '',
            $admissible ? CacheLimits::ttl($ttl) : 0, CacheLimits::partitionBytes('redis'));
    }

    public function remove(string $key): bool
    {
        $digest = hash('sha256', $key);
        self::mutate(RedisConnection::client(), $this->bucket($digest), $digest, '', 0, CacheLimits::partitionBytes('redis'));
        return true;
    }

    public static function probe(\Redis $client, string $bucket): void
    {
        $field = hash('sha256', $bucket);
        if (self::mutate($client, $bucket, $field, 'health', 5, 1024) !== 1
            || !is_string($client->hGet($bucket, $field)) || $client->ttl($bucket) < 1
            || self::mutate($client, $bucket, $field, '', 0, 1024) !== 0 || $client->exists($bucket) !== 0) {
            throw new \RuntimeException('Redis 缓存分区验证失败');
        }
    }

    private static function mutate(\Redis $client, string $bucket, string $field, string $bytes, int $ttl, int $limit): int
    {
        $client->clearLastError();
        $result = $client->eval(self::MUTATE, [$bucket, $field, $bytes, time(), $ttl, $limit, CacheLimits::PARTITION_ENTRIES], 1);
        if ($result !== 0 && $result !== 1) throw new \RuntimeException('Redis 缓存分区写入失败');
        return $result;
    }
}
