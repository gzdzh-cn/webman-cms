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
