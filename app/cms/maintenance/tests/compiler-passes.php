<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
use app\cms\compat\ComparisonCompiler;
use app\cms\compat\OffsetCompiler;
use app\cms\security\CompiledSnapshot;

// Compare the outputs of the two legacy passes with the single-tree pipeline.
foreach (['$row["price"] == 0', '$row["child"]["n"] < $n', 'strlen($row["name"]) > 0',
          '$row["price"] != $row["child"]["n"]', '$object->value() == 4'] as $expr) {
    $php = '<?php if (\app\cms\compat\Runtime::tagCondition('.$expr.')): ?>yes<?php else: ?>no<?php endif; ?>';
    $vars = ['row'=>['price'=>'0','child'=>['n'=>3],'name'=>'demo'],'n'=>4,
        'object'=>new class { public function value() { return 4; } }];
    $render = static function ($code) use ($vars) {
        ob_start();
        CompiledSnapshot::render($code,$vars);
        return ob_get_clean();
    };
    $legacy = $render(OffsetCompiler::rewrite(ComparisonCompiler::rewrite($php)));
    $current = $render(OffsetCompiler::rewrite($php,true));
    if ($current !== 'yes' || $current !== $legacy) throw new RuntimeException($expr);
}
echo "Compiler passes OK\n";
