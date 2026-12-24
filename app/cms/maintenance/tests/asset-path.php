<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
use app\cms\AssetResolver;

$path = new ReflectionMethod(AssetResolver::class,'urlPath');
$expected = '/uploads/soft/下载资料测试 2.txt';
foreach ([$expected, '/uploads/soft/'.rawurlencode(basename($expected)), 'https://example.test'.$expected.'?v=1#test'] as $input) {
    if ($path->invoke(null,$input) !== $expected) throw new RuntimeException('Changed UTF-8 attachment path');
}
if ($path->invoke(null,'/uploads/%252F.txt') !== '/uploads/%2F.txt') throw new RuntimeException('Decoded twice');
echo "UTF-8 asset paths OK\n";
