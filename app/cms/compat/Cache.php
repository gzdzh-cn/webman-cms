<?php
namespace app\cms\compat;

/** Files are shared across workers; no request values are retained statically. */
final class Cache
{
    private const OBJECT_CLASSES = [\stdClass::class,Collection::class,\app\cms\compat\paginator\Collection::class,
        Paginator::class,\app\cms\compat\paginator\driver\Eyou::class,\app\cms\compat\paginator\driver\Mobile::class,
        \app\cms\compat\paginator\driver\Userseyou::class,\app\cms\compat\paginator\driver\Usersmobile::class];
    private static function supportedValue($value,?\SplObjectStorage $seen=null,int $depth=0):bool {
        if($depth>128)return false;
        $seen??=new \SplObjectStorage();
        if(is_object($value)) {
            if(!in_array(get_class($value),self::OBJECT_CLASSES,true))return false;
            if($seen->contains($value))return true;
            $seen->attach($value);
            $value=(array)$value;
        }
        if(is_array($value))foreach($value as $item)if(!self::supportedValue($item,$seen,$depth+1))return false;
        return !is_resource($value);
    }
    private static function directory(): string { return runtime_path('cms/cache'); }
    private static function generation(): string { return \app\cms\cache\CachePolicy::cacheGeneration(); }
    private static function path(string $key): string {
        // The upstream cache was designed around a single HTTP application
        // context. Include presentation/request configuration so URL-bearing
        // values never cross domains, languages, devices, themes or routes.
        // The two bootstrap registries contain only shared database metadata.
        if(!in_array($key,['extra_global_channeltype','foreign_open_mobile_format'],true)) {
            $context=Runtime::context();
            $scope=[$context->origin(),$context->lang,$context->device,$context->theme,$context->site,
                $context->module,$context->controller,$context->action,$context->tid,$context->aid,
                $context->parameters,$context->config,$context->global];
            $key=self::scopeDigest($context, $scope).':'.$key;
        }
        return self::directory().'/'.self::generation().'-'.hash('sha256',$key).'.cache';
    }
    /** Retain only this request's last exact input. Nested config can mutate during a render. */
    private static function scopeDigest(\app\cms\CmsContext $context, array $scope): string
    {
        $bytes = serialize($scope);
        $previous = $context->memo['cache.scope.digest'] ?? null;
        if ($previous !== null && $previous[0] === $bytes) return $previous[1];
        $digest = hash('sha256', $bytes);
        if (strlen($bytes) <= 524288) $context->memo['cache.scope.digest'] = [$bytes, $digest];
        return $digest;
    }
    public static function get($key,$default=false) {
        $path=self::path((string)$key);
        $raw=\app\cms\cache\CacheStorage::read($path);
        if($raw===null)return $default;
        if(str_starts_with($raw,"CMSSEC1\n"))return $default;
        try {$data=@unserialize($raw,['allowed_classes'=>self::OBJECT_CLASSES]);}
        catch(\Throwable $error){return $default;}
        if(!is_array($data)||!is_int($data['expires']??null)||$data['expires']<0||!array_key_exists('value',$data)||($data['expires']>0&&$data['expires']<time())) { return $default; }
        return self::supportedValue($data['value'])?$data['value']:$default;
    }
    public static function set($key,$value,$expire=null): bool {
        if(!self::supportedValue($value))return false;
        $expire=is_numeric($expire)?(int)$expire:3600;
        $path=self::path((string)$key);
        $expires=$expire>0?time()+$expire:0;
        $bytes=serialize(['expires'=>$expires,'value'=>$value]);
        \app\cms\cache\CacheStorage::write($path,$bytes,$expire > 0 ? $expire : 0);
        return true;
    }
    public static function has($key): bool { $missing=new \stdClass();return self::get($key,$missing)!==$missing; }
    public static function rm($key): bool { $p=self::path((string)$key);return \app\cms\cache\CacheStorage::remove($p); }
    public static function delete($key): bool {return self::rm($key);}
    public static function clear(...$args): bool {
        \app\cms\cache\CacheStorage::clear();
        Query::invalidate();
        return true;
    }
    public static function tag(...$args): self {return new self();}
}
