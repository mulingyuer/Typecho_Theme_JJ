# 评论模块优化方案

> 状态：阶段 2-5 已实施，审查发现的问题已修复；MySQL 8.0 已完成真实页面验证，PostgreSQL/SQLite 容器分别受限于无评论测试数据与未创建通知独立页
>
> 涉及模块：[src/modules/comment/](src/modules/comment/)
>
> 涉及复用模块：[src/modules/home/recent-comments/](src/modules/home/recent-comments/)
>
> 涉及页面：[src/pages/notification/](src/pages/notification/)
>
> 涉及公共函数：[src/functions/comment.php](src/functions/comment.php)、[src/functions/api.php](src/functions/api.php)、[src/functions/utils.php](src/functions/utils.php)
>
> 核心约束：不新增数据库表、不手写原生 SQL、不引入第三方 PHP 依赖、不破坏 Typecho 1.3 官方评论规则

## 可行性评审结论

结论：**计划总体可行，属于分阶段重构而非大规模重写；但批量查询、楼中楼渲染和前端资源隔离部分需先按下列修订后实施。**

1. P0 表情替换、通知摘要转义、属性统一转义均可直接实施。
2. 楼中楼不能只清理函数内容；当前子容器位于 `</li>` 之后，应先修正为合法的 `<li> ... <div class="comment-children">...</div></li>`，再做关联回复优化。
3. `get_comment_at()` 不能同时承诺“只查询当前页父评论”与“保留官方递归模板”：当前回调逐条调用且没有稳定的 Widget 当前页预收集接口。首版应按文章 CID 一次缓存已审核评论映射，消除 N+1；如需严格限定当前页，必须先验证官方 Widget 可稳定提供的数据接口，禁止依赖私有属性复刻分页。
4. 通知页文章读取需要新增返回 `cid => 文章信息` 的批量接口，并一次性迁移现有唯一调用点；保留 `getIdPosts($id)` 仅作兼容单条入口。文章与独立页用一次 `IN` 查询读取后在 PHP 中按 CID 决策优先级，不能先查文章、失败再查页面还声称只有一次查询。
5. Typecho 内容 Widget 计算 permalink/path 依赖完整内容记录，不能为了“只取少量字段”只查 `cid/title`，否则可能破坏魔术字段。
6. `faceReplace.ts` 必须与 `emojiData` 的选择器策略解耦。当前 `emojiData` 同时携带 `ImageEmojiStrategy`，会把 SimpleBar 等选择器依赖带入首页和通知页入口；只测量产物不够，应在阶段 1 建立轻量图片表情索引模块。
   > 已完成：阶段 4 新建 [emojiMap.ts](src/modules/comment/emoji/emojiMap.ts) 提供轻量索引，`faceReplace` 不再依赖选择器策略，首页/通知页入口未引入 SimpleBar/LazyImg。
7. 静态 `import "@/modules/comment"` 无法避免评论关闭页面下载评论模块代码；DOM 不存在时不初始化只是运行时快速退出。若把“评论关闭时不加载资源”纳入验收，必须改为确认表单/容器存在后再动态导入，否则应将验收改为“不初始化”而非“不加载”。
8. 所有直接来自变量的文本和属性使用 UTF-8 `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`；已经由 Typecho 官方输出方法转义/过滤的 HTML 不应二次转义，否则会改变现有渲染。
9. `pnpm build` 当前仓库规范允许已知非零 exit code，但验收必须同时检查产物、乱码和资源占位符；不要仅以进程退出码判断通过。

## 一、原始诉求

优化主题评论模块，覆盖以下完整链路：

1. 评论表单的渲染、登录状态、用户信息记忆、头像预览与回复状态。
2. 评论列表的官方分页、楼中楼、待审状态、关联回复与访问链接。
3. 评论表情的选择、插入、文本节点替换、图片懒加载与跨模块复用。
4. 首页最近评论与独立通知页中评论内容的一致展示和表情处理。
5. 在优化性能的同时修复已确认或高风险 bug，不改变用户可见布局的前提下提升稳定性。

本方案只解决评论相关逻辑，不重做评论模块视觉风格，不新增后台配置项，不把评论数据同步到前端全局状态。

## 二、现状与问题

评论入口位于 [src/modules/comment/comment.php](src/modules/comment/comment.php)，分别加载表单、列表和表情。

| 类别       | 文件                                                                        | 现状                                                                                 | 问题与优化方向                                                                                         |
| ---------- | --------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------ |
| 表单入口   | [comment-form.php](src/modules/comment/comment-form/comment-form.php)       | 使用 Typecho 官方 `respondId()`、`commentUrl()`、`remember()` 和评论 Widget          | 保留官方 API，补充服务端字段校验、属性转义、自动补全、提交态和无 JavaScript 回退                       |
| 回复表单   | [comment-form.php](src/modules/comment/comment-form/comment-form.php)       | 使用 `$comments->cancelReply()` 插入取消按钮                                         | 回复关闭、表单移动和取消回复应复用 Typecho 官方 DOM；前端只负责视觉焦点，不自行拼接回复路由            |
| 头像预览   | [comment-form/index.ts](src/modules/comment/comment-form/index.ts)          | 邮箱输入后经过 300ms 防抖生成 Gravatar                                               | 改用原生 email validity、空值与无效邮箱回退；保留可取消的 300ms 防抖，不重复绑定且不覆盖登录用户头像   |
| 文本框焦点 | [comment-form/index.ts](src/modules/comment/comment-form/index.ts)          | 点击容器和 textarea 时添加 `focused`，点击其他区域移除                               | 限定到每个评论表单实例，补充组合输入、光标恢复和提交后的状态清理                                       |
| 列表入口   | [comment-list.php](src/modules/comment/comment-list/comment-list.php)       | 已使用评论 Widget 和通用分页组件                                                     | 保持官方分页和楼中楼边界，补充空列表、等待审核、分页参数和异常容器处理                                 |
| 楼中楼模板 | [list-template.php](src/modules/comment/comment-list/list-template.php)     | 使用 `$comments->threadedComments()`                                                 | 保留官方递归结构，修正嵌套闭合、`@` 关联和多次渲染时的重复函数声明风险                                 |
| 关联回复   | [comment.php](src/functions/comment.php)                                    | `get_comment_at()` 每条评论查询父评论，再按需再查作者                                | 首版按当前文章一次查询并缓存 `coid -> parent/author`；模板只读请求级映射，禁止逐条往返                 |
| 评论内容   | [comment.php](src/functions/comment.php)                                    | `remove_comment_p()` 对全文正则移除首尾 p 标签                                       | 仅识别整个内容就是单个 `p` 包裹时移除首尾标签，启用 `s`/UTF-8 安全边界；不使用通用贪心匹配破坏内部段落 |
| 通知页分页 | [api.php](src/functions/api.php)                                            | 使用 `Typecho_Db` 构造器，查询最多取 pageSize+1 条                                   | 保持三库兼容，统一数值字段类型和总页计算，避免模板重复查询                                             |
| 通知页内容 | [list.php](src/pages/notification/components/list.php)                      | 每条评论调用 `getIdPosts()` 查询所属文章，正文使用 `strip_tags()` 后截断但未统一转义 | 一次查询当前页全部 CID，生成 CID 映射，并统一转义文本与属性                                            |
| 最近评论   | [recent-comments.php](src/modules/home/recent-comments/recent-comments.php) | 使用 `Widget_Comments_Recent` 输出摘要和头像                                         | 保持官方 Widget，复用评论表情、链接和文本截断规则，避免模板重复实现                                    |
| 表情入口   | [emoji/index.ts](src/modules/comment/emoji/index.ts)                        | 构建表情头部和面板，绑定浮动定位和 textarea 插入                                     | 增加实例作用域、面板可访问性、无评论页面时快速退出和动态重建保护                                       |
| 表情替换   | [faceReplace.ts](src/modules/comment/emoji/faceReplace.ts)                  | 对 `dom.innerHTML` 使用 `\[(.*?)\]` 全局替换                                         | 这是已确认的高风险实现：可能破坏标签属性、HTML 实体、代码片段和用户文本；改为文本节点扫描              |
| 表情缓存   | [faceReplace.ts](src/modules/comment/emoji/faceReplace.ts)                  | 首次匹配时过滤所有表情分类并逐项 `find()`                                            | 使用不含 UI 策略依赖的轻量数据索引，在模块加载时建立一次 `key -> EmojiImageItem` 映射                  |
| 图片策略   | [imageEmoji.ts](src/modules/comment/emoji/strategies/imageEmoji.ts)         | 使用占位图、`LazyImg` 和 SimpleBar 渲染表情                                          | 保持懒加载，改为安全 DOM 属性和键盘可操作项；检查重复实例和资源释放                                    |
| 重复替换   | 评论页、最近评论、通知页均可能调用表情替换                                  | 缺少已处理标记；分页追加后可能重复处理相同节点                                       | 为 Text 节点添加内部处理标记；追加节点仍精确扫描，禁止用“容器已处理”跳过未来子节点                     |

## 三、目标与边界

本方案保留现有评论模块视觉结构，只做必要的语义、稳定性和性能优化。

- 评论表单继续使用 Typecho 官方 `Widget_Comments_Archive`、评论 URL、记忆字段和回复 API。
- 评论列表继续使用 `$comments->listComments()` 和 `$comments->threadedComments()`，不重写楼中楼递归。
- 评论分页继续遵循后台“评论分页”“倒序/正序”“评论数量”“评论/所有类型”等设置。
- 所有数据库查询继续使用 `Typecho_Db` 构造器，由 DAL 自动适配 MySQL、PostgreSQL 和 SQLite。
- 禁止在模板和公共函数中拼接原生 SQL、表名前缀或数据库专属函数。
- `$archive->fields` 不属于本模块主链路；若评论所属文章需要读取自定义字段，统一走 [src/functions/utils.php](src/functions/utils.php) 的 `parseFields()`。
- 不新增评论缓存表、不缓存用户隐私字段、不引入前端评论接口或第三方 PHP 评论依赖。
- 禁止把邮箱、评论内容、作者信息、管理地址写入全局 JS 或可手工篡改的公开配置。

## 四、目录结构与落点

首阶段先生成或确认目录结构，再逐模块实现：

```text
src/modules/comment/
├── comment.php
├── index.ts
├── style.scss
├── emoji.php
├── comment-form/
│   ├── comment-form.php
│   ├── index.ts
│   └── style.scss
├── comment-list/
│   ├── comment-list.php
│   ├── list-template.php
│   ├── index.ts
│   └── style.scss
└── emoji/
    ├── index.ts
    ├── faceReplace.ts
    ├── abstract.strategy.ts
    ├── types.ts
    ├── style.scss
    ├── data/
    │   ├── index.ts
    │   ├── yellowFace.ts
    │   ├── yanWen.ts
    │   ├── hotWord.ts
    │   └── bTv.ts
    └── strategies/
        ├── imageEmoji.ts
        └── textEmoji.ts
```

建议首版新增但不强制新增公共子目录；如果三个子模块都需要复用同一逻辑，再考虑共享文件：

```text
src/modules/comment/emoji/
├── faceReplace.ts          # 文本节点表情替换与节点标记
└── emojiMap.ts             # 可选：表情 key 索引与缓存，只有多个调用点使用时抽取
```

禁止为仅被单处调用的逻辑继续拆出方法或文件。优先修改现有文件，不为了封装而封装。

## 五、评论表单优化

### 5.1 服务端渲染

[comment-form.php](src/modules/comment/comment-form/comment-form.php) 保持下列 Typecho 标准：

```php
<?php $this->comments()->to($comments); ?>
<div id="<?php $this->respondId(); ?>" class="comment-form-wrap">
  <form class="comment-form" method="post" action="<?php $this->commentUrl(); ?>" id="comment-form">
```

实现要求：

1. 保留登录用户不输出作者、邮箱、网址输入框的现有行为。
2. 未登录用户继续使用 `remember('author')`、`remember('mail')` 和 `remember('url')`。
3. 直接输出的动态标题、placeholder、cookie 记忆值和头像地址统一使用 UTF-8 HTML 转义；Typecho 官方输出方法已处理的内容不要再次转义。
4. 不使用后台未配置邮箱时强制 `required`；保留 `commentsRequireMail` 与 `commentsRequireURL` 官方配置。
5. 登录用户头像继续走官方 Gravatar/user API；未登录用户先读取记忆邮箱，再回退主题默认头像。
6. `textarea` 的可见 placeholder 简化为清晰的评论提示，不能重复“有效的内容”。
7. 回复表单仍由 `$comments->cancelReply()` 生成取消控件，不手写 `?replyTo` 路径或页面路由。
8. 评论提交按钮在无效表单时保持可见；不依赖前端禁用状态造成用户无法发现必填项。
9. `htmlspecialchars()` 统一传入 `ENT_QUOTES` 和 `UTF-8`，并保持输出类型为字符串，避免对未定义值产生非预期类型警告。

### 5.2 前端实例与头像预览

评论表单前端只负责实例内交互：

- 页面存在评论表单时才创建 `CommentAvatar` 和 `CommentTextarea` 实例。
- 不另造“伪完整”邮箱正则。首版使用输入框 `validity.typeMismatch`/`validity.valid` 结合 `value.trim()`；只有 Typecho 需要与 HTML5 email 语义不同时再增加明确规则。
- 邮箱为空、格式无效或输入期间取消防抖时，恢复当前用户或默认头像，不设置空 `src`。
- 登录用户不绑定邮箱输入预览。
- 防抖只负责更新头像，不重复绑定 `input` 事件。
- 每个实例应公开 `destroy()`，保存原始头像地址并使用 `AbortController` 或同引用的 `removeEventListener` 清理；debounce 必须支持取消，否则实例销毁后定时器仍可更新旧 DOM。
- 不缓存其他访客邮箱，也不把邮箱写入 `localStorage` 或全局变量。

头像尺寸与加载：

- 默认头像和预览头像设置明确宽高，保留现有圆形视觉。
- 非首屏头像可使用浏览器原生 `loading="lazy"`；首条评论表单头像可由首屏展示决定是否 eager。
- `decode="async"` 或 `decoding="async"` 应用于图片，具体属性值以浏览器标准拼写为准。
- 加载失败保留默认头像或隐藏破图；首版不发起无限重试。

### 5.3 textarea 与提交体验

- 点击组合容器只使该实例获得 `focused`，不能影响页面中的第二个、重复渲染的表单。
- 组合容器内所有子控件可触发焦点，但拖选、表情选择和按钮点击不能意外移除 focused。
- 插入表情后调用 `setSelectionRange()` 将光标恢复到插入文本之后，派发一次可观察的 `input` 事件（如现有增强逻辑依赖），再聚焦 textarea。
- 选区存在时替换选中文本；无选区时在光标处插入。
- 多次插入、中文输入法输入和组合输入不应破坏光标或覆盖用户未提交内容。
- 提交前保留浏览器原生 required、email 和 url 校验，不单独重复校验后拦截合法提交。
- 提交事件通过原生校验后才设置一次性提交锁；锁住提交按钮但不禁用 textarea 或取消回复。正常提交会导航刷新；`pageshow`/恢复可见页面时必须清除锁和禁用态，失败留在当前页时恢复控件。
- 表单因 Typecho 返回错误刷新时保留可见信息，不自行清空作者、邮箱或评论文本。

## 六、评论列表与楼中楼优化

### 6.1 官方 Widget 与分页

[comment-list.php](src/modules/comment/comment-list/comment-list.php) 保持：

```php
<?php $this->comments()->to($comments); ?>
<?php $comments->listComments(); ?>
```

分页参数继续传评论 Widget：

```php
renderPagination($this, array(
    'type' => 'button',
    'navWidget' => $comments,
));
```

实现约束：

1. 不因主题模板读取评论数量而绕过 Widget 的分页限制。
2. 评论倒序和正序配置由 Typecho Widget 决定，不在模板中反转字符串或直接改数据库排序。
3. 不手写 SQL 计算总页数；页面跳转、评论所在页和通知页独立分页分别复用现有公共函数。
4. 评论为空时只显示现有空状态，不输出无效的分页容器。
5. pending/approved 状态边界沿用 Widget 和当前登录用户权限，不裸输出任意状态。

### 6.2 楼中楼模板

[list-template.php](src/modules/comment/comment-list/list-template.php) 的递归结构保持现有 HTML：

- 顶级评论类名：`comment-parent`
- 子级评论类名：`comment-child`
- 评论作者类名按文章作者和普通用户区分。
- 递归评论继续放在 `<div class="comment-children">` 中，由页面现有样式控制缩进。

优化要求：

1. 使用规范的 `<li>` + 子容器结构；`.comment-children` 必须位于其父 `<li>` 内，结束标签为 `...children...</div></li>`。不新增第二套评论 DOM 模型。
2. 继续从 `coid`、`parent`、`authorId`、`ownerId` 和 `status` 读取类型，不根据邮箱或昵称猜测作者身份。
3. 子评论的回复链接继续由 `$comments->reply()` 官方生成，不拼接自定义路由。
4. 评论时间保留 `<time datetime="...">` 和现有 `timeFormatting()`。
5. 浏览器与系统文本继续从 `agent` 安全解析，异常 UA 不影响评论正文。
6. 作者、网址等变量统一转义；评论正文沿用 Typecho Widget 过滤后的安全 HTML，不做二次 HTML 转义，也不在模板中再次开放标签。
7. `threadedComments()` 通过受保护的函数声明或明确只包含一次的公共模板定义，防止模板重复加载时同名函数导致致命错误。

### 6.3 关联回复与 N+1

首版目标是消除评论模板中的重复点查，同时不复制 Widget 私有分页实现：

1. 列表模板把 `$comments->parent` 直接传给关联函数，避免通过当前 COID 再查询 parent。
2. 首次需要关联回复时，按当前文章 CID、`status = approved` 一次读取 `coid/author/parent/cid/status`，建立请求级 `coid -> author` 静态映射；后续所有楼中楼节点只查映射。
3. 不查询全表，且不得复刻或读取 Widget 私有分页状态。若文章超大导致单次映射成本实测不可接受，再另行设计；不得把“逐条回退”保留为默认路径。
4. 可接受 parent 为 `0` 的评论直接返回，父评论未过审、已删除或无作者时不生成 `@` 链接。
5. 输出 `@作者` 时，文本和链接锚点分别使用明确转义；锚点只接受 `intval($parent)`。
6. 若批量查询失败，明确记录/暴露错误或仅省略关联显示，不吞错也不退化为 N+1 查询。

公共函数只保留最小职责：

- `get_comment_at()` 可保留为兼容入口，但内部优先读取批量映射。
- `remove_comment_p()` 保留为小型模板辅助函数，不重复移动到 utils/comment 文件之外。
- 新公共函数若确有两个以上模块复用，放入 [src/functions/comment.php](src/functions/comment.php) 或 [src/functions/utils.php](src/functions/utils.php)，禁止跨文件重复声明。

## 七、评论表情优化

### 7.1 已确认 bug：innerHTML 正则替换

[faceReplace.ts](src/modules/comment/emoji/faceReplace.ts) 当前直接读取和写入 `dom.innerHTML`，存在以下问题：

- 正则会匹配 HTML 标签属性中的方括号和中括号文本。
- 正则可能破坏链接地址、图片属性和用户内容中的 `<`/`>`。
- 重复调用会再次扫描已替换的 `<img>`，虽然大多不会匹配，但会重复处理或破坏未来属性。
- 用户评论的文本、代码片段、链接和实体都被当作原始 HTML 处理。
- 替换后会丢失原 DOM 节点、事件引用和部分浏览器解析结果。

首版必须改为文本节点替换：

1. 使用 `TreeWalker`（`NodeFilter.SHOW_TEXT`）遍历容器。
2. TreeWalker 的 accept 逻辑排除 `<a>` 的 `href/title` 等本来就不属于文本节点的属性，并排除 `<code>`、`<pre>`、`script`、`style`、`textarea` 及已有 `.jj-emoji-img` 祖先。
3. 只处理文本节点，不读取或重写容器的 `innerHTML`。
4. 使用受控正则匹配完整表情 key，不在普通文本中匹配未闭合方括号。
5. 未匹配或未知表情保持原始文本节点不变。
6. 匹配到图片表情时创建 `<img>` 节点，不拼接字符串 HTML。
7. 图片元素至少包含安全赋值的 `src`、可读 `alt="[key]"`、`loading="lazy"`、`decoding="async"` 与固定类名；`width/height` 仅在确定对应分类的稳定尺寸后设置，不凭空写属性。
8. 表情替换只作用于评论文本和其直接文本节点，不替换用户链接 URL、按钮 title、data 属性或页面控制属性。

```ts
const replacements = new Map<string, EmojiImageItem>();
```

表情 key 映射应在模块初始化时从独立的轻量图片数据入口建立一次：

- 不从包含 Strategy、SimpleBar 和 LazyImg 的 `emojiData` 选择器配置构建索引；轻量数据只依赖 `YellowFace`、`HotWord`、`BTv` 与类型。
- 不使用 `find()` 做线性查询，不重复过滤整个数据数组。
- 构建映射时检测 key 重复；采用首次定义，并在开发环境对重复项输出明确警告，不静默覆盖。
- `hidden` 项是否可展示由现有数据逻辑统一决定，不在替换阶段随意添加新配置。

### 7.2 重复处理与动态节点

- 文本节点设置 `WeakSet<Text>`；不要用容器级 WeakSet 跳过整个未来可能追加子节点的容器。
- 已处理文本节点不重复替换；已处理过的选择器图片由固定类名在 TreeWalker 过滤。
- 后续原地修改同一 Text 节点的场景使用 `WeakMap<Text, string>` 记录内容快照；内容变化时允许重新处理。
- 分页追加新节点时只扫描追加的项，不从头扫描整个通知页。
- 评论 Widget 局部更新后只扫描更新区域，不重复初始化整个页面。
- 类或属性标记不是持久用户配置，不写入模板、数据库或 URL。
- 页面销毁或动态重建时 WeakSet 会随 DOM 生命周期释放，不引入全局强引用缓存。

### 7.3 选择面板与插入

[emoji/index.ts](src/modules/comment/emoji/index.ts) 首版保持现有四项能力：

- 分类头部渲染。
- 图片表情懒加载。
- 文字表情插入。
- Floating UI 定位。

优化要求：

1. 页面没有 `.emoji` 或 `.comment-form-textarea` 时立即退出，不全局绑定无用事件。
2. 使用实例作用域保存 textarea、button、picker 和 arrow，不使用重复 `document.querySelector()` 绑定第两个表单。
3. PHP 生成唯一 picker id；按钮改为语义化 `<button type="button">`，面板打开和关闭时同步 `aria-expanded`、`aria-controls` 和 `aria-haspopup`。
4. Escape 键关闭面板；点击其他区域关闭面板；面板内点击不冒泡触发文档关闭逻辑。
5. 表情头部使用可访问的按钮语义，非空文本表情使用可读名称，图片表情图标保留 alt。
6. 面板切换分类时不改变正文选区；插入后恢复正文光标。
7. 定位异步完成后检查节点是否仍挂载，避免旧实例更新已移除 DOM。
8. 过渡结束监听使用一次性监听或 Promise 完成状态，重复打开不叠加监听器。

### 7.4 图片与滚动性能

- 图片表情继续使用懒加载，但不在评论中加载未显示分类的图片。
- 分类切换时只切换 transform，不重新渲染表情数据。
- 策略实例由 Emoji 保存；`destroy()` 调用每个实例的 SimpleBar `unMount()` 和 LazyImg/监听器清理，不能只丢弃 JS 引用。
- 不给表情面板中的每张图片绑定独立复杂监听器；继续使用一个委托监听。
- 表情数据的文本和图片资源都由主题构建产物提供，不新增首屏网络请求。
- 评论列表、最近评论和通知页只导入轻量图片索引及替换器；表情选择器的分类策略、SimpleBar、LazyImg 仅进入包含评论表单的入口。阶段 1 先用构建产物模块图验证该边界，再实施。

## 八、最近评论优化

[recent-comments.php](src/modules/home/recent-comments/recent-comments.php) 使用官方 `Widget_Comments_Recent`：

```php
<?php $this->widget('Widget_Comments_Recent', 'pageSize=6')->to($comments); ?>
<?php while ($comments->next()) : ?>
```

优化要求：

1. 保持每页最多 6 条评论，不在模板中追加第二次评论查询。
2. 优先复用评论链接、作者、摘要和表情替换规则，不复制一套独立 HTML 处理逻辑。
3. 摘要由 `$comments->excerpt(120)` 或统一文本摘要函数生成；若得到的是官方已处理 HTML 保持其安全语义，若得到纯文本则作为文本转义后输出，禁止混用两种类型。
4. 作者动态值统一转义，可见文本和 `title` 属性使用相同来源但不得裸输出。
5. 评论头像使用固定尺寸，图片加载失败只影响头像，不影响文字和链接。
6. 管理评论入口继续只在已登录用户可见。
7. 表情替换只作用于可见 `.recent-comments-list` 容器，不改写正文里的链接、时间或文章标题。
8. 骨架屏关闭逻辑保留；先完成首屏表情替换，再关闭骨架，避免首次渲染时先闪出未替换文本。

## 九、通知页优化

### 9.1 分页查询

[getPagedComments()](src/functions/api.php) 保持数据库和分页约束：

1. 使用 `table.comments.status = 'approved'`。
2. 忽略作者评论时保留 `ownerId <> authorId` 的官方语义。
3. 排序统一使用 `Typecho_Db::SORT_DESC` 或类型常量，不拼接排序字符串。
4. offset 使用 `(page - 1) * pageSize`，limit 使用 `pageSize + 1`。
5. 数值字段统一转换为 `intval()`，屏蔽 MySQL、PostgreSQL 和 SQLite 的不同取回类型。
6. 不为每页新增单独的 COUNT 查询；首版继续使用多取一条探测下一页。
7. 最终页、空页和超出最大页码不返回不存在的评论项。

### 9.2 所属文章批量读取

[getIdPosts()](src/functions/comment.php) 当前会在通知页循环中按评论所属文章查询；首版新增 `getPostsByCids(array $cids)`，返回 `cid => ['title', 'permalink', 'path']`：

1. 收集当前页唯一、正整数的 `cid` 列表；空列表直接返回空映射。
2. 使用一次 Typecho 构造器查询：`status = 'publish'` 且 `type IN ('post', 'page')` 且 `cid IN (...)`。
3. 同一 CID 若出现异常的 post/page 重复记录，在 PHP 中明确令 `post` 优先，不允许遍历顺序决定覆盖结果。
4. 内容 Widget 计算 permalink/path 需要完整内容记录，不能只查询 `cid/title`，否则可能破坏魔术方法。
5. 用 Widget 的魔术方法获取 permalink/path，不手工拼接域名或文章路由。
6. 通知模板先拿到映射，再循环评论；不得在循环中调用旧的 `getIdPosts()`。
7. `getIdPosts()` 仅保留兼容包装，或确认无其他调用后删除，不保留两套查询语义。
8. 查询失败按既有错误处理显式处理；记录不存在时只隐藏文章链接，不影响评论文本和时间。

通知页模板中的文章标题、作者、评论摘要和 permalink 均由模板统一转义：

```php
htmlspecialchars($value, ENT_QUOTES, 'UTF-8')
```

评论摘要先 `strip_tags()`，再按字符数截断，最后执行 `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`。实体解码顺序需用现有数据验证，禁止产生双重编码或直接输出评论格式化 HTML。

### 9.3 无限滚动与表情

[notification/index.ts](src/pages/notification/index.ts) 首次只替换一次通知页评论容器：

1. 新追加节点由 PaginationLoader 的 `afterAppend(items)` 精确传入替换流程。
2. 不对整个通知页调用第二次全量替换。
3. 首次容器替换和追加替换共用缓存与已处理标记。
4. 如果相同节点被追加两次，以节点标记或 DOM 去重跳过重复处理。
5. Skeleton 在首屏表情替换和分页 Loader 创建完成后关闭，不等待未显示表情分类的懒加载资源。

### 9.4 管理入口与权限

- 管理评论入口继续使用 `contributor` 权限判断。
- 管理链接使用 `cid` 参数和 `getAdminUrl('manage-comments')`，参数统一使用 `intval()`。
- 回复链接继续使用 `getCommentReplyUrl()`，保留评论分页分段和 `#comment-coid`。
- 外部文章链接的 `_blank` 使用 `rel="noopener noreferrer"`；站内回复优先保持同标签页。
- 作者头像只取评论数据，不读取或推断用户密码、邮箱或其他隐私字段。

## 十、性能方案

### 10.1 PHP 与数据库

- PHP 只在评论允许时渲染表单和列表。静态前端入口仍会下载评论模块，但容器不存在时必须快速退出；若验收要求网络层不加载，改用确认 DOM 后动态 import，并补加载失败回退。
- 不为每条评论重复读取同一文章、父评论或用户记录。
- 通知评论查询只读取模板需要字段；内容记录因 Typecho Widget 计算 permalink/path 需要完整行是明确例外。关联回复只读取 `coid/cid/parent/author/status`。
- 继续使用 Widget 和构造器，禁止原生 SQL、原始表名或数据库专属函数。
- 不新增评论摘要缓存表、Redis 文件缓存或后台配置。
- 不在页面渲染时发送网络探测、外部头像 HTTP 检查或 sitemap 请求。
- 评论与最近评论的小量数据读取优先复用 Typecho Widget 缓存；批量映射只保存于当前请求生命周期。

### 10.2 前端与事件

- 评论表情只在评论表单存在时初始化，不在所有页面加载无用实例。
- 表情分类数据按需切换，不在初始化时加载所有图片。
- 图片表情使用现有懒加载，评论正文表情使用固定尺寸并避免布局抖动。
- 评论列表表情替换使用文本节点 TreeWalker，不对整段 `innerHTML` 做正则序列化。
- 表情查找使用一次建立的 `Map`，不重复遍历四组 emojiData。
- 单页每个表单实例只绑定一次 document 级关闭逻辑，销毁时必须移除；若支持多表单，优先把事件限制在实例 DOM 内。
- 通知页追加节点只替换追加节点；最近评论只替换最近评论容器。
- 不引入 IntersectionObserver、虚拟列表或复杂状态库，除非实测证明必须解决大量评论性能问题。

### 10.3 构建与资源

- 保持评论模块现有模块结构和入口，不把评论表情库拆成与页面无关的大公共 chunk。
- 评论图片资源继续使用主题本地静态资源，不新增 CDN 运行时依赖。
- 构建产物使用现有内容哈希和模块拆分，不手写模板资源地址。
- 首页最近评论若复用评论表情模块，需要验证是否重复打包表情策略和滚动条依赖。
- 构建后检查普通文章、无评论页面、评论列表页面和通知页的 JS/CSS差异。

## 十一、安全与容错

### 11.1 评论内容

- 评论表单提交前后的正文仍以 Typecho 官方过滤器为准，不在主题中二次开放 HTML 标签。
- 评论列表和最近评论区分 Widget 已过滤的 HTML 与普通变量字符串；前者保持安全 HTML，后者转义，模板不提供 raw HTML 配置入口。
- 表情替换不跨越评论正文之外，不匹配脚本、样式、代码、文本框或链接属性。
- 用户评论中的未知方括号文本保持原样，不显示破损图片或空节点。
- 通知页摘要使用 `strip_tags()` 后再输出字符转义，不使用原始评论 HTML 截断。

### 11.2 URL 与属性

- 评论头像、作者链接、文章链接和管理员链接都使用站内官方生成地址或严格转义。
- 新标签页链接补充 `rel="noopener noreferrer"`。
- 动态属性禁止直接拼接换行、控制字符或未经转义的引号。
- 回复锚点只使用数字 `coid/parent`，禁止用作者名拼接 DOM ID。
- 非法文章 CID、COID 和分页页码统一 `intval()` 或最大下限处理，不进入数据库裸参数。

### 11.3 异常回退

- 评论页面不存在评论列表或表情容器时，不抛出运行时异常。
- 表情图片加载失败至少保留 alt 中可读的 `[key]`；若要显示真正的文本节点，使用一次性 `error` 监听替换图片，不触发无限重试。
- 评论分页查询为空时渲染空状态，不输出上一页/下一页到不存在页面的链接。
- 所属文章已删除或切换为草稿时，不生成错误文章链接。
- JavaScript 禁用时评论表单、评论列表和最近评论仍可阅读和提交；表情选择和动态头像是增强功能，不影响基础评论。

## 十二、需要修复的已确认问题

按优先级实施：

| 优先级 | 问题                                                                                     | 修复方案                                                                        |
| ------ | ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| P0     | [faceReplace.ts](src/modules/comment/emoji/faceReplace.ts) 对 `innerHTML` 做正则替换     | 改为文本节点 TreeWalker、排除代码和控制节点、创建受控 img 节点                  |
| P0     | [notification/list.php](src/pages/notification/components/list.php) 评论摘要直接拼接输出 | 先 `strip_tags()`，再限制长度，再 `htmlspecialchars()`                          |
| P0     | 评论作者、文章标题和管理员地址未统一转义                                                 | 所有动态可见文本和属性使用 UTF-8 转义                                           |
| P1     | 评论列表 `get_comment_at()` 对每条子评论发起最多两次查询                                 | 使用 `$comments->parent`，按当前文章一次读取已审核映射并在请求内缓存            |
| P1     | 通知页循环调用 `getIdPosts()`                                                            | 新增 CID 映射接口并迁移唯一调用点，一次查询 post/page 后按 CID 分配结果         |
| P1     | 楼中楼子容器是 `<li>` 的兄弟节点                                                         | 将 `.comment-children` 移入父 `<li>`，修正递归 HTML 结构                        |
| P1     | 表情替换可能重复处理同一容器或追加节点                                                   | WeakSet/节点标记和追加节点精确扫描                                              |
| P1     | 表情选择后未恢复 textarea 光标                                                           | 保存和恢复 selectionStart/selectionEnd                                          |
| P1     | 表情图片和头像属性缺少尺寸、alt 或懒加载策略                                             | 补齐固定尺寸、alt/空 alt、decoding 和 lazy/eager 边界                           |
| P1     | 评论表单全局监听可能影响动态刷新后的旧实例                                               | 限定实例作用域并在销毁或页面刷新时移除监听                                      |
| P2     | 评论表单 placeholder 与样式校验逻辑存在冗余文案和规则                                    | 清理重复文本，保留原生 required/valid 表现，不增加额外自定义校验                |
| P2     | Emoji 表情查找首次查询会过滤并线性遍历整个数据列表                                       | 建立一次 key 到数据的 Map 缓存                                                  |
| P2     | `remove_comment_p()` 正则可能受换行和内部标签影响                                        | 仅当全文是单层 `p` 包裹时移除，保留内部段落和格式；覆盖含换行、属性及多段落用例 |
| P2     | 通知页分页超出页码没有统一空页兜底                                                       | 使用分页查询上限和空状态，不渲染失效链接                                        |

## 十三、分阶段实施

### 阶段 1：目录与基线

- 生成上述目录结构清单对应的文件落点，不新增无调用点封装。
- 运行现有构建，记录评论页、通知页、最近评论和首页的当前资源与页面行为。
- 确认三库 Docker 环境可用，并保存评论表、文章表和选项表基线数据。

### 阶段 2：评论表单

- 修改 [comment-form.php](src/modules/comment/comment-form/comment-form.php) 的安全属性和语义。
- 修改 [comment-form/index.ts](src/modules/comment/comment-form/index.ts) 的实例作用域、邮箱回退和 textarea 焦点。
- 样式只补充焦点、禁用、错误和窄屏规则，不重排整体布局。

### 阶段 3：评论列表与数据库

- 优化 [list-template.php](src/modules/comment/comment-list/list-template.php) 的关联回复和安全输出。
- 先修正 `.comment-children` 的标签闭合位置并增加 HTML 结构验收，避免保留非法递归 DOM。
- 实现评论父评论批量映射。
- 保持评论分页和楼中楼结构不变，逐个修复等待审核、空评论和异常 CID。

### 阶段 4：表情替换

- 重写 [faceReplace.ts](src/modules/comment/emoji/faceReplace.ts) 文本节点替换逻辑。
- 拆分轻量图片数据索引与选择器策略，建立表情 key Map 和文本节点处理标记。
- 修正 textarea 插入光标、分类切换、面板关闭和监听释放。
- 确认图片和文字表情策略不破坏选择和插入。

### 阶段 5：最近评论与通知页

- 统一最近评论的摘要、链接、头像和表情替换。
- 新增 `getPostsByCids()`，迁移通知模板后再处理旧 `getIdPosts()` 兼容入口。
- 修正通知页无限滚动追加节点的表情处理。
- 统一文本和属性转义。

### 阶段 6：验证与收尾

- 运行 lint；运行 `pnpm build` 并按产物、乱码、资源占位符判定结果，同时记录仓库已知非零退出码；再运行 PHP 容器语法检查和三库联调。
- 用无评论、普通评论、楼中楼、待审、分页、表情、未登录和已登录场景逐项验证。
- 清理未使用的注释、重复监听和无调用点方法，不改变非评论模块。

## 十四、验收清单

### 14.1 评论表单

| 用例                 | 期望                                                       |
| -------------------- | ---------------------------------------------------------- |
| 未登录且未记忆邮箱   | 显示默认头像，昵称、邮箱、网址按后台配置校验               |
| 未登录且记忆有效邮箱 | 显示记忆字段和对应 Gravatar                                |
| 输入无效邮箱         | 不更新为无效地址，不清空现有头像                           |
| 已登录用户           | 不显示访客信息输入框，保留登录用户头像                     |
| 回复评论             | 官方回复行为移动表单，取消按钮恢复原位置；主题仅补视觉焦点 |
| 插入图片表情         | 光标插入 `[key]` 后恢复到正确位置                          |
| 插入文字表情         | 保留选区行为并可继续输入                                   |
| 重复提交             | 不重复发起评论提交请求                                     |
| 禁用 JavaScript      | 表单和官方提交仍可使用                                     |

### 14.2 评论列表

| 用例                     | 期望                                                         |
| ------------------------ | ------------------------------------------------------------ |
| 无评论                   | 不加载评论分页，显示现有空状态                               |
| 顶级评论                 | 正确显示作者、浏览器、系统、时间和回复                       |
| 楼中楼回复               | 子评论挂载在父评论下，`@作者` 正确指向锚点                   |
| 楼中楼 HTML              | `.comment-children` 是父评论 `<li>` 的后代，不出现跨层级闭合 |
| 待审评论                 | 正确显示审核提示，不暴露未授权数据                           |
| 评论分页开启             | 正序/倒序及页码与后台配置一致                                |
| 评论分页关闭             | 只有官方默认评论页，不生成无效 page 链接                     |
| 删除父评论或父作者       | 不生成空作者链接，不影响子评论显示                           |
| 评论含代码、链接和方括号 | 表情替换不破坏 HTML 或属性                                   |
| 长文章关联回复           | 关联显示不随子评论数增加数据库查询次数                       |

### 14.3 表情

| 用例                          | 期望                              |
| ----------------------------- | --------------------------------- |
| 未知 `[key]`                  | 保持原文本，不渲染空图片          |
| 已知图片表情                  | 只替换文本节点中的完整 key        |
| 评论链接含方括号或 query 参数 | 不误替换链接属性或 title          |
| 评论代码片段含方括号          | 保持代码原文，不替换              |
| 分页追加评论                  | 只处理追加节点，不全量重复替换    |
| 重复调用替换                  | 已处理节点不重复替换或嵌套        |
| 图片表情加载失败              | 保留可读 alt/文本，不触发无限请求 |
| 按 Escape 或点击其他区域      | 表情面板关闭且状态同步            |

### 14.4 最近评论与通知页

| 用例                       | 期望                                               |
| -------------------------- | -------------------------------------------------- |
| 未登录访问首页             | 最近评论正常显示，不输出管理入口                   |
| 登录访问首页               | 最近评论和管理入口正常显示                         |
| 通知页无评论               | 显示空状态，不输出无效分页                         |
| 通知页多条评论属于同一文章 | 当前页所有 CID 只执行一次 post/page 查询并复用结果 |
| 通知页文章已删除           | 不生成空文章链接，评论摘要仍可读                   |
| 通知页无限滚动             | 下一页追加后只替换新增评论中的表情                 |
| 通知页超出最大页           | 不返回评论项，不生成下一页                         |

### 14.5 数据库与构建

> 实施记录（2026-12-02）：阶段 2-5 已完成并在 MySQL 8.0 环境实测（`pnpm build` 产物非零退出码属已知，产物/乱码/占位符校验通过；`faceReplace` 独立 chunk `assets/faceReplace-*.js` 无 SimpleBar/LazyImg 依赖；`get_comment_author_map` 实测文章页仅多出 1 条 `SELECT coid,author ... WHERE cid=? AND status='approved'`）。PostgreSQL 侧以容器内等价查询验证 `cid IN` / `type IN` 与 `push()+permalink/path` 正常。

- [docker/README.md](docker/README.md) 中的 MySQL 8.0、PostgreSQL 和 SQLite 环境均能加载评论模块。
- 评论提交、分页、楼中楼、通知页查询、关联映射和隐藏回复逻辑在三库中行为一致。
- 逐库验证 `cid IN (...)`、`type IN (...)` 和 ownerId/authorId 比较，避免只在 SQLite 通过。
- 新增数据库逻辑只使用 `Typecho_Db` 查询构造器，仓库中无主题层原生 SQL。
- `php -l` 对所有改动后的 PHP 文件通过。
- `pnpm check` 无新增 lint/格式错误；`pnpm build` 已生成产物且无乱码，已知非零退出码须单独记录。
- 构建产物无 `VITE_*_TAGS` 残留，无 U+FFFD/`锟` 乱码。
- 首页、分类/归档和通知页不再因 `faceReplace.ts` 引入选择器 Strategy、SimpleBar 或 LazyImg；用构建模块图或产物体积记录前后差异。
- 评论模块构建后的 JS/CSS 不因表情替换 bug 或重复实例产生明显首屏体积回退；若改动态 import，还需验证加载失败不影响基础评论提交。

### 14.6 审查补充（2026-12-03）

- 修复 `getPostsByCids()` 提前转义标题导致通知页二次 `htmlspecialchars()` 的双重编码。
- 修复 `comment-list-item` 与 `comment-child`/`comment-parent` 类名缺失分隔符，恢复评论项布局。
- 修复图片表情分类按钮监听器使用不同函数引用导致无法移除，并为 `LazyImg` 增加统一释放。
- 修复评论表单/表情实例缺少销毁接线、页面离开时未释放监听器，以及隐藏过渡未触发时锁住面板的边界。
- 扩展 `remove_comment_p()`，支持带属性的单层 `<p>`，同时保留多段落和嵌套段落原文。
- 已通过：严格 TypeScript 检查、限定范围 oxlint/oxfmt、全部改动 PHP 的 `php -l`、生产构建、产物占位符与乱码来源检查。
- MySQL 8.0 实测：通知页 200，20 条文章链接、无双重编码/PHP 错误；文章 `cid=131` 正确输出 2 个 `comment-child`、2 个 `.comment-children` 与 2 个关联回复。
- SQLite 实测：首页与文章评论表单可正常渲染；现有数据无评论，未创建通知独立页，因此未覆盖通知与楼中楼数据场景。
- PostgreSQL 环境可正常启动，但现有数据为空且未创建通知独立页；需补种数据后再完成三库页面级矩阵验收。
