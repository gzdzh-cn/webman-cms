# 部署字段及环境变量

字段统一定义于 app/cms/config/ConfigSchema.php。外置配置只选 config.yaml、config/config.yaml、config/manifest/config.yaml 中第一份；本地 .env > 进程环境 > 所选 YAML > 默认。内置 YAML 完全固定，忽略全部外置部署参数。配置写入沿用启动时选中文件；内置配置只读。

实体目录固定相对源码入口或二进制所在目录：config、app/cms/resources/admin-assets、template、uploads、public/html、install、runtime。不再支持 paths 区段及原 CMS_*_DIR / CMS_SITE_ROOT 目录环境变量；旧 paths 区段须删除。build 路径仍可配置，相对入口解析。build 两个列表均支持 YAML 行内/分行，环境列表用 JSON 数组。完整例子见 config/manifest/config.example.yaml。

| 字段 | 默认 | 环境变量 | 类型 | 生效 | 敏感 |
| --- | --- | --- | --- | --- | --- |
| `version` | `1` | `` | int | 完整重启 | 否 |
| `build.output` | `"bin"` | `CMS_BUILD_OUTPUT` | build_path | 构建 | 否 |
| `build.target` | `[]` | `CMS_BUILD_TARGET` | targets | 构建 | 否 |
| `build.build-runtime` | `"bin/build-runtime"` | `CMS_BUILD_RUNTIME` | build_path | 构建 | 否 |
| `build.embed_admin_assets` | `true` | `CMS_BUILD_EMBED_ADMIN_ASSETS` | bool | 构建 | 否 |
| `build.embedded_resources` | `[]` | `CMS_BUILD_EMBEDDED_RESOURCES` | embedded | 构建 | 否 |
| `database.host` | `"127.0.0.1"` | `DB_HOST` | string | 完整重启 | 否 |
| `database.port` | `3306` | `DB_PORT` | int | 完整重启 | 否 |
| `database.name` | `""` | `DB_NAME` | string | 完整重启 | 否 |
| `database.username` | `""` | `DB_USER` | string | 完整重启 | 否 |
| `database.password` | `""` | `DB_PASSWORD` | string | 完整重启 | 是 |
| `database.prefix` | `"wa_"` | `DB_PREFIX` | string | 完整重启 | 否 |
| `database.table_layout` | `""` | `DB_TABLE_LAYOUT` | layout | 完整重启 | 否 |
| `database.cms_prefix` | `"ey_"` | `CMS_DB_PREFIX` | string | 完整重启 | 否 |
| `database.admin_prefix` | `"wa_"` | `ADMIN_DB_PREFIX` | string | 完整重启 | 否 |
| `database.pool.max_connections` | `5` | `DB_POOL_MAX_CONNECTIONS` | int | 完整重启 | 否 |
| `database.pool.min_connections` | `1` | `DB_POOL_MIN_CONNECTIONS` | int | 完整重启 | 否 |
| `database.pool.wait_timeout` | `3` | `DB_POOL_WAIT_TIMEOUT` | int | 完整重启 | 否 |
| `database.pool.idle_timeout` | `60` | `DB_POOL_IDLE_TIMEOUT` | int | 完整重启 | 否 |
| `database.pool.heartbeat_interval` | `50` | `DB_POOL_HEARTBEAT_INTERVAL` | int | 完整重启 | 否 |
| `redis.host` | `"127.0.0.1"` | `CMS_REDIS_HOST` | string | 下个请求 | 否 |
| `redis.port` | `6379` | `CMS_REDIS_PORT` | int | 下个请求 | 否 |
| `redis.username` | `""` | `CMS_REDIS_USERNAME` | string | 下个请求 | 否 |
| `redis.password` | `""` | `CMS_REDIS_PASSWORD` | string | 下个请求 | 是 |
| `redis.database` | `0` | `CMS_REDIS_DATABASE` | int | 下个请求 | 否 |
| `redis.timeout` | `0.5` | `CMS_REDIS_TIMEOUT` | float | 下个请求 | 否 |
| `redis.read_timeout` | `0.5` | `CMS_REDIS_READ_TIMEOUT` | float | 下个请求 | 否 |
| `redis.prefix` | `"cms:"` | `CMS_REDIS_PREFIX` | prefix | 下个请求 | 否 |
| `server.listen` | `8787` | `WEBMAN_LISTEN` | listen（端口；兼容旧地址） | 完整重启 | 否 |
| `server.workers` | `1` | `WEBMAN_WORKERS` | int | 完整重启 | 否 |
| `server.max_package_size` | `10485760` | `CMS_MAX_PACKAGE_SIZE` | int | 完整重启 | 否 |
| `server.stop_timeout` | `30` | `CMS_STOP_TIMEOUT` | int | 完整重启 | 否 |
| `server.process_manager` | `"standalone"` | `CMS_PROCESS_MANAGER` | manager | 完整重启 | 否 |
| `performance.separate_task_processes` | `false` | `CMS_SEPARATE_TASK_PROCESSES` | bool | 完整重启 | 否 |
| `app.timezone` | `"Asia/Shanghai"` | `APP_TIMEZONE` | timezone | 完整重启 | 否 |
| `app.debug` | `false` | `APP_DEBUG` | bool | 完整重启 | 否 |
| `app.memory_limit` | `"256M"` | `CMS_MEMORY_LIMIT` | memory | 完整重启 | 否 |
| `logging.enable` | `true` | `LOG_ENABLE` | bool | 完整重启 | 否 |
| `logging.print_to_console` | `true` | `LOG_PRINT_TO_CONSOLE` | bool | 完整重启 | 否 |
| `logging.print_to_file` | `true` | `LOG_PRINT_TO_FILE` | bool | 完整重启 | 否 |
| `logging.file` | `"logs/webman.log"` | `LOG_FILE` | relative | 完整重启 | 否 |
| `logging.max_files` | `7` | `LOG_MAX_FILES` | int | 完整重启 | 否 |
| `logging.level` | `200` | `LOG_LEVEL` | level | 完整重启 | 否 |
| `logging.sql.enable` | `false` | `SQL_LOG_ENABLE` | bool | 完整重启 | 否 |
| `logging.sql.print_to_console` | `false` | `SQL_LOG_PRINT_TO_CONSOLE` | bool | 完整重启 | 否 |
| `logging.sql.print_to_file` | `true` | `SQL_LOG_PRINT_TO_FILE` | bool | 完整重启 | 否 |
| `logging.sql.file` | `"logs"` | `SQL_LOG_FILE` | relative | 完整重启 | 否 |
| `logging.sql.max_files` | `7` | `SQL_LOG_MAX_FILES` | int | 完整重启 | 否 |
| `session.name` | `"PHPSID"` | `CMS_SESSION_NAME` | identifier | 完整重启 | 否 |
| `session.lifetime` | `604800` | `CMS_SESSION_LIFETIME` | int | 完整重启 | 否 |
| `session.cookie_lifetime` | `31536000` | `CMS_COOKIE_LIFETIME` | int | 完整重启 | 否 |
| `session.cookie_path` | `"/"` | `CMS_COOKIE_PATH` | url_path | 完整重启 | 否 |
| `session.domain` | `""` | `CMS_COOKIE_DOMAIN` | string | 完整重启 | 否 |
| `session.http_only` | `true` | `CMS_COOKIE_HTTP_ONLY` | true | 完整重启 | 否 |
| `session.secure` | `false` | `CMS_COOKIE_SECURE` | bool | 完整重启 | 否 |
| `session.same_site` | `""` | `CMS_COOKIE_SAME_SITE` | same_site | 完整重启 | 否 |
| `static.versioned_max_age` | `31536000` | `CMS_ASSET_MAX_AGE` | int | 完整重启 | 否 |
| `limits.install_sql_bytes` | `52428800` | `CMS_INSTALL_SQL_BYTES` | int | 完整重启 | 否 |
| `limits.install_chunk_bytes` | `2097152` | `CMS_INSTALL_CHUNK_BYTES` | int | 完整重启 | 否 |
| `limits.upload_bytes` | `10485760` | `CMS_UPLOAD_BYTES` | int | 完整重启 | 否 |
| `limits.image_pixels` | `40000000` | `CMS_IMAGE_PIXELS` | int | 完整重启 | 否 |
| `limits.image_dimension` | `4096` | `CMS_IMAGE_DIMENSION` | int | 完整重启 | 否 |
| `limits.language_pack_bytes` | `2097152` | `CMS_LANGUAGE_PACK_BYTES` | int | 完整重启 | 否 |
| `limits.language_pack_entries` | `5000` | `CMS_LANGUAGE_PACK_ENTRIES` | int | 完整重启 | 否 |
| `limits.sms_code_lifetime` | `1800` | `CMS_SMS_CODE_LIFETIME` | int | 完整重启 | 否 |

`server.listen` 直接填写 1～65535 的整数端口（如 `8787`），内部解析为 `http://0.0.0.0:8787`；数字字符串和 `WEBMAN_LISTEN=8787` 同样支持。旧版完整 HTTP 监听地址继续支持并保留原绑定网卡。修改后完整 stop/start。

`performance.separate_task_processes: false` 为默认节省内存模式，百度自动推送、静态页面与 Sitemap 共用 `cms-background`，Linux 内存巡检在主进程执行。`true` 为高性能模式，启动独立的 `cms-baidu-push`、`cms-generation` 和 `monitor`，内存巡检交给 monitor，主进程不重复检查。HTTP worker 始终独立。在 `server.workers: 1`、生产配置下分别为 3、5 个进程（含主进程）；高性能模式增加常驻内存，用于提高任务并行能力，不保证 HTTP 请求更快。源码开发文件监控在合并模式按需额外启动，高性能模式复用已有 monitor；二进制及生产配置不开启文件扫描。各站独立运行。两种模式每 60 秒巡检，复用 `app.memory_limit` 的回收阈值与进程身份校验，并在停止、重载或维护暂停期间停止回收；`-1`/`0` 不启用超限回收。

对应 `.env` 为 `CMS_SEPARATE_TASK_PROCESSES=false`。现有站点没有 `.env` 时不需要创建；只修改 YAML 即可。`php webman cms:config`（二进制为 `./webman_cms cms:config`）显示最终值、来源及 `process_topology`。修改后必须完整 stop/start，reload 保留启动时的模式，不会增减后台进程；未完成任务从数据库进度继续。不要同时从两个目录启动连接同一站点数据库的后台实例。

两种模式复用同一任务服务。到期推送优先于下一批生成；已开始的页面会完整渲染、发布并保存进度。静态任务每批默认一页，静态与 Sitemap 轮转。Sitemap 手动生成也进入后台队列，后台页面每两秒查询进度，关闭页面不取消任务。中间数据和文档保存在私有持久状态中，全部完成且身份、版本校验通过后才替换有效结果。单个大页面或输出文件仍可能出现较高内存峰值，分批调度不构成固定内存上限。

运行中关闭自动推送会停止新领取；已领取且尚未获准发送的请求取消，已进入传输的请求允许完成，回执不会重新打开开关。人工推送保持独立。运行期间因页面生成而延后的计划仍会执行；进程启动前错过的历史计划不批量补发。更多执行边界与验证记录见[后台任务与内存优化](background-task-memory.md)。

`site` 区段不再需要：站点按根路径部署，访问地址使用代理保留的 Host、X-Forwarded-Proto（本机代理也支持 X-Scheme）；SEO、Sitemap、百度推送使用后台当前语言的网站根网址；主题使用后台 `web_tpl_theme`，缺省为 `default`；备份使用项目父目录下自动隔离的私有目录。旧 `site` 四字段和对应 CMS_BASE_PATH、CMS_BASE_URL、CMS_THEME、CMS_BACKUP_PATH 接受但忽略，`cms:config` 给出删除提示；未知字段仍报错。安装或配置写入会去掉旧 site 区段。CLI 未加载站点或未设置根网址时，只使用监听端口构造本机启动回退地址。

`build.embed_admin_assets` 默认 true，独立控制系统资源；YAML 中设置 false、环境变量 `CMS_BUILD_EMBED_ADMIN_ASSETS=false` 或 CLI `--embed-admin-assets=false` 可关闭。`build.embedded_resources` 默认 []，选择额外内嵌资源，空列表不影响系统资源开关。public 仅选择允许的 public 根文件；旧版列表中的系统资源路径兼容接受，不能覆盖独立开关。内置资源不从外置目录补齐；下次构建生效。
