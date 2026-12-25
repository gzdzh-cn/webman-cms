<?php
declare(strict_types=1);
namespace app\cms\service;

use app\cms\repository\CmsRepository;
use InvalidArgumentException;

/** Backend editing only. A binding never participates in public selection. */
final class SinglePageResolver
{
    public const SCOPE = 'single-editor-v1';
    private LanguageStateStore $state;

    public function __construct(private CmsRepository $r = new CmsRepository())
    {
        $this->state = new LanguageStateStore(self::SCOPE, $r);
    }

    /** Bind, repair and undo must never partially commit on a legacy storage engine. */
    public function assertTransactional(): void
    {
        $names = array_map($this->r->fullName(...), ['arctype','archives','single_content','cms_state_records']);
        $result = $this->r->connection()->query(
            "SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
             AND ENGINE='InnoDB' AND TABLE_NAME IN (?,?,?,?)", $names
        );
        if ((int)($result[0]['n'] ?? 0) !== count($names)) {
            throw new InvalidArgumentException('修复所需数据表不支持事务，操作已取消');
        }
    }

    /** Use the category as the common writer mutex. Older archives lack a typeid index. */
    public function inspect(int $id, bool $lock = false): array
    {
        $category = $this->r->table('arctype')->where('id', $id)->lock($lock)->find();
        if (!$category || $category['is_del'] || (int)$category['current_channel'] !== 6 || empty($category['lang'])) {
            throw new InvalidArgumentException('单页栏目不存在或归属已改变');
        }
        $key = 'type.'.$id;
        $binding = $this->state->read($key, [], $lock);
        $ids = $this->r->table('archives')->where(['typeid'=>$id,'is_del'=>0])->order('aid')->column('aid');
        $docs = $ids ? $this->r->table('archives')->whereIn('aid', $ids)->order('aid')->lock($lock)->select()->toArray() : [];
        $bodies = $ids ? $this->r->table('single_content')->whereIn('aid', $ids)->order('id')->lock($lock)->select()->toArray() : [];
        $page = self::resolve($category, $docs, $bodies, $binding);
        return $page + compact('category','docs','bodies','binding','key');
    }

    public static function resolve(array $category, array $docs, array $bodies, array $binding): array
    {
        $id = (int)$category['id'];
        $relations = [$id, $category['lang']];
        $issues = $valid = $byAid = [];
        foreach ($bodies as $body) {
            $byAid[(int)$body['aid']][] = $body;
            $relations[] = ['body',(int)$body['id'],(int)$body['aid'],(int)$body['typeid']];
        }
        foreach ($docs as &$doc) {
            unset($doc['click']);
            $aid = (int)$doc['aid'];
            $relations[] = ['archive',$aid,(int)$doc['typeid'],(int)$doc['channel'],$doc['lang'],(int)($doc['users_id'] ?? 0)];
            $rows = $byAid[$aid] ?? [];
            if ((int)$doc['typeid'] !== $id || $doc['is_del'] || $category['lang'] !== $doc['lang'] || !empty($doc['users_id'])) {
                $issues[$aid] = '栏目、语言或所有者不符';
            } elseif ((int)$doc['channel'] !== 6) {
                $issues[$aid] = '历史关联其他模型';
            } elseif (count($rows) !== 1) {
                $issues[$aid] = $rows ? '存在多份正文' : '缺少正文';
            } elseif ((int)$rows[0]['typeid'] !== $id) {
                $issues[$aid] = '正文归属错误';
            } else {
                $valid[$aid] = (int)$rows[0]['id'];
            }
        }
        unset($doc);
        $identity = hash('sha256', serialize($relations));
        $revision = hash('sha256', serialize([$category,$docs,$bodies,$binding]));
        $target = 0;
        $confirmed = !empty($binding['aid']);
        $reason = '存在历史关联，请联系超级管理员在数据完整性检查中确认主文档';
        if ($confirmed) {
            $aid = (int)$binding['aid'];
            if (($binding['version'] ?? null) === 1 && ($binding['id'] ?? null) === $id &&
                ($binding['lang'] ?? null) === $category['lang'] && isset($valid[$aid]) &&
                $valid[$aid] === ($binding['body'] ?? null) && $identity === ($binding['identity'] ?? null)) {
                $target = $aid;
            } else {
                $reason = '已确认的单页归属发生变化，请重新核验';
            }
        } elseif (count($docs) === 1) {
            $target = (int)array_key_first($valid);
            if (!$target) $reason = reset($issues).'，请联系超级管理员检查';
        } elseif (!$docs) {
            $reason = '缺少主文档，请联系超级管理员核查并补齐';
        }
        if ($target) $reason = '';
        return compact('identity','revision','target','confirmed','valid','reason','issues');
    }

    public function editable(int $id, ?string $revision = null): array
    {
        $page = $this->inspect($id, $revision !== null);
        $access = new ContentAccessService($this->r);
        $access->assertCategory($page['category']);
        if (!$page['target']) throw new InvalidArgumentException($page['reason']);
        if ($revision !== null && !hash_equals($page['revision'], $revision)) {
            throw new InvalidArgumentException('单页已被修改，请重新读取后再保存');
        }
        $archive = array_column($page['docs'], null, 'aid')[$page['target']];
        $access->assertArchive($archive);
        $body = array_column($page['bodies'], null, 'id')[$page['valid'][$page['target']]];
        return compact('archive','body') + $page;
    }

    /** Journal and binding are committed together. Undo only the most recent unchanged decision. */
    public function decide(int $id, string $revision, int $actor, int $aid, string $reason, string $undo = ''): array
    {
        if ($actor <= 0 || trim($reason) === '' || mb_strlen($reason) > 500) throw new InvalidArgumentException('请填写确认依据，最多 500 字');
        return $this->r->connection()->transaction(function () use ($id,$revision,$actor,$aid,$reason,$undo) {
            $this->assertTransactional();
            $p = $this->inspect($id, true);
            if (!hash_equals($p['revision'], $revision)) throw new InvalidArgumentException('栏目状态已改变，请重新检查');
            if ($undo !== '') {
                $previous = $this->state->read('log.'.$undo);
                if (!$previous || isset($previous['action']) || $previous['id'] !== $id || $previous['after'] !== $revision) {
                    throw new InvalidArgumentException('记录已失效或之后已有修改，无法恢复');
                }
                $aid = (int)($previous['before']['aid'] ?? 0);
                if ($aid && $previous['before']['identity'] !== $p['identity']) throw new InvalidArgumentException('原归属已失效');
            }
            if ($aid && (!isset($p['valid'][$aid]) || count($p['docs']) < 2)) throw new InvalidArgumentException('仅能确认存在历史关联且正文归属正确的单页');
            if (!$aid && !$p['confirmed']) throw new InvalidArgumentException('该栏目尚未绑定');
            if ($aid && $p['target'] === $aid) throw new InvalidArgumentException('该文档已是当前编辑目标');
            $token = bin2hex(random_bytes(16));
            $record = ['version'=>1,'token'=>$token,'id'=>$id,'lang'=>$p['category']['lang'],'aid'=>$aid,
                'body'=>$p['valid'][$aid] ?? 0,'identity'=>$p['identity'],'actor'=>$actor,'time'=>time(),
                'reason'=>$reason,'undo'=>$undo,'history'=>array_values(array_diff(array_column($p['docs'],'aid'),[$aid]))];
            $snapshot = array_intersect_key($p, array_flip(['binding','category','docs','bodies']));
            $this->state->write('backup.'.$token, $snapshot);
            if ($this->state->read('backup.'.$token) !== $snapshot) throw new InvalidArgumentException('修复前备份验证失败');
            $this->state->write($p['key'], $record);
            $after = $this->inspect($id, true);
            if ($aid && $after['target'] !== $aid) throw new InvalidArgumentException('归属核验未通过');
            $this->state->write('log.'.$token, $record + ['before'=>$p['binding'],'after'=>$after['revision']]);
            return ['token'=>$token,'revision'=>$after['revision'],'target'=>$after['target']];
        });
    }

    public function history(): array
    {
        $rows = [];
        foreach ($this->state->names() as $key) {
            if (!str_starts_with($key,'log.')) continue;
            $row = $this->state->read($key);
            unset($row['before']);
            $rows[] = $row;
        }
        usort($rows, static fn($a,$b) => $b['time'] <=> $a['time']);
        return $rows;
    }
}
