# 主题配置页分类化实施计划

## 1. 目标

仅使用 **CSS + 原生 JavaScript** 优化 Typecho 主题配置页面：

- 保留 Typecho 原生的主题配置字段、表单提交、校验、错误提示和数据保存逻辑。
- 将当前一次性平铺的配置项拆成多个分类。
- 同一时刻默认只显示一个分类，用户通过左侧导航切换，不再一次展示全部表单。
- 桌面端使用左侧分类导航 + 右侧配置内容，移动端自动变成顶部横向分类导航 + 单列内容。
- 支持键盘操作、配置校验错误定位、刷新/保存后恢复上次分类。
- JavaScript 加载失败时，页面必须自动退回 Typecho 原生配置表单，所有字段仍可见、可保存。

## 2. 明确不做

本计划不包含以下工作：

- 不引入 Vue、Element Plus、其他前端组件库或 CSS UI 框架。
- 不开发 Typecho 插件。
- 不新增或修改配置字段名、默认值、读取方式或数据库结构。
- 不实现自定义请求、AJAX 保存或 `themeConfigHandle()`。
- 不覆盖 Typecho 后台核心页面，不复制或改写 `options-theme.php`。
- 不修改 Typecho 核心目录。
- 不使用自定义 PHP Form Element。
- 不手写 SQL。

PHP 只负责注册现有字段并输出本主题的 CSS/JS 资源标签；全部分类和页面布局交互由原生 CSS/JS 完成。

## 3. 当前实现和 Typecho 约束

主题配置字段位于 [src/functions/theme-config.php](src/functions/theme-config.php)。该文件的 `themeConfig($form)` 会通过 `addInput()` 注册字段。

Typecho 1.3 的实际渲染结构已经核对：

- 每个配置项最终输出为一个 `.typecho-option`。
- 每个输入控件使用原字段名作为 `name`。
- Typecho 最终会向同一个 `form` 追加保存按钮。
- 配置表单最终仍由 Typecho 原生提交保存。
- `Form::addItem()` 可以追加不参与表单值收集的 `Layout` 节点，适合输出资源标签。

分类脚本只移动已有 `.typecho-option` 节点，禁止删除、克隆或重新创建输入控件。移动后 DOM 内的字段名、值、校验规则和提交行为保持不变。

## 4. 最终文件改动

### 4.1 修改现有文件

修改 [src/functions/theme-config.php](src/functions/theme-config.php)：

1. 在 `themeConfig($form)` 中保留所有现有字段声明和 `addInput()`。
2. 为表单增加固定标记，例如：
   - `class`：`jj-theme-config`
   - `data-jj-theme-config`：`1`
3. 在所有配置字段注册完成后，通过 `Typecho\Widget\Helper\Layout` 添加：
   - `public/admin/theme-config.css` 的 `<link rel="stylesheet">`
   - `public/admin/theme-config.js` 的延迟 `<script src="..." defer></script>`
4. 资源地址使用 `Helper::options()->themeUrl` 拼接，不得硬编码站点根路径。已有工具函数 `themeResourceUrl()` 只面向当前主题资源上下文；如无必要，不为本任务修改它。
5. URL 在输出前进行 HTML 属性转义，避免主题 URL 中的 `&` 等字符破坏属性。
6. 资源节点不注册为输入项，不能使用 `addInput()`；只能使用 `$form->addItem()`。

### 4.2 新增静态资源

新增：

```text
public/
└── admin/
    ├── theme-config.css
    └── theme-config.js
```

这两个目录是 Vite 的 `public` 静态资源。执行构建后必须原样出现在：

```text
dist/admin/theme-config.css
dist/admin/theme-config.js
```

不为配置页新增 Vite 页面入口，不在 `src/pages` 中创建后台 SPA，不把配置页 JavaScript 打进前台入口。

## 5. 分类定义

当前 20 个字段全部必须被分类，分类 ID、标题、字段顺序如下。这个定义是 JavaScript 中唯一的分类清单，不在 PHP 中重复维护第二份。

| 分类 ID | 导航标题 | 包含字段（按此顺序渲染） |
| --- | --- | --- |
| `content-recommend` | 内容与推荐 | `stickyCidList`, `stickyCidTag`, `homeRecommendedArticleCidList`, `homeRecommendedArticleTag`, `articleRecommendedArticleCid`, `articleRecommendedArticleTag`, `defaultMarkdownTheme` |
| `pagination` | 翻页设置 | `paginationType`, `notificationPaginationType` |
| `avatar` | 头像设置 | `gravatarSource`, `gravatarSourceCustom` |
| `docsearch` | 站内搜索 | `isOpenDocSearch`, `docSearchAppId`, `docSearchApiKey`, `docSearchIndexName` |
| `site-info` | 站点信息 | `filing`, `address`, `customCopyright` |
| `custom-code` | 自定义代码 | `headInsertCode`, `bodyInsertCode` |

默认显示 `content-recommend`。

如果后续新增字段但忘记加入清单：

- 必须创建一个仅在存在未分类字段时显示的 `other` / “其他设置”分类。
- 未分类字段移入该分类，不能被隐藏、删除或遗漏。
- 可在开发环境输出一次 `console.warn`，列出未分类字段名。
- 生产页面不得弹窗提示。

## 6. JavaScript 实施步骤

所有逻辑写在 [public/admin/theme-config.js](public/admin/theme-config.js)，使用原生 DOM API 和普通 JavaScript，不依赖 Vue、jQuery 或第三方库。

### 6.1 初始化守卫

脚本应等待 `DOMContentLoaded` 后执行。初始化时依次检查：

1. 是否存在 `.jj-theme-config`。
2. 表单内是否存在 `.typecho-option`。
3. 是否存在 `.typecho-option-submit`。
4. 是否已经存在 `.jj-theme-config-shell`，避免重复初始化。

任一必需节点缺失时直接返回，保留 Typecho 原生页面，不抛异常。

### 6.2 读取并索引现有字段

遍历 `form.querySelectorAll('.typecho-option')`：

- 排除 `.typecho-option-submit`。
- 从节点内第一个带 `name` 的表单控件读取字段名。
- 使用 `Map` 保存 `fieldName -> .typecho-option`。
- 不依赖 `typecho-option-item-...-数字` 中的数字；该 ID 含 Typecho 自增后缀，不适合作为稳定选择器。
- 没有 `name` 的节点不要视为配置字段，也不要删除。

分类清单处理完后，剩余 `.typecho-option` 放入动态“其他设置”分类。

### 6.3 创建布局

在不改变 `form` 提交属性的前提下，在表单内部创建：

```text
.jj-theme-config-shell
├── .jj-theme-config-nav
│   └── button.jj-theme-config-tab（每个分类一个）
└── .jj-theme-config-main
    ├── section.jj-theme-config-panel（每个分类一个）
    │   └── 原有 .typecho-option 节点
    ├── section.jj-theme-config-panel（…）
    └── .jj-theme-config-actions
        └── 原有 .typecho-option-submit
```

要求：

1. 只使用 `appendChild()` 移动现有节点。
2. 将 shell 插到原表单内容的位置，保证其它隐藏字段或 Typecho 注入节点不丢失。
3. 每个分类导航按钮关联对应 `section` 的 ID。
4. 每个 panel 只包含属于该分类的字段。
5. 原始保存按钮移动到 `.jj-theme-config-actions`，始终位于所有分类的公共操作区。

为包裹表单的 Typecho 容器增加 `.jj-theme-config-column` 类，使它从默认窄列扩宽。只修改这个已识别页面的容器，不修改全局后台网格样式。

### 6.4 切换分类

实现 `activateGroup(groupId, options)`：

1. 目标分类不存在时回退到第一个分类。
2. 只给当前 panel 显示；其他 panel 使用 `hidden` 属性。
3. 只给当前 tab 设置 `aria-selected="true"` 和 `tabIndex=0`。
4. 其余 tab 设置 `aria-selected="false"` 和 `tabIndex=-1`。
5. 将当前分类 ID 保存到 `sessionStorage`。
6. 可将 URL hash 同步为 `#jj-theme-config-{groupId}`，但不让页面滚动。
7. 切换分类时不要修改表单字段值。

键盘支持：

- `ArrowLeft` / `ArrowRight`：切换上一个/下一个分类。
- `ArrowUp` / `ArrowDown`：桌面纵向导航中也切换分类。
- `Home` / `End`：切换首个/末个分类。
- 切换后把焦点移动到新 tab。

### 6.5 初始分类

初始化时按以下优先级选择：

1. 当前页面 hash 对应的分类。
2. `sessionStorage` 中保存的分类。
3. 第一个定义的分类。

若 Typecho 校验失败并重新加载页面，应优先定位包含 `.message.error` 的分类，再应用上述优先级。错误分类必须可见，并将焦点移到第一个错误控件或其字段容器。

### 6.6 增强完成时机

只有在以下操作全部成功后，才给 `form` 添加 `.jj-theme-config-enhanced`：

1. shell、导航、所有 panel 和保存区创建完成。
2. 当前所有已索引字段至少成功移动一次。
3. 初始分类已确定并显示。

CSS 只能在 `.jj-theme-config-enhanced` 下隐藏非活动 panel 或应用增强布局。这样任意 JS 构建步骤失败时，原始表单仍可见。

不允许先隐藏字段、后构造布局。

## 7. 头像源联动

“头像设置”分类中的 `gravatarSourceCustom` 仅在 `gravatarSource` 选择 `custom` 时显示。

实现要求：

- 监听 `gravatarSource` 的 `change`。
- 非 `custom` 时隐藏 `gravatarSourceCustom` 对应的 `.typecho-option`。
- 隐藏使用 `hidden`，不禁用输入控件，确保当前值仍随原生表单提交。
- 页面初始化时按当前已保存值执行一次。
- 当分类本身被隐藏时，联动状态不得被重置。

该联动是额外体验优化，不改变现有配置保存语义。

## 8. CSS 实施步骤

所有样式写在 [public/admin/theme-config.css](public/admin/theme-config.css)，并严格限制在以下作用域：

- `.jj-theme-config-column`
- `.jj-theme-config`
- `.jj-theme-config-shell`
- `.jj-theme-config-nav`
- `.jj-theme-config-main`
- `.jj-theme-config-panel`
- `.jj-theme-config-actions`
- `.jj-theme-config-tab`

禁止使用未加作用域的 `form`、`label`、`input`、`button`、`ul`、`li` 等全局选择器，防止影响 Typecho 其他后台页面。

### 8.1 桌面布局

宽屏采用：

- shell：CSS Grid。
- 导航宽度：220px–240px。
- 导航 `position: sticky`，顶部保留 Typecho 后台头部适当间距。
- 内容区最小宽度为 0，避免 textarea 导致横向溢出。
- panel 使用浅色卡片背景、边框、圆角和适当内边距。
- 分类按钮有默认、悬停、聚焦和当前态。
- 保存按钮区跨内容区域底部，可使用 `position: sticky`，但不得遮挡任何输入或错误消息。

### 8.2 平板和移动端

断点应基于配置区可用宽度，不固定写设备型号。

建议断点：

- `960px`：缩窄导航列，适度减小间距。
- `720px`：shell 改为单列；导航改成顶部横向滚动列表。
- `480px`：panel 内边距缩小，输入控件宽度为 100%，保存按钮铺满可用宽度。

移动端导航要求：

- 可横向滚动。
- 当前 tab 滚动到可见位置。
- 不折断分类标题。
- 不覆盖保存按钮和底部版权区。

### 8.3 表单控件

仅在配置页作用域内优化现有 Typecho 控件：

- Text、Select、Textarea 使用一致宽度和高度。
- Textarea 支持垂直缩放。
- Radio 仍保留 Typecho 原生结构。
- `.description` 与 `.message.error` 保持可读性，错误消息不得被隐藏。
- 保存按钮保留 Typecho 的 `btn primary` 类和提交语义。

### 8.4 无增强降级

增强前不得隐藏 `.typecho-option`。

所有关键布局/隐藏规则必须以 `.jj-theme-config-enhanced` 开头，例如：

```css
.jj-theme-config-enhanced .jj-theme-config-panel[hidden] {
    display: none;
}
```

因此 CSS 可加载但 JS 未成功运行时，原始表单仍完整显示。

## 9. PHP 资源挂载实施要点

在 [src/functions/theme-config.php](src/functions/theme-config.php) 中输出资源时：

1. 保留全部现有 `addInput()`，只在现有字段之后追加资源节点。
2. 使用 `Layout('link', ...)`，`rel="stylesheet"`，并设置正确的闭合方式。
3. 使用 `Layout('script', ...)`，强制输出开始和结束标签，不要输出自闭合 `<script />`。
4. 使用 `defer` 或 `DOMContentLoaded`，确保 Typecho 后追加的保存按钮也已经存在。
5. 不把 CSS/JS 写进某个字段的 `description`。
6. 不改变 `form` 的 `action`、`method` 和 `enctype`。
7. 不创建额外隐藏配置字段，否则 Typecho 会把它纳入主题设置值并写入数据库。

资源标签应有可识别类名或 data 属性，便于排查，但脚本不能依赖资源标签顺序之外的偶然 DOM 结构。

## 10. 建议实施顺序

按以下顺序逐项完成并提交，避免布局工作掩盖字段保存回归：

1. 在 PHP 中为表单增加标记并挂载静态 CSS/JS。
2. 运行构建，确认两个静态资源进入 `dist/admin/`。
3. 先实现 JavaScript 的字段索引、shell 和分类移动。
4. 验证所有 20 个字段仍然存在、每个字段只出现一次。
5. 实现单分类显示、切换、hash/sessionStorage 恢复。
6. 实现错误分类定位和键盘导航。
7. 实现头像源条件显示。
8. 最后补桌面、平板、移动端 CSS。
9. 做降级测试、保存测试和 PHP/CSS/JS 验证。

## 11. 验收标准

### 11.1 字段完整性

- 当前 20 个配置字段全部只能出现一次。
- 未分类字段自动进入“其他设置”。
- 分类切换后字段的 `name`、值、输入类型和顺序不变。
- 保存按钮仅有一个，且仍由 Typecho 原生表单提交。
- 隐藏分类和隐藏的自定义头像字段值仍会随保存提交。

### 11.2 交互

- 初始只显示一个分类。
- 点击任何导航项只切换对应内容，不刷新页面。
- 刷新后优先恢复 URL 中或 sessionStorage 中的分类。
- 保存后重新回到保存前分类。
- `gravatarSource=custom` 时显示自定义头像前缀；其它值时隐藏。
- 校验错误发生时自动打开包含错误的分类。
- 键盘可完成所有分类切换。

### 11.3 响应式

至少验证以下可用宽度：

- 1440px：左侧纵向导航。
- 1024px：左侧纵向导航且内容无溢出。
- 768px：按实现断点切换布局，内容可完整操作。
- 375px：顶部横向导航、字段与保存按钮单列，不出现页面级横向滚动。

测试时还要检查浏览器 200% 缩放。

### 11.4 降级和兼容

- 禁用 JavaScript 后，所有原始配置项仍完整平铺并可保存。
- `theme-config.css` 404 时，仅失去美化，不影响分类脚本和表单保存；若脚本依赖 CSS，则必须修正。
- `theme-config.js` 404 时，不得只显示部分字段。
- 浏览器控制台无未捕获异常。
- Typecho 1.3.0 + PHP 8.2 下可渲染和保存。
- 不影响后台其它页面、前台页面和其它主题。
- 不增加数据库查询、接口请求或页面数据提交。

## 12. 验证命令

在仓库根目录执行：

```bash
pnpm check
pnpm build
```

项目已知 `pnpm build` 可能返回非零状态，应同时检查以下产物是否真实生成且内容正确：

```text
dist/functions/theme-config.php
dist/admin/theme-config.css
dist/admin/theme-config.js
```

PHP 语法检查必须在 Typecho 容器中运行：

```bash
docker run --rm -v "<repo>:/work" -w /work joyqi/typecho:1.3.0-php8.2-apache sh -c "php -l src/functions/theme-config.php"
docker run --rm -v "<repo>:/work" -w /work joyqi/typecho:1.3.0-php8.2-apache sh -c "php -l dist/functions/theme-config.php"
```

UTF-8 检查由构建流程自动执行；不得出现 U+FFFD 或“锟”。

## 13. 手工回归测试

使用 SQLite 环境完成页面级测试即可覆盖本任务的前端行为；本任务不修改数据库逻辑，无需重复实现三套数据库专项测试。

1. 启动 SQLite Docker 环境并打开后台主题设置页。
2. 逐个分类检查所有字段、标题和说明。
3. 每个字段填写独特值并保存，保存后重新进入配置页检查值。
4. 修改分类后保存，确认保存后恢复该分类。
5. 文本框、文本域、Select、Radio 各测试一次。
6. `gravatarSource` 遍历预设值和 `custom`，确认联动正确。
7. 通过浏览器开发者工具给一个字段制造 Typecho 校验错误，或使用仓库现有验证场景，确认错误分类自动打开。
8. 使用键盘 Tab、方向键、Home、End 完成导航。
9. 验证 1440px、1024px、768px、375px 和 200% 缩放。
10. 禁用 JavaScript 后刷新，确认 20 个字段全部可见并可保存。
11. 打开文章、评论、前台首页和后台其他设置页，确认样式未污染。

## 14. 完成定义

同时满足以下条件才算完成：

- 计划中的两个静态资源已添加。
- `theme-config.php` 只增加资源挂载和表单标记，没有改变任何字段定义或保存行为。
- 当前配置项全部分类，默认只显示一个分类。
- 保存、校验、错误回显、分类恢复、键盘操作和响应式布局均通过。
- JavaScript 失败时完整退回原生表单。
- `pnpm check`、构建产物检查和 PHP `php -l` 通过。
- 没有新增依赖、插件、原生 SQL、前台资源耦合或 Typecho 核心修改。
