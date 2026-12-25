<?php
declare(strict_types=1);
namespace app\cms\service;

/** Read-only projection. Explicit physical names also allow inspection before a staging swap. */
final class SinglePageAudit
{
    /** Validate staged tables before any old table can be renamed or dropped. */
    public static function preflight(\PDO $pdo, string $prefix, array $staging): array
    {
        foreach (['arctype','archives','single_content'] as $name) {
            if (!isset($staging[$prefix.$name])) throw new \InvalidArgumentException('单页预检缺少暂存表 '.$name);
        }
        $report = self::inspect($pdo,$prefix,$staging);
        $block = $review = $bound = [];
        $state = $staging[$prefix.'cms_state_records'] ?? '';
        $bindings = [];
        if ($state !== '') {
            if (!preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D',$state)) throw new \InvalidArgumentException('无效的单页状态表名');
            $q = $pdo->prepare('SELECT name,payload,sha256 FROM '.chr(96).$state.chr(96).' WHERE scope=? AND name LIKE ?');
            $q->execute([SinglePageResolver::SCOPE,'type.%']);
            while ($row = $q->fetch(\PDO::FETCH_ASSOC)) {
                if (!hash_equals($row['sha256'],hash('sha256',$row['payload']))) {
                    throw new \InvalidArgumentException('暂存的单页归属记录校验失败');
                }
                $binding = json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
                if (!empty($binding['aid'])) $bindings[$row['name']] = $binding;
            }
            $q->closeCursor();
        }
        foreach ($report['pages'] as $page) {
            $id = (int)$page['id'];
            if (!empty($page['issues']['P1'])) $review[] = $id;
            $binding = $bindings['type.'.$id] ?? [];
            if (!$binding && empty($page['issues']['P0'])) continue;
            $docs = $bodies = [];
            foreach ($page['members'] as $member) {
                $docs[] = $member + ['typeid'=>$id,'is_del'=>0,'users_id'=>$member['user_id']];
                foreach ($member['bodies'] as $bid=>$owner) $bodies[$bid] = ['aid'=>$member['aid'],'typeid'=>$owner,'id'=>$bid];
            }
            ksort($bodies,SORT_NUMERIC);
            $out = SinglePageResolver::resolve($page,$docs,$bodies,$binding);
            if (count($docs)>1 && $out['confirmed'] && $out['target']>0) $bound[] = $id;
            else $block[] = $id;
        }
        if ($block) throw new \InvalidArgumentException('暂存数据存在未确认的单页冲突，发布前请在隔离副本核对栏目 ID '.implode('、',$block));
        return ['checked'=>count($report['pages']),'bound'=>$bound,'review'=>$review,
            'orphans'=>count($report['orphans']),'lost'=>count($report['lost'])];
    }

    public static function inspect(\PDO $pdo, string $prefix, array $staging = []): array
    {
        $tables = [];
        foreach (['arctype','archives','single_content'] as $key) {
            $name = $staging[$prefix.$key] ?? $prefix.$key;
            if (!preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $name)) throw new \InvalidArgumentException('无效的单页表名');
            $tables[] = chr(96).$name.chr(96);
        }
        [$types,$docs,$body] = $tables;
        $query = static fn(string $sql) => $pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
        $columns = static fn(string $table) => array_column($query("SHOW COLUMNS FROM $table"),'Field');
        $counts = in_array('total_arc',$columns($types),true);
        $mobile = in_array('content_ey_m',$columns($body),true);
        $pages = [];
        $last = 0;
        do {
            $rows = $query("SELECT id,lang,typename".($counts?',total_arc':'')." FROM $types
                WHERE current_channel=6 AND is_del=0 AND id>$last ORDER BY id LIMIT 100");
            if (!$rows) break;
            $ids = implode(',',array_map('intval',array_column($rows,'id')));
            $items = $query("SELECT a.typeid,a.aid,a.channel,a.lang,a.users_id,a.title,a.status,a.arcrank,
                s.id AS body_id,s.typeid AS owner FROM $docs a LEFT JOIN $body s ON s.aid=a.aid
                WHERE a.is_del=0 AND a.typeid IN ($ids) ORDER BY a.typeid,a.aid,s.id");
            $group = [];
            foreach ($items as $item) {
                $id = (int)$item['typeid'];
                $aid = (int)$item['aid'];
                $group[$id][$aid] ??= ['aid'=>$aid,'channel'=>(int)$item['channel'],'lang'=>$item['lang'],
                    'title'=>$item['title'],'user_id'=>(int)$item['users_id'],'member'=>!empty($item['users_id']),'bodies'=>[],
                    'published'=>(int)$item['status']===1 && (int)$item['arcrank']>=0];
                if ($item['body_id'] !== null) $group[$id][$aid]['bodies'][(int)$item['body_id']] = (int)$item['owner'];
            }
            foreach ($rows as $row) {
                $id = $last = (int)$row['id'];
                $members = array_values($group[$id] ?? []);
                $issues = [];
                if (count($members)>1) $issues['P0'][] = '多篇未删除文档';
                if (!$members) $issues['P1'][] = '缺少主文档';
                foreach ($members as $member) {
                    $label = '#'.$member['aid'].' ';
                    if ($member['channel']!==6) $issues['P0'][] = $label.'模型不符';
                    if ($member['member'] || $member['lang']!==$row['lang']) $issues['P0'][] = $label.'所有者或语言不符';
                    if ($member['channel']!==6) continue;
                    if (count($member['bodies'])!==1) $issues['P1'][] = $label.($member['bodies']?'多条正文':'缺少正文');
                    foreach ($member['bodies'] as $owner) if ($owner!==$id) $issues['P0'][] = $label.'正文归属错误';
                }
                $actual = count(array_filter(array_column($members,'published')));
                if ($counts && $actual!==(int)$row['total_arc']) $issues['P2'][] = '统计数量不符';
                $pages[] = $row + compact('members','issues','actual');
            }
        } while (count($rows)===100);
        $orphans = $query("SELECT s.id,s.aid,s.typeid,a.is_del,a.channel FROM $body s
            LEFT JOIN $docs a ON s.aid=a.aid WHERE a.aid IS NULL OR a.is_del<>0 OR a.channel<>6 ORDER BY s.id");
        $lost = $query("SELECT a.aid,a.typeid FROM $docs a LEFT JOIN $types t ON a.typeid=t.id
            WHERE a.channel=6 AND a.is_del=0 AND (t.id IS NULL OR t.current_channel<>6 OR t.is_del<>0) ORDER BY a.aid");
        return compact('counts','mobile','pages','orphans','lost');
    }
}
