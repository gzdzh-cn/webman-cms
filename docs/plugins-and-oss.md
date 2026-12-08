# 已适配插件与阿里云 OSS

插件市场位于“系统管理”。仅超级管理员可搜索、添加、编辑、启停、删除本站配置。新增表示登记程序自带的插件；删除要求先禁用，只删除本站安装状态和配置，保留程序及文件。普通角色的旧插件授权不能绕过服务端超管检查。

## 操作与配置

首个插件为 `AliyunOss`，参考 `3071-20261008` 的 Bucket、Endpoint、域名和协议，重新实现于 `app/cms/extension`，不运行原版 PHP 或 vendor。没有插件包上传、联网市场、支付或原版安装脚本入口。

添加后默认禁用、HTTPS、保留本地副本。填写 AccessKey ID、Secret、Bucket 和公共 Endpoint（如 `oss-cn-guangzhou.aliyuncs.com`）；可选访问域名只能是域名，不能含协议、端口或路径。访问协议只影响返回 URL，连接 OSS 始终为验证证书的 HTTPS。密钥留空保留旧值，独立“清除”选项才能删除；读取只返回是否配置，不回显值。启用预检检查配置、官方 SDK 和扩展，不发真实云请求，真实 Bucket 的权限须受控联调。

预览旧配置仅读取当前库 `weapp` 表中单个 `AliyunOss.data` JSON，不执行反序列化，不访问其他库或文件。确认导入校验源摘要及本站 revision；导入保持禁用和保留本地副本，不继承旧启用/删除策略、不请求 OSS。重复导入被拒绝；损坏、重复记录需先核对。旧记录保留不改。

状态与配置使用数据库 `StateStore('extensions:v1')`，私有数据库备份须按凭据保护。清缓存、重启不丢失；每次上传重新读取，SDK 客户端按次创建。命名锁及单调 revision 防止并发覆盖和删除重加后的旧表单覆盖。

## 上传与失败语义

图片、普通文件和附件管理的业务上传复用原安全校验；图片先压缩、水印，再上传处理后的流。头像、站点图标、主题和系统资源保持本地方式。系统图标由设置页面提交固定 `purpose=site-icon`，只能处理合法图片，该参数不能指定路径或执行类。

随机 128 位对象名位于 `uploads/img|files/YYYYMMDD/`；官方 `alibabacloud/oss-v2` 锁定 `0.5.0`，按需加载，签名 V4、禁止覆盖、禁止重定向和代理，3 秒连接、30 秒总超时，不自动重试写请求。SDK 0.5.0 的 contentLength 构造参数与属性类型不一致，适配器构造后直接设置其公开 int 属性，不改 vendor。

OSS 明确成功后才保存一次附件记录。`storage_meta` 保存 provider、对象键、Bucket、Endpoint、配置 revision、SHA256 和本站相对路径，不含凭据。只有记录成功且关闭“保留本地副本”时才删除本次文件；路径、链接、inode、大小和摘要在提交和删除前复核。数据库保存失败、超时或结果未知保留本地文件并明确报错，不自动重试或删除远端对象；失败回执按白名单存入私有 StateStore。若回执数据库本身不可写，只记录固定无敏感信息的告警，需人工核对。

停用后不再领取新 OSS 上传，已领取但未发出的请求会再次核验 revision；已经发出的请求按领取快照完成，结果不改插件状态。配置变更不影响在途结果的地址、元信息或本地保留策略。已保存远端 URL 按原值展示，停用、删除或修改域名都不改写。删除附件只处理核实身份的本地副本及记录，不删除 OSS 对象；不扫描 Bucket、不迁移历史文件、不修改云权限。

## 适配契约

`Registry` 为固定代码清单。`Extension` 定义清单、默认配置、校验、脱敏读取、启用预检、停用和移除；`AttachmentStorage` 定义单次流上传。实现只放 `app/cms`；不创建根 weapp、动态类加载、目录发现或任意钩子。后续插件必须逐个审查、实现契约、登记并随 CMS 构建发布；不能把数据库标识当类名。扩展依赖通过 Composer 锁定，保持既有模板 AST、文件和代码执行边界。

后台接口统一 `/web-admin/plugin/`：GET `index/select/detail/legacypreview`，POST `add/save/enable/disable/delete/legacyimport`。全部强制超管；读响应 no-store；写入要求当前 Origin、CSRF、code、revision，save 的 config 为固定定义字段，legacyimport 另带 source_digest。返回沿用 `code/msg/data`，配置响应凭据仅有 `_configured` 布尔值。旧 install/uninstall/pay/login 等入口不登记。审计不记录提交正文。

## 升级与回退

先备份目标程序、资源、composer 锁文件及数据库，停止准确目标。仅在目标维护环境运行：

```sh
php webman cms:migrate --dry-run
php webman cms:migrate --apply
php webman cms:sync-menu --missing-only --apply
php webman cms:assets verify
```

迁移 `004_attachment_storage_metadata` 幂等添加 uploads.storage_meta，扩展 URL 为 varchar(2048)。菜单只补缺失规则，不重置现有菜单、角色或授权。全新安装也经过相同迁移。没有新增业务表或常驻 worker。Linux 产物随包包含 SDK 及许可证，外置资源须与同版清单一致，完整停启后生效。

回退前禁用插件、停止准确实例，成组恢复程序、Composer 锁定依赖及本批资源（含清单、输入和恢复清单）；保留数据库的附加列、附件 URL 和私有故障回执，不删除云对象或业务数据。只恢复旧代码会失去新上传能力，但历史远端 URL 保持原值。不得整库恢复以覆盖新业务写入。
