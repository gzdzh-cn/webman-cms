# 安装与部署

## 源码运行

在仓库根目录使用 PHP CLI 8.2 或更高版本、Composer 和 MySQL。源码运行需要相应 PHP 扩展，使用 Composer 核对安装环境。

```sh
composer install --no-dev --prefer-dist
composer check-platform-reqs --no-dev
php start.php start
```

默认访问地址为 `http://127.0.0.1:8787/`，后台入口为 `/web-admin`。监听地址和 worker 数量由[部署配置](deployment-config-reference.md)控制。配置优先级、内嵌配置和二进制启动见[二进制构建与部署](binary-deployment.md)。

## 新站安装

使用带安装资料的源码包，访问 `/install` 完成环境检查、数据库预检和首次安装。需要导入示例数据、兼容 EyouCMS 或通过 CLI 安装时，按[安装说明](installation.md)选择模式并获取预检令牌。安装完成后收回运行账号对源码、配置文件及其父目录的写权限，按业务需要授予 `runtime/`、`uploads/` 和 `public/html/` 的访问权限。

## 旧站状态迁移与切换

1. 在应用外保存数据库一致备份、当前源码和私有配置、旧runtime持久状态、主题、上传与公开生成实体。保存记录数、业务标识和文件SHA清单；不要将备份放runtime或public。
2. 核对目标配置、现有 `.env`／进程覆盖项及前缀。在隔离副本预演以下命令，检查迁移范围、UI冲突及来源SHA。
3. 开发站切换时停止全部worker、定时器和其他数据库写入者；核验没有残留进程，再取最终备份与预演。
4. 应用增量结构、旧状态迁移并登记已有站，核对全部来源已导入、数据库记录／对象hash、公开文件以及未改变的账号和业务数据。
5. 验证新站后才删除旧路径、临时迁移来源及可重建runtime。保留外部回退资料，重启并复核前后台与生成状态。

```sh
php webman cms:migrate --dry-run
php webman cms:state-migrate --source=/absolute/private/legacy-runtime
# 以下仅在已停机并核验目标后执行
php webman cms:migrate --apply
php webman cms:state-migrate --source=/absolute/private/legacy-runtime --apply --register-installed
php webman cms:state-migrate --source=/absolute/private/legacy-runtime
```

`cms:state-migrate` 不删除源文件。相同来源重复执行跳过；已迁移来源字节变化会拒绝覆盖数据库。旧可视化文件独有值和冲突按原文件优先行为入库，差异及覆盖前值保留在数据库。源快照、manifest与对象不一致时停止，不以自动补文件掩盖问题。

## 停机清理缓存

**此流程只适用于已完成上述迁移的版本。** 旧部署应先完成状态迁移。

```sh
php start.php stop
# 确认全部 worker 及其他任务进程已停止
php webman cms:cache-clear --all
php start.php start
```

缓存清理命令只清理已登记缓存，`--all` 另清本站文件会话。工具检查本部署PID和遗留持久状态，但不能代替操作者确认所有外部进程停机。启动和首次访问幂等重建目录；需要重新登录，旧日志不恢复。数据库内任务、manifest、SHA对象、归属、可视化和限流状态保留；public/html、模板和附件不动，不要求重新生成静态页面。

## 主题、上传和代理

主题为`template/<theme>/pc|mobile`，数据库web_tpl_theme优先于CMS_THEME。迁移主题及皮肤原字节，不跨主题静默补页。上传实体固定为根目录 uploads，旧/upload、/uploads及/public别名由兼容层保留，不改数据库URL。迁移同名资源先核对SHA，不静默覆盖；不创建根目录upload或public/upload。

内置HTM在私有app/view/cms/system。模板源、PHP、配置、docs、安装SQL及runtime不可公开。公开生成HTML固定在public/html，URL的/html显示开关不改变实体目录，手机文件在__mobile。

受管HTML须回Webman检查状态、模式、设备、签名和hash。以下为全量代理示例，实际替换端口、TLS和部署前缀：

```nginx
location / {
    proxy_pass http://127.0.0.1:8787;
    proxy_set_header Host $http_host;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
}
```

不能用try_files直接输出受管HTML，也不承诺整站脱离Webman运行。备份和迁移应将数据库与公开实体保持一致；只复制public不能恢复发布归属和任务。外来、人工修改文件继续受hash保护。

## 回退与独立部署工具

切换前保留完整外部快照。需要回退时先停新worker及写入，按同一快照恢复原代码／配置、数据库、旧持久runtime和匹配public/html，再核对记录数与SHA并启动原版本；不要将旧runtime整体覆盖到仍运行的新版本。切换后若已产生新业务写入，先备份并评估差异，不能直接用旧库回滚丢失用户数据。

部署预检使用PHP命令，不访问数据库、不创建副本、不启动服务或占用端口：

```sh
php webman cms:deployment --check --json
```

它汇总统一配置校验、目录权限、PHP运行时和资源完整性检查。新安装、二进制及独立部署按[当前部署说明](binary-deployment.md)操作。
