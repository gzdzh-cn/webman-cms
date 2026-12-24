<?php
declare(strict_types=1);
use app\cms\CmsContext;
use app\cms\compat\model\Arctype;
use app\cms\compat\Query;
require dirname(__DIR__,4).'/vendor/autoload.php';

$ctx = (new ReflectionClass(CmsContext::class))->newInstanceWithoutConstructor();
CmsContext::set($ctx);
$rows = [
    1=>['id'=>1,'parent_id'=>0,'lang'=>'cn'],
    3=>['id'=>3,'parent_id'=>1,'lang'=>'cn'],
    2=>['id'=>2,'parent_id'=>1,'lang'=>'cn'],
    4=>['id'=>4,'parent_id'=>1,'lang'=>'en'],
];
$ctx->memo['arctype.active'] = $rows;
$tree = (new ReflectionMethod(Arctype::class,'treeRows'))->invoke(null,$rows,'cn');
if (array_column($tree,'id') !== [1,3,2] || array_column($tree,'has_children') !== [2,0,0]) {
    throw new RuntimeException('Incorrect child counts, language or order');
}
if (Arctype::rowsForDocuments([3,3,1]) !== [1=>$rows[1],3=>$rows[3]]) throw new RuntimeException('Document lookup failed');
Query::invalidate();
if (isset($ctx->memo['arctype.active'])) throw new RuntimeException('Stale categories');
echo "Category tree OK\n";
$ctx->module = 'home';
$method = new ReflectionMethod(\app\cms\compat\template\taglib\eyou\TagChannel::class, 'publicRows');
$reads = 0;
$load = static function () use (&$reads) { return [['id'=>++$reads]]; };
$cn = $method->invoke(null,'cn',$load);
$cn[0]['id'] = 99;
if ($method->invoke(null,'cn',$load)[0]['id'] !== 1 || $method->invoke(null,'en',$load)[0]['id'] !== 2) throw new RuntimeException('Submenu isolation');
Query::invalidate();
if ($method->invoke(null,'cn',$load)[0]['id'] !== 3) throw new RuntimeException('Submenu write invalidation');
$ctx->module = 'admin';
if ($method->invoke(null,'cn',$load)[0]['id'] !== 4) throw new RuntimeException('Backend used public rows');
$descendants = new ReflectionMethod(\app\cms\compat\template\taglib\eyou\TagChannel::class, 'subtreeRows');
$branches = [
    ['id'=>4,'parent_id'=>3], ['id'=>6,'parent_id'=>5],
    ['id'=>3,'parent_id'=>1], ['id'=>2,'parent_id'=>1],
    ['id'=>7,'parent_id'=>7], ['id'=>8,'parent_id'=>2],
];
foreach (['1'=>[4,3,2,8],'5,1,3'=>[4,6,3,2,8],'7'=>[7],'6'=>[]] as $parents=>$expected) {
    $actual = $descendants->invoke(null,$branches,(string)$parents);
    if (array_column($actual,'id') !== $expected) throw new RuntimeException('Subtree order or membership');
}
