<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
require_once dirname(__DIR__,2).'/support/helpers.php';
use app\cms\CmsContext;

// No database is configured in this process. Both true and false must be cache hits.
foreach ([false, 3, false, 2] as $expected) {
    $context=(new ReflectionClass(CmsContext::class))->newInstanceWithoutConstructor();
    $context->memo['public.language']=$expected;
    CmsContext::set($context);
    for ($i=0;$i<100;$i++) if (is_language()!==$expected) throw new RuntimeException('Language leaked across requests');
}
echo "Request language isolation OK\n";

// Both switches were loaded by CmsContext. Neither off state may query the DB.
foreach ([[0,1], [1,0], [0,0]] as [$enabled,$switch]) {
    $context=(new ReflectionClass(CmsContext::class))->newInstanceWithoutConstructor();
    $context->global=['cms_multilingual_enabled'=>$enabled,'web_language_switch'=>$switch];
    CmsContext::set($context);
    $tag=(new ReflectionClass(app\cms\compat\template\taglib\eyou\TagLanguage::class))->newInstanceWithoutConstructor();
    if ($tag->getLanguage()!==[]) throw new RuntimeException('Language switch disabled');
}
echo "Language tag switches OK\n";
