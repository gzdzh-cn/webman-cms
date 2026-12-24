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

// A freshly validated source may reuse PHP lowering, never render variables,
// the previous source, another theme revision or a previous cache generation.
$programs = new \ReflectionMethod(File::class, 'executable');
$size = static fn() => count($programs->getStaticVariables()['programs'] ?? []);
$initial = $size();
$stored = CacheStorage::$record;
foreach ([['a','one','A',1],['a','one','B',1],['a','two','C',2],['b','two','D',3]] as [$epoch,$source,$name,$extra]) {
    \Webman\Context::set('cms.cache.generation', $epoch);
    $driver = new File();
    $driver->write('fresh', $bytes.$source, false, true);
    ob_start();
    $driver->read('fresh', ['item'=>['name'=>$name]]);
    if (ob_get_clean() !== $name.$source || $size() !== $initial + $extra) throw new \RuntimeException('Stale PHP rewrite');
}
$context->device = 'mobile';
$driver = new File();
$driver->write('fresh', $bytes.'two', false, true);
ob_start();
$driver->read('fresh', ['item'=>['name'=>'E']]);
$driver->write('dynamic', $bytes.'private', false);
$driver->read('dynamic', ['item'=>['name'=>'F']]);
if (ob_get_clean() !== 'EtwoFprivate' || $size() !== $initial + 4 || $stored !== CacheStorage::$record) {
    throw new \RuntimeException('Device, dynamic expansion or persistent storage isolation failed');
}
echo "Fresh template rewrite isolation OK\n";
