<?php
declare(strict_types=1);
use app\cms\service\SinglePageResolver;
require dirname(__DIR__,4).'/vendor/autoload.php';

$category = ['id'=>31,'current_channel'=>6,'lang'=>'cn'];
$doc = ['aid'=>27,'typeid'=>31,'channel'=>6,'lang'=>'cn','is_del'=>0,'title'=>'Contact','click'=>0];
$body = ['id'=>40,'typeid'=>31,'aid'=>27,'content'=>'<table></table>'];
$history = ['aid'=>63,'title'=>'Old'] + $doc;
$previous = ['id'=>52,'aid'=>63] + $body;
$assert = static function (bool $condition, string $case): void {
    if (!$condition) throw new RuntimeException($case);
};
$resolve = static fn($docs,$bodies,$binding=[])=>SinglePageResolver::resolve($category,$docs,$bodies,$binding);
$plain = $resolve([$doc],[$body]);
$assert($plain['target']===27,'unique');
$assert($resolve([],[])['target']===0,'no document');
$assert($resolve([$doc],[])['target']===0,'no body');
$assert($resolve([$doc],[$body,$body])['target']===0,'duplicate body');
$assert($resolve([$doc],[['typeid'=>9]+$body])['target']===0,'wrong body owner');
foreach ([['lang'=>'en'],['users_id'=>3],['is_del'=>1],['typeid'=>20],['channel'=>2]] as $case) {
    $assert($resolve([$case+$doc],[$body])['target']===0,'invalid owner');
}
$documents = [$doc,$history];
$bodies = [$body,$previous];
$conflict = $resolve($documents,$bodies);
$assert(!$conflict['target'],'must not choose by order or maximum ID');
$assert(!$resolve([$doc,['channel'=>4]+$history],[$body])['target'],'mixed model requires evidence');
$binding = ['version'=>1,'id'=>31,'lang'=>'cn','identity'=>$conflict['identity'],'aid'=>27,'body'=>40];
$page = $resolve($documents,$bodies,$binding);
$assert($page['target']===27 && $page['confirmed'],'confirmed exact ID');
$assert(!$resolve($documents,$bodies,['body'=>52]+$binding)['target'],'wrong bound body');
$assert(!$resolve([...$documents,['aid'=>88]+$doc],$bodies,$binding)['target'],'unexpected extra document');
$assert(!$resolve([$doc],[$body],$binding)['target'],'lost history');
$changed = $resolve($documents,[['content'=>'new']+$body,$previous],$binding);
$assert($changed['target']===27 && $changed['revision']!==$page['revision'],'edit invalidates open editors only');
$assert($resolve([['click'=>11]+$doc,$history],$bodies,$binding)['revision']===$page['revision'],'public counters');
echo "Backend single-page resolution OK\n";
