# Footer PHP 优雅重构计划

> 状态：已实施；PHP 语法、产物构建、乱码校验和本地 MySQL 环境首页渲染已通过，三库页面回归待在各 compose 环境确认
>
> 目标：在不改变现有页脚行为、视觉和兼容性的前提下，减少 [src/modules/footer/footer.php](src/modules/footer/footer.php) 中重复的变量、条件判断和重复 HTML。
>
> 本文档只规划重构，不扩大 todo7 中已经完成的功能范围。

## 一、现状判断

todo7 已完成的功能和边界应全部保留：

- `about`、`links` 通过 `getHidePages()` 一次读取。
- 站点地图由 `getSitemapUrl()` 通过 Typecho 路由生成。
- 独立页、站点地图、站点 URL 和邮箱均经过合法性校验。
- 动态文本与属性统一使用 `headEscape()`。
- 无效链接不会生成空 `<a>`。
- 外链补齐 `noopener noreferrer`。
- 模块仍由 PHP 服务端直出，不增加前端运行时逻辑。

当前文件变得繁琐的主要原因不是业务逻辑过多，而是三类职责集中在模板里：

1. 从 Typecho Widget、Options 和 Author 中读取原始数据。
2. 将原始数据加工为可渲染状态。
3. 使用多段相似的 `if` 输出 HTML。

因此，应简化“职责分布”和“重复结构”，而不是删除必要校验，也不应为了减少几行代码而牺牲可读性。

## 二、推荐方案

推荐采用“页脚视图模型 + 模板声明式渲染”：

```text
PHP 原始数据
  -> 视图模型（已校验、已归一化、已过滤）
  -> 模板只负责循环与输出
```

视图模型只包含渲染需要的最终状态，例如：

```php
array(
    'navigation' => array(
        array(
            'label' => '关于',
            'title' => '关于',
            'href' => 'https://example.com/about.html',
            'target' => '_self',
            'rel' => '',
        ),
    ),
    'siteTitle' => '...',
    'siteUrl' => '...',
    'address' => '...',
    'email' => '...',
    'emailHref' => 'mailto:...',
    'copyrightYear' => '2026',
)
```

最终模板的导航部分应接近：

```php
<?php if (!empty($footer['navigation'])): ?>
  <nav class="footer-item footer-links" aria-label="站点链接">
    <?php foreach ($footer['navigation'] as $item): ?>
      <a
        href="<?php echo headEscape($item['href']); ?>"
        target="<?php echo headEscape($item['target']); ?>"
        <?php if ($item['rel'] !== ''): ?>rel="<?php echo headEscape($item['rel']); ?>"<?php endif; ?>
        title="<?php echo headEscape($item['title']); ?>"
      ><?php echo headEscape($item['label']); ?></a>
    <?php endforeach; ?>
  </nav>
<?php endif; ?>
```

## 三、不推荐的方案

### 3.1 把所有逻辑压缩到三元表达式

例如把邮箱输出写成大量嵌套三元表达式，或把链接条件塞进 HTML 属性中。

问题：

- 不利于 PHP 语法检查和人工审查。
- 容易改变空值、非法邮箱和转义分支。
- 行数减少，但理解成本上升。

### 3.2 为每个字段新增小函数

例如分别增加 `getFooterSiteTitle()`、`getFooterSiteUrl()`、`getFooterEmail()` 等。

问题：

- 只为单处调用服务，容易造成函数碎片化。
- 全局 PHP 函数命名空间持续膨胀。
- 真正的重复来自模板结构，而不是数据读取。

### 3.3 新建通用 HTML 渲染器

例如用函数生成任意 `<a>`、动态属性或完整页脚 HTML。

问题：

- 模板层仍需可读地直接呈现最终 HTML。
- 通用渲染器会隐藏语义、属性顺序和 Typecho 输出行为。
- 不符合“公共函数抽取数据，不在工具函数中承担页面展示”的分层目标。

## 四、实施步骤

### 4.1 增加单一页脚数据入口

在 [src/functions/utils.php](src/functions/utils.php) 中新增一个公开入口，建议命名为：

```php
getFooterViewData($page)
```

职责：

1. 一次调用 `getHidePages($page, array('about', 'links'))`。
2. 一次读取站点地图 URL。
3. 读取并归一化站点标题、地址、邮箱、站点 URL。
4. 统一计算 `mailto:`、版权链接和外链属性。
5. 过滤所有不应渲染的导航项。
6. 返回纯数组，不输出 HTML，不依赖 DOM。

输入边界：

- `$page` 是当前 Typecho archive/widget 对象。
- 函数只读取 Typecho Widget 配置，不修改其字段。
- 返回结构必须完整，即使数据为空也返回固定键，模板无需重复使用 `isset()`。

建议返回结构：

```php
array(
    'navigation' => array(),
    'siteTitle' => '',
    'siteHref' => '',
    'address' => '',
    'email' => '',
    'emailHref' => '',
    'copyrightYear' => '',
)
```

其中 `siteHref` 和 `emailHref` 为空表示以纯文本展示。这样模板不再分别保存 `$hasSiteUrl`、`$hasFooterEmail`。

### 4.2 统一导航数据结构

把“关于、友链、站点地图”都映射成同一种结构：

```php
array(
    'label' => '',
    'title' => '',
    'href' => '',
    'target' => '_self',
    'rel' => '',
)
```

映射规则：

- 关于：使用独立页标题和 permalink，`target="_self"`。
- 友链：使用独立页标题和 permalink，`target="_self"`。
- 站点地图：固定标题“站点地图”，`target="_blank"`，`rel="noopener noreferrer"`。
- 空 `href` 的项在进入视图模型前过滤，不让模板判断具体业务链接是否有效。

模板由三段重复 `<a>` 改为一个 `foreach`。

### 4.3 收敛模板变量

[src/modules/footer/footer.php](src/modules/footer/footer.php) 仅保留：

```php
$footer = getFooterViewData($this);
```

删除以下模板级拆解变量：

- `$footerLinks`
- `$aboutLink`
- `$linksLink`
- `$sitemapLink`
- `$siteTitle`
- `$siteUrl`
- `$footerAddress`
- `$footerEmail`
- `$hasSiteUrl`
- `$hasFooterEmail`
- `$hasFooterLinks`

模板直接从 `$footer` 读取最终数据。字段名称保持短而明确，不使用动态键或可变变量。

### 4.4 保持特殊内容的显式分支

以下内容仍应使用少量明确分支，不强行全部做成循环：

- 邮箱：有效时输出 `mailto:`，否则输出纯文本。
- 版权：有效站点 URL 输出链接，否则输出纯文本。
- 备案：保留 `$this->options->filing()`，避免改变 Typecho 主题扩展点。
- Typecho 外链：继续直接书写固定 HTML。

只把结构稳定且真实重复的“页脚导航”抽成循环，不为两个特殊文本项建立复杂组件模型。

### 4.5 保持安全边界

重构必须保留以下规则：

- 只进入视图模型的 URL 才允许输出。
- 独立页仍通过 `isSafeSameSiteUrl()` 校验。
- 站点 URL 仍通过 `isSafeHttpUrl()` 校验。
- 邮箱仍通过 `filter_var(..., FILTER_VALIDATE_EMAIL)` 校验。
- 所有可变文本和属性仍经过 `headEscape()`。
- 不在视图模型中预转义数据，避免转义被重复执行或 HTML 被错误输出。
- 不读取或修改文章 `fields`。
- 不新增原生 SQL、数据库表或跨库专属逻辑。

## 五、测试设计

本次重构重点是“结果不变”，测试案例应覆盖输出分支，而不是只检查代码行数。

### 5.1 视图模型测试

至少覆盖：

- 关于、友链、站点地图都存在。
- 仅部分导航项存在。
- 所有导航项都不存在。
- 站点 URL 有效与无效。
- 邮箱有效与无效。
- 站点标题、地址包含引号、尖括号和空白。
- 站点地图插件停用。

若仓库当前没有 PHP 单元测试框架，不为本次重构单独引入测试依赖，使用 Docker 环境中的页面级渲染验证。

### 5.2 页面回归

分别在 MySQL 8.0、PostgreSQL、SQLite 环境验证：

- 首页可正常输出页脚。
- 分类、归档和其他复用页脚的页面不受影响。
- 隐藏独立页仍可显示。
- 草稿独立页不显示。
- 无效链接不产生空 `href`。
- 邮箱和版权分支与改造前一致。
- 备案和 Typecho 链接仍存在。
- 禁用 JavaScript 后页脚行为不变。

### 5.3 构建验证

- 对修改后的 PHP 文件执行 Docker 内 `php -l`。
- 执行 `pnpm check`。
- 执行 `pnpm build`。
- 确认产物无 U+FFFD、`锟` 等乱码。
- 对比改造前后 HTML 的关键属性、文案和 DOM 层级。

## 六、实施顺序

1. 为视图模型补充完整的返回结构和导航项生成逻辑。
2. 保留现有公共函数，不修改 `getHidePages()`、`getSitemapUrl()` 的公开行为。
3. 修改 [src/modules/footer/footer.php](src/modules/footer/footer.php) 使用视图模型。
4. 用循环替换三个重复导航链接。
5. 只保留邮箱、版权和备案这几个真正不同的分支。
6. 运行 PHP 语法、格式、构建和三库页面回归。
7. 对比输出快照，确认没有视觉或行为回归。
8. 若回归确认通过，再更新相关计划状态。

## 七、预期效果

- `footer.php` 顶部从十多个预处理变量收敛为一个 `$footer`。
- 导航链接由重复代码变为单一循环。
- 业务校验集中在视图模型，模板只表达结构。
- 不新增数据库查询、网络请求、JS、配置或插件依赖。
- todo7 已实现的安全性、路由兼容和三库兼容行为保持不变。
- 后续增加页脚导航项时，只需增加视图模型条目，不复制一组 HTML。

## 八、本次重构的明确边界

不做以下事情：

- 不修改页脚文案、顺序和视觉样式。
- 不把页脚改成 Vue 组件。
- 不引入模板引擎或第三方 PHP 依赖。
- 不修改 AutoSitemap 插件。
- 不增加后台主题设置。
- 不为模板增加通用 HTML 渲染器。
- 不改变 `getHidePages()`、`getHidePage()`、`getSitemapUrl()` 的兼容接口。
- 不顺带修复与页脚无关的公共函数或模板。

