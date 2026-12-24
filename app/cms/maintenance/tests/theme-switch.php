<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';

use app\cms\service\ThemeSwitch;
use app\cms\secure\ThemeInspection;

$root = sys_get_temp_dir().'/theme-switch-'.bin2hex(random_bytes(10));
mkdir($root,0700);
try {
    file_put_contents($root.'/index.htm','{eyou:include file="body.htm" /}');
    file_put_contents($root.'/body.htm','first');
    $initial = ThemeSwitch::fingerprint($root);
    file_put_contents($root.'/body.htm','other');
    if (ThemeSwitch::fingerprint($root)===$initial) throw new RuntimeException('Stale source accepted');
    file_put_contents($root.'/index.htm','{eyou:include file="../another/body.htm" /}');
    if (!ThemeInspection::inspect($root,'test')['blocking_issues']) throw new RuntimeException('Foreign include accepted');
    file_put_contents($root.'/index.htm','{$webman.field.title}');
    file_put_contents($root.'/body.htm','{$eyou.field.title}');
    if (!ThemeInspection::inspect($root,'test')['blocking_issues']) throw new RuntimeException('Mixed theme accepted');
} finally {
    unlink($root.'/index.htm');unlink($root.'/body.htm');rmdir($root);
}
echo "Switch preflight checks OK\n";

$original = ['ids'=>['cn'=>1,'en'=>2],'mode'=>'eyou','themes'=>['cn'=>'theme1','en'=>'theme2']];
$original['stored']=$original['themes'];
$entry=['status'=>'success','revision'=>2,'before'=>$original];
if (ThemeSwitch::restoreTarget($entry,$original)['themes'] !== $original['themes']) throw new RuntimeException('Lost language-specific themes');
try {
    ThemeSwitch::restoreTarget($entry,['ids'=>['cn'=>1,'en'=>3]]);
    throw new RuntimeException('Recreated language accepted');
} catch (InvalidArgumentException) {}
echo "Language restore OK\n";

$files=new \app\cms\service\TemplateFileService();
$validate=new ReflectionMethod($files,'source');
foreach (['webman'=>'eyou','eyou'=>'webman'] as $mode=>$other) {
    $source='{'.$mode.':global name="web_name" /}';
    if ($validate->invoke($files,$source,'htm',$mode)!==$source) throw new RuntimeException('Source changed');
    try {
        $validate->invoke($files,$source,'htm',$other);
        throw new LogicException('Wrong dialect accepted');
    } catch (InvalidArgumentException|\app\cms\template\TemplateModeException) {}
}
echo "Template editor dialect OK\n";

$state=['ids'=>['cn'=>1,'qt'=>42],'themes'=>['cn'=>'main','qt'=>'old'],'theme'=>'main'];
foreach ([[42,'changed','old'],[43,'main','main'],[43,null,'main']] as [$id,$config,$expected]) {
    if (\app\cms\template\TemplateMode::selectedTheme($state,'qt',$id,$config)!==$expected) throw new RuntimeException('Language mark reuse');
}
echo "Recreated languages inherit current theme OK\n";

$committed = $original + ['revision'=>3];
ThemeSwitch::assertRecoverable($committed,$committed);
foreach (['revision'=>4,'ids'=>['cn'=>3],'mode'=>'webman','themes'=>['cn'=>'another']] as $key=>$value) {
    try {
        ThemeSwitch::assertRecoverable([$key=>$value]+$committed,$committed);
        throw new LogicException("Overwriting a changed $key");
    } catch (InvalidArgumentException $error) {
        if (!str_contains($error->getMessage(),'未覆盖')) throw $error;
    }
}
echo "Recovery concurrency guard OK\n";
