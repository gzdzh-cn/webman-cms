# 安装

新站使用包含 `install/` 的源码包。安装程序需要 PHP 8.2 及以上、Composer 依赖、MySQL，以及 PDO MySQL、mbstring、GD、pcntl 和 posix 等扩展。在仓库根目录执行 `php start.php start`，然后访问 `/install`。已有站点迁移和二进制运行见[部署与运维](deployment.md)。

## 选择模板模式和数据

| 模式 | 默认空站 | 勾选“导入初始化数据” |
| --- | --- | --- |
| Webman | 使用内置结构与基础配置，默认主题为 `webman-default` | 加入内置企业示例数据及本地演示图片 |
| EyouCMS 兼容 | 上传完整原站 SQL，采用其结构并写入可信基础数据 | 导入上传 SQL 中的原站数据，保留内容 ID、关联和已有站点配置 |

EyouCMS 模式须上传一个完整的 `.sql` 文件，默认上限为 50 MiB。将原主题放到 `template/<主题目录>/pc` 或 `mobile`，至少一个终端需有带 EyouCMS 标签的 `index.htm`。唯一候选自动选择，多套候选须手动指定。安装将选定主题写入站点和导入的语言配置。完成安装后，可在「模板管理 → 网站模板」切换两种语法的主题，保留网站数据，无需重新安装。两种主题语法及迁移要求见[主题与模板](templates.md)。

## 安装预检与重装

1. 填写数据库连接、一个表前缀（默认 `wa_`）及新管理员账号和密码。账号为 3～32 个 ASCII 字符，以字母开头，可含数字和下划线。密码为 8～72 字节。
2. 检查数据库，再执行完整预检。核对数据策略、待创建的表和同名冲突表。更换 SQL、主题、模式或导入选项后重新预检。
3. 确认预检清单后安装。数据库、配置和安装锁写入后，Web 向导会完整重启本站。等页面确认新进程就绪，再点击“进入后台”。

预检按完整表名计算冲突。正式安装把导入数据装入任务专属暂存表，校验完成后再复核并替换确认过的同名表。其他前缀的表、同前缀但未列入清单的表、主题、上传及生成 HTML 保留。涉及外键依赖的冲突须另行处理。

主动重装前先备份数据库和站点文件，依据封存记录与 SHA 核验并恢复标准 `install/`，再移除其中的 `install.lock`。选错目标库或前缀可能替换同名数据表，提交前须核对预检清单。

## 命令行安装

在公开目录外用权限为 `0600` 的 JSON 提供数据库连接、管理员信息及安装选项。运行 `php webman cms:install` 查看用法。Webman 模式设 `compatibility: false`、`import_sql: false`。EyouCMS 模式两项均设为 `true`，填写 `theme` 和标准安装目录内已核验的私有 `sql_file`。两种模式都用 `import_demo` 控制数据导入，默认是 `false`。

```sh
php webman cms:install --input=/private/path/install.json --check
php webman cms:install --input=/private/path/install.json --preflight
# 核对目标与冲突表，把预检返回的 plan_token 写入同一份私有 JSON
php webman cms:install --input=/private/path/install.json
php webman restart -d
```

## 续装与封存

中断时保留 `config/cms-installing.json` 和暂存表，使用原数据库、前缀、模式、主题、数据策略、源 SQL 及引擎选项续装。DDL 可能已部分执行。数据库已完成但配置或锁写入失败时，用原参数补做收尾。旧 FORMAT2 未完成任务通过 CLI 使用原参数恢复。

安装完成后先写 `install/install.lock`，再把标准安装目录改名为 `install_<12位小写字母>`。私有 `config/cms-installer-archive.json` 记录确切目录及文件校验值。锁已写入而封存未完成时，运行以下命令检查并恢复同一目标。

```sh
php webman cms:install --seal --check
php webman cms:install --seal
```

标准 `install/` 缺失或存在普通安装锁文件时，安装入口关闭。增量迁移 `php webman cms:migrate` 可独立运行。安装后撤销服务账号对源码和私有配置的临时写权限。

## 制作全新源码包

在独立副本组包。依据可信封存记录核验原件和复制结果，将同版本的安装页及 SQL 基线放入标准 `install/`。页面维护源是 `app/cms/install/view/index.html`，基线为 `install/database/` 中的 `cms-empty.sql`、`cms-internal.sql` 和 `webman-admin.sql`。仅在副本移除安装锁，排除站点凭据、私有安装状态、归档、运行数据及备份。归档缺失时从可信同版安装包补齐。已有站备份则应保存原数据库、匹配的私有配置及安装记录。
