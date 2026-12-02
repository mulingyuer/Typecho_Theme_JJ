# 首页主题工具模块优化方案（修订版）

> 状态：方案评审完成，待实施
>
> 涉及模块：[src/modules/home/theme-tool/](src/modules/home/theme-tool/)
>
> 涉及页面：首页、分类页、归档页
>
> 约束：不新增数据库查询、不引入新依赖、不手写原生 SQL、不新增主题配置

## 一、评审结论

该需求可行，但原方案存在以下需要修正的问题：

1. Typecho 的 `$this->options->feedUrl()`、`commentsFeedUrl()`、`themeUrl($path)` 在默认调用时是**直接输出**的方法，不能通过赋值取得返回值。
2. RSS 地址应读取 Typecho 公开属性 `$this->options->feedUrl`、`$this->options->commentsFeedUrl`；主题资源地址应优先复用 `themeResourceUrl()`，不要自行拼接。
3. 三个现有链接都使用 `_blank`。为保证行为稳定，应继续保留新标签页，仅补 `rel="noopener noreferrer"` 和无障碍说明。
4. 当前右侧栏在视口宽度不超过 `1000px` 时通过 `.main-right { display: none; }` 隐藏，图标统一使用 `loading="eager"` 不利于减少窄屏请求；应使用原生 `loading="lazy"`。
5. 三张图标实际均为 `512 × 512`、合计约 `37KB`，最终仅显示在 `36px` 容器中。只增加 HTML 属性不能降低图片传输量，应生成 `72 × 72` 的 2 倍图资源。
6. 现有 `index.ts` 只导入样式，删除文件头注释不会减少运行时代码；性能验收必须以构建产物为准，不能假设文件存在无效 JS。
7. 可将标题从 `h3` 改为普通文本。该区域只是三个工具链接，不应为页面生成三个内容标题。

修订后的方案不需要数据库读写或新配置项，也不会改变三库兼容性。

## 二、原始诉求

优化三个页面右侧复用的主题工具模块，在保留现有视觉和功能的前提下：

1. 减少首屏资源体积和无用 JavaScript。
2. 合理加载三张固定图标，避免隐藏侧栏仍急切请求图片。
3. 统一链接、图片和标题的输出转义。
4. 提升语义、键盘焦点和屏幕阅读器体验。
5. 保证 FAQ、文章 RSS、评论 RSS 在登录、未登录及异常配置下行为稳定。

## 三、现状

模块由以下页面复用：

1. [home.php](src/pages/home/home.php)
2. [category.php](src/pages/category/category.php)
3. [archive.php](src/pages/archive/archive.php)

模板：[theme-tool.php](src/modules/home/theme-tool/theme-tool.php)

| 类别 | 现状 | 修订后的方向 |
| --- | --- | --- |
| 功能 | FAQ 仅登录用户可见，两个 RSS 恒可见 | 保留登录策略和链接行为 |
| 结构 | 多个可点击项使用裸 `div`/`a`，标题为 `h3` | 改为 `nav > ul > li > a`，标题使用普通文本 |
| 图片 | 三张 512px PNG 直接加载，无尺寸属性 | 生成 72px 资源，固定容器并使用原生 lazy loading |
| JS | `index.ts` 只有 SCSS import | 保持纯样式入口，比较构建产物确认无模块运行时代码 |
| URL | Typecho 辅助方法直接输出，未统一校验 | 读取 Typecho 属性，先校验再转义 |
| 新标签页 | `_blank` 未设置 `rel` | 保留 `_blank`，统一补 `noopener noreferrer` |
| 无障碍 | 原生链接可操作，但没有明确焦点态和新窗口说明 | 补 `:focus-visible` 与可访问名称 |
| 数据库 | 模块不读取数据库 | 保持零查询、零写入 |

## 四、URL 读取与校验

### 4.1 Typecho API 约束

必须按以下方式读取：

```php
$articleFeedUrl = $this->options->feedUrl;
$commentsFeedUrl = $this->options->commentsFeedUrl;
$faqIconUrl = themeResourceUrl('/images/theme-tool/faq.png');
```

禁止以下写法：

```php
$articleFeedUrl = $this->options->feedUrl();
$commentsFeedUrl = $this->options->commentsFeedUrl();
$faqIconUrl = $this->options->themeUrl('/images/theme-tool/faq.png');
```

原因是后者默认直接 `echo`，赋值结果不是可校验的 URL。

禁止自行拼接 `/feed`、`/feed/comments`、主题目录或站点域名；路由必须继续由 Typecho 生成。

### 4.2 公共校验函数

在 [utils.php](src/functions/utils.php) 增加通用 `isSafeHttpUrl()`：

- 只接受字符串。
- 去除首尾空白后不能为空。
- 只允许 `http` / `https`。
- 要求 `parse_url()` 能识别有效 host。
- 拒绝空白字符、控制字符、引号和尖括号。

现有 `isSafeImageUrl()` 改为复用 `isSafeHttpUrl()`，避免两套相同校验规则。

模块不在模板文件中重复声明校验函数；最终统一落点为公共工具文件。

### 4.3 输出规则

- 所有动态 `href`、`src`、`title`、`aria-label` 均使用 `headEscape()`。
- 固定可见文案可以直接写，但进入属性时仍统一转义或通过静态常量输出。
- 无效 RSS 链接跳过对应项，不输出空 `href`。
- 无效图标地址只跳过图片，不隐藏已有有效链接和文字。
- FAQ 地址固定为 `https://mulingyuer.github.io/Typecho_Theme_JJ/`，不读取后台配置。

## 五、目标模板结构

```php
<?php
$themeToolItems = array();

if ($this->user->hasLogin()) {
  $themeToolItems[] = array(
    'title' => 'FAQ主题使用指南',
    'href' => 'https://mulingyuer.github.io/Typecho_Theme_JJ/',
    'icon' => themeResourceUrl('/images/theme-tool/faq.png')
  );
}

$themeToolItems[] = array(
  'title' => '博客文章RSS订阅',
  'href' => $this->options->feedUrl,
  'icon' => themeResourceUrl('/images/theme-tool/rss_article.png')
);

$themeToolItems[] = array(
  'title' => '博客评论RSS订阅',
  'href' => $this->options->commentsFeedUrl,
  'icon' => themeResourceUrl('/images/theme-tool/rss_comments.png')
);

$themeToolItems = array_values(array_filter(
  $themeToolItems,
  static function ($item) {
    return is_array($item)
      && isset($item['href'])
      && isSafeHttpUrl($item['href']);
  }
));
?>
```

列表为空时立即结束，不渲染容器。非空时输出：

```html
<nav class="theme-tool" aria-label="主题工具">
  <ul class="theme-tool-content">
    <li class="theme-tool-item-wrap">
      <a
        class="theme-tool-item"
        href="..."
        target="_blank"
        rel="noopener noreferrer"
        title="..."
        aria-label="...（在新窗口打开）"
      >
        <span class="theme-tool-item-img-wrap" aria-hidden="true">
          <img
            class="theme-tool-item-img"
            src="..."
            alt=""
            width="36"
            height="36"
            loading="lazy"
            decoding="async"
          >
        </span>
        <span class="theme-tool-item-title">...</span>
      </a>
    </li>
  </ul>
</nav>
```

图标旁已有完整可见标题，因此图片使用 `alt=""`；图片包装元素增加 `aria-hidden="true"`，避免失败图标或装饰语义重复朗读。

## 六、图片与资源优化

### 6.1 资源尺寸

现有三张资源的真实尺寸均为 `512 × 512`。将其重新生成并替换为：

- `72 × 72` PNG，供 `36 × 36` 布局区域提供 2 倍图效果。
- 保持现有文件名与透明度。
- 使用现有 `sharp` 开发依赖完成一次性转换，不新增依赖、运行时预处理器或 CDN。
- 对比替换前后的文件大小与清晰度；转换后单个文件必须小于原文件，且图标边缘无明显劣化。

不为三张固定小图引入 WebP 降级逻辑、响应式图片、字体图标或远程资源。

### 6.2 浏览器加载

- 保持固定 `36px × 36px` 包装尺寸，防止布局偏移。
- `<img>` 设置 `width="36" height="36"`、`loading="lazy"`、`decoding="async"`。
- 当前 `.main-right` 在不超过 `1000px` 时隐藏；懒加载可避免隐藏侧栏不必要的图片请求。
- 图片失败时不移除链接或标题，不增加重试、`data-src`、占位 GIF 或 JavaScript 兜底。
- 不添加 `fetchpriority="high"` 或预连接；这些图标不是关键首屏资源。

## 七、无 JavaScript 方案

[index.ts](src/modules/home/theme-tool/index.ts) 只保留：

```ts
import "./style.scss";
```

并说明：

- 模块不新增 IntersectionObserver、网络请求、DOM 状态、Vue 或事件监听。
- 删除作者备注或无效注释只做代码清理，不计入性能收益。
- 三个页面入口继续导入模块样式，避免破坏当前模块自包含和按页打包关系。
- 如果构建产物中的页面入口产生 JS，要确认它来自既有共享模块；不能仅因存在样式-only import 就判定该模块产生运行时逻辑。

## 八、样式调整

修改 [style.scss](src/modules/home/theme-tool/style.scss)：

- 在模块作用域内重置 `ul`、`li` 的默认 `margin`、`padding`、`list-style`。
- 保留现有 `.theme-tool`、`.theme-tool-content`、`.theme-tool-item` 类名。
- 保留现有间距、颜色、图片 80% 的视觉比例。
- 增加清晰可见且不依赖颜色单一变化的 `:focus-visible` 样式。
- `:active` 不能通过降低整行透明度使标题不可读；只调整背景或使用轻微视觉反馈。
- 添加 `min-width: 0` 和安全换行规则，防止窄屏或异常标题溢出。
- 焦点样式不得被图片包装层或容器圆角裁切。

不改写全局 `<ul>`、`a` 或标题样式。

## 九、行为边界

| 场景 | 期望 |
| --- | --- |
| 未登录 | 不渲染 FAQ，仅渲染有效 RSS 项 |
| 已登录 | FAQ 与两个有效 RSS 项按顺序渲染 |
| RSS 地址为空、非法协议或含控制字符 | 跳过对应 RSS 项 |
| 图标地址非法 | 保留链接与标题，不输出图片 `src` |
| 两个 RSS 均无效且未登录 | 不渲染 `.theme-tool` |
| 三项链接均无效 | 不渲染 `.theme-tool` |
| 禁用 JavaScript | 链接、标题、登录逻辑均由 PHP 直接渲染 |
| 图标加载失败 | 文字与链接保持可用，不触发重试 |
| 视口不超过 `1000px` | 侧栏隐藏，图标不应优先加载 |
| 深色模式和窄屏 | 继续使用现有颜色变量，不重叠、不横向溢出 |

## 十、验证清单

### 10.1 功能与边界

- 未登录访问首页、分类页、归档页时仅出现有效 RSS 项。
- 登录后三个链接顺序为 FAQ、文章 RSS、评论 RSS。
- 三页复用结果一致，不修改调用方式。
- 人工模拟空值、非法协议、控制字符后仅跳过对应项。
- 所有有效项均保留 `_blank`、`rel="noopener noreferrer"` 和新窗口说明。
- `title`、`aria-label`、URL 属性不会因引号、尖括号或控制字符破坏 HTML。
- 图片失败后链接仍可点击，文字仍可见。
- 禁用 JavaScript 后功能不受影响。

### 10.2 性能

- 记录图片替换前后的文件体积、页面请求数量和压缩后传输量。
- 桌面侧栏可见时，三项图标总请求数不多于现状。
- 宽度不超过 `1000px` 时，确认隐藏侧栏不会触发优先图片请求。
- 测量模块加载前后的容器尺寸，确认无明显布局偏移。
- 比较构建前后页面入口产物；样式-only 导入不得引入新的业务运行时代码。

### 10.3 构建与代码质量

- 容器内执行 `php -l` 检查修改后的 PHP 模板和 `utils.php`。
- 执行 `pnpm check`。
- 执行 `pnpm build`；若命令因现有已知现象返回非零，以实际产物与错误日志判断。
- 构建末端不得出现 U+FFFD 或 `锟` 乱码告警。
- 确认 [dist/](dist/) 通过 theme-assembler 同步到 [docker/themes/Typecho_Theme_JJ/](docker/themes/Typecho_Theme_JJ/)。
- 不执行三库数据库回归验证，因为本模块未查询、写入或解析数据库字段；仅在 `isSafeHttpUrl()` 的单元行为通过后，再执行模板页面验证。

### 10.4 无障碍与响应式

- Tab 键可按视觉顺序聚焦所有可见链接。
- `:focus-visible` 在浅色、深色、悬停和按下状态下均清晰可见。
- 屏幕阅读器读取的是导航名称、链接标题和“在新窗口打开”，不会重复朗读装饰图片。
- 缩放到窄屏或文本放大后不出现横向溢出、标题重叠或焦点被裁切。

## 十一、不做的事

- 不新增主题配置项、数据库字段或数据库查询。
- 不新增 API、Vue、Axios、状态库或事件系统。
- 不改变 FAQ 的登录可见策略。
- 不改变三个链接当前的新标签页行为。
- 不手写 Typecho feed 路由或主题目录拼接。
- 不为固定图标引入 GIF 占位、CDN、代理、预连接或预加载器。
- 不把工具模块改为文章卡片、推荐模块或 SEO 数据模块。
- 不为该模块生成 JSON-LD、隐藏关键词或隐藏标题。
