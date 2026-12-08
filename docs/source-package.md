# 源码包与资源恢复

二进制交付规则见[二进制构建与部署](binary-deployment.md)。全新源码安装包必须包含与版本匹配的基线，运行站备份需要保留匹配的私有配置和安装状态。

## 全新安装包与运行站备份

新站安装先写 `install/install.lock`，再立即把根 `install` 改名为 `install_<12位小写字母>`；这是站点资料封存，不是新安装包入口。原 EyouCMS 的20位混合随机后缀与本项目12位小写后缀是保留差异。私有 `config/cms-installer-archive.json` 记录确切目标和完整 SHA，保存在 runtime 外；旧 journal 已固定的归档不补入 lock、不改清单。

制作**全新安装包**须使用独立打包目录。源码包仍需独立制作；部署目录的去敏工具只向标准输出提供无凭据配置模板，不会读取、写入或识别目标目录：

1. 将源码和必要运行资源放入打包副本；原项目 `.git`、凭据、安装锁及归档保持原位。需要从已封存资料恢复安装包时，依据私有记录精确定位并核验完整 SHA/大小及目录清单，复制到打包副本的标准 `install/`，并对复制结果再次完整核验。不得扫描相似名称猜测来源，也不能改名运行站的目录。
2. 新包的安装界面以同版 `app/cms/install/view/index.html` 为维护真源。核验并复制安装资料后，仅在新包内以该文件覆盖 `install/index.html`，记录两者相同 SHA；不得修改源站封存页或重算源归档记录。新包带 `install/index.html` 及 `install/database/cms-empty.sql`、`cms-internal.sql`、`webman-admin.sql` 三份可信基线，随配套源码核验。原始 `eyoucms-1.7.7.sql` 若作为历史资料保留则保持原字节，但不是空站安装输入，也不能替代用户上传的原站 SQL。归档已删除时从可信同版安装包补齐，不能用运行站数据库导出替代空站基线。
3. 完成上述完整核验后，仅删除**打包副本**的 `install/install.lock`（若存在），从副本排除源站 `.env`、`config/cms-installed.json`、`config/cms-installing*`、`config/cms-install-handoff*`、`config/cms-install-history/`、`config/cms-installer-archive.json`、`config/.cms-install-env.lock`、runtime、临时安装凭据与站点专用私密资料。若提供环境示例，仅保留无密码、无现有站数据库绑定的示例配置。包内不带原站随机归档目录。
4. 在项目外新建私有打包副本，使用下述工具生成无凭据的完整 `database.php` 模板，再由操作员仅复制到已核验的打包副本；命令输出重定向不可指向运行站或其链接。模板是同版固定配置，并不保留站点对受管块外的定制；需要的通用定制须在副本单独审查后应用，禁止带入凭据。工具不判断目标是不是活动站，因此目标归属由操作员确认。

   ```sh
   php app/cms/maintenance/deployment/sanitize_package_config.php > /private/staging/database.php
   php -l /private/staging/database.php
   # 核对打包副本路径及其非链接后，复制模板到该副本的 config/database.php
   ```

   核验受管块为空、源站文件摘要未变化，且包内不含 `.env`、数据库凭据、密钥文件或项目外私有资料。示例配置不得包含站点凭据，调试和 SQL 日志应关闭。不要在日志或终端输出数据库真值。
5. 在独立库验证 Webman 空站／示例、EyouCMS 上传 SQL 仅结构／含数据四种组合；首次访问进入 `/install/index.php`，`/install` 与 `/install/` 别名可用，成功后先写锁再封存并重启。重装另用隔离数据核对同前缀、不同前缀和部分冲突：完整预检失败时不删除，提交时重新核对完整表名、结构与数据指纹，清单外旧表不变。制作安装包或验证不授权替用户在真实站点提交重装。

标准 `install` 不存在或普通 `install.lock` 存在时，安装入口直接关闭，无须数据库标记，也不连接数据库。标准目录无锁时进入环境、上传、预检与可信续装流程，允许按明确冲突清单重装已有数据库。数据库不可用、SQL 无效或冲突指纹变化时不得进入删除阶段。打包过程仍绝不可删除、修改、注入锁或改名源站归档；主动重装与制作新包是两项不同操作。

运行站备份或同站点迁移保留匹配的数据库、私有安装状态和环境配置，不能套用新包的去锁步骤。封存中断后先用 `php webman cms:install --seal --check` 检查，再用 `--seal` 恢复同一目标；不要重复导入数据库。

普通 `cms:migrate` 升级使用 `app/cms/database`，不依赖原 install 或随机归档。归档可删除，私有记录保留；`cms:database-init` 维护和独立部署中如需基线，仅接受记录匹配的完整资料。独立部署工具允许安装资料缺省，但执行需要重建基线数据库的演练仍须具备基线，不能将“目录可选”解读成已验证所有无资料重建场景。

## 当前资源清单与外部包

当前可维护源码为 `app/cms/resources/asset-build-inputs.tar.gz`，PHP原字节构建。format=2恢复清单为 `app/cms/resources/source-package-assets.json.gz`，绑定配套资源包完整SHA与逐文件身份；不再使用旧xz输入、外部压缩器或包管理器。

现行系统资源实体根为 `app/cms/resources/admin-assets`（URL `/admin-assets/...`）；系统公共资源在 `common`，私有资源仍在CMS私有目录。保留旧URL，恢复绝不创建 `template/_shared`。维护命令见[系统资源维护](resource-maintenance.md)。历史包和清单仅用于相应旧版成组回退，不与当前版本混用。

## 恢复公共资源

在项目根使用 PHP 8.2+，先预检再应用：

```sh
php webman cms:assets restore --archive /absolute/release/resource-assets.tar.gz
php webman cms:assets restore --archive /absolute/release/resource-assets.tar.gz --apply
php webman cms:assets verify
```

恢复先验证整包、成员表、每个文件SHA及输出冲突，再发布缺失文件；没有配套资源包时可从完整的同版源码运行 `cms:assets pack` 制作。详细命令和安全边界见 [资源维护](resource-maintenance.md)。不授权重导数据库、重置账号或恢复整份runtime。
## 旧状态接入新架构

旧源码包的runtime保存过任务、manifest、内容对象、归属和可视化文件，必须在新架构使用`cms:state-migrate --source=<旧runtime绝对路径>`预演、停机应用并核验，再清理旧状态。**不要将整份外部runtime复制回新运行站。**

状态迁移将任务与快照等写入三张 CMS 持久化表，可视化写入 `ui_config`；当前安装状态不创建或依赖数据库安装标记表，维护收尾使用本地私有记录、文件锁及实际业务结构核验。公开HTML仍需与迁移状态保持同一快照，固定在public/html。迁移完成后的runtime可停机整删、启动重建，管理员只保留数据库哈希、不恢复local-admin.json，不恢复旧PID、会话或日志。完整步骤和回退在[部署](deployment.md)。
