<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
$key = new ReflectionMethod(\app\cms\AssetCompatibility::class,'manifestKey');
foreach (['pc/skin/Lib/MagicZoom/mzp-packed.js','mobile/skin/Lib/MagicZoom/mzp-packed.js','mobile/skin/menu/navbarscroll.js'] as $file) {
    foreach (['default','eyou177','example-theme'] as $theme) {
        if ($key->invoke(null,"template/$theme/$file") !== "template/default/$file") throw new RuntimeException('Named theme not resolved');
    }
    foreach (['uploads','template/..','template/name/extra'] as $bad) {
        if ($key->invoke(null,"$bad/$file") !== null) throw new RuntimeException('Unexpected mapping');
    }
}
$custom = '<link rel="stylesheet" type="text/css" href="https://www.eyoucms.com/skin/css/model-style.css" />';
if (\app\cms\AssetCompatibility::sampleLayout($custom,__FILE__) !== $custom) throw new RuntimeException('Customized layout changed');
echo "Theme assets OK\n";
