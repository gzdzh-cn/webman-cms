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
$manifest = json_decode(file_get_contents(dirname(__DIR__,2).'/resources/compat-assets/magiczoom-2008/manifest.json'),true,512,JSON_THROW_ON_ERROR);
foreach ($manifest['sources'] as $entry) {
    $bytes = file_get_contents(dirname(__DIR__,2).'/resources/admin-assets/common/compat/magiczoom-2008/'.$entry['compat_file']);
    if (hash('sha256',$bytes) !== $entry['compat_sha256'] || str_contains($bytes,'this.bigImg.src=null')) {
        throw new RuntimeException('Gallery preload cleanup or digest mismatch');
    }
}

// Enterprise demo records keep these public image URLs when switching dialects.
$context = new \app\cms\CmsContext();
\app\cms\CmsContext::set($context);
$demo = '/template/webman-default/assets/demo/';
$images = ['about.svg', 'contact.svg'];
foreach (['news', 'product'] as $type) {
    for ($i = 1; $i <= 6; ++$i) $images[] = sprintf('%s-%02d.svg', $type, $i);
}
foreach (['eyoucms-default/pc', 'eyoucms-default/mobile', 'webman-default/pc'] as $theme) {
    $context->theme = $theme;
    foreach ($images as $name) {
        $url = $demo.$name;
        if (!\app\cms\DemoIllustration::matches($url)
            || !str_starts_with(\app\cms\DemoIllustration::draw($url), '<svg ')
            || \app\cms\template\TemplateRuntime::thumb($url, 145, 95, 2) !== $url) {
            throw new RuntimeException("Demo image failed in $theme: $name");
        }
    }
}
$context->theme = 'eyoucms-default/pc';
$context->global['web_cmspath'] = '/cms';
$url = '/cms'.$demo.'news-02.svg';
if (\app\cms\template\TemplateRuntime::thumb($url, 145, 95, 2) !== $url) throw new RuntimeException('Lost site path');
foreach (['/template/webman-default/thumbnail.png', $demo.'news-02.svg?x=1', $demo.'../demo/news-02.svg', '/'.$demo.'news-02.svg'] as $bad) {
    try {
        \app\cms\template\TemplateRuntime::thumb($bad, 145, 95, 2);
        throw new RuntimeException("Unexpected cross-theme thumbnail access $bad");
    } catch (InvalidArgumentException) {}
}
echo "Cross-theme demo thumbnails OK\n";
$sample = '<img src="http://www.eyoucms.com/uploads/allimg/180426/1510032P3-1.jpg">';
foreach (['https://example.org/photo.jpg','/uploads/../a.jpg','/uploads/missing.jpg'] as $url) {
    if (\app\cms\AssetCompatibility::articleIllustrations($sample, $url) !== $sample) throw new RuntimeException('Unexpected substitution');
}
