# 数据库结构与维护

## 表名与安装基线

新站安装时设置一个表前缀，默认 `wa_`，布局为 `unified-backend-v1`。以默认前缀为例，CMS 业务表是 `wa_archives`，后台管理表使用额外的 `backend_`，如 `wa_backend_admins`，持久状态表是 `wa_cms_state_records`。旧站继续按各自的 `CMS_DB_PREFIX` 和 `ADMIN_DB_PREFIX` 读取，例如 `ey_archives` 和 `wa_admins`。升级时沿用原布局，表前缀的解析见 [TableNames.php](../app/cms/database/TableNames.php)。

| 源码安装包中的 SQL | 表数 | 用途 |
| --- | ---: | --- |
| `install/database/cms-empty.sql` | 157 | CMS 兼容表及安装所需的配置、语言、模型等基础数据 |
| `install/database/webman-admin.sql` | 7 | 管理员、角色、权限节点、后台配置等管理表 |
| `install/database/cms-internal.sql` | 3 | 任务、发布记录、内容快照及其引用所用的持久状态表 |

以上是 Webman 空站基线，共 167 张。导入 EyouCMS 站点后，实际业务表和字段取决于原站结构与导入策略。备份和迁移时以目标站点的有效前缀与实际结构为准。

## 常用表速查

下表采用新站默认前缀。关联列用于说明应用如何查找数据。

| 功能 | 主要表 | 用途与关联 |
| --- | --- | --- |
| 栏目与内容 | `wa_arctype`、`wa_archives`、`wa_article_content`、`wa_product_content`、`wa_single_content` | `arctype.parent_id` 对应上级栏目的 `id`，`archives.typeid` 对应所属栏目的 `id`。文档标题、状态等保存在 `archives`，文章、产品和单页的正文扩展表通过 `aid` 关联 `archives.aid`。 |
| 模型与自定义字段 | `wa_channeltype`、`wa_channelfield`、`wa_channelfield_bind` | `archives.channel` 和 `arctype.current_channel` 指向 `channeltype.id`，`channelfield.channel_id` 对应所属模型。文档自定义字段按 `ifmain` 存入文档主表或对应的模型扩展表，栏目字段绑定见 `channelfield_bind`。 |
| TAG | `wa_tagindex`、`wa_taglist` | `tagindex` 保存标签定义，`taglist.tid` 指向 `tagindex.id`，`taglist.aid` 指向文档。 |
| 导航与广告 | `wa_nav_position`、`wa_nav_list`、`wa_ad_position`、`wa_ad` | 导航项通过 `position_id` 归属导航位置，广告通过 `ad.pid` 归属 `ad_position.id`。 |
| 表单与留言 | `wa_form`、`wa_guestbook_attribute`、`wa_guestbook`、`wa_guestbook_attr` | `form` 保存独立表单定义，其余三张表分别保存字段定义、提交记录和实际填写值。字段与提交的归属见下文。 |
| 多语言 | `wa_language`、`wa_language_pack`、`wa_config` | `language.mark` 是语言标识。词库、站点配置以及带 `lang` 的栏目和文档可据此区分语言。 |
| 附件 | `wa_uploads`、`wa_backend_uploads`、`wa_product_img`、`wa_download_file`、`wa_media_file` | CMS 和后台各有上传记录，分别通过 `image_url` 和 `url` 保存地址。产品图、下载和视频文件表通过 `aid` 关联文档。 |
| 账号与角色 | `wa_backend_admins`、`wa_backend_admin_roles`、`wa_backend_roles`、`wa_backend_rules` | 管理员表保存账号和密码哈希。关联表用 `admin_id`、`role_id` 绑定管理员和角色，角色的 `rules` 配置记录授权，权限节点由 `rules` 表定义。 |

排查正文时，先用文档的 `typeid` 找栏目，用 `channel` 找模型，再按模型的 `table` 确定对应的 `*_content` 扩展表。用同一个 `aid` 查扩展行，同时核对主表和栏目的 `lang`。字段定义可查[栏目模型](../app/cms/admin/model/Arctype.php)、[文档模型](../app/cms/admin/model/Archive.php)和[内容保存逻辑](../app/cms/service/ContentService.php)。

排查表单时，`form_type=1` 的 `typeid` 对应 `form.form_id`，`form_type=0` 的 `typeid` 对应留言栏目的 `arctype.id`。按 `form_type`、`typeid` 和 `lang` 查字段定义和提交记录，再用 `guestbook_attr.aid` 对应 `guestbook.aid`，用 `guestbook_attr.attr_id` 对应 `guestbook_attribute.attr_id`。保存逻辑见[表单服务](../app/cms/service/FormService.php)。

## 持久状态与备份范围

`wa_backend_options` 按 `name` 和 `value` 保存后台配置。其中 `cms_template_mode` 记录安装时的模板模式（`webman` 或 `eyou`），`cms_site_signature` 是本次安装的站点标识，用于核对生成任务和产物的归属。迁移同一站点时，这些配置应随数据库一起保留。`cms_state_records` 中 `site-theme` 范围的 `active` 保存运行时主题、各语言选择、语法和切换版本，`switch.*` 保存历史快照。备份和恢复需同时保留这些表和实际模板目录。

| 表 | 数据与键 |
| --- | --- |
| `wa_cms_state_records` | 以 `scope`、`name` 保存生成任务、发布记录和维护回执等状态，附带内容摘要。 |
| `wa_cms_state_objects` | 以 `sha256` 保存和去重生成内容的快照，如 HTML、XML 或 TXT。 |
| `wa_cms_state_object_refs` | 以 `scope`、`name` 保存快照引用，通过 `sha256` 读取对应内容。 |

字段定义见[持久状态建表代码](../app/cms/persistence/Schema.php)。备份已有站点时，按同一个时间点保留完整站点数据库、私有配置、本地附件目录 `uploads/`、主题目录 `template/` 和受管生成目录 `public/html/`。附件表保存文件地址和元数据，本地上传的文件字节在 `uploads/`。使用外部对象存储时，还需核对相应对象的备份。恢复生成页面时将 `public/html/` 与数据库里的发布记录配套恢复，并核对文件摘要和归属。

## 检查与维护

| 命令 | 用途 |
| --- | --- |
| `php webman cms:database-init --dry-run` | 需要可核验的安装基线和可连接的 MySQL。列出基线将使用的目标表名和已有同名冲突，只读检查。 |
| `php webman cms:migrate --dry-run` | 用于已有站。检查已知的增量迁移及缺失的持久状态表，无需原安装资料。 |

增量迁移定义见 [Migrations.php](../app/cms/database/Migrations.php)。执行写入前，按[安装预检](installation.md#安装预检与重装)、[数据库备份与恢复](deployment.md#数据库备份与恢复)或[已有站迁移](deployment.md#迁移已有站点与回退)中的对应流程核对目标与备份。
