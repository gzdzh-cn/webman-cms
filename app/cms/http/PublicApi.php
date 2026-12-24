<?php
declare(strict_types=1);
namespace app\cms\http;

use app\cms\CmsContext;
use app\cms\compat\template\taglib\api\PublicTags;
use support\Request;
use support\Response;
use support\think\Db;

final class PublicApi
{
    public const ACTIONS=['index','category','archiveslist','archivesview','contact','guestbook_form','get_form'];

    public function handle(Request $request, CmsContext $context, string $action): Response
    {
        if (!in_array($action,self::ACTIONS,true)) return response('Not Found',404);
        if (!in_array($request->method(),['GET','POST'],true)) return response('Method Not Allowed',405,['Allow'=>'GET, POST']);
        // API switches must take effect immediately, including after key rotation.
        $settings=Db::name('setting')->where(['lang'=>$context->getConfig('main_lang'),'inc_type'=>'OpenMinicode','name'=>'conf'])->value('value');
        $conf=json_decode((string)$settings,true);
        if (!is_array($conf) || !isset($conf['apiopen']) || !in_array($conf['apiopen'],[0,'0',false],true)) {
            return $this->result(0,'API接口未开启，无法使用！');
        }
        if (!empty($conf['apiverify']) && !$this->verified($conf,$request->input('apikey_token'))) {
            return $this->result(0,'API请求验证不通过！');
        }
        $tags=new PublicTags();
        $output=[];
        try {
            $params=$request->all();
            $base=array_intersect_key($params,array_flip(['aid','typeid','channelid','provider','formid']));
            $this->check($base);
            // Eyou passes explicit category and document selectors to later tags in request order.
            // Keep the action arguments separate (archivesView must still use its own aid).
            $selectors=$base;
            $calls=0;
            foreach ($params as $key=>$query) {
                if (!preg_match('/^(api[A-Za-z]+)(?:_\d+)?$/D',(string)$key,$match)) continue;
                if (!is_string($query) || strlen($query)>4096 || ++$calls>32) throw new \InvalidArgumentException('标签参数不合法');
                parse_str(htmlspecialchars_decode($query),$options);
                $this->check($options);
                $name=$match[1];
                $options=array_map('trim',$options);
                foreach (['aid','typeid','channelid'] as $field) {
                    if ($field==='channelid' && !in_array($name,['apiChannel','apiChannellist'],true)) continue;
                    if (!empty($options[$field])) $selectors[$field]=(int)$options[$field];
                    elseif (isset($selectors[$field])) $options[$field]=$selectors[$field];
                }
                $options+=$selectors;
                $output[$name][(int)($options['ekey']??1)]=$tags->read($name,$options);
            }
            if ($action==='index') $output['shopConf']=$tags->read('apiGlobal',['name'=>'web_logo,web_name'])['data'];
            if ($action==='contact') $output=$tags->read('apiGlobal',[])['data']?:[];
            if ($action==='archivesview' && !empty($base['aid'])) {
                $output['detail']=$tags->read('apiArcview',$base);
                if ($output['detail']['data']) $output['detail']['data']['add_time']=$output['detail']['data']['add_time_format']['YmdHis'];
            }
            if ($action==='get_form' && !Db::name('guestbook_attribute')->where(['form_type'=>1,'lang'=>$context->lang,'is_del'=>0])->count()) {
                return $this->result(0,'404报错，没有表单属性');
            }
        } catch (\InvalidArgumentException $error) {
            return $this->result(0,'标签或参数不受支持');
        }
        $output['usersConf']=['shop_open'=>0,'dealer_open'=>0];
        return $this->result(1,'success',$output);
    }

    private function check(array $options): void
    {
        foreach ($options as $value) if (!is_scalar($value)) throw new \InvalidArgumentException();
    }

    private function verified(array $conf,mixed $token): bool
    {
        if (!is_string($token) || !preg_match('/^([a-f0-9]{32})-(\d{10})$/D',$token,$parts) || abs(time()-(int)$parts[2])>300) return false;
        $keys=[$conf['apikey']??''];
        if ((int)($conf['apikey_uptime']??0)+604800>time()) $keys[]=$conf['old_apikey']??'';
        foreach ($keys as $key) {
            if (is_string($key) && $key!=='' && hash_equals(md5($parts[2].md5($key)),$parts[1])) return true;
        }
        return false;
    }

    private function result(int $code,string $msg,mixed $data=[]): Response
    {
        return json(['code'=>$code,'msg'=>$msg,'time'=>time(),'data'=>$data],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)
            ->withHeaders(['Cache-Control'=>'private, no-store']);
    }
}
