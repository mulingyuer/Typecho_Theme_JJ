# 文章点赞功能最小优化方案

> 状态：待实施  
> 目标：用最少的代码修复安全问题，并提供基础的重复点击防护。  
> 约束：MySQL / PostgreSQL / SQLite 三库通用、零原生 SQL、不新增数据表、不引入第三方依赖。

## 一、目标

1. 保证点赞接口只能让文章的 `likes` 加一。
2. 使用 Cookie 阻止普通用户重复点赞。
3. 前端防止请求期间连续点击。
4. 修正点赞按钮的初始状态和接口错误处理。

## 二、明确不做

- 不做服务端严格去重。
- 不做 IP、用户或文章维度限流。
- 不生成页面令牌。
- 不做 CAS、并发重试和文件锁。
- 不记录风控日志。
- 不提供取消点赞、任意设值或读取字段能力。
- 不引入伴生插件、数据表或第三方服务。

已知限制：用户清除 Cookie 后可以再次点赞；此方案只解决误操作和普通重复点击，不承诺防止恶意刷赞。

## 三、服务端设计

### 3.1 Cookie

使用 `Typecho_Cookie` 保存当前浏览器已点赞的文章 `cid`：

```php
__jj_likes = '1,2,3,15'
```

规则：

- Cookie 只保留最近点赞的 100 篇文章。
- 点赞成功后才写 Cookie。
- 如果 Cookie 已包含当前文章 `cid`，直接返回已点赞状态，不更新数据库。
- Cookie 是普通可见状态，不作为安全边界；服务端仍只允许固定加一。

### 3.2 接口准入

仅接受以下请求：

- 请求方法为 POST。
- 路由命中已发布文章或独立页。
- 参数 `themeAction=promo`。

不读取客户端传入的 `operate`、`field`、`value`。旧参数可继续传，但接口固定执行 `likes + 1`。

### 3.3 更新逻辑

1. 从当前归档对象读取最新 `likes`。
2. 判断 Cookie 是否已经包含当前 `cid`。
3. 未点赞时将点赞数加一。
4. 通过 Typecho API 更新自定义字段。
5. 返回最新点赞数。

查询和写入继续使用 Typecho 提供的 API / `Typecho_Db` 构造器，不编写原生 SQL。

## 四、接口契约

请求：

```text
POST {文章地址}?themeAction=promo
```

成功新增点赞：

```json
{
  "status": 1,
  "msg": "点赞成功",
  "likes": 12,
  "liked": true
}
```

已经点赞：

```json
{
  "status": 1,
  "msg": "你已经点过赞了",
  "likes": 12,
  "liked": true
}
```

失败：

```json
{
  "status": 0,
  "msg": "点赞失败"
}
```

前端请求参数不再传递 `operate`、`field` 或 `value`。

## 五、前端改动

修改 [src/modules/article-tool/article-tool.php](src/modules/article-tool/article-tool.php)：

- 点赞按钮输出当前点赞数。
- 根据 Cookie 判断初始 `active` 状态。
- 增加 `data-liked` 和 `aria-pressed`。
- 增加键盘交互需要的语义或事件。

修改 [src/modules/article-tool/index.ts](src/modules/article-tool/index.ts)：

- 点击前先检查 `data-liked`。
- 请求期间设置 busy 标记，禁止重复提交。
- 成功后更新点赞数和 `active` 状态。
- 重复点赞直接提示，不重复修改计数。
- 失败时保留原有计数和状态。
- 支持 Enter / Space。

修改 [src/api/article.ts](src/api/article.ts)：

- `postLike(url)` 只发送 POST。
- 不再提交 `operate=inc` 和 `field=likes`。
- 请求失败时不自动重试。

## 六、PHP 函数改动

修改 [src/functions/utils.php](src/functions/utils.php)：

- 删除旧 `promo()` 对 `get/set/inc/dec` 的分支。
- 新接口只执行点赞加一。
- `themeInit()` 同时支持文章页和独立页。
- 保留公共 Cookie 读取/写入逻辑，避免模板和接口重复实现。
- 确保自定义字段统一通过 `parseFields()` 解析。

## 七、验证清单

| 用例 | 预期 |
| --- | --- |
| 首次点赞 | 点赞数加一，按钮高亮 |
| 再次点击 | 点赞数不变，提示已点赞 |
| 刷新页面 | 点赞数正确，按钮保持已点赞状态 |
| 清除 Cookie 后点赞 | 允许再次加一 |
| 请求包含 `operate=set&value=99999` | 忽略参数，最多加一 |
| 非 POST 请求 | 不修改数据 |
| 独立页点赞 | 行为与文章页一致 |
| 连续点击 | 同一时间只发送一个请求 |
| 不存在或不可用的内容 | 不写入数据，返回失败 |

构建与语法检查：

```bash
pnpm check
pnpm build
```

PHP 文件在 Docker 容器内执行 `php -l`。涉及点赞写入的功能仍需在 SQLite、MySQL 8.0、PostgreSQL 环境各验证一次。
