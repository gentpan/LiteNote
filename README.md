# LiteNote

**兼容 PHP 8.5 / 8.6 与 SQLite 的轻量自托管个人发布系统。**

一套代码，覆盖博客、短动态、音乐分享、X 卡片、评论与 RSS。生产环境无需 Composer，推荐直接使用 FrankenPHP；后台功能完整，适合个人站点长期维护与二次开发。

[在线演示](https://litenote.io) · [问题反馈](https://github.com/gentpan/LiteNote/issues)

![PHP](https://img.shields.io/badge/PHP-8.5%20%7C%208.6-777BB4?logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-3-003B57?logo=sqlite&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)
![Version](https://img.shields.io/badge/version-1.1.0-0052D9)

---

## 为什么选择 LiteNote

| 特点 | 说明 |
|------|------|
| **部署简单** | 单文件 SQLite，无 MySQL/Redis 依赖；内置安全的 FrankenPHP 配置 |
| **生产零 Composer** | 核心代码自包含，服务器不必安装 `vendor/` |
| **后台完整** | 文章、页面、分类、评论、音乐、友链、附件、主题、插件、设置一应俱全 |
| **数据与源码分离** | `runtime/`、`uploads/` 本地保留，Git 只跟踪代码 |
| **可扩展** | 主题系统 + 插件钩子，自带 X 卡片插件示例 |
| **安全基线** | Passkey（WebAuthn）、CSRF、限流、凭据加密、生产强制 `APP_KEY` |

---

## 功能概览

### 内容与发布

- **文章** — Markdown 正文、分类、封面、Slug、草稿/发布、置顶/推荐、AI 摘要
- **短动态（滔客）** — 图文、位置、天气、音乐关联、点赞、评论
- **自定义页面** — 短链接导航、归档、全文搜索（FTS5）、`llms.txt`
- **X 卡片** — 服务端抓取并缓存推文，前台直接渲染

### 媒体与互动

- **音乐** — 本地/线上导入、封面、歌词、播放页、歌曲评论
- **评论** — AJAX 提交、审核、验证码、嵌套回复、Gravatar、IP 归属地
- **读者墙** — 评论者展示与排序
- **RSS** — `/rss.xml` 标准订阅

### 后台与集成

- **动态同步** — GitHub、Spotify、网易云、NeoDB、Bilibili 等活动流
- **邮件** — SendFlare / SMTP，找回密码与评论通知
- **Telegram** — 说说发布 Webhook
- **附件** — 本地存储 / S3、CDN、定时备份 CLI
- **登录** — 密码 + Passkey；邮箱找回密码

### 主题

内置 **ember**、**kami** 两套前台主题，支持深色模式、响应式布局。

---

## 技术栈

| 层级 | 选型 |
|------|------|
| 运行时 | PHP 8.5 / 8.6 |
| Web 服务 | FrankenPHP（推荐）· Apache 2.4（需启用 `.htaccess`） |
| 数据库 | SQLite 3（WAL + FTS5 全文搜索） |
| 架构 | 自研 MVC · 路由 · 中间件 · 服务层 |
| 模板 | 编译型模板引擎 |
| 前端 | 原生 CSS + Vanilla JS（esbuild 压缩 `.min` 资源） |
| 测试 | PHPUnit · GitHub Actions CI |

---

## 快速开始

### 环境要求

- PHP **8.5 或 8.6**（8.6 正式版发布前仅建议用于兼容性测试）
- 扩展：**pdo**、**pdo_sqlite**、**sqlite3**（必需）
- **FTS5**（推荐，全文搜索；缺失时降级为 LIKE）
- **GD**（推荐，验证码与图片处理）
- FrankenPHP（推荐），或能严格执行本仓库访问规则的 Web 服务器

### 本地运行

```bash
git clone https://github.com/gentpan/LiteNote.git
cd LiteNote
cp .env.example .env
# 编辑 .env：至少设置 APP_KEY（32 字符以上随机字符串）

php -S 127.0.0.1:5555 index.php
```

浏览器访问 `http://127.0.0.1:5555`，后台入口 `/admin`。

首次部署会从种子库复制默认数据，并为管理员生成随机的一次性初始密码。凭据仅写入 `runtime/storage/.initial-admin-password`（权限应为 `0600`），**不存在 `admin123` 之类的固定默认密码**。从含有旧版已知默认密码的版本升级时，系统只会自动轮换该已知默认账号，并使旧后台会话失效；已经由用户设置的密码绝不会被自动改动。管理员首次成功登录后系统会自动删除该凭据文件；随后请立即修改密码并绑定 Passkey。

### 生产部署：FrankenPHP（推荐）

仓库中的 [`Caddyfile`](Caddyfile) 是可直接使用的安全配置，不是宽泛的静态目录示例。它只公开明确列出的 CSS、JavaScript、图片、字体与上传格式；`.env`、`.git/`、`runtime/`、源码、直接 PHP 路径以及异常编码路径都会在进入 PHP 前返回 `404`。

```bash
# 1. 构建并上传代码；更新时始终保留 .env、runtime/ 与 uploads/
npm install && npm run deploy:assets

# 2. 首次部署时创建生产配置；更新时绝不覆盖已有 .env
test -e .env || cp .env.example .env
# 至少设置 APP_URL、随机 APP_KEY、APP_DEBUG=false
# 可用 `openssl rand -hex 32` 生成 APP_KEY；不要把真实 .env 提交到 Git
chmod 600 .env

# 3. 只给运行时目录写权限（服务用户按实际安装调整）
chown -R frankenphp:frankenphp runtime uploads

# 4. 部署前拒绝公开目录中的符号链接（防止链接指向私有文件）
./scripts/check-public-tree-symlinks.sh /srv/litenote

# 5. 校验配置；环境变量同时决定域名和项目根目录
LITENOTE_ADDRESS=www.example.com LITENOTE_ROOT=/srv/litenote \
  frankenphp validate --config /srv/litenote/Caddyfile

LITENOTE_ADDRESS=www.example.com LITENOTE_ROOT=/srv/litenote \
  frankenphp run --config /srv/litenote/Caddyfile
```

把上述环境变量写入 systemd 服务后，访问规则只需安装一次，并不需要每次发布手动隐藏数据文件。代码更新后执行配置校验并平滑重载即可。如果机器使用集中式 `/etc/frankenphp/Caddyfile`，应复制或 `import` 仓库配置中的同等路由；仅更新 Git 仓库不会自动修改外部服务配置。

> [!WARNING]
> 不要在项目根目录使用裸 `php_server`、裸 `file_server`，也不要添加“真实文件一律直接返回”的规则。这些便捷配置会让 `.env`、SQLite、日志、导入数据和一次性管理员凭据可被公网下载。本项目使用 FrankenPHP 的低层 `php` 处理器，只有内部重写后的 `/index.php` 与 `/admin/index.php` 可以执行。

若前面还有 CDN 或反向代理，可在 `.env` 配置 `TRUSTED_PROXIES`。代理层可以额外拦截敏感路径，但不能替代源站规则。

### Apache 2.4

Apache 部署使用仓库根目录的 [`.htaccess`](.htaccess) 和 `uploads/.htaccess`。虚拟主机必须已经正确配置 PHP-FPM/FastCGI 或受支持的 PHP handler；只有 Apache 而没有 PHP handler 会把 `index.php` 当文本返回，造成源码泄露。除此之外还必须启用 `mod_rewrite`、`mod_authz_core`、`mod_headers`，并明确允许覆盖规则：

```apache
DocumentRoot /srv/litenote

<Directory /srv/litenote>
    AllowOverride All
    Options -Indexes -MultiViews
    Require all granted
</Directory>
```

LiteNote 当前没有独立的 `public/` 目录，因此必须把 `/srv/litenote` 设为专用站点根目录，并严格加载随仓库提供的访问规则；不能把它放在一个会绕过 `.htaccess` 的通用静态目录中。若不能确认 PHP handler 与 `AllowOverride` 都正确生效，请直接使用推荐的 FrankenPHP；不要上线 Apache 配置。

### 上线后验证

每台新服务器、Web 服务配置变更以及反向代理变更后，运行：

```bash
./scripts/check-deployment-security.sh https://www.example.com /srv/litenote
```

脚本会先确认公开目录中没有可逃逸站点根目录的符号链接，再检查主页与公开资源的状态、Content-Type 和正文特征（并明确检查没有返回 `<?php` 源码），同时验证 `.env`、Git 元数据、SQLite、初始管理员凭据、源码、直接 PHP 路径和编码绕过均返回 `4xx`。把符号链接检查加入 systemd 的 `ExecStartPre` 或部署脚本后，它会在每次启动/发布时自动执行，无需用户手工逐文件判断。如果检查失败，不要上线。

---

## 目录结构

```text
LiteNote/
├── index.php          # 前台入口
├── admin/             # 后台页面与静态资源
├── core/              # 框架、控制器、模型、服务、路由
├── themes/            # 前台主题（ember / kami）
├── plugins/           # 插件（含 X 卡片）
├── scripts/           # 资源构建、备份 CLI
├── tests/             # PHPUnit 测试
├── uploads/           # 用户上传（git 忽略内容，保留 .htaccess）
├── runtime/           # SQLite、缓存、日志、文章 Markdown
├── config.php         # 应用配置
└── .env.example       # 环境变量模板
```

---

## 配置说明

复制 `.env.example` 为 `.env`，常用变量：

| 变量 | 用途 |
|------|------|
| `APP_URL` | 站点 URL |
| `APP_KEY` | 加密密钥（生产必填，≥32 字符） |
| `APP_DEBUG` | 调试模式；生产务必 `false` |
| `TRUSTED_PROXIES` | 可信反向代理 IP，逗号分隔 |
| `ACTIVITY_API_TOKEN` | Activity API Bearer 鉴权（可选） |
| `DEEPSEEK_*` / `OPENAI_*` | AI 文章摘要 |
| `X_BEARER_TOKEN` | X 卡片官方 API（可选） |
| `SENDFLARE_*` / `SMTP_*` | 邮件发送 |
| `TELEGRAM_*` | Telegram 说说发布 |

完整列表见 [`.env.example`](.env.example)。

---

## 开发与 CI

生产不依赖 PHPUnit；本地开发与 CI 需要：

```bash
composer install          # PHPUnit
npm install
npm run build:assets      # 压缩 themes/、admin/assets/、plugins/ 资源
composer test             # 运行测试，并把弃用提示视为失败
```

- `npm run deploy:assets` — 构建后删除已有 `.min` 对应的源文件（生产裁剪）
- `php scripts/backup.php` — 按设置执行数据库/文件备份（可挂 cron）

推送至 `main` 分支会触发 GitHub Actions：PHP 8.5 / 8.6 语法检查与 PHPUnit，以及资源构建校验。

---

## 插件与主题

**插件** — 在 `plugins/` 下放置 `plugin.json`，后台启用后自动注册路由、菜单与 Activity 适配器。参考 `plugins/x/`（X 卡片）。

**主题** — 在 `themes/` 下新增目录与 `theme.json`，后台切换即可。模板语法见现有 `ember` / `kami` 主题。

---

## 安全提示

- 生产环境必须设置强随机 `APP_KEY`
- 系统没有固定默认管理员密码；首次成功登录会自动删除一次性凭据文件，随后立即轮换密码并绑定 Passkey
- 使用仓库提供的安全 `Caddyfile`，或确保 Apache 确实加载 `.htaccess`；应用代码本身无法阻止配置错误的静态服务器读取磁盘文件
- `.env`、`runtime/`、`uploads/` 必须在代码更新时原地保留，且不得进入 Git、发布包或公开备份目录
- 部署或代理配置变更后运行 `scripts/check-deployment-security.sh`
- OAuth / S3 等敏感凭据使用 `APP_KEY` 加密存储
- 公开 Activity API 默认可读但剥离 `metadata`；需要保护时设置 `ACTIVITY_API_TOKEN`
- 上传目录使用扩展名白名单，Apache 下另有 `.htaccess` 禁止脚本处理器与双扩展脚本名

---

## 开源协议

[MIT](LICENSE)

---

<p align="center">
  如果 LiteNote 对你有帮助，欢迎 Star ⭐
</p>
