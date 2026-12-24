<?php
namespace app\cms\admin\controller;

use app\cms\service\TemplateFileService;
use app\cms\service\ThemeService;
use app\cms\service\ThemeSwitch;
use app\cms\admin\support\LanguageAdminSecurity;
use app\cms\service\ThemeImport;
use app\cms\CmsContext;
use app\cms\ThemeCatalog;
use plugin\admin\api\Auth;
use plugin\admin\app\model\Role;
use plugin\admin\app\model\Rule;
use support\Request;
use support\Response;

class FilemanagerController extends \plugin\admin\app\controller\Base
{
    protected $noNeedAuth = ['themes', 'activate', 'preview', 'importtheme', 'preflight', 'history', 'rollback'];
    protected function roleIds(): array { return (array)(admin()['roles'] ?? []); }
    public function index(Request $request): Response
    {
        $files = $request->get('section') === 'files' || $request->get('path') !== null || $request->get('activepath') !== null;
        return \app\cms\admin\support\AdminView::raw($files ? 'cms/filemanager' : 'cms/themes')->withHeaders(['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Theme actions reuse the existing module grant; no new rule IDs are needed. */
    protected function canReadThemes(): bool { return Auth::canAccess(\plugin\admin\app\controller\FilemanagerController::class, 'index'); }

    public function themes(Request $request): Response
    {
        if ($request->method() !== 'GET') return response('Method Not Allowed', 405);
        if (!$this->canReadThemes()) return $this->result(2, '无模板管理读取权限')->withStatus(403);
        try {
            $data = (new ThemeService())->listing($request->get());
            $data['csrf'] = LanguageAdminSecurity::token($request);
            $data['permissions'] = ['activate' => $this->canWrite('edit') && (new ThemeSwitch())->canManage()];
            $data['permissions']['import'] = !$data['readonly'] && $data['permissions']['activate'] && $this->canWrite('newfile');
            $data['import_limit'] = ThemeImport::limit();
            return $this->result(0, 'ok', $data);
        } catch (\InvalidArgumentException|\RuntimeException $error) { return $this->result(1, $error->getMessage()); }
    }

    public function importtheme(Request $request): Response
    {
        if ($request->method() !== 'POST') return response('Method Not Allowed',405);
        if (!$this->canReadThemes() || !$this->canWrite('newfile') || !$this->canWrite('edit')) {
            return $this->result(2,'导入需要新建和编辑模板权限')->withStatus(403);
        }
        $origin = rtrim((string)$request->header('origin',''),'/');
        if ($origin === '' || strcasecmp($origin,CmsContext::current()->origin()) !== 0) {
            return $this->result(1,'请从当前后台页面提交操作')->withStatus(403);
        }
        $file = $request->file('archive');
        if (!$file instanceof \Webman\Http\UploadFile || !$file->isValid()
            || !preg_match('/\.zip$/iD',(string)$file->getUploadName())) return $this->result(1,'请选择 ZIP 压缩包');
        try {
            LanguageAdminSecurity::assertWrite($request);
            $result = (new ThemeImport())->process($file->getPathname(),$request->post(),$request->session());
            return $this->result(0,'ok',$result);
        } catch (\InvalidArgumentException $error) {
            return $this->result(1,$error->getMessage());
        } catch (\Throwable) {
            return $this->result(1,'导入失败，请检查压缩包、目录权限及可用空间');
        }
    }

    public function history(Request $request): Response
    {
        if ($request->method() !== 'GET') return response('Method Not Allowed',405);
        $service = new ThemeSwitch();
        if (!$this->canReadThemes() || !$service->canManage()) return $this->result(2,'无全站查看权限')->withStatus(403);
        return $this->result(0,'ok',$service->history((int)$request->get('before',0)));
    }

    public function rollback(Request $request): Response { return $this->switchAction($request,'rollback'); }
    public function preflight(Request $request): Response { return $this->switchAction($request,'preflight'); }
    public function activate(Request $request): Response { return $this->switchAction($request,'activate'); }

    private function switchAction(Request $request, string $action): Response
    {
        if ($request->method() !== 'POST') return response('Method Not Allowed',405);
        $service = new ThemeSwitch();
        if (!$this->canReadThemes() || !$this->canWrite('edit') || !$service->canManage()) {
            return $this->result(2,'全站切换需要模板编辑权限及完整语言范围')->withStatus(403);
        }
        try {
            LanguageAdminSecurity::assertWrite($request);
            return $this->result(0,'ok',$service->$action($request));
        } catch (\InvalidArgumentException $error) {
            return $this->result(1,$error->getMessage());
        } catch (\Throwable $error) {
            return $this->result(1,'切换未完成，请刷新核对当前模板及切换记录');
        }
    }

    /** Authenticated homepage preview never persists the selected theme. */
    public function preview(Request $request): Response
    {
        if ($request->method() !== 'GET') return response('Method Not Allowed', 405);
        if (!$this->canReadThemes()) return response('Forbidden', 403);
        try {
            $input = $request->get();
            foreach (['theme', 'lang', 'device'] as $name) if (!isset($input[$name]) || !is_string($input[$name])) throw new \InvalidArgumentException('预览参数无效');
            if (!in_array($input['device'], ['pc', 'mobile'], true)) throw new \InvalidArgumentException('预览终端无效');
            if (!preg_match('/^[A-Za-z0-9_-]{2,50}$/D', $input['lang'])) throw new \InvalidArgumentException('预览语言无效');
            $theme = ThemeCatalog::canonical($input['theme']);
            (new \app\cms\service\LanguageAccessService())->assertLanguages([$input['lang']]);
            $report = \app\cms\secure\ThemeInspection::inspect(ThemeCatalog::root($theme),'template/'.$theme);
            $mode = \app\cms\secure\ThemeInspection::mode($report,\app\cms\template\TemplateMode::current());
            return \app\cms\service\ThemePreview::render($request,$theme,$mode,$input['lang'],$input['device']);
        } catch (\InvalidArgumentException|\RuntimeException $error) {
            return response('无法预览：' . htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 400)->withHeaders(['Cache-Control' => 'no-store', 'Content-Type' => 'text/plain; charset=utf-8']);
        }
    }

    /** Bare controller/menu access must never authorize arbitrary JS/template writes. */
    protected function canWrite(string $action): bool
    {
        if (!in_array($action, ['edit', 'newfile', 'replace_img'], true)) return false;
        $roles = $this->roleIds(); if (!$roles) return false;
        $ids = [];
        foreach (Role::whereIn('id', $roles)->pluck('rules') as $rules) $ids = array_merge($ids, array_map('trim', explode(',', (string)$rules)));
        if (in_array('*', $ids, true)) return true;
        return Rule::whereIn('id', array_filter($ids, 'ctype_digit'))->where('key', \plugin\admin\app\controller\FilemanagerController::class . '@' . $action)->exists();
    }

    private function result(int $code, string $message, mixed $data = []): Response
    {
        return $this->json($code, $message, $data)->withHeaders(['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function select(Request $request): Response
    {
        if ($request->method() !== 'GET') return response('Method Not Allowed', 405);
        try {
            $data = (new TemplateFileService())->listing($request->get());
            $data['csrf'] = LanguageAdminSecurity::token($request);
            $write = !$data['readonly'] && (new ThemeSwitch())->canManage();
            $data['permissions'] = ['edit'=>$write&&$this->canWrite('edit'), 'newfile'=>$write&&$this->canWrite('newfile'), 'replace_img'=>false];
            return $this->result(0, 'ok', $data);
        } catch (\InvalidArgumentException|\RuntimeException $error) { return $this->result(1, $error->getMessage()); }
    }

    public function read(Request $request): Response
    {
        if ($request->method() !== 'GET') return response('Method Not Allowed', 405);
        try { return $this->result(0, 'ok', (new TemplateFileService())->read($request->get())); }
        catch (\InvalidArgumentException|\RuntimeException $error) { return $this->result(1, $error->getMessage()); }
    }

    private function write(Request $request, string $action, callable $operation): Response
    {
        if ($request->method() !== 'POST') return response('Method Not Allowed', 405);
        if (!$this->canWrite($action) || !(new ThemeSwitch())->canManage()) return $this->result(2, '无独立的模板文件写入权限')->withStatus(403);
        $origin = rtrim((string)$request->header('origin', ''), '/');
        if ($origin === '' || strcasecmp($origin, \app\cms\CmsContext::current()->origin()) !== 0) return $this->result(1, '请从当前后台页面提交操作')->withStatus(403);
        try { LanguageAdminSecurity::assertWrite($request); return $this->result(0, '操作成功', $operation(new TemplateFileService())); }
        catch (\InvalidArgumentException|\RuntimeException $error) { return $this->result(1, $error->getMessage()); }
    }

    public function edit(Request $request): Response { return $this->write($request, 'edit', fn($service) => $service->save($request->post())); }
    public function newfile(Request $request): Response { return $this->write($request, 'newfile', fn($service) => $service->save($request->post(), true)); }
    public function replace_img(Request $request): Response
    {
        return $this->result(2, '模板目录不支持图片上传或替换')->withStatus(403);
    }
}
