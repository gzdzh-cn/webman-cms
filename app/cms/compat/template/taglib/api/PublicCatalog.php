<?php
declare(strict_types=1);
namespace app\cms\compat\template\taglib\api;

use app\cms\CmsContext;
use app\cms\compat\logic\FieldLogic;
use support\think\Db;

/** Public v1 tags share only the current request's language and visible catalogue. */
final class PublicCatalog extends Base
{
    private const MODELS = [1=>'article',2=>'product',3=>'images',4=>'download',5=>'media',6=>'single',7=>'special',9=>'recruit'];
    private const ORDER = ['new'=>'add_time','now'=>'add_time','add_time'=>'add_time','update_time'=>'update_time',
        'pubdate'=>'add_time','id'=>'aid','aid'=>'aid','hot'=>'click','click'=>'click','sort_order'=>'sort_order',
        'sortrank'=>'sort_order','weight'=>'sort_order','price'=>'users_price','users_price'=>'users_price',
        'real_sales'=>'sales_num','sales_num'=>'sales_all'];
    private array $categories;
    private string $lang;
    private array $extensions = [];
    private array $fields = [];
    private array $documentCategories = [];

    /** One lookup per model for the current public result set. */
    private function preload(array $rows): void
    {
        $ids = [];
        foreach ($rows as $row) {
            $aid = (int)$row['aid'];
            if (!isset($this->extensions[$aid])) $ids[(int)$row['channel']][$aid] = $aid;
        }
        foreach ($ids as $channel=>$aids) {
            $this->fields[$channel] ??= Db::name('channelfield')
                ->where(['channel_id'=>$channel,'ifmain'=>0,'status'=>1])->column('*','name');
            $table = self::MODELS[$channel].'_content';
            $found = Db::name($table)->whereIn('aid',array_values($aids))->column('*','aid');
            foreach ($aids as $aid) $this->extensions[$aid] = $found[$aid] ?? [];
        }
    }

    public function __construct()
    {
        $context = CmsContext::current();
        $this->lang = $context->lang;
        $this->root_dir = $context->global['web_cmspath'] ?? '';
        $this->categories = $context->memo['api.categories'][$this->lang] ??= Db::name('arctype')
            ->where(['lang'=>$this->lang,'is_del'=>0,'status'=>1,'typearcrank'=>0])
            ->order('sort_order asc,id asc')->column('*','id');
    }

    public static function window(array $params, int $default = 10): array
    {
        $limit = str_replace('，', ',', (string)($params['limit'] ?? $params['row'] ?? $params['pagesize'] ?? $default));
        if (!preg_match('/^(?:(\d{1,6}),\s*)?(\d{1,5})$/D', $limit, $parts)) throw new \InvalidArgumentException('limit 参数错误');
        return [(int)($parts[1] ?: 0), min(100,max(1,(int)$parts[2]))];
    }

    private function pagination(array $rows, int $page, int $size, int $total): array
    {
        return ['total'=>$total,'per_page'=>$size,'current_page'=>$page,'last_page'=>(int)ceil($total/$size),'data'=>array_values($rows)];
    }

    private function category(array $row): array
    {
        unset($row['admin_id'],$row['weapp_code']);
        $row['typeid']=$row['id'];
        $row['typename']=htmlspecialchars_decode($row['typename']);
        $row['litpic']=$this->get_default_pic($row['litpic'] ?? '');
        return $row;
    }

    private function categoryId(array $params): int
    {
        $id = (int)($params['typeid'] ?? 0);
        $aid = (int)($params['aid'] ?? 0);
        if ($id || !$aid) return $id;
        return $this->documentCategories[$aid] ??= (int)$this->documents()->where('aid',$aid)->value('typeid');
    }

    public function type(array $p): array
    {
        $row=$this->categories[$this->categoryId($p)]??null;
        if ($row && ($p['type']??'')==='top') $row=$this->categories[$row['topid']?:$row['id']]??null;
        if (!$row) return ['data'=>false];
        $row=$this->category($row);
        $row['current_typeid']=$row['id'];
        if ((int)$row['current_channel']===6 && !empty($p['addfields'])) {
            $single=$this->documents()->where('typeid',$row['id'])->where('channel',6)->find();
            if ($single) $row+=$this->extra($single, $p['addfields']);
        }
        foreach (['content','seo_description'] as $field) {
            if (!empty($p['infolen']) && !empty($row[$field])) $row[$field]=html_msubstr($row[$field],0,(int)$p['infolen'],$p['suffix']??true);
        }
        return ['data'=>$row];
    }

    public function topId(int $id): int
    {
        return isset($this->categories[$id]) ? ((int)$this->categories[$id]['topid'] ?: $id) : 0;
    }

    /** Build the public menu once in sort order, without a query for every branch. */
    public function menu(array $p, string $show = 'off'): array
    {
        $tid = $this->categoryId($p);
        $type = $p['type'] ?? 'top';
        $channel = (int)($p['channelid'] ?? 0);
        $active = $type === 'top' ? $this->topId($tid) : $tid;
        $skip = array_map('intval',explode(',',str_replace('，',',',$p['notypeid'] ?? '')));
        $rows = $groups = [];
        $fields = array_flip(['id','typeid','parent_id','typename','litpic','current_channel','grade',
            'sort_order','seo_title','seo_keywords','seo_description']);
        foreach ($this->categories as $id=>$row) {
            if ($row['is_hidden'] || $row['is_part'] || !empty($row['weapp_code']) || in_array((int)$id,$skip,true)) continue;
            $model = (int)$row['current_channel'];
            if ($channel ? $model !== $channel : in_array($model,[4,5,51],true)) continue;
            $item = array_intersect_key($this->category($row),$fields);
            $item['currentstyle'] = (int)$id === $active ? ($p['currentstyle'] ?? '') : '';
            $item['sub_level'] = 0;
            $rows[$id] = $item;
            $groups[$row['parent_id']][] = $id;
        }
        $branches = [];
        $build = static function (int $parent, int $depth) use (&$build,&$branches,$groups,$rows,$show): array {
            $items = [];
            if ($depth >= 10) return [];
            foreach ($groups[$parent] ?? [] as $id) {
                $item = $rows[$id];
                $children = $build((int)$id,$depth+1);
                $item['has_children'] = count($children);
                if ($children) {
                    $item['sub_level'] = 1 + max(array_column($children,'sub_level'));
                    if ($show === 'notSub') {
                        array_unshift($children,['typename'=>'全部','sub_level'=>0,'children'=>[]]+$item);
                    }
                }
                $item['children'] = $children;
                $items[] = $branches[$id] = $item;
            }
            return $items;
        };
        $roots = $build(0,0);
        return ['tree'=>array_column($roots,null,'id'),'all'=>array_values($rows),'branches'=>$branches];
    }

    public function menuTree(int $id, string $show): array
    {
        $menu = $this->menu([], $show);
        if (!$id) return $menu['tree'];
        $row = $menu['branches'][$id] ?? null;
        if (!$row) return [];
        if ($show === 'all') {
            $latest = ['typename'=>'最新','children'=>[]]+$row;
            array_unshift($row['children'],$latest);
        }
        return [$row];
    }

    public function channel(array $p, bool $paginate=false): array
    {
        $tid = $this->categoryId($p);
        $type = $p['type'] ?? 'top';
        [$offset,$limit] = self::window($p);
        if ($paginate) {
            if (($type==='son' && !$tid) || !in_array($type,['top','son'],true)) return ['data'=>false];
            $items = [];
            foreach ($this->categories as $row) {
                if ($row['is_hidden'] || ($type==='top' ? $row['topid'] : (int)$row['parent_id']!==$tid)) continue;
                if (!empty($p['channelid']) && (int)$row['current_channel']!==(int)$p['channelid']) continue;
                $items[] = $this->category($row);
            }
            return $this->categoryPage($items,$p,$limit);
        }
        if ($type === 'tree' || $type === 'tree10') {
            if ($tid && !isset($this->categories[$tid])) return ['data'=>false];
            $id = $type==='tree10' ? $this->topId($tid) : $tid;
            if ($type==='tree' && ($this->categories[$tid]['grade']??0)>=2) $id=(int)$this->categories[$tid]['parent_id'];
            $items = $this->menuTree($id,$type==='tree'?'all':'notSub');
            return ['data'=>array_slice(array_values($items),$offset,$limit) ?: false];
        }
        $menu = $this->menu($p);
        $branches = $menu['branches'];
        if ($type==='sonself') $type=empty($branches[$tid]['children'])?'self':'son';
        $parent = match ($type) {
            'son'=>$tid ?: -1, 'self'=>(int)($branches[$tid]['parent_id']??-1),
            'first'=>$this->topId($tid) ?: -1, default=>0
        };
        $items = match ($type) {
            'channel','all'=>$menu['all'],
            'top','son','self','first'=>$parent===0 ? array_values($menu['tree']) : ($branches[$parent]['children']??[]),
            default=>[]
        };
        $items = array_slice($items,$offset,$limit);
        if (($p['showalltext']??'off')==='on' && ($type==='channel' || isset($branches[$parent]))) {
            array_unshift($items,['typename'=>'全部','id'=>$parent,'typeid'=>$parent,'children'=>[]]+($branches[$parent]??[]));
        }
        return ['data'=>$items ?: false];
    }

    private function categoryPage(array $items, array $params, int $size): array
    {
        $order = $params['orderby'] ?? 'id';
        if (!in_array($order, ['id','sort_order','add_time','update_time','typename'], true)) $order = 'id';
        $direction = strtolower($params['orderway'] ?? '') === 'asc' ? 1 : -1;
        usort($items, static fn($a,$b) => $direction * (($a[$order] <=> $b[$order]) ?: ($a['id'] <=> $b['id'])));
        $page = max(1, min(100000, (int)($params['page'] ?? 1)));
        $slice = array_slice($items, ($page-1)*$size, $size);
        if ($slice) {
            // Top-level totals include the entire branch. Son totals include one more level.
            $key = ($params['type'] ?? 'top') === 'top' ? 'topid' : 'parent_id';
            $totals = array_fill_keys(array_column($slice,'id'),0);
            $owners = [];
            foreach ($this->categories as $id=>$row) {
                if (isset($totals[$id])) $owners[$id] = $id;
                elseif (isset($totals[$row[$key]])) $owners[$id] = $row[$key];
            }
            $counts = $this->documents()->whereIn('typeid',array_keys($owners))
                ->field('typeid,COUNT(*) AS amount')->group('typeid')->select();
            foreach ($counts as $count) $totals[$owners[$count['typeid']]] += (int)$count['amount'];
            foreach ($slice as $i=>$row) $slice[$i]['article_number'] = $totals[$row['id']];
        }
        return ['data'=>$this->pagination($slice,$page,$size,count($items))];
    }

    private function tree(array $items,string $key,int $parent,int $depth=0): array
    {
        $tree=[];
        foreach ($items as $item) {
            if ((int)$item['parent_id']!==$parent) continue;
            if ($depth<3 && ($children=$this->tree($items,$key,(int)$item[$key],$depth+1))) $item['children']=array_values($children);
            $tree[$item[$key]]=$item;
        }
        return $tree;
    }

    public function navigation(array $p): array|false
    {
        if (empty($p['position_id']) && empty($p['nav_id'])) return false;
        $q=Db::name('nav_list')->where(['is_del'=>0,'status'=>1]);
        if (empty($p['nav_id'])) $q->where('position_id',(int)$p['position_id']);
        $items=[];
        foreach ($q->order('sort_order asc,nav_id asc')->select() as $row) {
            if ($row['type_id']) {
                $category=$this->categories[$row['type_id']]??null;
                if (!$category) continue;
                $row+=array_intersect_key($category,array_flip(['id','current_channel','typename']));
            }
            if ($row['nav_pic']!=='') $row['nav_pic']=get_absolute_url($row['nav_pic'],'url',true);
            $items[]=$row;
        }
        return $this->tree($items,'nav_id',(int)($p['nav_id']??0));
    }

    private function documents()
    {
        return Db::name('archives')->where(['lang'=>$this->lang,'is_del'=>0,'status'=>1,'arcrank'=>0,'restric_type'=>0,'arc_level_id'=>0])
            ->whereIn('typeid',array_keys($this->categories)?:[-1])->whereIn('channel',array_keys(self::MODELS));
    }

    private function extra(array $row,string $fields): array
    {
        $id=(int)$row['channel'];
        $this->preload([$row]);
        $extra=$this->extensions[$row['aid']];
        $wanted = $fields==='*' ? $this->fields[$id] : array_intersect_key($this->fields[$id],
            array_flip(array_map('trim',explode(',',str_replace('，',',',$fields)))));
        if (!empty($extra['content_ey_m'])) $extra['content']=$extra['content_ey_m'];
        $visible=array_intersect_key($extra,$wanted);
        unset($visible['id'],$visible['aid'],$visible['typeid'],$visible['add_time'],$visible['update_time'],
            $visible['content_ey_m'],$visible['courseware'],$visible['admin_id'],$visible['users_id']);
        return $visible?(new FieldLogic())->handleAddonFieldList($visible,$this->fields[$id],false,true):[];
    }

    private function format(array $row,array $p,bool $detail=false): array
    {
        unset($row['admin_id'],$row['users_id'],$row['merchant_id'],$row['reason']);
        $row['typename']=$this->categories[$row['typeid']]['typename'];
        $row['title']=text_msubstr(htmlspecialchars_decode($row['title']),0,(int)($p['titlelen']??100),false);
        $row['litpic']=$this->get_default_pic($row['litpic']);
        $row['add_time_format']=$this->time_format($row['add_time']);
        $row['add_time']=date('Y-m-d',(int)$row['add_time']);
        $row['real_sales']=$row['sales_num'];
        $row['sales_num']=$row['sales_all'];
        $row['seo_description']=text_msubstr($row['seo_description']?:$row['introduction'],0,(int)($p['infolen']??160),false);
        $fields=$p['addfields']??'';
        if ($detail && $fields==='') $fields='*';
        if ($fields!=='') $row+=$this->extra($row,$fields);
        if ($detail && in_array((int)$row['channel'],[2,3],true)) {
            $row = view_logic((int)$row['aid'],(int)$row['channel'],$row,true);
            foreach ($row['image_list'] as $i=>$image) {
                $row['image_list'][$i]['image_url']=$this->get_default_pic($image['image_url']);
            }
        }
        return $row;
    }

    private function descendants(int $id): array
    {
        if (!isset($this->categories[$id])) return [-1];
        $ids=[$id=>true];
        do {
            $count=count($ids);
            foreach ($this->categories as $key=>$row) if (isset($ids[$row['parent_id']])) $ids[$key]=true;
        } while (count($ids)>$count);
        return array_keys($ids);
    }

    public function listing(array $p,bool $paginate=false): array
    {
        $query=$this->documents();
        $tid=(int)($p['typeid']??0);
        if ($tid) $query->whereIn('typeid',$this->descendants($tid));
        if ($channel=(int)($p['channelid']??$p['channel']??0)) $query->where('channel',$channel);
        if (!empty($p['notypeid'])) {
            $excluded = array_map('intval',explode(',',str_replace('，',',',$p['notypeid'])));
            $query->whereNotIn('typeid',$excluded);
        }
        $keywords = array_unique(array_filter(array_map('trim',preg_split('/[,，]/u', $p['keyword'] ?? $p['keywords'] ?? '')),'strlen'));
        if (count($keywords)>32) throw new \InvalidArgumentException('关键词数量过多');
        if ($keywords) {
            $query->where(static function ($group) use ($keywords) {
                foreach ($keywords as $word) {
                    $like = '%'.addcslashes($word,'\\%_').'%';
                    $group->whereOr('title','like',$like)->whereOr('seo_keywords','like',$like);
                }
            });
        }
        if (!empty($p['exclude'])) $query->where('aid','<>',(int)$p['exclude']);
        if (!empty($p['aidlist'])) $query->whereIn('aid',array_map('intval',explode(',',$p['aidlist'])));
        $flags=['h'=>'is_head','c'=>'is_recom','a'=>'is_special','p'=>'is_litpic','j'=>'is_jump','s'=>'is_slide','r'=>'is_roll'];
        foreach (['flag'=>'=','noflag'=>'<>'] as $key=>$op) {
            $columns = array_intersect_key($flags,array_flip(explode(',',$p[$key]??'')));
            if ($columns) $query->where(static function ($group) use ($columns,$op) {
                foreach ($columns as $column) $group->whereOr($column,$op,1);
            });
        }
        [$offset,$size]=self::window($p,15);
        $page=max(1,min(100000,(int)($p['page']??1)));
        $total=$paginate?(clone $query)->count():0;
        $by = $p['orderby'] ?? '';
        $sort=self::ORDER[$by]??null;
        $order=strtolower($p['orderway']??$p['ordermode']??'desc')==='asc'?'asc':'desc';
        if ($by==='rand' && !$paginate) $query->orderRaw('RAND()');
        elseif ($sort === null && $by!=='rand') $query->order('sort_order','asc')->order('add_time','desc');
        else {
            $query->order($sort ?? 'add_time',$order);
            if (in_array($sort,['sort_order','click','sales_num','sales_all','users_price'],true)) $query->order('add_time','desc');
        }
        if ($sort!=='aid') $query->order('aid','desc');
        $rows=$query->limit($paginate?($page-1)*$size:$offset,$size)->select()->toArray();
        $this->preload(array_filter($rows,static fn($row)=>!empty($p['addfields']) || ($paginate && (int)$row['channel']===1)));
        foreach ($rows as $i=>$row) {
            $item=$this->format($row,$p);
            if ($paginate) {
                $content=(int)$row['channel']===1 ? ($this->extensions[$row['aid']]['content']??'') : '';
                $item['content_img_list']=$this->get_content_img(htmlspecialchars_decode((string)$content));
                $item['users_price_arr']=explode('.',sprintf('%.2f',$row['users_price']));
                $item['comments']=0;
                $item['seo_title']=$this->set_arcseotitle($item['typename'],$item['seo_title']??'');
            }
            $rows[$i]=$item;
        }
        if ($paginate) {
            $result = $this->pagination($rows,$page,$size,$total);
            if (!$rows) $result['data'] = false;
            return $result;
        }
        $data=['data'=>$rows?:false];
        if ($tid && isset($this->categories[$tid])) $data['arctype']=$this->category($this->categories[$tid]);
        return $data;
    }

    public function detail(array $p): array
    {
        $aid=(int)($p['joinaid']??$p['aid']??0);
        $query=$this->documents();
        if ($aid) $query->where('aid',$aid);
        else $query->where('channel',6)->where('typeid',(int)($p['typeid']??0));
        $row=$query->find();
        return ['data'=>$row?$this->format($row,$p,true):false];
    }

    public function adjacent(array $p): array|false
    {
        $id=(int)($p['aid']??0);
        $tid=$this->documents()->where('aid',$id)->value('typeid');
        if (!$tid) return false;
        $out=[];
        foreach (['pre'=>['<','desc'],'next'=>['>','asc']] as $key=>[$op,$dir]) {
            if (!in_array($p['get']??'all',['all',$key],true)) continue;
            $row=$this->documents()->where('typeid',$tid)->where('aid',$op,$id)->order('aid',$dir)->find();
            if ($row) $out[$key.'Detail']=array_intersect_key($this->format($row,$p),array_flip(['aid','typeid','title','litpic','add_time_format','channel','click']))+['add_time'=>$row['add_time']];
        }
        return $out?:false;
    }

    public function downloads(int $id): array
    {
        if (!$this->documents()->where('channel',4)->where('aid',$id)->find()) return ['data'=>false];
        $files=Db::name('download_file')->where('aid',$id)->order('sort_order asc')->select()->toArray();
        foreach ($files as $i=>&$file) {
            $file['server_name']=$file['server_name']?:((is_http_url($file['file_url'])?'远程':'本地').'服务器('.($i+1).')');
            $file['file_url']=get_absolute_url($file['file_url'],'default',true);
        }
        return ['data'=>$files?:false];
    }

    public function nodes(array $p): array|false
    {
        $id=(int)($p['aid']??0);
        if (!$this->documents()->where('aid',$id)->where('channel',7)->find()) return false;
        $query=Db::name('special_node')->where(['aid'=>$id,'status'=>1,'is_del'=>0,'lang'=>$this->lang]);
        foreach (['code','title'] as $key) if (!empty($p[$key])) { $query->where($key,$p[$key]); break; }
        $info=$query->order('node_id asc')->limit(empty($p['is_list'])?1:50)->select()->toArray();
        $rows=[];
        foreach ($info as $node) {
            if (!$node['isauto'] && !$node['aidlist']) continue;
            $items=$this->listing(['typeid'=>$node['typeid'],'aidlist'=>$node['aidlist'],'row'=>$node['row']?:10,'addfields'=>$p['addfields']??'']);
            array_push($rows,...($items['data']?:[]));
        }
        return ['info'=>$info,'data'=>$rows];
    }
}
