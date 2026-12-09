# 部署与运维

## 源码运行

在仓库根目录准备 PHP CLI 8.2 或更高版本、Composer 和 MySQL。

```sh
composer install --no-dev --prefer-dist
composer check-platform-reqs --no-dev
php start.php start
```

默认访问地址为 `http://127.0.0.1:8787/`，后台入口为 `/web-admin`。全新源码包通过 [安装向导](installation.md) 初始化。部署预检可运行 `php webman cms:deployment --check --json`，源码版预检检查配置、目录、PHP 运行时及资源。

## 部署配置

启动时依次查找 `config.yaml`、`config/config.yaml`、`config/manifest/config.yaml`，读取首个存在的 YAML。外部配置按键依次取本地 `.env`、显式进程环境、所选 YAML、程序默认值。空值、`false` 和 `0` 都是显式设置。可用 `CMS_CONFIG_FILE` 指定外置 YAML，或在进程环境用 `CMS_ENV_FILE` 指定环境文件。

修改 `server.listen`、`server.workers` 或 `app.debug` 后完整重启。监听可填整数端口，也可保留完整的 HTTP 监听地址。外置 Redis 和在线升级源在请求中重读当前选定文件。运行 `php webman cms:config` 查看脱敏后的有效值与来源。字段、环境变量和默认值见[配置定义](../app/cms/config/ConfigSchema.php)。

生产关闭调试。后台生成与推送默认共用任务进程，`performance.separate_task_processes: true` 可分离推送、生成和监控进程，重启后生效。未完成的任务沿数据库进度继续。

## 二进制部署

构建、平台选择及启动器参数见 [BUILD.md](../BUILD.md)。二进制自带 PHP 和 Composer 依赖，需接入已安装数据库。将可执行文件放在部署根目录，按需提供固定位置的外置 YAML、主题和同版系统资源。内嵌 YAML 采用内置值与程序默认值，修改需重新构建。内嵌 `public` 或 `template` 时整根优先，系统资源由 `build.embed_admin_assets` 独立控制。上传、运行时和受管生成 HTML 保存在程序目录下的外部目录中。

```sh
./cms cms:deployment --check
./cms start
```

独立后台使用 `./cms start -d`。宝塔“其他项目”使用前台启动命令，工作目录登记为二进制所在目录。systemd 使用前台进程和 `server.process_manager: systemd`，由 systemd 管理重启。

## 反向代理与访问权限

将站点发布到域名根路径，所有请求代理至 Webman。下面是代理段落，按实际部署替换监听端口并配置域名和 TLS。

```nginx
location / {
    proxy_pass http://127.0.0.1:8787;
    proxy_set_header Host $http_host;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
}
```

生产使用独立的部署和服务账号。源码、依赖及私有配置由部署账号管理，服务账号按需写入 `runtime/`、`uploads/`、`public/html/` 及授权编辑的主题。源码、模板、配置、安装 SQL、运行日志和 `docs/` 均属私有内容。受管 HTML 由 Webman 校验发布记录、站点签名和文件摘要，代理不得通过 `try_files` 直出。封锁私有路径的规则见 [Nginx 配置示例](../app/cms/resources/deployment/security-nginx.conf)。

## 迁移已有站点与回退

1. 在项目外备份数据库、原版本代码和私有配置、旧持久状态、主题、上传及 `public/html/`。记录核对用的记录数和文件 SHA。
2. 在隔离副本核对目标数据库、前缀和配置覆盖项，预演以下命令。切换时停止全部 worker、定时任务和其他写入者，补取最终备份再应用。
3. 核对业务记录、账号、旧持久状态和对应的生成文件，启动后实测前后台。上传实体迁至根 `uploads/`，先比对同名文件，保留既有 URL 的兼容映射。

```sh
php webman cms:migrate --dry-run
php webman cms:state-migrate --source=/absolute/private/legacy-runtime
# 停写并核实来源与目标后执行
php webman cms:migrate --apply
php webman cms:state-migrate --source=/absolute/private/legacy-runtime --apply --register-installed
php webman cms:state-migrate --source=/absolute/private/legacy-runtime
```

`cms:state-migrate` 用于仍有旧持久 runtime 的站点，重复迁移同一来源会跳过，内容变化须复核。旧 runtime 作为独立迁移来源备份。需要回退时先停新版本和写入，再按同一批快照恢复原代码、配置、数据库、旧持久状态及生成实体。若切换后已有新业务写入，先备份并核对差异。

## 缓存与会话

在后台「基本设置 → 核心设置 → 网站模式」选择 runtime（`1`）或 Redis（`3`）。Redis 配置使用所选私有 YAML 的 `redis` 区段或 `CMS_REDIS_*` 环境变量，源码需启用 PHP Redis 扩展。用 `php webman cms:cache-mode --check` 验证连接。切入或切出 Redis 会使本站会话失效。Redis 缓存故障时使用数据库和内存编译，会话故障返回 503。

本站可重建缓存的默认预算为文件 64 MiB、Redis 32 MiB。每种存储将预算平均分给 32 个固定分区，每区最多 128 项。分区写入时先清理过期条目，空间不足时从最早写入的条目开始淘汰。默认有效期 1 小时，显式有效期上限 24 小时。单项超过 512 KiB 时，后续请求按需重建。请求内复用缓存最多保留 256 项、2 MiB 载荷。

文件缓存按已发布文件的磁盘分配量计费，目录、锁和写入暂存另占空间。Redis 按内容加每项 256 字节的索引等开销计费，实例的会话、分配器和其他应用另占内存。Redis 账号需要对本站缓存键及探测键执行 `EVAL` 和脚本内的 `HGET`、`HLEN`、`HSET`、`HDEL`、`DEL`、`EXPIRE`，以及原有会话和探测操作。

需要调整预算时，可在选定的 YAML 中配置字节数，或设置 `CMS_CACHE_FILE_MAX_BYTES` 和 `CMS_CACHE_REDIS_MAX_BYTES`。支持 1 至 512 MiB，完整重启生效。缩减后的分区在写入或巡检时回收，闲置 Redis 分区按有效期过期。

```yaml
cache:
  file_max_bytes: 67108864
  redis_max_bytes: 33554432
```

升级前的文件缓存和新分区可在维护窗口清理。停掉本站全部 worker 后执行 `php webman cms:cache-clear`，再按原方式启动。普通清理保留会话，添加 `--all` 会使本站会话失效并清理本站文件会话。既有 Redis 缓存键按各自有效期自然退出。日志、PID、状态控制文件、业务数据、生成 HTML、主题和上传文件继续保留。

## 数据库备份与恢复

`php webman cms:database-backup create` 将受支持的 InnoDB 表备份到项目父目录下的站点专属私有目录。备份前确认表结构受支持，并为分卷、暂存表和恢复前镜像预留空间。主题、上传及生成文件另行备份。

使用 `cms:database-backup preview --id=备份ID` 核对目标及摘要，停掉外部写入者后用 `restore --id=任务令牌 --apply` 执行。中断时用同一任务的 `status --id=任务令牌` 检查，再沿原任务恢复。已发布后如需回退，先用 `rollback --id=任务令牌` 预演。出现后续写入或摘要变化时应先核对差异。

## 在线升级与发布

超级管理员可在工作台打开升级窗口，选择 Gitee（默认）、GitHub 或自定义 HTTPS 源。在线执行适用于独立进程和 `cms:container`，systemd 部署使用维护窗口更新。运行账号需独占并可写项目父目录下的本站 `.cms-upgrades-<站点摘要>/`，目录权限为 `0700`，摘要为站点绝对根路径 SHA-256 的前 20 位。

升级任务会校验发布包、备份旧文件、切换并确认新 worker 就绪。中断后使用 `php webman cms:update status --id=任务ID` 检查，必要时用 `cms:update recover --id=任务ID` 恢复原任务。程序无法启动时，按任务备份里的私有执行器和恢复记录处理。

维护者用同版本的完整源码、锁定依赖及构建产物执行 `php webman cms:release pack`。在发布端使用 `cms:release publish` 上传草稿或预览版，发布说明通过 `--notes /absolute/path/to/release-notes.md` 提供。核对附件与 SHA-256 后再用 `cms:release finalize` 正式发布。站点配置、上传、数据库和私有任务记录应留在部署环境。
