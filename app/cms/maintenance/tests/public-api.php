<?php
declare(strict_types=1);
// Run against an isolated copy of the 1.7.7 demo with anonymous public content enabled.
require dirname(__DIR__,4).'/vendor/autoload.php';
use app\cms\compat\template\taglib\api\PublicCatalog;

function checkApi(bool $ok,string $case): void
{
    if (!$ok) throw new RuntimeException('Failed: '.$case);
}
checkApi(PublicCatalog::window(['limit'=>'3，15'])===[3,15],'window');
checkApi(PublicCatalog::window(['row'=>500])===[0,100],'row cap');
if (!isset($argv[1])) exit(0);
$base=$argv[1];
if (!preg_match('~^http://127\.0\.0\.1:\d+$~D',$base)) throw new InvalidArgumentException();
$get=static function(string $path,array $args) use ($base) {
    return json_decode(file_get_contents($base.$path.(str_contains($path,'?')?'&':'?').http_build_query($args)),true,512,JSON_THROW_ON_ERROR);
};
$args=['apiType'=>'typeid=8','apiList'=>'typeid=2&pagesize=3','apiList_2'=>'typeid=3&pagesize=2&ekey=2',
    'apiGlobal'=>'name=web_name,password','apiChannel'=>'type=top&limit=2','apiAd'=>'aid=1','apiArcview'=>'aid=27'];
foreach (['/index.php?m=api&c=v1.Api&a=index','/index.php/api/v1/Api/index','/api/v1.Api/index'] as $path) {
    $r=$get($path,$args);
    checkApi($r['code']===1,$path);
    $data=$r['data'];
    checkApi($data['apiType'][1]['data']['typename']==='公司简介','type');
    checkApi(count($data['apiList'][1]['data'])===3 && count($data['apiList'][2]['data'])===2,'list');
    checkApi(array_keys($data['apiGlobal'][1]['data'])===['web_name'],'public global');
    checkApi(count($data['apiChannel'][1]['data'])===2,'channel');
    $menus=$get($path,[
        'apiChannel'=>'type=top&typeid=24&currentstyle=active',
        'apiChannel_2'=>'type=sonself&typeid=24&showalltext=on&ekey=2',
        'apiChannel_3'=>'type=tree&typeid=3&ekey=3',
        'apiChannel_4'=>'type=tree10&typeid=24&ekey=4',
    ])['data']['apiChannel'];
    $products=array_column($menus[1]['data'],null,'id')[3];
    checkApi($products['currentstyle']==='active' && $products['has_children']===3
        && (int)$products['children'][0]['children'][0]['id']===24,'nested category menu');
    checkApi($menus[2]['data'][0]['typename']==='全部'
        && array_map('intval',array_column($menus[2]['data'],'id'))===[20,24,25],'leaf siblings');
    checkApi($menus[3]['data'][0]['children'][0]['typename']==='最新'
        && $menus[4]['data'][0]['children'][0]['typename']==='全部','tree variants');
    $categoryPages=$get($path,[
        'apiChannellist'=>'type=top&channelid=2&limit=1',
        'apiChannellist_2'=>'type=son&typeid=3&limit=2&ekey=2',
        'apiChannellist_3'=>'type=son&typeid=2&channelid=1&limit=2&page=2&orderway=asc&ekey=3',
    ])['data']['apiChannellist'];
    $top=$categoryPages[1]['data']['data'][0];
    checkApi((int)$top['id']===3 && ($top['article_number']??null)===12,'top category total');
    $children=$categoryPages[2]['data'];
    checkApi(array_map('intval',array_column($children['data'],'id'))===[22,21]
        && array_column($children['data'],'article_number')===[4,4],'child order and totals');
    $last=$categoryPages[3]['data'];
    checkApi($last['total']===3 && $last['last_page']===2 && (int)$last['data'][0]['id']===12
        && $last['data'][0]['article_number']===5,'child last page');
    checkApi((int)$data['apiAd'][1]['data']['id']===1,'ad');
    $navigation=$get($path,['apiNavigation'=>'position_id=1'])['data']['apiNavigation'][1];
    foreach ($navigation as $link) {
        if (!$link['type_id']) continue;
        checkApi((int)$link['id']===(int)$link['type_id'] && isset($link['typename'],$link['current_channel']),'linked navigation');
        if ((int)$link['id']===8) checkApi($link['typename']==='公司简介','navigation category title');
    }
    checkApi((int)$data['apiArcview'][1]['data']['aid']===27,'detail');
    checkApi(!empty($data['apiArcview'][1]['data']['content']) && $data['usersConf']===['shop_open'=>0,'dealer_open'=>0],'public content without member configuration');
    $queries = $get($path,[
        'apiList'=>'typeid=2&pagesize=2&orderby=aid&orderway=asc&page=2',
        'apiList_2'=>'typeid=2&pagesize=2&page=999&ekey=2',
        'apiArclist'=>'typeid=2&notypeid=10&keywords=网站,SEO&orderby=id&orderway=asc',
        'apiArclist_2'=>'typeid=2&flag=h,p&ekey=2',
    ])['data'];
    checkApi(array_map('intval',array_column($queries['apiList'][1]['data'],'aid'))===[10,12],'ordered page');
    checkApi($queries['apiList'][2]['data']===false && $queries['apiList'][2]['total']>0,'empty page');
    $matches = $queries['apiArclist'][1]['data'];
    checkApi($matches && !in_array(10,array_column($matches,'typeid')) && in_array(4,array_column($matches,'aid')),'keyword and excluded categories');
    checkApi(!empty($queries['apiArclist'][2]['data']),'any matching flag');
    $product = $data['apiArcview'][1]['data'];
    checkApi(count($product['image_list'])===2 && str_contains($product['image_list'][0]['image_url'],'/uploads/'),'product album');
    checkApi(isset($product['yanse'],$product['jiawei']) && !isset($product['content_ey_m']),'visible detail fields');
    $first = $queries['apiList'][1]['data'][0];
    checkApi(is_array($first['content_img_list']) && count($first['users_price_arr'])===2 && !empty($first['seo_title']),'list metadata');
    $fields = $get($path,['apiArclist'=>'typeid=3&row=4&addfields=yanse,jiawei,admin_id','apiArcview'=>'aid=42'])['data'];
    foreach ($fields['apiArclist'][1]['data'] as $item) {
        checkApi(array_key_exists('yanse',$item) && !isset($item['admin_id']),'batch fields');
    }
    checkApi(!empty($fields['apiArcview'][1]['data']['image_list']),'gallery');
    $combo=$get($path,[
        'apiType'=>'typeid=2','apiChannel'=>'type=son','apiList'=>'pagesize=1',
        'apiArcview'=>'aid=10','apiPrenext'=>'get=all',
    ])['data'];
    checkApi(array_map('intval',array_column($combo['apiChannel'][1]['data'],'id'))===[10,11,12]
        && $combo['apiList'][1]['total']===13,'inherited category');
    checkApi(!empty($combo['apiPrenext'][1]),'inherited document');
    checkApi($get($path,['apiType'=>''])['data']['apiType'][1]['data']===false,'context isolation');
    $byAid=$get($path,['aid'=>27,'apiType'=>'type=top','apiChannel'=>'type=self'])['data'];
    checkApi((int)$byAid['apiType'][1]['data']['id']===3
        && in_array(24,array_column($byAid['apiChannel'][1]['data'],'id')),'document category');
    foreach (['apiCollect','apiLike','apiCouponList','apiCommentlist'] as $name) checkApi($get($path,[$name=>'aid=27'])['code']===0,$name);
}
echo "Public API OK\n";
