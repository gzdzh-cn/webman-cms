<?php
declare(strict_types=1);
namespace app\cms\service;

use app\cms\CmsContext;
use app\cms\ThemeCatalog;
use app\cms\compat\Runtime;
use app\cms\template\TemplateMode;
use support\Request;
use support\Response;

/** Only callers that have inspected the source may supply the target mode. */
final class ThemePreview
{
    public static function render(Request $request, string $theme, string $mode, string $lang, string $device, bool $live = false): Response
    {
        $previous = CmsContext::current();
        try {
            ThemeCatalog::root($theme,$device);
            // A trial render must not see the admin POST, session or confirmation credentials.
            $host = $request->host();
            if (!preg_match('/^[a-zA-Z0-9.:\[\]-]+$/D',$host)) throw new \InvalidArgumentException('站点来源无效');
            $path = '/web-admin/filemanager/preview?'.http_build_query(['lang'=>$lang,'goto'=>$device]);
            $ua = $device === 'mobile' ? 'Mozilla/5.0 (iPhone) Mobile' : 'Mozilla/5.0';
            $request = new Request("GET $path HTTP/1.1\r\nHost: $host\r\nUser-Agent: $ua\r\nAccept: text/html\r\n\r\n");
            $request->context['session'] = new GenerationSession();
            $request->context['sid'] = $request->context['session']->getId();
            $context = new CmsContext($request);
            $context->parameters = ['lang'=>$lang,'goto'=>$device];
            CmsContext::set($context);
            $context->load();
            if ($context->lang !== $lang) throw new \InvalidArgumentException('预览语言不存在或不可用');
            if ($live && (TemplateMode::current($context) !== $mode || $context->global['web_tpl_theme'] !== $theme)) {
                throw new \RuntimeException('网站模板已变化，请刷新');
            }
            $context->memo['template_mode'] = TemplateMode::validate($mode);
            // Only the verified, committed selection can populate the live compiler cache.
            $context->memo[$live ? 'cms.theme.health' : 'cms.theme.preview'] = true;
            $context->useTheme($theme,$device);
            $response = (new \app\controller\CmsController())->index($request);
            if ($response->getStatusCode() !== 200 || !str_starts_with((string)$response->getHeader('X-CMS-Template'), $theme.'/')
                || trim($response->rawBody()) === '') throw new \RuntimeException('首页未成功渲染');
            return $response->withHeaders(['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow',
                'X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer']);
        } finally {
            CmsContext::set($previous);
            Runtime::boot($previous);
        }
    }
}
