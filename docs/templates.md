# 主题与模板

## 模板模式

| 安装模式 | 标签 | 根变量 |
| --- | --- | --- |
| Webman | `{webman:*}` | `$webman` |
| EyouCMS 兼容 | `{eyou:*}` | `$eyou` |

两种模式使用同一套业务和对应标签实现。站点安装时将模式存到 `cms_template_mode`，历史未配置的站点按 EyouCMS 模式读取。该值用于安装核对及尚未切换的旧站。当前模式由后台启用的主题决定。模板使用当前模式的标签和根变量，`$field`、`$vo` 等循环变量及自定义字段键沿用原名。可用当前模式的 `literal` 标签显示另一套语法的示例文本。

```html
{webman:global name='web_name' /}
{$webman.field.title}
{webman:arclist typeid='1' row='6'}
  <a href="{$field.arcurl}">{$field.title}</a>
{/webman:arclist}
{webman:include file='header.htm' /}
```

EyouCMS 兼容模式使用对应的标签和根变量。

```html
{eyou:global name='web_name' /}
{$eyou.field.title}
{eyou:arclist typeid='1' row='6'}
  <a href="{$field.arcurl}">{$field.title}</a>
{/eyou:arclist}
{eyou:include file='header.htm' /}
```

原版语法见 [EyouCMS 标签手册](https://www.eyoucms.com/doc/label/)。本项目早期逐标签比对及验证记录可用 `git show e34f871:docs/eyoucms/labels.md` 查阅。

## 主题目录与迁移

主题放在 `template/<主题名>/`，分别提供 `pc/` 和 `mobile/` 入口。原生 `webman-default` 包含首页、文章、产品、单页、搜索、留言及本地资源。导入 ZIP 时可包含主题根目录下的 `assets/` 静态资源。可在 `theme.json` 声明 `template_mode` 为 `webman` 或 `eyou`。系统拒绝混合语法和与声明冲突的模板。纯静态主题未声明语法时沿用当前模式。

1. 打开「模板管理 → 网站模板」，导入可信 ZIP 或选择已有主题。分别预览电脑、手机首页，预览不改变线上设置。
2. 点击「启用模板」。后台按所有语言检查安全性、首页、栏目和文档。缺少页面时请检查影响清单，勾选确认后方可启用。访问缺页会显示错误页。
3. 确认后所有语言统一启用，包含停用语言。切换和恢复需要模板编辑权限及完整语言范围。系统刷新缓存，旧静态页面停止命中，按需重新生成。
4. 打开「切换记录」，选择一次成功操作并点击「恢复原模板」。系统重新检查并恢复该操作前各语言的选择。若语言已增删重建或原模板缺失，请重新选择可用主题。恢复保留当前内容和模板文件的编辑。

迁移前在独立站点用实际主题检查 PC 和手机页面、包含文件、搜索和分页、产品扩展字段、留言和语言切换。主题文件保持原字节，include、继承及布局限制在所选主题内。前台编译使用受限标签和表达式，原生 PHP、动态 SQL、任意函数或方法调用、原版插件加载、可视化执行及会员交易功能禁用。

缓存按切换版本、模板模式、编译版本、站点、语言、主题和设备隔离。生成文件还需核对站点签名和发布记录。内嵌主题目录只读，二进制的资源规则见 [部署与运维](deployment.md#二进制部署)。

## 多语言

多语言总开关在功能地图。系统主语言是最早建立的语言，前台默认语言另在语言列表设置，后台编辑语言从右上角按权限选择。新增语言默认不公开，从主语言初始化栏目及受支持的设置。同步新文档只追加未同步记录。全部同步会先预览新增、删除、单页覆盖及跳过项目，确认前核对目标语言和栏目关联。

本地语言包入口位于「多语言 → 功能配置」或语言列表操作，使用 UTF-8 JSON，默认每份最多 2 MiB 和 5000 项。以下为英文语言包示例。

```json
{
  "format": 1,
  "language": "en",
  "entries": [
    {"name": "contact_title", "value": "Contact us"}
  ]
}
```

导入先预览差异，确认后只补缺失项，已有译文使用单项编辑。显式空值是有效译文。读取依次使用目标语言数据库值、对应本地基础包、主语言数据库值和主语言基础包。使用主语言回退时标记为待翻译，导出时单列在 `pending`。

## v1 公开内容接口

沿用主语言的 OpenMinicode.conf 设置。未配置、关闭或请求验证失败时拒绝访问。仅允许官网读取操作。入口示例为 `/index.php?m=api&c=v1.Api&a=index&apiChannel=type%3Dtop` 和 `/api/v1/Api/archivesList?apiList=typeid%3D2%26pagesize%3D3`。支持 index、category、archivesList、archivesView、contact、guestbook_form 和 get_form。重复标签使用数字后缀及不同的 ekey。单请求最多 32 个标签，每页最多 100 条。

可读取栏目、列表、详情、上下篇、相关文档、专题、导航、广告、公开站点变量、友情链接、热搜、表单和免费附件。TagCollect、TagCommentlist、TagCoupon 和 TagLike 对应的会员及交易能力保持关闭。权限限制优先于原站输出。表单令牌保存在当前会话中。
