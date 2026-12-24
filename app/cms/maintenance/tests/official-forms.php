<?php
declare(strict_types=1);
use app\cms\template\OfficialFormAdapter;
use app\cms\template\TemplateSourcePolicy;

$root = dirname(__DIR__,4);
require $root.'/vendor/autoload.php';
foreach (['pc','mobile'] as $device) {
    foreach (['lists_single_contact','view_recruit','lists_guestbook'] as $file) {
        if ($file === 'lists_guestbook' && $device === 'mobile') continue;
        $path = "$root/template/eyoucms-default/$device/$file.htm";
        $source = file_get_contents($path);
        $result = OfficialFormAdapter::adapt($source);
        TemplateSourcePolicy::validate($result,'eyou',$path);
        if (!str_contains($result,'$field.attrlist') || !str_contains($result,'$field.hidden')
            || str_contains($result,'$field.attr_') || str_contains($result,"typeid='6'")) throw new RuntimeException($path);
        if (OfficialFormAdapter::adapt($source.' ') !== $source.' ') throw new RuntimeException('Custom form modified');
    }
}
echo "Official forms OK\n";
