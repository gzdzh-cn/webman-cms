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

$seen=[];
foreach ([1,2,3] as $revision) {
    $ctx=clone ($revision===2?$preview:$site);
    $ctx->memo['theme.snapshot']=['revision'=>$revision];
    $scope=TemplateMode::cacheScope($ctx);
    if (in_array($scope,$seen,true)) throw new RuntimeException('Stale template scope');
    $seen[]=$scope;
}
$copy=clone $ctx;
$copy->memo['cms.theme.preview']=true;
if (TemplateMode::cacheScope($copy) === $scope) throw new RuntimeException('Preview cache leaked');
echo "Switch cache isolation OK\n";

$health=clone $ctx;
$health->memo['cms.theme.health']=true;
$request=new \support\Request("GET / HTTP/1.1\r\nHost: localhost\r\n\r\n");
if (TemplateMode::cacheScope($health) !== $scope) throw new RuntimeException('Live compiler cache not warmed');
foreach ([$copy,$health] as $probe) {
    $probe->global['web_status']=1;
    if (\app\cms\service\StaticGenerationService::response($request,$probe) !== null) {
        throw new RuntimeException('A theme probe must render dynamically');
    }
}
echo "Dynamic health check shares live scope OK\n";
