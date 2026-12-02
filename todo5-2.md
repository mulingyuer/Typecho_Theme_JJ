# todo5 修复方案：首页推荐文章缩略图兜底

> 状态：待实施
>
> 前置计划：[todo5.md](todo5.md)（首页推荐文章卡片优化，首轮已实施）
>
> 涉及模块：[src/modules/home/recommended-article/](src/modules/home/recommended-article/)
>
> 涉及函数：[src/functions/utils.php](src/functions/utils.php)
>
> 约束：不引入自定义预加载器、不恢复 `new Image()` 探测、不新增数据库查询或第三方依赖。

## 一、修复目标

todo5 已将首页推荐文章卡片改为浏览器原生图片加载，但当前仍有三个展示问题：

1. 推荐文章列表只读取自定义字段 `thumb`，没有走文章卡片统一使用的 `articleThumbnail()`，导致已设置 `titleImg`、正文首图或附件首图的文章拿不到缩略图。
2. 真实图片还未加载或加载失败时，视觉区域只能依赖空底色，可能出现短暂空白。
3. 文章没有可用缩略图时，数据层返回空字符串；虽然模板已有空图兜底，缺少对图片加载过程、失败后的重复降级和 alt 文本误显的完整处理。

修复后的效果：

- 缩略图选择规则与首页文章卡片保持一致。
- 每张推荐卡片在真实图片开始加载前已有稳定的本地默认图底层，不出现明显空白。
- 没有缩略图时直接使用 `home_recommended_article_empty.jpg`，不再先请求 GIF。
- 真实图片加载失败时只进行一次本地空图回退。
- 图片尚未加载、加载中或回退图自身失败时，不显示破碎图片图标或 alt 文本；卡片标题仍可被屏幕阅读器读取并可点击。

## 二、现状与根因

### 2.1 首页文章卡片的缩略图来源

首页文章卡片通过 `articleThumbnail($this)` 获取图片，优先级为：

1. 自定义字段 `titleImg`
2. 自定义字段 `thumb`
3. 正文 HTML 首图
4. 正文 Markdown 首图
5. 文章附件首图

该逻辑统一位于 `articleThumbnail()`，并通过 `parseFields()` 兼容 Typecho 1.3 的对象、数组等字段形态。

### 2.2 推荐文章卡片的缩略图来源

`getHomeRecommendedArticleList()` 当前直接执行 `parseFields($cidArticle->fields)`，只取 `thumb`，与首页文章卡片的取图顺序不一致。

结果是：

- 只配置 `titleImg` 的文章没有推荐图。
- 正文有图片但没有 `thumb` 的文章没有推荐图。
- 有图片附件但没有两个自定义字段的文章没有推荐图。
- 后续缩略图规则调整时，两个入口容易再次分叉。

### 2.3 图片展示状态

推荐卡片模板当前只处理 `thumb` 为空时的最终 `src`，但图片区域没有明确的底层默认图。真实图片使用原生 `loading="lazy"`，因此进入视口前或慢网络时，容器底色会先暴露。

前端已有一次性错误回退，但需要补齐回退图自身失败时的视觉隐藏，避免浏览器显示破碎图标和 alt 文字。

## 三、修复原则

1. **取图逻辑单一来源**：推荐文章和首页文章卡片都调用 `articleThumbnail()`，禁止在推荐模块再次复制 `titleImg`、正文首图或附件首图的匹配规则。
2. **保留原生懒加载**：继续使用 `<img loading="lazy" decoding="async">`，不重新引入 `ThumbLazy`、IntersectionObserver、`new Image()` 或额外请求。
3. **占位图与最终图分层**：本地默认图作为媒体容器底层；可用缩略图仍直接作为 `<img src>`。占位层负责消除空白，`img` 负责承载真实图片和 alt 语义。
4. **失败降级只执行一次**：真实图失败后切换到默认图；默认图也失败时隐藏图片元素并保留底层视觉，不做循环重试。
5. **保持 todo5 的请求预算**：成功场景只有 1 次真实图片请求；失败场景最多增加 1 次本地默认图请求，禁止 “GIF + 探测图 + 真实图” 的请求链。
6. **数据库兼容不变**：不新增数据库查询；`articleThumbnail()` 可能触发的附件读取仍使用现有 Typecho Widget API，不手写 SQL，不引入方言逻辑。

## 四、具体实施方案

### 4.1 统一缩略图读取

修改 `getHomeRecommendedArticleList()`：

```php
$thumb = articleThumbnail($cidArticle);
$thumb = is_string($thumb) ? trim($thumb) : '';

if ($thumb !== '' && !isSafeImageUrl($thumb)) {
    $thumb = '';
}
```

要求：

- 不再直接从 `fields` 读取 `thumb`。
- `articleThumbnail()` 的取图顺序只维护在一个地方。
- URL 为空、类型异常、含控制字符或使用非 HTTP/HTTPS 协议时视为不可用缩略图。
- 文章标题、链接等字段维持现有校验和返回结构，不因本次修复扩展数据契约。

如果 `articleThumbnail()` 返回的有效站内图片可能是相对地址，应优先完善公共图片 URL 校验/归一化函数，使其同时支持安全的 HTTP/HTTPS 绝对地址和安全站内相对地址；不能为推荐模块单独复制 URL 判断逻辑。

### 4.2 模板增加稳定默认图底层

修改 [recommended-article.php](src/modules/home/recommended-article/recommended-article.php)：

- 每个卡片先计算一次本地默认图：
  - `home_recommended_article_empty.jpg`
- `figure` 或现有 `.recommended-article-item-media-bg` 作为默认图底层。
- `<img>` 的 `src` 采用以下规则：
  - 有有效缩略图：直接使用真实缩略图。
  - 没有有效缩略图：直接使用本地默认图。
- 继续设置：
  - `alt`：文章标题
  - `width="400"`
  - `height="184"`
  - `loading="lazy"`
  - `decoding="async"`
  - `referrerpolicy="no-referrer"`
- `data-empty-src` 只保存一次性回退地址，不再保存 GIF。
- 所有动态图片 URL 和 alt 必须使用 `headEscape()`。

推荐结构：

```php
<figure class="recommended-article-item-media">
  <span
    class="recommended-article-item-media-bg"
    aria-hidden="true"
    style="background-image: url('<?php echo headEscape($emptyBg); ?>')"
  ></span>
  <img
    class="recommended-article-item-img"
    src="<?php echo headEscape($thumb !== '' ? $thumb : $emptyBg); ?>"
    data-empty-src="<?php echo headEscape($emptyBg); ?>"
    alt="<?php echo headEscape($title); ?>"
    width="400"
    height="184"
    loading="lazy"
    decoding="async"
  >
</figure>
```

说明：

- 默认图通过本地 URL 输出，不能从文章字段读取。
- 底层样式只作用于当前媒体容器，不能影响其他图片模块。
- 若静态资源已被 CSS/浏览器缓存，多个卡片只复用同一默认图资源。

### 4.3 图片失败状态只回退一次

修改 [index.ts](src/modules/home/recommended-article/index.ts)：

1. 初始化时遍历推荐卡片图片。
2. `data-error-bound="1"` 仍用于防止重复绑定。
3. 监听错误事件，并区分两种状态：
   - 当前不是默认图：将 `src` 切换为 `data-empty-src`。
   - 当前已经是默认图，或默认图地址为空：添加失败样式并停止。
4. 将 `once: true` 改为显式状态控制，确保最多能捕获“真实图失败”与“默认图失败”两个阶段，但最多只发起一次默认图回退。
5. 不重新创建 `Image`、不预加载、不发送网络请求接口。

默认图自身失败时：

- 给图片添加 `.is-error`。
- 使用 CSS 隐藏破碎图片元素。
- 保留媒体容器尺寸和底层背景色，卡片链接仍然可点击。
- 不删除 `alt` 属性，保证无障碍语义不丢失。

### 4.4 样式补齐加载态

修改 [style.scss](src/modules/home/recommended-article/style.scss)：

- `.recommended-article-item-media-bg`：
  - 固定铺满容器。
  - 设置居中裁切，继续使用现有 `400 / 184` 宽高比。
  - 提供无图片时仍可见的背景色。
- `.recommended-article-item-img`：
  - 保持绝对定位和 `object-fit: cover`。
  - 设置 `font-size: 0` 和透明文本色，避免图片等待/失败时出现 alt 文案。
  - 加载后正常显示，不增加淡入动画和布局位移。
- `.recommended-article-item-img.is-error`：
  - 使用 `opacity: 0` 或等价隐藏方式，仅隐藏视觉破图。
  - 不使用 `display: none` 改变可访问树。

本次不调整卡片间距、圆角、标签位置、标题结构和现有响应式布局。

## 五、文件改动清单

| 文件 | 计划改动 |
| --- | --- |
| [src/functions/utils.php](src/functions/utils.php) | 将推荐列表取图逻辑替换为 `articleThumbnail()`，保留类型和 URL 校验 |
| [src/modules/home/recommended-article/recommended-article.php](src/modules/home/recommended-article/recommended-article.php) | 为媒体容器输出默认图底层；无缩略图直接使用默认图 |
| [src/modules/home/recommended-article/index.ts](src/modules/home/recommended-article/index.ts) | 调整错误处理为“真实图 → 默认图 → 停止并隐藏” |
| [src/modules/home/recommended-article/style.scss](src/modules/home/recommended-article/style.scss) | 增加默认图底层、加载中的文本隐藏和最终失败状态 |

默认只改动上述文件。除非验证发现 `isSafeImageUrl()` 无法接受现有安全的站内相对图片地址，否则不修改 `articleThumbnail()` 本身。

## 六、边界用例

| 场景 | 预期 |
| --- | --- |
| 同时存在 `titleImg` 和 `thumb` | 按 `articleThumbnail()` 规则优先使用 `titleImg` |
| 只有 `thumb` | 使用 `thumb` |
| 只有正文 HTML 图片 | 使用正文首图 |
| 只有正文 Markdown 图片 | 使用 Markdown 首图 |
| 只有文章附件图片 | 使用附件首图 |
| 没有任何缩略图 | 推荐图直接使用 `home_recommended_article_empty.jpg` |
| 缩略图地址为空、非法协议或含控制字符 | 视为无效，使用默认图 |
| 外部真实图尚未进入视口 | 默认图底层可见，浏览器原生延迟真实图请求 |
| 外部真实图加载失败 | 一次性切换到本地默认图，卡片可继续点击 |
| 本地默认图也加载失败 | 图片元素隐藏，媒体容器不塌陷，不无限重试 |
| 图片加载中或失败 | 不出现破碎图标和 alt 文本，但 DOM 中仍保留有意义的 alt |
| 禁用 JavaScript | 有效缩略图或默认图正常显示；原生 `loading` 仍生效 |
| JavaScript 启动前图片已失败 | 初始化时需检查 `complete && naturalWidth === 0`，不能漏掉早期错误 |
| 推荐列表为空 | 不输出图片节点和模块容器 |
| cid 无效、重复或文章未发布 | 沿用 todo5 的过滤规则，不输出空卡片 |

## 七、性能验收

- 每张卡片成功场景不产生 GIF 占位请求和 `new Image()` 预探测请求。
- 有缩略图时，真实图只请求一次；失败时最多再请求一次默认图。
- 所有卡片可复用同一个本地默认图响应，不为每张卡片生成不同 URL。
- 默认图底层与固定宽高比保证首屏、慢速网络和图片失败时无明显 CLS。
- 不额外创建 Vue 组件、观察器、定时器、轮询或接口请求。
- `getHomeRecommendedArticleList()` 仍最多读取 3 篇候选文章。
- 由 `articleThumbnail()` 增加的附件读取仅发生在“无字段、正文图片”时，不得为存在可用缩略图的文章额外查询附件。

## 八、兼容与安全

- 必须继续通过 `parseFields()` 读取字段；`articleThumbnail()` 已承担此职责，推荐模块禁止再次裸读字段。
- 图片 URL 只允许安全的 HTTP/HTTPS 或经确认的站内相对地址，拒绝 `javascript:`、`data:` 和控制字符。
- 所有动态 URL、标题和 alt 使用 UTF-8 安全转义。
- 不手写 MySQL、PostgreSQL、SQLite SQL。
- 如果 URL 校验需要调整，公共逻辑仍放在 [src/functions/utils.php](src/functions/utils.php)，禁止在 PHP 模板与 TS 中各写一套。
- 不引入新的主题配置项、数据表、迁移或第三方依赖。

## 九、验证步骤

### 9.1 功能验证

1. 创建或选择 5 篇测试文章，分别覆盖 `titleImg`、`thumb`、HTML 首图、Markdown 首图和附件首图。
2. 将其 CID 依次配置为首页推荐文章，验证图片与首页文章卡片一致。
3. 清空所有缩略图来源，验证页面直接显示本地默认图。
4. 使用 DevTools 阻断真实图片 URL，验证只切换一次到默认图。
5. 同时阻断默认图，验证不出现无限请求、破碎图标或 alt 文本，也无布局塌陷。
6. 禁用 JavaScript，验证默认图、有图和无图场景都能渲染。
7. 在浏览器 Network 中确认不存在 GIF 占位请求和重复真实图请求。

### 9.2 构建验证

执行：

```bash
pnpm check
pnpm build
```

同时在 Typecho PHP 8.2 容器中对修改后的 PHP 文件执行 `php -l`。

构建验收：

- 不出现 U+FFFD 或“锟”乱码。
- `dist/` 成功生成并同步到 `docker/themes/Typecho_Theme_JJ/`。
- JS 产物中只保留一次性错误回退逻辑，没有恢复 `ThumbLazy` 或预探测。

### 9.3 数据库环境

本次读取逻辑不新增 SQL，但 `articleThumbnail()` 会复用现有 Widget/附件逻辑。至少在 SQLite 环境完成端到端图片验证；如修改了公共函数或 Typecho 数据读取行为，再分别执行 MySQL 8.0 和 PostgreSQL 回归。

## 十、完成标准

满足以下条件后，该计划视为完成：

- 推荐文章缩略图来源与首页文章卡片完全一致。
- 无图文章稳定显示默认图。
- 图片加载过程中没有明显空白、破碎图标或 alt 文案。
- 图片失败最多回退一次，不产生重复请求。
- 无 JavaScript 时不影响阅读和跳转。
- 未改变 todo5 已完成的文章过滤、SEO、请求预算和响应式布局。
