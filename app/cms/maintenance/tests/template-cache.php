<?php
declare(strict_types=1);
namespace app\cms\cache;

use app\cms\CmsContext;
use app\cms\compat\template\driver\File;
use app\cms\template\CompiledTemplatePolicy;

require dirname(__DIR__,4).'/vendor/autoload.php';

// Standalone process only. Make each new driver cross the storage boundary.
final class CacheStorage
{
    public static string $record;
    public static function write(string $key, string $bytes, int $ttl): void { self::$record = $bytes; }
    public static function read(string $key): string { return self::$record; }
}
$context = (new \ReflectionClass(CmsContext::class))->newInstanceWithoutConstructor();
$context->memo['cms_site_signature'] = 'test';
$context->memo['theme.snapshot'] = [];
CmsContext::set($context);
$code = '<?php echo $item["name"]; ?>';
CompiledTemplatePolicy::validate($code);
$bytes = "<?php /*CMS-DEPS-2:W10=*/ ?>\n".$code;
(new File())->write('home', $bytes);
foreach (['一','二'] as $name) {
    $driver = new File();
    if ($driver->verifiedContent('home') !== $bytes) throw new \RuntimeException('Canonical program lost');
    ob_start();
    $driver->read('home', ['item'=>['name'=>$name]]);
    if (ob_get_clean() !== $name) throw new \RuntimeException('Render data leaked');
}
CacheStorage::$record = str_replace('echo ', 'exit ', CacheStorage::$record);
if ((new File())->verifiedContent('home') !== null) throw new \RuntimeException('Policy skipped');
echo "Verified template round trip OK\n";
