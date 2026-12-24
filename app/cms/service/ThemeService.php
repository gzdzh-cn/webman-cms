<?php
declare(strict_types=1);
namespace app\cms\service;

use app\cms\CmsContext;
use app\cms\ThemeCatalog;
use app\cms\repository\CmsRepository;
use InvalidArgumentException;

/** Diagnostics use the same page inheritance as the public controller. */
class ThemeService
{
    public function __construct(private ?CmsRepository $repository = null)
    {
        $this->repository ??= new CmsRepository();
    }

    public function listing(array $input = []): array
    {
        $scope = $this->scope($input);
        $record = $this->configuration($scope['lang']);
        $current = ThemeCatalog::configured($record['value'] ?? null);
        $requirements = $this->requirements($scope['lang']);
        $uniform = true;
        foreach ($scope['languages'] as $language) {
            if ($language['mark'] === $scope['lang']) continue;
            $other = $this->configuration($language['mark']);
            if (ThemeCatalog::configured($other['value'] ?? null) !== $current) { $uniform = false; break; }
        }
        $themes = [];
        foreach (ThemeCatalog::all() as $theme) {
            $check = $this->inspect($theme['key'], $scope['lang'], $requirements);
            $theme['mode_compatible'] = $theme['supported'];
            $theme['current'] = $theme['key'] === $current;
            $theme['valid'] = !$check['missing'];
            $theme['missing'] = $check['missing'];
            $theme['required_templates'] = $check['required_templates'];
            $theme['preview'] = [];
            foreach (['pc', 'mobile'] as $device) {
                $theme['preview'][$device] = '/web-admin/filemanager/preview?' . http_build_query(['lang' => $scope['lang'], 'theme' => $theme['key'], 'device' => $device]);
            }
            $themes[] = $theme;
        }
        return ['lang' => $scope['lang'], 'languages' => $scope['languages'], 'current' => $current, 'uniform'=>$uniform,
            'readonly'=>\app\cms\support\EmbeddedResources::has('template'), 'stored_theme' => $record['value'] ?? null, 'template_mode' => \app\cms\template\TemplateMode::current(), 'themes' => $themes];
    }

    private function scope(array $input): array
    {
        $lang = $input['lang'] ?? CmsContext::current()->lang;
        if (!is_string($lang) || !preg_match('/^[A-Za-z0-9_-]{2,50}$/D', $lang)) throw new InvalidArgumentException('语言不存在');
        $languages = $this->repository->table('language')->field('id,mark,title,status')->order('sort_order asc,id asc')->select()->toArray();
        $allowed = (new LanguageAccessService($this->repository))->allowedLanguages();
        $languages = array_values(array_filter($languages, static fn($row)=>in_array($row['mark'],$allowed,true)));
        foreach ($languages as $language) if ($language['mark'] === $lang) {
            return ['lang' => $lang, '_language_id' => (int)$language['id'], 'languages' => $languages];
        }
        throw new InvalidArgumentException('语言不存在');
    }

    public function configuration(string $lang, bool $lock = false): ?array
    {
        $query = $this->repository->table('config')->where(['name' => 'web_tpl_theme', 'lang' => $lang, 'is_del' => 0])->order('id asc');
        if ($lock) $query->lock(true);
        $records = $query->select()->toArray();
        if (count($records) > 1) throw new InvalidArgumentException('当前语言存在重复模板配置，请先处理配置冲突');
        return $records[0] ?? null;
    }

    /** Match the public controller's category/document template inheritance. */
    public function requirements(string $lang, bool $lock = false): array
    {
        $models = $this->repository->table('channeltype')->select()->toArray();
        $models = array_column($models, null, 'id');
        $query = $this->repository->table('arctype')->where(['lang' => $lang, 'is_del' => 0]);
        if ($lock) $query->lock(true);
        $categories = array_column($query->select()->toArray(), null, 'id');
        $required = ['index'=>['首页'],'lists_search'=>['搜索'],'index_tags'=>['标签首页'],'lists_tags'=>['标签列表']];
        foreach ($categories as $category) {
            if ((int)($category['status'] ?? 0) !== 1 || ((int)($category['is_part'] ?? 0) === 1 && !empty($category['typelink']))) continue;
            $model = $models[$category['current_channel']] ?? null;
            if (!$model) throw new InvalidArgumentException('栏目 #' . $category['id'] . ' 的模型不存在');
            $file = (string)(($category['templist'] ?? '') ?: 'lists_' . $model['nid']);
            $required[$file][] = '栏目 #' . $category['id'];
        }
        $query = $this->repository->table('archives')->where(['lang' => $lang, 'is_del' => 0, 'status' => 1])->where('arcrank', '>=', 0);
        if ($lock) $query->lock(true);
        foreach ($query->select()->toArray() as $archive) {
            if (!empty($archive['is_jump']) && !empty($archive['jumplinks'])) continue;
            $model = $models[$archive['channel']] ?? null;
            if (!$model || in_array($model['nid'], ['single', 'guestbook', 'ask'], true)) continue;
            $category = $categories[$archive['typeid']] ?? null;
            if (!$category) continue; // The public detail route cannot render an orphan.
            $file = (string)(($archive['tempview'] ?? '') ?: (($category['tempview'] ?? '') ?: 'view_' . $model['nid']));
            $required[$file][] = '文档 #' . $archive['aid'];
        }
        return $required;
    }

    public function preflight(string $stage, string $lang): array
    {
        $this->scope(['lang'=>$lang]);
        $meta = is_file($stage.'/theme.json') ? json_decode((string)file_get_contents($stage.'/theme.json'),true) : [];
        $responsive = ($meta['responsive'] ?? false) === true;
        return $this->inspect('', $lang, $this->requirements($lang), $stage, $responsive);
    }

    public function inspect(string $theme, string $lang, array $requirements, ?string $stage = null, bool $responsive = false): array
    {
        $missing = [];
        foreach (['pc', 'mobile'] as $device) {
            try {
                $root = $stage === null ? ThemeCatalog::root($theme, $device) : $stage.'/'.($responsive ? 'pc' : $device);
                if (!is_dir($root)) throw new InvalidArgumentException('模板目录不存在');
            }
            catch (InvalidArgumentException $error) { $missing[] = $device . '：模板目录不存在'; continue; }
            foreach ($requirements as $template => $owners) {
                try {
                    $name = preg_replace('/\.html?$/i', '', $template);
                    if (!is_string($name) || !preg_match('#^[A-Za-z0-9_-][A-Za-z0-9_./-]*$#D', $name) || str_contains($name, '..')) throw new InvalidArgumentException('模板文件名无效');
                    $localized = $name . '_' . $lang . '.htm';
                    $name = $this->file($root, $localized) ? $localized : $name . '.htm';
                    $file = $this->file($root, $name);
                    if (!$file) throw new InvalidArgumentException('缺少 ' . $name);
                    if (trim((string)file_get_contents($file)) === '') {
                        // Public rendering permits an empty mobile page only
                        // when the corresponding nonempty desktop page exists.
                        if ($device !== 'mobile') throw new InvalidArgumentException($name . ' 为空');
                        $pc = $stage === null ? ThemeCatalog::root($theme, 'pc') : $stage.'/pc';
                        $fallback = $this->file($pc, $name);
                        if ((!$fallback || trim((string)file_get_contents($fallback)) === '') && $name === $localized) $fallback = $this->file($pc, preg_replace('/\.html?$/i', '', $template) . '.htm');
                        if (!$fallback || trim((string)file_get_contents($fallback)) === '') throw new InvalidArgumentException($name . ' 为空且无有效 PC 回退');
                    }
                } catch (InvalidArgumentException $error) {
                    $missing[] = $device . '：' . $error->getMessage() . '（' . implode('、', $owners) . '）';
                }
            }
        }
        return ['missing' => $missing, 'required_templates' => count($requirements)];
    }

    private function file(string $root, string $relative): ?string
    {
        clearstatcache(true);
        $path = $root;
        foreach (explode('/', $relative) as $part) {
            if ($part === '' || $part === '.' || $part === '..') return null;
            $path .= '/' . $part;
            if (is_link($path)) return null;
        }
        $actual = \app\cms\support\EmbeddedResources::realpath($path);
        return $actual && str_starts_with($actual, $root . DIRECTORY_SEPARATOR) && is_file($actual) ? $actual : null;
    }

}
