# 开发指南

## 目录职责

| 目录 | 职责 |
| --- | --- |
| `app/cms/http/`、`process/`、`console/` | HTTP、中间件、后台任务与 CLI 命令，外层保持 Webman 标准入口 |
| `app/cms/admin/` | 后台控制器、权限、模块配置和视图。页面放在 `admin/view/`，经 AdminView 渲染 |
| `app/cms/service/`、`repository/`、`persistence/` | 业务流程、查询与持久状态 |
| `app/cms/compat/`、`template/`、`support/` | EyouCMS 适配、隔离编译及公共辅助逻辑 |
| `app/cms/install/`、`database/`、`maintenance/` | 安装、数据库增量迁移、维护工具 |
| `app/cms/resources/`、`app/view/cms/system/` | 私有构建输入、资源清单、后台静态资源及系统模板 |
| `template/`、`uploads/`、`public/html/` | 站点主题、上传实体及受管生成页面 |
| `config/`、`runtime/` | 框架和站点私有配置、可重建缓存及运行控制 |

站点路径使用 `Paths`、`UploadPaths`、`ThemeCatalog` 和 `AssetManifest` 解析。请求各自持有站点、语言、设备、主题和标签上下文。业务配置、生成任务、发布记录和维护回执存数据库，发布文件与数据库记录分别校验。新增部署字段同步维护 `ConfigSchema` 的类型、默认值、环境名称、生效时机和敏感性。

## 后台交互规范

- 入口统一为 `/web-admin`。服务端按原控制器身份、动作、记录语言和角色范围校验每个请求。兼容类名 `plugin\admin` 和连接别名继续使用，路由显式登记。
- 沿用后台白卡、蓝色主操作与共享 `cms-ui` 样式。页面与面板间距 12px，控件间距 8px，普通控件 32px、行内操作 26px、标签 36px，字号 13px。展开侧栏宽 160px，保留手机抽屉。
- 复杂编辑使用工作区整页。简单设置弹窗 720px，选择和差异比较 1040px，确认窗口 520px。弹窗宽度受视口限制、高度不超过 85vh，标题和操作栏固定，正文滚动，手机字段单列。
- 列表按业务用途排列列，关联对象优先显示标题或名称。表单重置恢复最近加载或保存的值。关闭、返回、Esc 和切换语言均检查未保存编辑，关闭后恢复焦点。
- 校验通过后用 `CmsUI.beginSave(form)` 防止重复提交，请求结束后关闭对应的等待句柄。失败保留输入和字段诊断。共享成功提示 500ms、错误提示 1000ms。整页保存返回来源列表并恢复筛选、分页、语言与展开状态。异步任务显示真实阶段与结果计数。
- 登录页使用共享轻提示和原生验证码加载。匿名页面只加载所需公开资源。密码、Token 和插件密钥保持脱敏，留空保留，清除走独立操作。

## 插件与内容

适配插件通过 `app/cms/extension/Registry` 显式登记并随程序发布，配置及本站状态存入 StateStore。管理动作要求超级管理员。阿里云 OSS 适配插件默认禁用、使用 HTTPS 并保留本地副本，配置后按本站存储策略启用。沿用上述列表、表单与凭据规则。

富文本原字节和来源须保留。审核、复制与静态发布各自核对记录身份、栏目和语言。主题或多语言变更需要通过受管入口刷新相应派生状态，模板运行限制见 [主题与模板](templates.md)。

## 系统资源维护

系统静态资源实体位于 `app/cms/resources/admin-assets/`，通过清单逐文件授权 `/admin-assets/` 和已登记旧 URL。共同资源放在 `common/`。构建输入、清单、原字节和配套恢复包须同版维护，保留版权声明。

```sh
php webman cms:assets check
php webman cms:assets verify
php webman cms:assets build --apply --output /absolute/empty-output
php webman cms:assets pack --archive /absolute/release/resource-assets.tar.gz --apply
php webman cms:assets restore --archive /absolute/release/resource-assets.tar.gz
php webman cms:assets restore --archive /absolute/release/resource-assets.tar.gz --apply
```

使用 PHP 8.2+ 和 zlib。构建按清单核验并发布受管原字节。源文件变更在隔离副本更新源与目标摘要、清单修订及配套归档。恢复先核对整包和逐文件摘要，再用 `--apply` 发布缺失资源。已存在且相同的文件跳过，内容冲突时停止。
