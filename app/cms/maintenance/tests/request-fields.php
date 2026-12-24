<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
require_once dirname(__DIR__,2).'/support/helpers.php';
use app\cms\CmsContext;
use app\cms\compat\logic\FieldLogic;
foreach (['红色','蓝色',''] as $label) {
    $c=(new ReflectionClass(CmsContext::class))->newInstanceWithoutConstructor();
    $c->memo['fields.params']=$label===''?[]:[2=>['color'=>[1=>['dfvalue'=>$label]]]];
    CmsContext::set($c);
    $rows=(new FieldLogic())->handleAddonFieldList([['color'=>1],['color'=>1]],[
        'color'=>['channel_id'=>2,'name'=>'color','dtype'=>'selects','dfvalue_unit'=>''],
    ],true);
    if (array_column($rows,'color')!==[$label,$label]) throw new RuntimeException('Wrong request field options');
}
echo "Request field isolation OK\n";
