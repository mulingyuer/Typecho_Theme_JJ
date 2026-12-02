# 首页推荐文章卡片优化方案

> 状态：已实施（首轮），边界与性能已按第七节清单验证
> 涉及模块：[src/modules/home/recommended-article/](src/modules/home/recommended-article/)
> 涉及数据：[src/functions/utils.php](src/functions/utils.php)、[src/functions/theme-config.php](src/functions/theme-config.php)

## 一、原始诉求

优化首页右侧的广告文章卡片展示模块，在保持首屏性能和现有视觉结构的前提下：

1. 提升卡片内容与文章图片的加载速度。
2. 优化 SEO：完善标题、摘要、图片替代文本、链接和结构化语义。
3. 处理空数据、无效 cid、重复 cid、缩略图缺失等边界情况。
4. 保证加载失败、慢网络和禁用 JavaScript 时仍可正常阅读和跳转。
5. 不增加首页首屏关键请求、关键 JS 体积和明显数据库压力。

## 二、现状与问题

请求链路：

1. 后台配置最多 3 个文章 cid：[src/functions/theme-config.php](src/functions/theme-config.php:148)
2. `getHomeRecommendedArticleList()` 按 cid 顺序逐个读取文章：[src/functions/utils.php](src/functions/utils.php:1128)
3. 模板循环输出卡片：[src/modules/home/recommended-article/recommended-article.php](src/modules/home/recommended-article/recommended-article.php)
4. 前端通过共享懒加载实例加载图片：[src/modules/home/recommended-article/index.ts](src/modules/home/recommended-article/index.ts)

| 类别     | 现状                                                                         | 间题与优化方向                                                                                             |
| -------- | ---------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| 加载速度 | 模板先输出 GIF 占位图，再由 JS 源数据加载真实图片                            | 每张卡片至少先请求 GIF，占位图与真实图片形成额外瀑布；应直接使用真实图片地址并交由浏览器调度               |
| 图片状态 | 有缩略图时使用占位 GIF + `data-src`；无缩略图时使用固定空图                  | 缺少真实尺寸、`loading`、`decoding`、失败回退和可访问状态                                                  |
| 懒加载   | 使用 [ThumbLazy](src/modules/article-card/thumbLazy.ts) 共用实例监听全部图片 | 卡片数量固定最多 3 张，使用原生懒加载即可，移除模块自己的观察器和预探测，减少 JS 与重复请求                |
| 数据查询 | 每个 cid 调用一次 `Helper::widgetById('Contents', $cid)`，最多 3 次          | 不应为省掉固定数量的调用引入复杂查询；优先做输入过滤、结果缓存和快速失败，同时修复遇到无效项提前结束的问题 |
| 字段兼容 | 缩略图直接读取 `$cidArticle->fields->thumb`                                  | Typecho 1.3 中 `fields` 是对象；必须通过 `parseFields()` 读取自定义字段                                    |
| 状态校验 | 没有检查文章状态、类型或权限                                                 | 草稿、私密文章或已删除内容不应展示；至少校验已发布文章且 cid 有效                                          |
| 卡片内容 | 只有标题与标签，没有摘要和发布时间                                           | 可补充清洗后的摘要和时间语义，但视觉上可保持默认只展示标题与标签                                           |
| SEO      | 标题直接写入属性，图片 alt 与链接标题相同且链接使用 `_blank`                 | 标题、摘要、alt 和属性需统一转义；应提供有意义的图片描述；外链行为与站内跳转应明确区分                     |
| 语义结构 | 卡片没有 `<article>`、`<h2>/<h3>` 或时间结构                                 | 应使用语义化的文章容器和标题层级，避免使用 div 承担完整卡片内容                                            |
| 防乱码   | 动态标题、摘要、URL 和字段直接拼到属性中                                     | 所有输出必须通过 UTF-8 安全转义，特殊字符不得破坏 HTML 属性                                                |

## 三、性能优化方案

### 3.1 图片加载策略

卡片最多展示 3 篇。优先采用原生浏览器能力，减少首页 JS 初始化量：

- 默认直接输出真实缩略图地址，全部设置 `loading="lazy"`、`decoding="async"`。
- 不仅因图片位于第一张就使用 `fetchpriority="high"`，避免抢占文章列表等真正的 LCP 内容。
- 仅在桌面端与移动端性能实测确认某张图片属于 LCP 区域后，才将该图片改为 `loading="eager"`、`fetchpriority="high"`。
- 所有卡片保留固定宽高比容器，模板或 CSS 可提供尺寸约束，避免布局抖动。
- 无缩略图时使用固定空图作为内容兜底，并确保空图不会被重复懒加载。
- 图片加载失败时切换到现有的 `loading_error.gif` 或统一空图，并移除脆弱的多次重试逻辑。
- 不在模板中预先拼接 GIF 占位图到真实图片地址；占位图只作为样式骨架或低成本背景。
- 不做额外图床代理、无损压缩或动态裁剪，除非缩略图地址支持明确参数且能稳定回退。

第一版保留现有视觉样式，`<img>` 的加载策略完全使用浏览器原生属性；卡片只有最多 3 张，不引入自定义观察器。

### 3.2 内容加载策略

- 通过现有 `getHomeRecommendedArticleList()` 取出最多 3 篇文章，不增加后台配置项；只处理规范化后的前 3 个唯一正整数 CID，调用成本上限为 3 次 `Helper::widgetById`，禁止为此引入破坏 Typecho permalink/权限语义的自定义批量查询。
- 单条无效 cid 时跳过并继续读取下一项，最终列表不出现空卡片。
- 对 cid 列表先去空格、只接受正整数并去重，再取前 3 个候选；非法和重复项不得创建 Widget。
- 逐项校验文章存在性、状态和类型；草稿、私密、页面或已删除文章不进入卡片。
- 使用 `parseFields()` 读取 `thumb`，符合项目的 Typecho 1.3 字段兼容约束。
- 摘要只在模板实际需要展示时读取；当前卡片视觉不显示摘要时，不额外扩展模板属性。
- 第一版不读取、加工或输出不可见摘要；未来确定要展示摘要时再新增对应数据字段。
- 不新增数据库表、不手写原生 SQL、不引入任何第三方 PHP 依赖。

### 3.3 缓存与资源控制

- 第一版不引入独立缓存表或磁盘缓存，避免状态失效和跨方言问题。
- 不跨请求缓存文章数据，避免配置、发布状态、权限或缩略图变更后返回陈旧内容。
- 如一次请求中函数被重复调用，可按规范化后的配置字符串做请求级 `static` 缓存；不得缓存进全局浏览器状态。
- 对外部图片地址只做白名单协议校验：只接受 `http://` 或 `https://`，拒绝 `javascript:` 等非法值。
- 外站图片可按需设置 `referrerpolicy="no-referrer"`，避免泄露站点来源；若图片服务依赖来源校验，则保留默认策略并单独实测。
- 只有配置了至少一个有效外站图片时才考虑在 `<head>` 中输出对应 `preconnect`；不能为每张卡片生成多个预连接。
- `preconnect` 必须按域名去重并限制为 1 个优先域；无实测收益时不输出。
- 不把动态文章地址、摘要或图片地址写入浏览器全局状态。

## 四、SEO 与语义优化方案

### 4.1 卡片结构

推荐结构：

```html
<article class="recommended-article-item" itemscope itemtype="https://schema.org/Article">
	<a class="recommended-article-item-link" href="..." itemprop="url">
		<figure class="recommended-article-item-media">
			<img
				class="recommended-article-item-img"
				itemprop="image"
				src="..."
				alt="..."
				width="..."
				height="..."
				loading="eager|lazy"
				decoding="async"
			/>
		</figure>
		<h2 class="recommended-article-item-title" itemprop="headline">文章标题</h2>
	</a>
</article>
```

实际可仅保留现有外观不渲染 `<h2>` 文本层，避免视觉变化；语义化结构应通过现有卡片标题或新增隐藏标题来提供，不得出现重复可见标题。

### 4.2 标题

- 标题使用文章真实标题，不使用固定“推荐文章”替代。
- 卡片 `<a>` 的 `title` 属性使用完整标题或由标题加说明组成，不重复灌水。
- 标题与摘要中的 HTML 使用 `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` 输出。
- 站点标题换行、引号、特殊符号不会破坏 HTML 属性。

### 4.3 摘要

只有用户选择在卡片中展示摘要时才启用。第一版不生成 `data-description` 或不可见摘要，避免白白读取和加工正文。

摘要生成规则：

1. 优先使用文章摘要字段 `$article->excerpt` 或 Typecho 提供的摘要能力。
2. 摘要为空时从正文去除 HTML 标签、Markdown 源码残留和空白字符后截取。
3. 截取为固定长度（建议 60~80 个中文字符），保留完整关键词但不截断 HTML 标签。
4. 摘要文本统一去除换行、连续空格和控制字符。
5. 不把摘要作为 `meta description` 替代品；卡片可贡献语义和可读性，但最终页面描述仍由现有 SEO 函数控制。

公共摘要生成逻辑应放入 [src/functions/utils.php](src/functions/utils.php)，禁止在模板和多个模块中重复实现。

### 4.4 图片 alt

- 有缩略图且能明确表达文章主题时：`alt="文章标题 - 缩略图"` 或直接使用文章标题；避免“图片”“推荐文章图片”之类无意义文本。
- 缩略图纯装饰且旁边已有完整标题时：允许 `alt=""`，避免重复朗读。
- 缺失缩略图时：固定空图应使用与内容对应的描述，例如文章标题；不要保留空白或占位 GIF 的可访问名称。
- alt 中的引号、尖括号和换行统一转义。

### 4.5 链接与结构化数据

- 默认不使用 `target="_blank"`，让用户停留在当前站点，或仅保留后台明确配置的跳转行为。
- 如必须新标签页打开，使用 `rel="noopener noreferrer"`，并在可访问名称中说明新窗口行为。
- 卡片链接使用文章真实 `permalink`，禁止通过域名拼接或未校验的查询参数生成 URL。
- 可按 `Article` 类型为卡片补充 `itemprop`：`url`、`headline`、`image`、`datePublished` 和 `description`。
- 卡片不自行生成 JSON-LD，避免重复和冲突；全站结构化数据继续由现有 SEO 模块统一维护。
- 发布时间使用 `<time datetime="...">`，格式来自 Typecho 时间字段，不自行拼接数据库专属日期格式。

## 五、前端与模板改动

建议落点：

| 文件                                                                                                                         | 改动                                                                                                     |
| ---------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| [src/functions/utils.php](src/functions/utils.php)                                                                           | 完善 `getHomeRecommendedArticleList()`：校验 cid、去重、校验文章状态、解析字段；仅输出模板实际需要的数据 |
| [src/functions/theme-config.php](src/functions/theme-config.php)                                                             | 仅调整配置说明，明确最多 3 篇、只允许已发布文章 cid、缩略图字段用途                                      |
| [src/modules/home/recommended-article/recommended-article.php](src/modules/home/recommended-article/recommended-article.php) | 输出语义化结构、原生图片加载属性、转义后的标题/alt、可选发布时间和失败兜底；第一版不读取摘要             |
| [src/modules/home/recommended-article/index.ts](src/modules/home/recommended-article/index.ts)                               | 移除 ThumbLazy、IntersectionObserver 和 `new Image()` 预探测；仅保留样式入口和一次性错误图回退           |
| [src/modules/home/recommended-article/style.scss](src/modules/home/recommended-article/style.scss)                           | 固定宽高比、骨架状态和图片失败状态，增加可访问的隐藏标题样式；不改变当前卡片间距和外观，除非评审通过     |

前端首版不新增交互组件、不引入轮播、不引入独立请求接口、不引入额外动画。

性能预算：

- 删除 GIF 占位请求和 `new Image()` 预探测，不能形成“占位图 + 真实图”双请求。
- 不新增 IntersectionObserver 实例、定时器、轮询或 Vue 组件。
- 图片错误回退代码目标控制在 0.5 KB gzip 以内；优先复用现有全局图片错误处理。
- 首页 SSR 不新增图片接口、异步数据请求、额外查询表或缓存表。
- 未配置或全部 CID 无效时应快速返回，不输出空容器、图片节点或模块脚本状态。

## 六、边界与回退

- 配置为空：整个模块不输出任何 DOM。
- 配置含无效 cid：跳过无效项，不输出占位卡片。
- 所有 cid 无效：模块不输出容器。
- 缩略图字段为空或非法：使用固定空图。
- 缩略图加载失败：使用现有错误图或空图，不影响标题和链接。
- 图片错误回退只能执行一次；错误图自身失败时必须停止，不得循环请求。
- 无 JavaScript：图片应可通过原生 `loading` 属性加载，卡片仍可点击。
- 禁用懒加载或旧浏览器：直接加载真实图片，确保不因自定义脚本空白。
- 摘要为空：不输出摘要行，不留空白占位。
- 正文或摘要包含脚本/事件属性：经过 Typecho 输出与 HTML 清洗后再转义，禁止把原始 HTML 注入属性或链接。

## 七、验证清单

### 7.1 功能用例

| 用例                               | 期望                                      |
| ---------------------------------- | ----------------------------------------- |
| 未配置 cid                         | 不渲染模块                                |
| 配置 1、2、3 篇有效文章            | 按配置顺序输出最多 3 张卡片               |
| 配置中包含重复 cid                 | 去重后只展示一次                          |
| 配置中包含空白或非法 cid           | 跳过非法项                                |
| 配置中包含草稿、私密或不存在的 cid | 跳过，不影响其他有效文章                  |
| 缩略图字段为空                     | 使用固定空图，不使用 GIF 占位图           |
| 缩略图加载失败                     | 切换到错误图或空图，卡片仍可点击          |
| 文章标题含引号、尖括号、中文和空格 | HTML 属性与文本都正确转义，不产生残缺标签 |
| 摘要含 HTML 标签或多行空白         | 摘要只显示纯文本，长度受控                |
| 禁用 JavaScript                    | 卡片和图片均可正常渲染与跳转              |
| 外链缩略图地址非法                 | 不写入 `<img src>` 或跳转链接             |

### 7.2 性能验证

- 使用 Chrome DevTools Network 对修改前后进行同机、同浏览器缓存条件比较，记录 TTFB、DOM 请求数、图片传输量和 JS gzip 大小。
- 桌面典型视口与 360 px 移动端分别验证加载策略，侧栏图片不得抢占文章主内容带宽。
- `fetchpriority="high"` 仅在 LCP 实测有收益时输出，默认不得出现。
- 每张卡片成功加载场景只发起 1 次真实图片请求；失败场景最多追加 1 次本地错误图请求。
- 网络瀑布中不得出现 `home_recommended_article_loading.gif` 或 `new Image()` 造成的重复真实图请求。
- 不在首屏外强制请求全部缩略图。
- 慢速网络下卡片容器无明显尺寸跳动。
- 图片加载失败不触发无限重试。
- 禁用自定义懒加载后卡片仍可加载。
- 首页首屏不因新增摘要查询出现明显额外数据库压力；若引入查询，需在 MySQL、PostgreSQL、SQLite 中实测差异。
- `Helper::widgetById` 调用次数不得超过 3 次；非法和重复 CID 不得创建 Widget，列表为空时应为 0 次；草稿等状态仍需读取一次才能判定。
- 推荐图片不得使首页 CLS 明显增加，目标为不引入可观察的布局位移。

### 7.3 构建与兼容验证

- 涉及数据库时只使用 `Typecho_Db` 查询构造器，不手写原生 SQL；本方案优先复用 `Helper::widgetById` 和现有数据结构，不新增方言代码。
- 涉及 `fields` 时只通过 `parseFields()` 读取。
- 公共 PHP 函数统一放入 [src/functions/utils.php](src/functions/utils.php)，不跨文件重复声明。
- 在容器内执行 `php -l` 检查所有修改的 PHP 文件。
- 执行 `pnpm check`、`pnpm build`；确认构建末端无 U+FFFD/`锟` 乱码告警。
- 验证产物已同步到 `docker/themes/Typecho_Theme_JJ/`。
- 重点检查桌面端、平板和移动端三种布局，卡片图片、标题和标签不重叠。

## 八、数据库与三库验证

本模块主要读取文章和自定义字段，不需要新增建表、迁移或原生 SQL。

如因实现需要新增数据库查询，必须：

1. 使用 `$db->select()->from('table.contents')` 等 `Typecho_Db` 构造器。
2. 表名保留 `table.xxx` 占位符。
3. 不使用方言专属函数、原生 `LIMIT` 或真实表前缀。
4. 分别在 sqlite、mysql80、pgsql compose 环境验证有效文章、草稿、重复 cid 和缺失 cid。

## 九、SEO 验收标准

- 卡片标题可被搜索引擎和屏幕阅读器理解，不依赖固定标签文本。
- 图片 alt 能传达文章主题或明确标记为装饰图。
- 链接地址指向真实文章，不暴露未校验字段。
- 可选摘要不重复页面可见标题，且不注入 HTML。
- 不重复输出页面级 JSON-LD 或其他 SEO 标签。
- 无效卡片不占用可爬取链接空间。
- 站内跳转默认不强制新标签页；只有明确外链或配置要求时才使用 `_blank` 与安全 rel。

## 十、不做的事

- 不把文章卡片改造成轮播或无限滚动。
- 不引入第三方图片压缩、图片代理或 CDN SDK。
- 不新增独立缓存表、点赞表、访问日志或建表 DDL。
- 不手写 MySQL、PostgreSQL、SQLite 原生 SQL。
- 不在卡片模块生成页面级 SEO Meta 或 JSON-LD。
- 不把卡片摘要直接等同于文章页面的 `meta description`。
- 不为吸引爬虫重复堆叠隐藏关键词或无意义锚文本。
- 不因为标签过短就在后台强制改默认文案；可见标签仍沿用现有主题配置。
