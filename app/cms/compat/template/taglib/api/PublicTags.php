<?php
declare(strict_types=1);
namespace app\cms\compat\template\taglib\api;

use app\cms\CmsContext;
use support\think\Db;

/** The v1 dispatcher and individual PHP tags use the same public projections. */
final class PublicTags
{
    private ?PublicCatalog $catalog=null;
    private function catalog(): PublicCatalog { return $this->catalog??=new PublicCatalog(); }

    public function read(string $tag,array $p): mixed
    {
        return match ($tag) {
            'apiType'=>$this->catalog()->type($p),
            'apiChannel','apiChannellist'=>$this->catalog()->channel($p,$tag==='apiChannellist'),
            'apiList','apiArclist'=>$this->catalog()->listing($p,$tag==='apiList'),
            'apiArcview'=>$this->catalog()->detail($p),
            'apiPrenext'=>$this->catalog()->adjacent($p),
            'apiNavigation'=>$this->catalog()->navigation($p),
            'apiDownloadpayList'=>$this->catalog()->downloads((int)($p['aid']??0)),
            'apiSpecnode'=>$this->catalog()->nodes($p),
            'apiLikearticle'=>$this->catalog()->listing(['exclude'=>$p['aid']??0]+$p)['data'],
            'apiAd','apiAdv'=>$this->ads($p,$tag==='apiAd'),
            'apiGlobal'=>$this->globals($p['name']??''),
            'apiFlink'=>$this->links($p),
            'apiGuestbookform','apiForm'=>$this->form($p,$tag==='apiForm'),
            'apiHotSearch'=>$this->search($p),
            default=>throw new \InvalidArgumentException('未开放的标签'),
        };
    }

    private function globals(string $names): array
    {
        $config=CmsContext::current()->global;
        $keys=['web_name','web_logo','web_basehost','web_title','web_keywords','web_description','web_copyright','web_recordnum','web_garecordnum'];
        $keys=array_merge($keys,preg_grep('/^web_attr_\d+$/D',array_keys($config)));
        if ($names!=='') $keys=array_intersect($keys,array_map('trim',explode(',',str_replace('，',',',$names))));
        $values=[];
        foreach ($keys as $key) if (is_scalar($config[$key]??null)) $values[$key]=htmlspecialchars_decode(handle_subdir_pic((string)$config[$key]));
        return ['data'=>$values?:false];
    }

    private function ads(array $p,bool $one): array|false
    {
        $id=(int)($p[$one?'aid':'pid']??0);
        if (!$id) return false;
        $query=Db::name('ad')->alias('a')->join('ad_position b','b.id=a.pid')
            ->field('a.id,a.title,a.links,a.litpic,a.intro,a.media_type')
            ->where(['a.status'=>1,'a.lang'=>CmsContext::current()->lang,'a.is_del'=>0,'b.status'=>1])
            ->where($one?'a.id':'a.pid',$id);
        $sort=match($p['orderby']??'') {
            'click','hot'=>'a.click desc','now','new'=>'a.add_time desc','id'=>'a.id desc',
            'sort_order'=>'a.sort_order asc','rand'=>'rand()',default=>'a.sort_order asc,a.id desc'
        };
        $rows=$query->orderRaw($sort)->limit(...PublicCatalog::window($p))->select()->toArray();
        foreach ($rows as &$row) {
            $row['litpic']=(int)$row['media_type']===1?$this->catalog()->get_default_pic($row['litpic']):handle_subdir_pic($row['litpic'],'media');
            $row['intro']=handle_subdir_pic(htmlspecialchars_decode($row['intro']??''),'html');
            unset($row['media_type']);
        }
        return ['data'=>$one?($rows[0]??false):($rows?:false)];
    }

    private function links(array $p): array
    {
        $q=Db::name('links')->where(['status'=>1,'lang'=>CmsContext::current()->lang]);
        $group=$p['groupid']??1;
        if ($group && $group!=='all') $q->where('groupid',(int)$group);
        $type=['text'=>1,'image'=>2][$p['type']??'text']??0;
        if ($type) $q->where('typeid',$type);
        $rows=$q->field('id,title,url,logo,target,nofollow,intro,groupid,typeid')->order('sort_order asc')->limit(...PublicCatalog::window($p))->select()->toArray();
        foreach ($rows as &$row) {
            $row['title']=text_msubstr($row['title'],0,(int)($p['titlelen']??100),false);
            $row['logo']=$this->catalog()->get_default_pic($row['logo']);
        }
        return ['data'=>$rows?:false];
    }

    private function search(array $p): array
    {
        $q=Db::name('search_word')->field('id,word,searchNum,resultNum,sort_order,is_hot,lang,add_time,update_time')->where(['is_hot'=>1,'lang'=>CmsContext::current()->lang]);
        if (!empty($p['keyword'])) $q->whereLike('word','%'.$p['keyword'].'%');
        return $q->order('searchNum desc')->limit(...PublicCatalog::window($p))->select()->toArray();
    }

    private function form(array $p,bool $free): array|false
    {
        $context=CmsContext::current();
        $id=(int)($p[$free?'formid':'typeid']??0);
        if ($free) {
            $query=Db::name('form')->where(['status'=>1,'lang'=>$context->lang]);
            if ($id) $query->where('form_id',$id);
            $detail=$query->field('form_id,form_name')->order('form_id asc')->find();
            $id=(int)($detail['form_id']??0);
        } else {
            $row=$this->catalog()->type(['typeid'=>$id])['data'];
            $detail=$row?array_intersect_key($row,array_flip(['id','typeid','typename','seo_title','seo_keywords','seo_description'])):false;
        }
        if (!$detail) return false;
        $rows=Db::name('guestbook_attribute')->field('attr_id,attr_name,attr_input_type,attr_values,required')
            ->where(['typeid'=>$id,'is_del'=>0,'form_type'=>(int)$free,'lang'=>$context->lang])->order('attr_id asc')->select()->toArray();
        $rows=array_column($rows,null,'attr_id');
        $attrs=[];
        foreach ($rows as $key=>&$row) {
            $item=['attr_'.$key=>'attr_'.$key,'itemname_'.$key=>$row['attr_name']];
            $row['options']=[];
            if (in_array((int)$row['attr_input_type'],[1,3,4],true)) {
                $row['options']=$item['options_'.$key]=preg_split('/\R/',$row['attr_values']);
                $row['selected']='请选择';
            }
            $attrs+=$item;
        }
        $token=['name'=>'__token__'.bin2hex(random_bytes(16)),'value'=>bin2hex(random_bytes(16))];
        $context->request->session()->set($token['name'],$token['value']);
        return ['detail'=>$detail,'attr_list'=>$attrs,'attr_list_row'=>$rows,'token'=>$token];
    }
}
