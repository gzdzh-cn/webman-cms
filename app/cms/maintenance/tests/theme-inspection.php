<?php
declare(strict_types=1);
use app\cms\secure\ThemeInspection;
$base=dirname(__DIR__,4);
require $base.'/vendor/autoload.php';
$dir=sys_get_temp_dir().'/theme-check-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
    foreach ([
        ['<p>静态</p>',[], 'eyou'],
        ['<p>静态</p>',['template_mode'=>'webman'],'webman'],
        ['{$webman.field.title}',[],'webman'],
        ['{eyou:literal}{webman:tags /}{/eyou:literal}',[],'eyou'],
        ['{$eyou.field.title}',['template_mode'=>'webman'],null],
        ['{$eyou.field.title}{$webman.field.title}',[],null],
        ['<?php echo 1; ?>',[],null],
    ] as [$source,$meta,$expected]) {
        file_put_contents($dir.'/index.htm',$source);
        file_put_contents($dir.'/theme.json',json_encode($meta));
        $report=ThemeInspection::inspect($dir,'test');
        $mode=$report['blocking_issues'] ? null : ThemeInspection::mode($report,'eyou');
        if ($expected !== $mode) throw new RuntimeException($source.' '.json_encode($report));
    }
} finally { unlink($dir.'/index.htm');unlink($dir.'/theme.json');rmdir($dir); }
foreach (['webman','eyoucms'] as $theme) {
    $report=ThemeInspection::inspect("$base/template/$theme-default",$theme);
    echo ThemeInspection::mode($report,'eyou')," OK\n";
}
