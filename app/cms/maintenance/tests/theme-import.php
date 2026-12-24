<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';

use app\cms\service\ThemeImport;
$method = new ReflectionMethod(ThemeImport::class,'unpack');
$root = sys_get_temp_dir().'/theme-test-'.bin2hex(random_bytes(10));
mkdir($root,0700);
try {
    foreach (['pc/index.htm','sample/pc/index.htm','template/sample/pc/index.htm','../pc/index.htm',
              'pc/script.php','mobile/a.php.jpg','pc/.hidden','pc/link.htm','pc/INDEX.htm'] as $i=>$name) {
        $zip = new ZipArchive();
        $zip->open($root.'/test.zip',ZipArchive::CREATE|ZipArchive::OVERWRITE);
        if ($i>=3) $zip->addFromString('pc/index.htm','index');
        $zip->addFromString($name,'example');
        if ($name==='pc/link.htm') $zip->setExternalAttributesName($name,ZipArchive::OPSYS_UNIX,0120777<<16);
        $zip->close();
        try {
            $method->invoke(new ThemeImport(),$root.'/test.zip',$root);
            if ($i>=3 || file_get_contents($root.'/pc/index.htm')!=='example') throw new RuntimeException($name);
        } catch (InvalidArgumentException $e) {
            if ($i<3) throw $e;
        }
        if (is_file($root.'/pc/index.htm')) unlink($root.'/pc/index.htm');
    }
} finally {
    unlink($root.'/test.zip');
    if (is_dir($root.'/pc')) rmdir($root.'/pc');
    rmdir($root);
}
echo "Theme archive validation OK\n";
