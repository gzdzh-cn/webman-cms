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

foreach (['pc','mobile'] as $device) {
    foreach (['view_media'=>['videoplay','videolist','{$video.hidden}','{$episode.onclick}'],
              'view_special'=>['specnode','{$item.arcurl}'],'view_recruit'=>['field.gzdd','field.nnxq'],
              'lists_recruit'=>['addfields','field.xzdy']] as $name=>$needles) {
        $source=file_get_contents("$root/template/webman-default/$device/$name.htm");
        TemplateSourcePolicy::validate($source,'webman');
        foreach ($needles as $needle) if (!str_contains($source,$needle)) throw new RuntimeException("$device/$name missing $needle");
    }
}
echo "Model-specific webman pages OK\n";

foreach (['pc','mobile'] as $device) {
    $dir = "$root/template/webman-default/$device";
    foreach (['header'=>['language','searchform','channel'], 'footer'=>['links','diyurl']] as $page=>$tags) {
        $source = file_get_contents("$dir/$page.htm");
        foreach ($tags as $tag) if (!str_contains($source, '{webman:'.$tag.' ')) throw new RuntimeException("$device/$page lacks $tag");
    }
}

foreach (['pc'=>1,'mobile'=>3] as $device=>$position) {
    $home = file_get_contents("$root/template/webman-default/$device/index.htm");
    foreach (["{webman:adv pid='$position'",'modelsartlist','artlist','single_content','product-select'] as $part) {
        if (!str_contains($home,$part)) throw new RuntimeException("Missing homepage binding $device/$part");
    }
    if (str_contains($home,'.dirname') || str_contains($home,'assets/demo/')) throw new RuntimeException('Demo dependency');
}
foreach (['pc','mobile'] as $device) {
    $list = file_get_contents("$root/template/webman-default/$device/lists_product.htm");
    foreach (['{webman:screening ', '$field.resetUrl', '$choice.onClick', '$field.hidden'] as $binding) {
        if (!str_contains($list, $binding)) throw new RuntimeException("Missing filter binding $device/$binding");
    }
}
foreach (['pc','mobile'] as $device) {
    $view = file_get_contents("$root/template/webman-default/$device/view_product.htm");
    foreach (['data-enlarge','viewer.htm','webman:attribute','attrlist_id',"flag='c'"] as $part) {
        if (!str_contains($view,$part)) throw new RuntimeException("Missing product detail $device/$part");
    }
}
$news = file_get_contents("$root/template/webman-default/mobile/lists_article.htm");
foreach (["loop='10' tagid='wmNews'", "arcpagelist tagid='wmNews' pagesize='3'", 'id="wmNews"', '$field.onclick'] as $part) {
    if (!str_contains($news,$part)) throw new RuntimeException('Mobile news pagination missing');
}
if (!is_file("$root/template/webman-default/mobile/system/arclist_wmNews.htm")) throw new RuntimeException('Missing news fragment');
foreach (['pc','mobile'] as $device) {
    $gallery = file_get_contents("$root/template/webman-default/$device/view_images.htm");
    foreach (['viewer.htm','neighbors.htm','topics.htm','arcclick'] as $part) {
        if (!str_contains($gallery,$part)) throw new RuntimeException("Gallery missing $device/$part");
    }
}
foreach (['pc','mobile'] as $device) {
    $download = file_get_contents("$root/template/webman-default/$device/view_download.htm");
    foreach (['downcount','extract_code','neighbors.htm','arcclick'] as $part) {
        if (!str_contains($download,$part)) throw new RuntimeException("Download missing $device/$part");
    }
}
foreach (['pc','mobile'] as $device) {
    $dir = "$root/template/webman-default/$device";
    foreach (['lists_guestbook'=>['guestbookform','form-fields.htm'], 'lists_single_contact'=>["formid='1'",'form-fields.htm'],
        'form-fields'=>['attrlist','attr_html','field.hidden','field.submit','dataset.sending']] as $name=>$fields) {
        $text = file_get_contents("$dir/$name.htm");
        foreach ($fields as $field) if (!str_contains($text,$field)) throw new RuntimeException("$device/$name missing $field");
    }
}
foreach (['pc'=>9,'mobile'=>8] as $device=>$size) {
    $dir = "$root/template/webman-default/$device";
    foreach (['media'=>$size,'special'=>10,'recruit'=>10] as $model=>$limit) {
        if (!str_contains(file_get_contents("$dir/lists_$model.htm"),"pagesize='$limit'")) throw new RuntimeException("Invalid $model page size");
    }
    if (!str_contains(file_get_contents("$dir/view_recruit.htm"),"form-fields.htm")) throw new RuntimeException('No application form');
}
foreach (['pc','mobile'] as $device) {
    $dir = "$root/template/webman-default/$device";
    foreach (['lists_tags','lists_search'] as $page) {
        $source = file_get_contents("$dir/$page.htm");
        if (!str_contains($source,"pagesize='20'") || !str_contains($source,$page==='lists_tags'?'$webman.field.tag':'$webman.field.keywords')) {
            throw new RuntimeException("Invalid $device/$page");
        }
    }
    foreach (glob("$dir/*.htm") as $path) if (str_contains(file_get_contents($path),'assets/demo/')) throw new RuntimeException("Demo fallback in $path");
}
foreach (['pc','mobile'] as $device) {
    $head = file_get_contents("$root/template/webman-default/$device/head.htm");
    foreach (['{$webman.global.web_title}_{$webman.global.web_name}', '搜索页_{$webman.field.keywords}_{$webman.global.web_name}', '$seo_title'] as $part) {
        if (!str_contains($head, $part)) throw new RuntimeException("Missing $device SEO title");
    }
}
foreach (['pc'=>5,'mobile'=>6] as $device=>$count) {
    $html = file_get_contents("$root/template/webman-default/$device/view_article.htm");
    if (!str_contains($html,"artlist typeid='3' loop='$count'")) throw new RuntimeException('Article product recommendations');
}
foreach (['pc'=>9,'mobile'=>8] as $device=>$count) {
    $html = file_get_contents("$root/template/webman-default/$device/lists_article_img.htm");
    foreach (["pagesize='$count'",'viewer.htm','href="{$field.litpic}"','figcaption'] as $part) {
        if (!str_contains($html, $part)) throw new RuntimeException("Missing image list preview $device");
    }
}
if (!str_contains(file_get_contents("$root/template/webman-default/mobile/head.htm"), '{$webman.field.seo_title}_标签页_{$webman.global.web_name}')) {
    throw new RuntimeException('Invalid mobile tag title');
}
if (!str_contains(file_get_contents("$root/template/webman-default/mobile/header.htm"), 'web_attr_13|default=$webman.global.web_logo')) {
    throw new RuntimeException('Mobile logo must prefer the device setting');
}
$style = file_get_contents("$root/template/webman-default/assets/site.css");
if (!preg_match('/\.channel-cover\{[^}]*mask-image:linear-gradient/', $style)) throw new RuntimeException('Banner text contrast');
$theme = json_decode(file_get_contents("$root/template/webman-default/theme.json"),true,512,JSON_THROW_ON_ERROR);
$size = getimagesize("$root/template/webman-default/".$theme['thumbnail']);
if (!$size || $size[0]<600 || $size[1]<350) throw new RuntimeException('Missing theme preview');
