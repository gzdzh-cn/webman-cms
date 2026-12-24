<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
use app\cms\compat\template\taglib\api\{TagCollect,TagLike,TagCommentlist,TagCoupon,PublicTags};

foreach ([
    'apiCollect'=>[new TagCollect(),'getCollect'],
    'apiLike'=>[new TagLike(),'getLike'],
    'apiCommentlist'=>[new TagCommentlist(),'getCommentlist'],
    'apiCouponList'=>[new TagCoupon(),'getList'],
    'apiCouponGoodList'=>[new TagCoupon(),'getGoodsList'],
] as $name=>[$adapter,$method]) {
    foreach ([fn()=>$adapter->$method(),fn()=>(new PublicTags())->read($name,[])] as $call) {
        try { $call(); } catch (InvalidArgumentException $e) { continue; }
        throw new RuntimeException('Restricted operation became available: '.$name);
    }
}
echo "Member API boundaries OK\n";
