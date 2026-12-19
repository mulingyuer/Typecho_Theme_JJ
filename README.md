# Typecho_Theme_JJ

Typecho 主题-《高仿掘金》

一个程序员风格的主题，为更好的文章阅读和知识分享而设计。喜欢的话可以点个 Star 支持一下；交流探讨可以在作者博客留言。

- 预览站点：[木灵鱼儿](https://www.mulingyuer.com)
- 使用指南：[主题使用指南（FAQ）](https://mulingyuer.github.io/Typecho_Theme_JJ/)
- Gitee 镜像：[Typecho_Theme_JJ](https://gitee.com/mulingyuer/Typecho_Theme_JJ)（方便国内用户访问）

## 主题预览

![主题截图](./faq/预览图.png)

## 运行与兼容说明

- **Typecho**：1.3.0
- **PHP**：8.2
- **数据库**：主题所有读写均通过 Typecho 官方查询构造器（DAL），不含任何主题层原生 SQL，因此与 Typecho 官方支持的三种数据库保持一致兼容：
  - MySQL（5.7 / 8.0）
  - PostgreSQL（16）
  - SQLite
  - 说明：Typecho 没有官方跨库迁移工具，切换数据库需要重装站点；主题设置保存在 Typecho 自身的 `typecho_options` 表中，不随站点文件迁移，换库或重装后需在「主题设置」重新配置。

## 安装

1. 下载发行版 [Typecho_Theme_JJ.zip](https://github.com/mulingyuer/Typecho_Theme_JJ/releases)，或把仓库 `dist/` 目录整体取出。
2. 解压/上传到 Typecho 的 `usr/themes/` 下。

> ⚠️ **主题目录名必须是 `Typecho_Theme_JJ`，不要改名。**
>
> 主题内部分静态资源（如版权、友链页背景图）使用编译期写死的路径前缀 `/usr/themes/Typecho_Theme_JJ`，改名后这些资源会 404。

安装后在 Typecho 后台「外观 → 主题」启用，再到「主题设置」按站点情况配置。

## 核心功能

### 页面与呈现

- 首页文章列表、文章页、独立页、分类 / 标签 / 作者 / 日期归档页、404、通知页（评论分页列表）和友链页。
- 掘金高保真 UI，响应式布局，含移动端目录树。
- 独立页同样支持文章主题切换。

### 文章与代码

- **24 个文章主题**（掘金、github、smartblue、cyanosis、v-green、vue-pro、arknights 等），可在「主题设置 → 默认文章和独立页主题」统一设置，也可在文章 / 独立页编辑页用自定义字段 `markdownTheme` 单独覆盖。
- **18 个代码高亮主题**（shiki 渲染，按需加载）：文章主题自带配套高亮，另有自定义字段 `highlightTheme` 可单独指定，默认保持「无」。
- 代码块支持**行号**与**一键复制**（含语言标签头）。
- Markdown 增强：数学公式（KaTeX）、Mermaid 图表（仅在正文包含对应语法时按需加载）、任务清单 / 待办列表，图片灯箱、懒加载、外链处理。
- 文章显示 **阅读时长**；目录树跟随阅读位置高亮并支持锚点定位。

### 列表与交互

- 文章列表支持**无限滚动**与**按钮翻页**切换，评论管理列表同步支持。
- **文章置顶**（填写文章 cid 列表）、**首页右侧推荐文章**（填写文章 cid 列表，最多 3 篇，不限制文章发布状态，仅支持文章类型）、**文章详情页右侧推荐文章**（单篇），均可在「主题设置」配置；推荐文章需要给对应文章配置缩略图字段（`thumb` 或 `titleImg`）。
- 搜索框支持**搜索历史**记录；可选接入 **DocSearch**（需自行申请 AppId / ApiKey / IndexName）。
- 列表与侧栏加载支持**骨架屏**占位，减少无限滚动 / 分页切换时的布局跳动。
- 文章工具条：点赞（Cookie 记录，最多 100 条）、评论区跳转、分享（微信扫码 / QQ / QQ 空间 / 新浪微博）、沉浸模式。
- 分类菜单高亮更准确，页脚可配置备案信息与联系地址。

### 评论

- 评论列表与表单，评论回复楼层最高支持 999 层。
- 内置**本地 B 站表情**面板，评论内容中的表情短链可渲染为图片。
- 支持 `[hide]...[/hide]` 回复可见短代码（未登录 / 未回复时显示占位提示）。
- 头像支持切换 Gravatar 源（Cravatar、WeAvatar、极客族、loli.net 等镜像或自定义前缀）。

### 主题配置与 SEO

- 后台「主题设置」可视化配置：head / body 自定义代码插入、备案信息、默认文章主题、翻页类型、头像源、版权声明、DocSearch、副标题与默认分享图等。
- **配置导出 / 导入**：主题设置页支持将当前配置导出为 JSON 备份文件；导入时只覆盖当前主题仍然存在的配置字段，未知字段会被忽略，导入完成后需点击「保存设置」才会写入数据库。迁移、换库或重新启用主题前可先导出，恢复后导入并保存。
- **主题更新提示**：仅主题设置页由管理员浏览器检查 GitHub 最新稳定 Release，发现新版本时在分类导航上方显示提示卡片（结果缓存 6 小时）；点击「查看更新」跳转对应 Release 页面，不会自动下载或覆盖主题文件，网络异常或限流时静默忽略，不影响配置保存。
- **自动支持**：标题 / 描述 / 关键词、canonical、统一 `@context + @graph` JSON-LD（WebSite、Organization/Person、WebPage、BlogPosting、BreadcrumbList、ItemList）、OG / Twitter 元数据、分页 `prev/next`、robots 索引策略（可按页面类型或独立页 slug 设置 `noindex`）、百度 / Google / Bing 站长验证、`robots.txt` 生成。
- **可选填写**：站点副标题、默认分享图与尺寸、页面语言、组织/个人名称与类型、Logo 与尺寸、官方主页 `sameAs`、作者公开名称 / 主页 / 头像 / 简介 / 社交主页；文章与独立页编辑页提供 `seo_title`、`seo_description`、`seo_keywords`、`seo_image`、`seo_canonical`（仅同站绝对 URL）、`seo_noindex`（内容级覆盖页面类型规则）、`seo_references`（可见参考资料区 + JSON-LD `citation`）。
- **索引策略**：搜索页、空结果归档、通知页、404 默认输出 `noindex,follow`；内容级 `seo_noindex` 优先于页面类型规则；`robots.txt` 只声明真实存在的 sitemap，且不会覆盖人工维护的文件。
- **自动文件刷新**：`robots.txt` 与 `llms.txt` 生成到站点根目录；仅在文件缺失、超过后台配置的刷新间隔（默认 6 小时，可选 1 / 6 / 12 / 24 小时）或站点地址、标题、描述、sitemap、noindex 等全局配置签名变化时重建，未过期请求不扫描内容。写入使用同目录临时文件原子替换，失败时保留最后一次有效文件；人工维护的文件不会被覆盖，关闭 `llms.txt` 只清理带自动生成标记的文件。
- **llms.txt**：默认开启，仅收录公开、无密码、可索引内容，按 `(created, cid)` 游标分批读取全部内容（无总量上限），内容过滤与页面 SEO 规则保持一致；它只负责内容发现，不改变 `robots.txt` 的访问许可语义。
- **回归检查**：`pnpm geo-check`（可配合 `GEO_BASE_URL`、`GEO_CHECK_INSECURE=1`、`GEO_CHECK_LLMS=1`、`GEO_CHECK_LLMS_FORBIDDEN` 或 `pnpm geo-check ./pages.json https://jj.test`）校验状态码、canonical、robots、llms.txt（严格 UTF-8、绝对链接、去重）、JSON-LD 与首屏 SSR 内容；页面清单的 `llms` 类型支持 `expectMinLinks` 做首尾与批次边界链接抽查。
- 文章版权声明支持自定义，配合所属插件可实现友链页样式编辑预览。

## 配套插件

推荐搭配掘金编辑器插件一起使用，可在编辑时预览文章主题、代码高亮效果，并支持友链页等特殊样式预览：

- [Typecho_Plugin_JJEditor](https://github.com/mulingyuer/Typecho_Plugin_JJEditor)

## 参与开发（可选）

本节面向需要重新构建主题源码的贡献者；普通安装用户直接使用上面的 zip 包即可。

### 环境要求

- **Node.js**：由根目录 [.node-version](.node-version) 定义（当前为 24），推荐用 [FNM](https://github.com/Schniz/fnm) 管理版本。
- **pnpm**：版本由 [package.json](package.json) 的 `packageManager` 字段锁定（当前 `pnpm@12.5.1`），可用 corepack 激活；依赖版本基准见 [pnpm-lock.yaml](pnpm-lock.yaml)。

### 目录结构

```
src/
├── pages/          # 页面单元：PHP 模板 + 页面 TS + SCSS
│   └── <name>/     # home → index.php，其余目录名即入口名
├── modules/        # 可复用模块：PHP 模板 + TS + SCSS 同目录
├── functions/      # PHP 助手：主题配置、SEO、评论、接口、公共函数
├── components/     # Vue 交互组件
├── store/ request/ api/ utils/   # 前端共享数据与请求层
└── styles/         # 全局 SCSS
public/             # 静态资源（原样拷贝到 dist/）
vite/plugin/         # 自研 Vite 插件（主题组装器）
scripts/            # 构建辅助脚本（版本号同步、zip 打包）
dist/               # 构建产物 = 完整 Typecho 主题
```

构建命令（与 [package.json](package.json) 脚本一致）：

```bash
pnpm install        # 安装依赖
pnpm dev            # 开发模式（vite watch 构建）
pnpm build          # 构建完整主题到 dist/
pnpm build-zip      # 将 dist/ 打包为 Typecho_Theme_JJ.zip
pnpm check          # lint + 格式检查
pnpm fix            # 自动修复 lint 与格式
pnpm update-version # 更新版本号（bumpp + 同步 home.php 的 @version）
pnpm release        # 发布：更新版本号 → 构建 → 打包 zip
```

> `dist/` 是面向安装的产物，`src/` 是源码；安装主题请直接使用 zip 包或 `dist/` 目录，无需在站点上做构建操作。

### 自动构建与发布

仓库通过 GitHub Actions 提供两类工作流，均复用上面的构建脚本，不额外维护第二套流程：

- **CI**（`.github/workflows/ci.yml`）：推送到 `main` / `Typecho1.3` 或发起 Pull Request 时运行 `pnpm check` 与 `pnpm build`，并校验 `dist/` 是否存在关键文件、是否残留 `VITE_*_TAGS` 占位符与乱码，同时把构建产物作为诊断制品上传。
- **Release**（`.github/workflows/release.yml`）：`main` 分支一旦有新的推送，就以 `package.json` 的版本号自动打包并发布——校验 `package.json#version` 与主题首页 `@version` 一致后执行 `pnpm check` → `pnpm build` → `pnpm build-zip`，校验 zip 结构，然后创建/更新 `v<版本>` 标签对应的 GitHub Release 并附带 `Typecho_Theme_JJ.zip`。

**维护者发布步骤（本地）**：只要把版本号提上去再推 `main` 即可，发版由工作流自动完成。

```bash
pnpm update-version   # 更新 package.json 并同步 home.php 的 @version
git commit -am "chore(版本更新): 更新主题版本号至x.y.z"
git push              # 推上 main 即触发 Release 工作流，自动发版
```

> 版本号不会被工作流改写；`v<版本>` 标签如不存在会自动创建并指向触发提交。若同名 Release Asset 已存在，工作流会失败而不覆盖。

## AI中转站

失业了，搭了国模转发站（暂定3折），非反接，速度快，高缓存，价格优惠，有需要的可以联系我QQ：1321968423

站点地址：[点击访问](https://ai.mulingyuer.com/)

![AI中转站](./faq/AI国模中转站01.jpg)

## 捐赠

开源并非易事，如果你喜欢这个项目，欢迎请作者喝杯咖啡。

| ![微信捐赠](./faq/donated_wx.jpg) | ![支付宝捐赠](./faq/donated_zfb.jpg) |
| --------------------------------- | ------------------------------------ |
