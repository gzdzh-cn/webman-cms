<?php
declare(strict_types=1);
namespace app\cms\secure;

final class ThemeInspection
{
    public static function issues(string $root, string $label): array
    {
        return self::inspect($root, $label)['issues'];
    }

    public static function inspect(string $root, string $label): array
    {
        $issues = []; $blocking = []; $seen = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink()) { $blocking[] = '主题不能包含符号链接'; continue; }
            if (!$file->isFile() || !preg_match('/\.html?$/i', $file->getFilename())) continue;
            $relative = substr($file->getPathname(), strlen($root) + 1);
            $source = file_get_contents($file->getPathname());
            if ($source === false) {
                $issue = $label . '/' . $relative . ': 无法读取';
                $issues[] = $issue;
                if (!self::legacyPage($relative)) $blocking[] = $issue;
                continue;
            }
            if (!self::legacyPage($relative)) {
                $executable = preg_replace('~\{(?:(?:eyou|webman):)?literal\}.*?\{/(?:(?:eyou|webman):)?literal\}~is','',$source);
                preg_match_all('~\{(?:(?:eyou|webman):)?(?:include|extend|layout)\b[^}]*?\b(?:file|name)\s*=\s*(["\x27])(.+?)\1~is',$executable,$refs);
                foreach ($refs[2] as $paths) foreach (explode(',',$paths) as $ref) {
                    $ref = str_replace('\\','/',trim($ref));
                    if (preg_match('~(?:^|/)\.\.(?:/|$)|^[a-z]+:~i',$ref)
                        || (preg_match('~^(?:/|\./)~',$ref) && !preg_match('~^(?:/|\./)template/(?:pc/|mobile/|'.preg_quote(basename($label),'~').'/)~',$ref))) {
                        $blocking[] = $label.'/'.$relative.' 引用了主题外的模板';
                    }
                }
            }
            if (preg_match('~^(?:pc|mobile)/(?:lists_|view_)[^/]+\.html?$~i', str_replace('\\', '/', $relative))
                && (trim($source) === '' || preg_match('~^<p>网站不用到该模板，需要的请自行编写</p>$~u', trim($source)))) {
                $issues[] = $label . '/' . $relative . ' 第1行：模板为空或占位，尚未提供此页面';
            }
            try {
                \app\cms\template\TemplateSourcePolicy::validateUnsupportedTags($source, $label . '/' . $relative);
            } catch (\Throwable $error) {
                $issue = str_starts_with($error->getMessage(), $label . '/' . $relative . ' ') ? $error->getMessage() : $label . '/' . $relative . ': ' . $error->getMessage();
                $issues[] = $issue;
                $blocking[] = $issue;
            }
            if (preg_match('/\{(?:eyou|webman):(?:'.implode('|', \app\cms\template\TemplateCapabilities::DISABLED_TAGS).')\b/i', $source, $disabled, PREG_OFFSET_CAPTURE)) {
                $issues[] = $label . '/' . $relative . ' 第' . (substr_count(substr($source, 0, $disabled[0][1]), "\n") + 1) . '行：官网可用，会员及支付功能未提供';
            }
            try {
                $dialect = \app\cms\template\TemplateDialect::detect($source);
                if ($dialect !== 'unknown') $seen[$dialect] = true;
                $mode = $dialect === 'webman' ? 'webman' : 'eyou';
                \app\cms\template\TemplateSourcePolicy::validate($source, $mode, $label . '/' . $relative);
            } catch (\Throwable $error) {
                $issue = str_starts_with($error->getMessage(), $label . '/' . $relative . ' ') ? $error->getMessage() : $label . '/' . $relative . ': ' . $error->getMessage();
                if (!in_array($issue, $issues, true)) $issues[] = $issue;
                if ((!self::legacyPage($relative) || str_contains($error->getMessage(), '不支持标签：') || str_contains($error->getMessage(), '不支持插件内容标签：')) && !in_array($issue, $blocking, true)) $blocking[] = $issue;
            }
        }
        $detected = count($seen) > 1 ? 'mixed' : (array_key_first($seen) ?? 'unknown');
        $file = $root.'/theme.json';
        $meta = [];
        if (is_file($file)) {
            $meta = !is_link($file) && filesize($file) < 65536 ? json_decode((string)file_get_contents($file),true) : null;
            if (!is_array($meta)) { $blocking[] = 'theme.json 无效'; $meta = []; }
        }
        $declared = $meta['template_mode'] ?? null;
        if ($detected === 'mixed') $blocking[] = '同一主题不能混合 EyouCMS 与 Webman 语法';
        if (array_key_exists('template_mode',$meta) && (!in_array($declared,['eyou','webman'],true)
            || ($detected !== 'unknown' && $declared !== $detected))) $blocking[] = 'theme.json 模板模式无效或与实际语法冲突';
        $type = $detected === 'unknown' && in_array($declared,['eyou','webman'],true) ? $declared : $detected;
        return ['issues'=>array_values(array_unique(array_merge($issues,$blocking))), 'blocking_issues'=>$blocking,
            'dialect'=>$type, 'dialect_label'=>['eyou'=>'EyouCMS','webman'=>'Webman','mixed'=>'混合','unknown'=>'沿用当前语法'][$type],
            'version'=>is_string($meta['version'] ?? null) ? $meta['version'] : ''];
    }

    public static function mode(array $report, string $fallback): string
    {
        if ($report['blocking_issues']) throw new \InvalidArgumentException('无法使用该主题：'.implode('，',$report['blocking_issues']));
        return \app\cms\template\TemplateMode::validate($report['dialect'] === 'unknown' ? $fallback : $report['dialect']);
    }

    private static function legacyPage(string $relative): bool
    {
        return (bool) preg_match('~^(?:pc|mobile)/(?:users/|system/(?:article_pay|download_pay)\.html?$)~i', str_replace('\\', '/', $relative));
    }
}
