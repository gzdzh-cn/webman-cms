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

foreach (['eyou','webman'] as $dialect) {
    $token = '{$'.$dialect.'.field.title}';
    $src = "<p>文本</p>\n{".$dialect.":literal}{eyou:tags /}{/".$dialect.":literal}".$token.$token;
    $result = \app\cms\template\TemplateSourcePolicy::validatedSource($src,$dialect);
    if ($result !== \app\cms\template\TemplateDialect::normalize($src,$dialect)
        || substr_count($result,'{$eyou.field.title}') !== 2) throw new RuntimeException('Source normalization changed');
    try {
        \app\cms\template\TemplateSourcePolicy::validatedSource($src."\n<?php echo 1; ?>",$dialect);
        throw new LogicException('Embedded PHP accepted');
    } catch (InvalidArgumentException) {}
}
echo "Validated source OK\n";
