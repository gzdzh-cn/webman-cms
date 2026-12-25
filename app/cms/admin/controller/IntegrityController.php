<?php
declare(strict_types=1);
namespace app\cms\admin\controller;

use app\cms\admin\support\AdminView;
use app\cms\admin\support\LanguageAdminSecurity;
use app\cms\repository\CmsRepository;
use app\cms\service\ContentAccessService;
use app\cms\service\HtmltextProvenanceService;
use app\cms\service\LanguageAccessService;
use app\cms\service\LanguagePolicy;
use app\cms\service\SinglePageAudit;
use app\cms\service\SinglePageResolver;
use app\cms\service\SinglePageStructureRepairService;
use InvalidArgumentException;
use support\Request;
use support\Response;

class IntegrityController extends \plugin\admin\app\controller\Base
{
    // No delegated rule. Every endpoint requires a real wildcard role and all data scopes.
    protected $noNeedAuth = ['index','scan','detail','singlePreview','bindSingle','unbindSingle','history','restore','fill'];

    private function handle(Request $request, bool $write, callable $fn): Response
    {
        if ($request->method() !== ($write ? 'POST' : 'GET')) return response('Method Not Allowed',405);
        $roles = \plugin\admin\app\model\Role::whereIn('id',(array)(admin()['roles'] ?? []))->pluck('rules');
        $super = false;
        foreach ($roles as $rules) if (in_array('*',explode(',',(string)$rules),true)) $super = true;
        if (!$super || !admin_id() || !(new ContentAccessService())->unrestricted()) return response('仅限超级管理员',403);
        try {
            (new LanguageAccessService())->assertLanguages(array_column((new LanguagePolicy())->all(),'mark'));
            if ($write) LanguageAdminSecurity::assertWrite($request);
        } catch (InvalidArgumentException $e) {
            return $this->json(2,$e->getMessage())->withStatus(403);
        }
        try {
            $r = new CmsRepository();
            $data = $fn($r,new SinglePageResolver($r));
            $response = $data instanceof Response ? $data : $this->json(0,'ok',$data);
        } catch (InvalidArgumentException $e) {
            $response = $this->json(1,$e->getMessage());
        } catch (\Throwable $e) {
            $response = $this->json(1,'完整性操作未完成，请检查数据库结构及备份状态');
        }
        return $response->withHeader('Cache-Control','private, no-store');
    }

    public function index(Request $request): Response
    {
        return $this->handle($request,false,fn()=>AdminView::raw('cms/integrity'));
    }

    public function scan(Request $request): Response
    {
        return $this->handle($request,false,fn($r,$resolver)=>$r->connection()->transaction(function () use ($r,$resolver) {
            $report = SinglePageAudit::inspect($r->connection()->getPdo(),\app\cms\database\TableNames::cms());
            $keys = array_flip((new \app\cms\service\LanguageStateStore(SinglePageResolver::SCOPE,$r))->names());
            foreach ($report['pages'] as &$page) {
                if (!isset($keys['type.'.$page['id']])) continue;
                $resolved = $resolver->inspect((int)$page['id']);
                if (!$resolved['confirmed']) continue;
                $page['bound'] = $resolved['target'];
                if (!$page['bound']) $page['issues']['P0'][] = '绑定已失效，请重新核实';
            }
            return $report;
        }));
    }

    public function detail(Request $request): Response
    {
        return $this->handle($request,false,function ($r,$resolver) use ($request) {
            $id = (int)$request->get('id');
            $p = $r->connection()->transaction(fn()=>$resolver->inspect($id));
            $docs = [];
            foreach ($p['docs'] as $doc) {
                $aid = (int)$doc['aid'];
                $docs[] = ['aid'=>$aid,'title'=>$doc['title'],'model'=>(int)$doc['channel'],
                    'matches'=>$doc['title']===$p['category']['typename'],'issue'=>$p['issues'][$aid] ?? '',
                    'valid'=>isset($p['valid'][$aid])];
            }
            return compact('docs','id') + array_intersect_key($p,array_flip(['target','confirmed','reason','revision']));
        });
    }

    public function singlePreview(Request $request): Response
    {
        return $this->handle($request,false,function ($r,$resolver) use ($request) {
            $p = $resolver->inspect((int)$request->get('id'));
            $aid = (int)$request->get('aid');
            if (!isset($p['valid'][$aid]) || !hash_equals($p['revision'],(string)$request->get('revision'))) {
                throw new InvalidArgumentException('预览目标已改变或归属不明');
            }
            $row = array_column($p['bodies'],null,'aid')[$aid];
            $field = $request->get('device')==='mobile' ? 'content_ey_m' : 'content';
            $fallback = $field==='content_ey_m' && ($row[$field] ?? '')==='';
            if ($fallback) $field = 'content';
            $info = (new HtmltextProvenanceService($r))->describe('single_content','aid',$aid,$field,(string)$row[$field]);
            return ['html'=>$info['editor_value'],'source'=>$info['source'],'fallback'=>$fallback];
        });
    }

    private function decision(Request $request, string $operation): Response
    {
        return $this->handle($request,true,function ($r,$resolver) use ($request,$operation) {
            $aid = $operation==='bind' ? (int)$request->post('aid') : 0;
            $undo = $operation==='restore' ? (string)$request->post('token') : '';
            if (($operation==='bind' && $aid<=0) || ($operation==='restore' && !preg_match('/^[a-f0-9]{32}$/D',$undo))) {
                throw new InvalidArgumentException('操作目标无效');
            }
            if ($operation==='restore' && $request->post('action')==='fill') {
                return (new SinglePageStructureRepairService($r))->undoFill(
                    (int)$request->post('id'),(string)$request->post('revision'),$undo,(int)admin_id()
                );
            }
            return $resolver->decide((int)$request->post('id'),(string)$request->post('revision'),
                (int)admin_id(),$aid,(string)$request->post('reason'),$undo);
        });
    }

    public function bindSingle(Request $request): Response { return $this->decision($request,'bind'); }
    public function unbindSingle(Request $request): Response { return $this->decision($request,'unbind'); }
    public function restore(Request $request): Response { return $this->decision($request,'restore'); }
    public function history(Request $request): Response { return $this->handle($request,false,fn($r,$resolver)=>$resolver->history()); }

    public function fill(Request $request): Response
    {
        return $this->handle($request,true,fn($r)=>(new SinglePageStructureRepairService($r))->fillMissing(
            (int)$request->post('id'),(string)$request->post('revision'),(int)admin_id(),(string)$request->post('reason')
        ));
    }
}
