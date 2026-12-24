<?php
declare(strict_types=1);
use app\cms\CmsContext;
use app\cms\template\TemplateMode;
require dirname(__DIR__,4).'/vendor/autoload.php';
$site=new CmsContext(null);
$site->memo['template_mode']='eyou';
$preview=new CmsContext(null);
$preview->memo['template_mode']='webman';
foreach ([$site,$preview,$site] as $context) {
    CmsContext::set($context);
    $expected=$context===$site?'eyou':'webman';
    if (TemplateMode::current()!==$expected || !str_starts_with(TemplateMode::tag('tags'),'{'.$expected.':')) throw new RuntimeException('Mode leaked');
}
echo "Request-local template mode OK\n";
