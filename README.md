# Webman CMS

基于 Webman 重构 EyouCMS 1.7.7 企业官网，兼容受支持的原模板标签、业务 ID 与资源 URL。支持文章、单页、展示产品、栏目、表单、多语言、模板管理及 SEO；会员和商城交易不在范围内。

模板在安装和启用前会进行兼容检查。迁移前请用实际主题验证 PC 和手机页面、自定义字段、角色权限和富文本编辑。支持范围见[模板模式](docs/templates.md#模板模式)与[安全说明](docs/deployment.md#反向代理与访问权限)。

## 后台截图演示

截图使用 Webman CMS 内置的企业示例数据。点击图片查看原图。

| 后台界面 | 后台界面 |
| --- | --- |
| **后台登录**<br>[![后台登录](docs/screenshots/admin/01-login.png)](docs/screenshots/admin/01-login.png) | **工作台**<br>[![工作台](docs/screenshots/admin/02-dashboard.png)](docs/screenshots/admin/02-dashboard.png) |
| **栏目管理**<br>[![栏目管理](docs/screenshots/admin/03-categories.png)](docs/screenshots/admin/03-categories.png) | **文章管理**<br>[![文章管理](docs/screenshots/admin/04-articles.png)](docs/screenshots/admin/04-articles.png) |
| **文章编辑**<br>[![文章编辑](docs/screenshots/admin/05-article-editor.png)](docs/screenshots/admin/05-article-editor.png) | **内容模型**<br>[![内容模型](docs/screenshots/admin/06-content-models.png)](docs/screenshots/admin/06-content-models.png) |
| **自定义字段**<br>[![自定义字段](docs/screenshots/admin/07-custom-fields.png)](docs/screenshots/admin/07-custom-fields.png) | **TAG 管理**<br>[![TAG 管理](docs/screenshots/admin/08-tags.png)](docs/screenshots/admin/08-tags.png) |
| **常见问题**<br>[![常见问题](docs/screenshots/admin/09-faq.png)](docs/screenshots/admin/09-faq.png) | **产品参数**<br>[![产品参数](docs/screenshots/admin/10-product-parameters.png)](docs/screenshots/admin/10-product-parameters.png) |
| **网站设置**<br>[![网站设置](docs/screenshots/admin/11-website-settings.png)](docs/screenshots/admin/11-website-settings.png) | **导航管理**<br>[![导航管理](docs/screenshots/admin/12-navigation.png)](docs/screenshots/admin/12-navigation.png) |
| **广告轮播**<br>[![广告轮播](docs/screenshots/admin/13-ads.png)](docs/screenshots/admin/13-ads.png) | **SEO 设置**<br>[![SEO 设置](docs/screenshots/admin/14-seo.png)](docs/screenshots/admin/14-seo.png) |
| **静态生成**<br>[![静态生成](docs/screenshots/admin/15-static-generation.png)](docs/screenshots/admin/15-static-generation.png) | **Sitemap**<br>[![Sitemap](docs/screenshots/admin/16-sitemap.png)](docs/screenshots/admin/16-sitemap.png) |
| **网站模板**<br>[![网站模板](docs/screenshots/admin/17-themes.png)](docs/screenshots/admin/17-themes.png) | **模板文件**<br>[![模板文件](docs/screenshots/admin/18-template-files.png)](docs/screenshots/admin/18-template-files.png) |
| **附件管理**<br>[![附件管理](docs/screenshots/admin/19-attachments.png)](docs/screenshots/admin/19-attachments.png) | **表单管理**<br>[![表单管理](docs/screenshots/admin/20-forms.png)](docs/screenshots/admin/20-forms.png) |
| **留言管理**<br>[![留言管理](docs/screenshots/admin/21-guestbook.png)](docs/screenshots/admin/21-guestbook.png) | **多语言管理**<br>[![多语言管理](docs/screenshots/admin/22-languages.png)](docs/screenshots/admin/22-languages.png) |
| **管理员列表**<br>[![管理员列表](docs/screenshots/admin/23-administrators.png)](docs/screenshots/admin/23-administrators.png) | **角色权限**<br>[![角色权限](docs/screenshots/admin/24-role-permissions.png)](docs/screenshots/admin/24-role-permissions.png) |

## 启动与安装

构建二进制、源码启动、二进制启动及 Docker ARM64 命令见根目录 [构建与启动说明](BUILD.md)。

运行需要 PHP 8.2 或更高版本、通过 Composer 安装的锁定依赖和 MySQL。请在仓库根目录启动。

```sh
php start.php start
```

默认访问地址为 `http://127.0.0.1:8787/`，后台为 `/web-admin`。使用带安装资料的源码包时，新站通过 `/install` 安装，默认空站，由安装者设置管理员账号和密码。现有站点按[部署说明](docs/deployment.md)迁移。安装预检和数据策略见[安装说明](docs/installation.md)。

## 目录约定

```text
webman-cms/
├── app/
│   └── cms/                  CMS 核心业务
│       ├── admin/            后台控制器、权限与视图
│       ├── database/         数据库升级
│       └── resources/        系统资源与后台静态资源
├── config/                   框架与部署配置
├── docs/                     文档与后台截图
├── install/                  源码安装包中的安装页面与初始 SQL
├── public/
│   └── html/                 生成的静态页面
├── runtime/                  运行时缓存与日志
├── support/                  Webman 支持层
├── template/
│   ├── webman-default/       Webman 主题，含 PC 和手机模板
│   └── eyoucms-default/      EyouCMS 兼容主题，含 PC 和手机模板
├── uploads/                  上传文件
└── start.php                 源码启动入口
```

完整职责与路径映射见[架构说明](docs/development.md#目录职责)。

## 项目文档

- [文档目录](docs/README.md)
- [数据库结构与维护](docs/database.md)
- [主题与 EyouCMS 标签](docs/templates.md)
- [开发协作规范](AGENTS.md)

## 许可

MIT，保留原版权及第三方组件许可；详见 `LICENSE` 和对应源码声明。
