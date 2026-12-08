# 目录与运行架构

Webman CMS 将企业站业务、后台及标签适配集中在 `app/cms/`。部署配置与系统资源位置见[二进制构建与部署](binary-deployment.md)。

## 根目录和职责

```text
webman-cms/
├── app/
│   ├── cms/          CMS 业务、兼容、安装、维护和私有资源
│   └── …             Webman 控制器、中间件、命令、进程与视图接入
├── config/           框架配置、安装锁、私有封存记录和环境适配
├── public/
│   ├── html/         生成的公开静态页面
│   └── …             必要公共入口
├── uploads/          上传文件实体
├── runtime/          停机后可整删、按需重建的运行文件
├── support/          Webman 支持层
├── vendor/           Composer 锁定依赖
├── template/         原版主题及独立webman-default原生主题
├── install/          首次安装／明确去锁重装的页面、可信空站基线和原始资料
│                     完成后改名为 install_<12位小写字母>/，归档可删除
├── docs/             开发文档，不参与运行
└── .git、.env、Composer 文件、启动入口等必要文件
```

`install` 与 `install_<12位小写字母>` 表示安装前后两种状态，不是同时保留的两份资料。归档目标仅由 `config/cms-installer-archive.json` 精确记录；根目录无须为了运行或升级保留归档。

根目录不再设 `data`、`resources`、`scripts`、`sql`。`.git` 原位保留，不以容量限制迁出或删除；完整运行版本不继续套用精简源码包的 10MB 上限。

| CMS 内位置 | 职责 |
| --- | --- |
| `http`、`process` | 前台、异常、中间件和静态生成 worker 的实现。 |
| `admin/controller`、`admin/model`、`admin/logic`、`admin/support` | 企业后台及基础框架实现：内容、登录、账号、角色、菜单、上传、后台配置、表单工具和全局 helper；原插件类保留类型身份。 |
| `admin/api`、`admin/middleware`、`admin/exception` | 原鉴权／菜单扩展 API、请求权限处理和后台异常协议。 |
| `repository`、`service` | 查询、事务、语言、配置、模板及发布业务。 |
| `compat`、`support`、`template` | 隔离标签编译器、模型、helper 和模板渲染。 |
| `persistence` | 数据库持久状态、SHA 对象及来源引用。 |
| `install`、`database` | 安装向导逻辑、SQL 导入和后续升级迁移。 |
| `console`、`maintenance` | `php webman cms:*` 实现、状态迁移、缓存清理和资源恢复工具。 |
| `resources` | 兼容资产、拼音／版本资料、原 data 资料及资源恢复清单。 |
| `Paths.php`、`bootstrap` | 统一私有路径和运行目录重建。 |

后台由 `app/cms/admin` 自维护：`controller/model/logic/api` 为实现，`legacy/app` 和 `legacy/api` 保留原90个命名类，`view` 为65个既有页面，`config` 为模块配置。原 `plugin/admin` 实体删除，不使用软链接或目录副本，也不另建 `app/admin`。

PHP旧namespace、权限key与连接别名属于兼容身份。主路由显式登记有名旧控制器，`app/process/Http`将其识别为主应用，`AdminEntry`核验登记身份后执行原AccessControl。因此反射、static::class、关联类型与授权均继续使用旧身份。CMS实现目录没有新增自动公开URL，未知后台地址返回后台404。

`AdminView`独立定位模块页面，ThinkPHP编译缓存只存runtime/cms/admin/views；登录和403页面也使用此入口；生成器入口已关闭。模块配置通过config/cms_admin.php接入，主database/think-orm配置注册原连接别名，后台错误协议由CMS异常入口委派至后台Handler。数据库保存的品牌与外观配置仍优先。

Composer不再安装webman/admin，保留原依赖版本及上游许可证。仅支持代码清单显式登记并随 CMS 发布的已适配插件（`app/cms/extension`），本站状态复用 StateStore；原版插件市场、自动加载器、可视化编辑和 Web 端 PHP 代码生成保持关闭。`plugin\admin` 保留后台历史权限身份，不能动态加载第三方代码。后台页面规范见[后台交互规范](backend-ui-guide.md)。

## 当前主题安全边界

不扫描业务插件目录的配置、路由和命令，不自动加载根目录 `plugin`／`weapp` 类；Composer 框架插件配置继续生效。在线插件、可视化及 Web 写 PHP 代码生成均关闭，旧数据不删除。主题检查显示不支持内容的位置，普通企业官网模板中的问题阻止安装和启用；仅固定 `pc|mobile/users/` 及 `system/article_pay.htm`、`system/download_pay.htm` 的旧会员支付页面作为非阻断诊断，实际渲染仍按安全策略拒绝。插件和可视化内容标签独立检查并阻断，普通目录及其子目录不豁免。

## 请求和资源边界

`config/route.php` 接入首页、原 index.php 查询、列表、详情、资源别名和 fallback。每次请求创建 CmsContext，隔离语言、城市、主题、设备、栏目、文档及分页；不把请求数据留在 worker 静态变量。CMS_BASE_PATH 支持前台部署前缀，不能据此声称前缀后台已验。

前台经站点策略、URL 与模型处理后，由 TemplateRenderer 使用隔离的 Eyou/Cx 编译器渲染；不启动原 ThinkPHP，不覆盖 Composer 的 think 命名空间。主应用禁用默认控制器路由，避免新实现目录成为额外公开入口；后台模块通过显式路由和原身份授权。

主题为 `template/<theme>/pc|mobile`；Webman模式默认webman-default，新装兼容模式按候选自动／明确选择主题，原版主题字节保留。cms_template_mode以可信后台options保存，缺项旧站按eyou；两种模式的标签及根变量严格分离，后台管理视图自身语法不切换。缺页允许启用后明确报错，不跨主题静默补页；原始错误详情受已有 `seo_native_error` 配置控制。上传唯一实体为 `uploads/`，旧 `/upload`、`/uploads` 及带 public 前缀 URL 由兼容层解析，数据库旧 URL 无须改写，也不重建根目录别名。

Paths 统一项目路径；AssetResolver、UploadPaths 等继续校验词法路径和 realpath。应用根不是公开目录：PHP、模板源、配置、私有资源、docs 和安装 SQL 不作为公共静态文件读取。`/install/index.php` 及 `/install`、`/install/` 别名只通过专用路由提供向导；随机封存目录不会产生新的安装 URL。安装前页面请求由统一状态门控进入向导，API 请求返回明确的未安装状态；配置异常或已有站点不会因目录缺失而开放重装。

## 数据库和可删除 runtime

新安装使用一个前缀，默认wa_：CMS直接使用该前缀，后台使用固定backend_后缀（wa_backend_admins），内部状态为wa_cms_state_records等。157张CMS、7张后台、3张业务状态共167张基线；不创建或依赖cms_install_state。旧双前缀站保留布局兼容，见[数据库说明](database.md)。

生成任务、manifest、文件归属/hash、撤回记录、自动更新状态和维护回执保存在数据库；内容快照按 SHA 去重，引用按范围分开。旧 `ui_config` 数据保留但可视化编辑已关闭；登录限流也入库。管理员只存密码哈希，不依赖 `runtime/local-admin.json`。

多 worker 使用数据库锁与事务协调，公开文件原子写入。发布记录和文件不是单一数据库事务，失败须留下可恢复依据；不能把文件写成功当作整项发布成功。撤回和更新仍校验自有归属及 hash，保护外来或人工修改文件。

公开生成 HTML 固定在 `public/html`，URL 是否显示 `/html` 沿用现有设置，手机文件隔离在 `__mobile`。HTML 请求仍经 Webman 检查状态、模式、设备、签名和 hash，代理不得用 `try_files` 绕过。项目不承诺脱离 Webman 的整站静态导出。

**完成旧状态迁移后，支持停止全部 worker → 删除整个 runtime → 启动。** runtime 仅放编译／查询缓存、临时文件、会话、日志、PID 和运行锁；入口及启动器幂等创建必需目录，首次使用重建其余缓存。删除后需重新登录，旧日志不恢复；业务配置、任务、历史可视化数据和静态发布状态不丢失，`public/html` 不随清理删除或重新生成。旧实现的 runtime 在迁移前仍承载真实状态，不能提前套用此规则。

## 安装、维护和交付

`/install/index.php`提供环境、数据库、模式、上传、预检、管理员及完成步骤，`/install`和`/install/`保留别名。默认Webman空站，可勾选内置示例；EyouCMS模式必须上传SQL，初始化未选仅使用源结构及可信基础种子，选中则使用源数据。源前缀统一映射，InnoDB转换可选。InstallerThemes不依赖数据库，排除共享／软链接／非Eyou／混合主题；唯一候选自动使用，多套明确选择，无候选红字阻止，配置覆盖全部语言。可信后台options保存cms_template_mode，不允许上传站点配置覆盖；管理员密码两次输入且仅哈希保存。

入口首先检查标准目录：install不存在，或install/install.lock为普通文件时，立即关闭且不连接数据库；异常类型、链接拒绝。标准目录存在且无锁即为主动开放安装，包括已有数据库；历史本地记录、原数据库和旧归档不再额外阻止明确去锁重装。可信未完成任务按相同绑定续跑，随机归档不参加入口扫描。

预检计算完整目标表名，展示精确冲突与plan_token。上传SQL不整份执行，先校验语句、核心字段、必要种子及数据行，再完整导入任务专属暂存表；全部成功并重核原表内容摘要后，才删除精确冲突、原子发布。改前缀后的原表及同前缀无关表保留，不按前缀清理。外键等未支持依赖拒绝自动替换。

进度在config/cms-installing.json，预检在config/cms-install-plan.json，均私有且不依赖runtime。FORMAT3将数据策略、是否带数据、SQL SHA及主题文件签名绑定计划和任务；待续装FORMAT2委托冻结旧实现及原CLI参数，不能以新选项接管。阶段为loading、dropping、publishing、finalizing、database_complete和complete；DDL不承诺整体回滚。MyISAM批次中断仅重建本任务暂存表；已发布项按指纹检查不重复导入。旧记录转入私有config/cms-install-history。

管理员、角色绑定、模式和随机cms_site_signature同事务完成；站点签名续装固定，参与静态／Sitemap等状态隔离。数据库完成后写.env、本地完成记录及install.lock，再清理上传、封存，journal最后完成。配置失败仍未锁定时以原参数补做收尾；锁已写入时通过cms:install --seal核验真实核心数据、管理员、前缀、模式及任务签名后继续，不重导入。

封存为install_加12位小写字母。InstallerArchive用私有config/cms-installer-archive.json记录唯一目标、完整SHA/大小、目录与prepared/complete阶段；中断沿用原清单和目标，不扫描、不覆盖。原EyouCMS的20位混合后缀与本项目是明确差异。随机目录及SQL禁止公开，安装归档和docs均可删除，运行及增量升级不依赖它们。

cms:install --input=… --preflight先输出计划，正式安装须带plan_token；--seal --check只读预演。cms:database-init仅保留空站基线只读预演，apply写入停用，避免绕过模式和冲突流程。创建新安装包仅在独立副本恢复标准install并清理副本凭据、锁和进度，不能修改源站归档，见[安装说明](installation.md)与[源码包](source-package.md)。

新工具统一使用 `php webman cms:*`；资源校验、构建、打包、恢复和部署预检全部由PHP实现，代码在 `app/cms/maintenance`。外部快照和验收产物不回填 runtime。详细流程、停机和回退见[部署](deployment.md)。
