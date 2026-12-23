# Artancien Demo — 8081（Blocksy + WooCommerce）

本目录是一个完整的 WordPress 7.2 实例源码目录（Git 管理），用于与 `C:\www\wp-8082`（Ollie + WooCommerce）做建站效果对比。80 端口实例与本实例互不影响。

## 技术栈与访问

- WordPress 7.2（en_US）、WooCommerce 11.4.1、Blocksy 2.1.66（父主题激活，未修改其源码）
- PHP 8.3.38、MariaDB 10.11.14（独立库 `wordpress_8081`）
- 首页：http://localhost:8081/
- 后台：http://localhost:8081/wp-admin/
- 管理员账号密码与数据库密码：`C:\www\secrets\wp-8081-credentials.txt`（已限制 NTFS 权限）

## 已构建的演示数据

- 商品（价格币种 USD）：4 个商品（1 个变体商品 MagSnap 含 Graphite / Pearl / Blush 三个颜色变体，价格均为 $39.99；3 个简单商品 $29.99 / $24.99 / $59.99），均含库存、分类、图库。
- 媒体：16 张本地程序生成的演示图（产品图、场景图、Hero 图、文章封面），源文件在 `.demo/assets/`。
- 内容：Home（设为静态首页）、Shop、Blog（文章列表）、About、Contact，以及 3 篇带封面图的英文博客文章。
- 本地测试支付：启用了 COD 网关并改名显示为 `Test payment (no charge)`，不产生真实扣款；默认访客国家 US（仅预览布局默认值，未填写企业地址或税务资料）。
- 合规与测试标记：无虚构评论/评分/折扣；`blog_public=0` 禁止收录；页面底部有预览声明条（由 `wp-content/mu-plugins/artancien-preview-notice.php` 输出）。WooCommerce 11 新站默认开启的 Coming Soon 已关闭（`woocommerce_coming_soon=no`）。

## 目录与版本控制约定

- Git 忽略：`wp-config.php`（含数据库密码）、`.htaccess`、升级临时目录、日志。
- 跟踪：WordPress 核心、WooCommerce 插件、主题源码、上传的图片、演示脚本与说明。
- `.demo/`：
  - `generate_assets.py`：用 PIL 重新生成全部演示图（`python .demo/generate_assets.py .demo/assets`）。
  - `assets/`：生成的演示图原图。
  - `seed.php`：幂等种子脚本（通过 WP-CLI 重放数据与配置：`php C:\www\bin\wp-cli.phar --path="C:\www\wp-8081" eval-file "C:\www\wp-8081\.demo\seed.php"`）。
  - `custom.css`：自定义 CSS 源文件（同步写入 WordPress `custom_css` 并绑定 `custom_css_post_id`）。

## 回退 / 溯源

数据库备份保存在仓库外的 `C:\www\backups\wp-8081\`（不会提交进 Git，目录已设访问权限）：

| 标签 / 阶段 | 代码标签 | 对应数据库备份 | 状态 |
|---|---|---|---|
| 安装主题插件前基线 | `baseline-before-themes` | `baseline-before-themes.sql` | 纯 WordPress 7.2 |
| 安装主题与插件后 | `after-theme-plugin` | `after-theme-plugin.sql` | Blocksy + WooCommerce 已启用，尚未导入演示数据 |
| 完整演示站（当前） | `demo-v1` | `demo-v1.sql` | 含全部商品、图片、文章、页面与自定义设置，0 测试订单 |

常用命令（PowerShell）：

```powershell
# 查看提交历史与标签
git -C C:\www\wp-8081 log --oneline
git -C C:\www\wp-8081 tag -l

# 仅回退某个版本的部分文件（不碰 wp-config.php）
git -C C:\www\wp-8081 checkout after-theme-plugin -- wp-content/themes

# 彻底回到某个标签的代码快照（会丢弃工作区未提交改动）
git -C C:\www\wp-8081 reset --hard demo-v1

# 连同数据库一起完整恢复（需输入密码：数据库密码见 C:\www\secrets\db-credentials.txt）
# 先执行 stop.bat 暂停实例，恢复后再执行 start.bat
& "C:\Program Files\MariaDB 10.11\bin\mysql.exe" -u root -p -h 127.0.0.1 -P 3306 wordpress_8081 -e "source C:/www/backups/wp-8081/demo-v1.sql"
git -C C:\www\wp-8081 checkout demo-v1
```

> 注意：回退数据库到更早阶段时，媒体库附件记录以数据库为准；如果恢复到 `baseline-before-themes`，建议先运行 `git clean -fd wp-content/uploads` 清理后续上传文件（执行前请确认不需要保留新增图片）。
