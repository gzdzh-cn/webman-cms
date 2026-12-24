<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
use app\cms\CmsContext;
use app\cms\compat\Cache;
$method = new ReflectionMethod(Cache::class,'scopeDigest');
$context = new CmsContext(null);
$config = ['mode'=>'eyou'];
$scope = ['cn','pc','official',&$config];
foreach (['eyou','eyou','webman','eyou',str_repeat('a',530000)] as $value) {
    $config['mode']=$value;
    $actual=$method->invoke(null,$context,$scope);
    if ($actual !== hash('sha256',serialize($scope))) throw new RuntimeException('Stale cache key');
    if (strlen($context->memo['cache.scope.digest'][0]) > 524288) throw new RuntimeException('Cache scope too large');
}
$next = new CmsContext(null);
if (isset($next->memo['cache.scope.digest'])) throw new RuntimeException('Scope survived request');
echo "Exact request-local cache scope OK\n";
