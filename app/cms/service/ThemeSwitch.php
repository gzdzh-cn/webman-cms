<?php
declare(strict_types=1);
namespace app\cms\service;

use app\cms\CmsContext;
use app\cms\ThemeCatalog;
use app\cms\cache\CachePolicy;
use app\cms\compat\Cache;
use app\cms\repository\CmsRepository;
use app\cms\secure\ThemeInspection;
use app\cms\template\TemplateMode;
use InvalidArgumentException;
use support\Request;

/** Serialize writers, including template edits. Readers pin the committed selection. */
final class ThemeSwitch
{
    private ThemeService $themes;
    private LanguageStateStore $store;

    public function __construct(private CmsRepository $db = new CmsRepository())
    {
        $this->themes = new ThemeService($db);
        $this->store = new LanguageStateStore('site-theme',$db);
    }

    public function canManage(): bool
    {
        $marks = array_column((new LanguagePolicy($this->db))->all(),'mark');
        return $marks && !array_diff($marks,(new LanguageAccessService($this->db))->allowedLanguages());
    }

    private function selection(bool $lock): array
    {
        $query = $this->db->table('language')->field('id,mark,status')->order('id asc');
        if ($lock) $query->lock(true);
        $languages = $query->select()->toArray();
        if (!$languages) throw new InvalidArgumentException('未配置语言');
        (new LanguageAccessService($this->db))->assertLanguages(array_column($languages,'mark'));
        $active = $this->store->read('active');
        $themes = $stored = $ids = [];
        foreach ($languages as $language) {
            $mark = $language['mark'];
            $row = $this->themes->configuration($mark,$lock);
            $stored[$mark] = $row['value'] ?? null;
            $themes[$mark] = ThemeCatalog::configured($stored[$mark]);
            $ids[$mark] = (int)$language['id'];
        }
        return ['revision'=>$active['revision'] ?? 0,'mode'=>$active['mode'] ?? TemplateMode::installed(),
            'themes'=>$themes,'stored'=>$stored,'ids'=>$ids,'languages'=>$languages];
    }

    public static function fingerprint(string $root): string
    {
        $files = [];
        $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $file) {
            if (!$file->isFile() || $file->isLink()) throw new InvalidArgumentException('主题不能包含链接或特殊文件');
            $path = $file->getPathname();
            $digest = hash_file('sha256',$path);
            if (!$digest) throw new InvalidArgumentException('无法校验主题文件');
            $files[substr($path,strlen($root)+1)] = $digest;
        }
        ksort($files);
        return hash('sha256',serialize($files));
    }

    public function history(int $before = 0): array
    {
        $latest = (int)($this->store->read('active')['revision'] ?? 0);
        $end = $before > 0 ? min($latest,$before-1) : $latest;
        $items = [];
        for ($i = $end; $i > max(0,$end-20); $i--) {
            $record = $this->store->read('switch.'.$i);
            if (!$record) continue;
            $items[] = ['id'=>$i,'actor'=>$record['actor'],'time'=>$record['time'],'status'=>$record['status'],
                'from'=>$record['before']['themes'],'to'=>$record['after']['themes'],
                'from_mode'=>$record['before']['mode'],'mode'=>$record['after']['mode']];
        }
        return ['items'=>$items,'next'=>$end > 20 ? $end-19 : null];
    }

    public static function restoreTarget(array $record,array $before): array
    {
        if (($record['status'] ?? '') !== 'success') throw new InvalidArgumentException('只能恢复成功切换的记录');
        $old = $record['before'];
        if ($old['ids'] !== $before['ids']) throw new InvalidArgumentException('语言已增删或重建，请重新选择全站模板');
        foreach ($old['stored'] as $lang=>$value) {
            if (ThemeCatalog::configured($value) !== $old['themes'][$lang]) {
                throw new InvalidArgumentException('默认模板目录已变化，请重新选择原主题');
            }
        }
        return ['themes'=>$old['themes'],'stored'=>$old['stored'],'mode'=>$old['mode'],'restore'=>$record['revision']];
    }

    private function target(array $input, array $before): array
    {
        if (isset($input['restore'])) {
            $id = $input['restore'];
            if (!is_string($id) || !ctype_digit($id) || isset($input['theme'])) throw new InvalidArgumentException('恢复记录无效');
            return self::restoreTarget($this->store->read('switch.'.(int)$id),$before);
        }
        $key = $input['theme'] ?? '';
        if (!is_string($key) || $key === '') throw new InvalidArgumentException('请选择网站模板');
        $theme = ThemeCatalog::canonical($key);
        $themes = array_fill_keys(array_keys($before['themes']),$theme);
        return ['themes'=>$themes,'stored'=>$themes];
    }

    private function inspect(array $before, array $target, bool $lock): array
    {
        $hashes = $missing = $dependencies = [];
        $mode = $target['mode'] ?? null;
        foreach (array_unique($target['themes']) as $theme) {
            $root = ThemeCatalog::root($theme);
            $hashes[$theme] = self::fingerprint($root);
            $check = ThemeInspection::inspect($root,'template/'.$theme);
            $detected = ThemeInspection::mode($check,$mode ?? $before['mode']);
            if ($mode !== null && $detected !== $mode) throw new InvalidArgumentException('恢复目标的语法已变化');
            $mode = $detected;
        }
        foreach ($target['themes'] as $lang=>$theme) {
            $required = $this->themes->requirements($lang,$lock);
            ksort($required);
            foreach ($required as $name=>$owners) { sort($owners); $required[$name]=$owners; }
            $dependencies[$lang] = $required;
            $report = $this->themes->inspect($theme,$lang,$required);
            foreach ($report['missing'] as $error) $missing[] = $lang.' · '.$error;
        }
        $target['mode'] = $mode;
        $signature = hash('sha256',serialize([TemplateMode::siteSignature(),$before,$target,$hashes,$dependencies,$missing]));
        return compact('target','missing','signature');
    }

    private function verify(Request $request, array $selection, bool $live): void
    {
        foreach ($selection['themes'] as $lang=>$theme) {
            foreach (['pc','mobile'] as $device) {
                try { ThemePreview::render($request,$theme,$selection['mode'],$lang,$device,$live); }
                catch (\Throwable $e) { throw new InvalidArgumentException($lang.' · '.$device.' 首页渲染失败，请检查主题或站点状态',0,$e); }
            }
        }
    }

    public function preflight(Request $request): array
    {
        CachePolicy::assertTransactional($this->db);
        $before = $this->selection(false);
        $plan = $this->inspect($before,$this->target($request->post(),$before),false);
        $this->verify($request,$plan['target'],false);
        $token = bin2hex(random_bytes(24));
        $proofs = array_filter($request->session()->get('theme.switch',[]),static fn($p)=>$p['expires'] >= time());
        $proofs[$token] = ['owner'=>(int)admin_id(),'expires'=>time()+600,
            'signature'=>$plan['signature'],'revision'=>$before['revision']];
        $request->session()->set('theme.switch',array_slice($proofs,-8,null,true));
        return ['token'=>$token,'from'=>$before['themes'],'from_mode'=>$before['mode'],
            'to'=>$plan['target']['themes'],'mode'=>$plan['target']['mode'],'missing'=>$plan['missing']];
    }

    /** A competing change must never be overwritten by a delayed health check. */
    public static function assertRecoverable(array $current, array $committed): void
    {
        foreach (['revision','ids','mode','themes'] as $key) {
            if ($current[$key] !== $committed[$key]) {
                throw new InvalidArgumentException('首页检查失败，站点已变化，未覆盖后续操作，请核对切换记录');
            }
        }
    }

    public function rollback(Request $request): array
    {
        return $this->activate($request,true);
    }

    public function activate(Request $request, bool $restore = false): array
    {
        if ($restore !== ($request->post('restore') !== null)) throw new InvalidArgumentException('切换操作与预检不符');
        $token = $request->post('token');
        if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/D',$token)) throw new InvalidArgumentException('请先预检');
        $proofs = $request->session()->get('theme.switch',[]);
        $proof = $proofs[$token] ?? null;
        unset($proofs[$token]);
        $request->session()->set('theme.switch',$proofs);
        if (!$proof || $proof['expires'] < time() || $proof['owner'] !== (int)admin_id()) throw new InvalidArgumentException('预检失效，请重试');
        CachePolicy::assertTransactional($this->db);
        return $this->store->locked(function () use ($request,$proof) {
            $conn = $this->db->connection();
            [$before,$after] = $conn->transaction(function () use ($request,$proof) {
                $before = $this->selection(true);
                if ($proof['revision'] !== $before['revision']) throw new InvalidArgumentException('模板已切换，请刷新后再试');
                $plan = $this->inspect($before,$this->target($request->post(),$before),true);
                if (!hash_equals($proof['signature'],$plan['signature'])) throw new InvalidArgumentException('主题文件或网站配置已变化，请重新预检');
                if ($plan['missing'] && $request->post('confirm_missing') !== '1') throw new InvalidArgumentException('请确认缺页风险');
                $after = $this->persist($before,$plan['target'],'pending');
                return [$before,$after];
            });
            try {
                $this->verify($request,$after,true);
            } catch (\Throwable $error) {
                $conn->transaction(function () use ($before,$after) {
                    $current = $this->selection(true);
                    self::assertRecoverable($current,$after);
                    $this->status($after['revision'],'failed');
                    $this->persist($current,$before,'recovered');
                });
                throw new InvalidArgumentException('切换后首页检查失败，已自动恢复原模板',0,$error);
            }
            $this->status($after['revision'],'success');
            $admin = CmsContext::current();
            $admin->memo['theme.snapshot'] = $after;
            $admin->memo['template_mode'] = $after['mode'];
            $admin->useTheme($after['themes'][$admin->lang] ?? $after['theme']);
            return ['revision'=>$after['revision'],'mode'=>$after['mode'],'themes'=>$after['themes']];
        });
    }

    private function persist(array $before, array $target, string $status): array
    {
        foreach ($target['stored'] as $lang=>$value) {
            $row = $this->themes->configuration($lang,true);
            if ($value === null) {
                if ($row) $this->db->table('config')->where('id',$row['id'])->delete();
            } elseif ($row) {
                $this->db->table('config')->where('id',$row['id'])->update(['value'=>$value,'update_time'=>time()]);
            } else {
                $this->db->table('config')->insert(['name'=>'web_tpl_theme','lang'=>$lang,'value'=>$value,
                    'inc_type'=>'web','desc'=>'网站模板','is_del'=>0,'update_time'=>time()]);
            }
        }
        $revision = $before['revision'] + 1;
        $active = ['revision'=>$revision,'ids'=>$before['ids'],'mode'=>$target['mode'],'themes'=>$target['themes'],'theme'=>reset($target['themes'])];
        $this->store->write('active',$active);
        $this->store->write('switch.'.$revision,['revision'=>$revision,'actor'=>(int)admin_id(),'time'=>time(),
            'before'=>$before,'after'=>$active,'status'=>$status]);
        Cache::clear();
        CmsContext::current()->memo['cms.template_file_cache_published'] = true;
        return $active;
    }

    private function status(int $revision, string $status): void
    {
        $key = 'switch.'.$revision;
        $record = $this->store->read($key);
        $record['status'] = $status;
        $this->store->write($key,$record);
    }
}
