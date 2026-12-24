<?php
declare(strict_types=1);
use app\cms\template\TemplateDialect;
use app\cms\template\TemplateSourcePolicy;

$root = dirname(__DIR__,4);
require $root.'/vendor/autoload.php';
foreach (['pc','mobile'] as $device) {
    $dir = "$root/template/webman-default/$device";
    foreach (['index','index_tags','lists_tags','lists_search'] as $page) {
        $source = file_get_contents("$dir/$page.htm");
        if (!$source || TemplateDialect::detect($source) !== 'webman') throw new RuntimeException("$device/$page");
        TemplateSourcePolicy::validate($source,'webman');
        if ($page === 'index_tags' && !str_contains($source,'{$field.link}')) throw new RuntimeException('Missing tag links');
    }
}
echo "Webman theme pages OK\n";
foreach (glob($root.'/template/webman-default/*/*.htm') as $file) {
    if (str_contains(file_get_contents($file),'/template/webman-default/')) throw new RuntimeException("Non-portable resource in $file");
}
foreach (['pc'=>6,'mobile'=>8] as $device=>$size) {
    $source=file_get_contents("$root/template/webman-default/$device/lists_product.htm");
    if (!str_contains($source,"{webman:list pagesize='$size'")) throw new RuntimeException("Product pagination mismatch on $device");
}
