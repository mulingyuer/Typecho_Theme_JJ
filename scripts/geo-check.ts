/*
 * GEO/SEO 抓取校验脚本（使用 Node 原生能力，无第三方依赖）。
 *
 * 用法：
 *   pnpm geo-check
 *   GEO_BASE_URL=https://jj.test GEO_CHECK_INSECURE=1 pnpm geo-check
 *   pnpm geo-check ./geo-pages.json https://jj.test
 */
import http from "node:http";
import https from "node:https";
import { readFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";

type PageType =
	| "home"
	| "post"
	| "page"
	| "archive"
	| "category"
	| "tag"
	| "search"
	| "author"
	| "date"
	| "error"
	| "feed"
	| "ajax"
	| "robots"
	| "llms";

interface PageExpectation {
	url: string;
	type?: PageType;
	indexable?: boolean;
	expectStatus?: number;
	/** 仅做基础状态码检查（如 robots/feed） */
	statusOnly?: boolean;
	/** llms 边界测试：要求至少包含指定数量的 Markdown 链接，并抽查首尾与批次边界链接返回 200 */
	expectMinLinks?: number;
}

interface PagesFile {
	baseUrl?: string;
	pages: PageExpectation[];
}

interface FetchResult {
	status: number;
	body: string;
	/** 原始响应字节，用于严格 UTF-8 校验 */
	bytes: Uint8Array;
	headers: Record<string, string | string[] | undefined>;
	url: string;
}

const insecure = process.env.GEO_CHECK_INSECURE === "1" || process.env.GEO_CHECK_INSECURE === "true";

async function requestUrl(url: string, headers: Record<string, string> = {}, redirects = 0): Promise<FetchResult> {
	return new Promise((resolvePromise, reject) => {
		const client = url.startsWith("https:") ? https : http;
		const req = client.request(
			url,
			{
				method: "GET",
				headers,
				rejectUnauthorized: !insecure,
				timeout: 20000
			},
			(res) => {
				const status = res.statusCode ?? 0;
				const location = res.headers.location;
				if (status >= 300 && status < 400 && typeof location === "string" && redirects < 5) {
					res.resume();
					const nextUrl = new URL(location, url).href;
					requestUrl(nextUrl, headers, redirects + 1).then(resolvePromise, reject);
					return;
				}
				const chunks: Uint8Array[] = [];
				res.on("data", (chunk: Buffer) => chunks.push(new Uint8Array(chunk)));
				res.on("end", () => {
					const total = chunks.reduce((sum, chunk) => sum + chunk.length, 0);
					const bytes = new Uint8Array(total);
					let offset = 0;
					for (const chunk of chunks) {
						bytes.set(chunk, offset);
						offset += chunk.length;
					}
					resolvePromise({
						status,
						body: new TextDecoder("utf-8").decode(bytes),
						bytes,
						headers: res.headers,
						url
					});
				});
			}
		);
		req.on("timeout", () => {
			req.destroy(new Error("request timeout"));
		});
		req.on("error", reject);
		req.end();
	});
}

function readJsonLdScripts(html: string): string[] {
	const scripts: string[] = [];
	const pattern = /<script\b[^>]*type=["']application\/ld\+json["'][^>]*>([\s\S]*?)<\/script>/gi;
	let match: RegExpExecArray | null;
	while ((match = pattern.exec(html)) !== null) {
		scripts.push(match[1]);
	}
	return scripts;
}

function collectIds(node: unknown, definitions: Set<string>, references: Set<string>, isRoot = true): void {
	if (Array.isArray(node)) {
		for (const item of node) {
			collectIds(item, definitions, references, false);
		}
		return;
	}
	if (!node || typeof node !== "object") return;
	const record = node as Record<string, unknown>;
	if (typeof record["@id"] === "string") {
		const keys = Object.keys(record);
		const isReference = !isRoot && keys.length === 1;
		if (isReference) {
			references.add(record["@id"]);
		} else {
			definitions.add(record["@id"]);
		}
	}
	for (const value of Object.values(record)) {
		if (value && typeof value === "object") {
			collectIds(value, definitions, references, false);
		}
	}
}

function getGraphEntities(html: string): { types: string[]; errors: string[] } {
	const types: string[] = [];
	const errors: string[] = [];
	const scripts = readJsonLdScripts(html);
	if (scripts.length === 0) {
		return { types, errors };
	}
	for (const script of scripts) {
		let parsed: unknown;
		try {
			parsed = JSON.parse(script);
		} catch (error) {
			errors.push(`JSON-LD 无法解析: ${(error as Error).message}`);
			continue;
		}
		if (!parsed || typeof parsed !== "object") {
			errors.push("JSON-LD 根节点不是对象");
			continue;
		}
		const root = parsed as Record<string, unknown>;
		if (root["@context"] !== "https://schema.org") {
			errors.push("JSON-LD 缺少 https://schema.org @context");
		}
		const graph = root["@graph"];
		if (!Array.isArray(graph)) {
			errors.push("JSON-LD 根节点缺少 @graph");
			continue;
		}
		const definitions = new Set<string>();
		const references = new Set<string>();
		collectIds(graph, definitions, references);
		for (const ref of references) {
			if (!definitions.has(ref)) {
				errors.push(`JSON-LD 引用了不存在的 @id: ${ref}`);
			}
		}
		for (const entity of graph) {
			if (entity && typeof entity === "object" && typeof (entity as Record<string, unknown>)["@type"] === "string") {
				types.push(String((entity as Record<string, unknown>)["@type"]));
			}
		}
	}
	return { types, errors };
}

function getMetaContent(html: string, name: string): string | null {
	const pattern = new RegExp(`<meta\\b[^>]*name=["']${name}["'][^>]*content=["']([^"']*)["'][^>]*>`, "i");
	const match = pattern.exec(html);
	if (match) return match[1];
	const reversed = new RegExp(`<meta\\b[^>]*content=["']([^"']*)["'][^>]*name=["']${name}["'][^>]*>`, "i");
	const reverseMatch = reversed.exec(html);
	return reverseMatch ? reverseMatch[1] : null;
}

function getCanonicalUrls(html: string): string[] {
	const urls: string[] = [];
	const pattern = /<link\b[^>]*rel=["']canonical["'][^>]*>/gi;
	let match: RegExpExecArray | null;
	while ((match = pattern.exec(html)) !== null) {
		const href = /href=["']([^"']*)["']/i.exec(match[0]);
		urls.push(href ? href[1] : "");
	}
	return urls;
}

function hasArticleLinks(html: string): boolean {
	return /<article\b[^>]*class=["'][^"']*article-card[^"']*["'][^>]*>[\s\S]*?<a\b[^>]*href=["']https?:\/\/[^"']+["']/i.test(
		html
	);
}

function getMarkdownLinkUrls(text: string): string[] {
	const urls: string[] = [];
	const pattern = /\[[^\]]*\]\(([^)]*)\)/g;
	let match: RegExpExecArray | null;
	while ((match = pattern.exec(text)) !== null) {
		urls.push(match[1]);
	}
	return urls;
}

function validateLlms(page: PageExpectation, result: FetchResult): string[] {
	const errors: string[] = [];
	let text: string;
	try {
		text = new TextDecoder("utf-8", { fatal: true }).decode(result.bytes);
	} catch {
		return ["llms.txt 不是有效的 UTF-8 文本"];
	}
	if (!/<!--\s*由 JJ 主题自动生成 llms\.txt/.test(text)) {
		errors.push("llms.txt 缺少自动生成标记");
	}
	if (!/^# \S/m.test(text)) {
		errors.push("llms.txt 缺少一级标题");
	}
	if (!/JJ-SEO-SIGNATURE: [0-9a-f]{64}/.test(text)) {
		errors.push("llms.txt 缺少自动生成签名");
	}
	const links = getMarkdownLinkUrls(text);
	for (const link of links) {
		if (!/^https?:\/\/\S+$/i.test(link)) {
			errors.push(`llms.txt 存在非绝对 HTTP(S) 链接: ${link}`);
		}
	}
	const seen = new Set<string>();
	for (const link of links) {
		if (seen.has(link)) {
			errors.push(`llms.txt 存在重复 URL: ${link}`);
		}
		seen.add(link);
	}
	if (/\/admin\b/i.test(text) || /(^|[^a-z])admin([^a-z]|$)/i.test(text)) {
		errors.push("llms.txt 不应包含后台地址");
	}
	if (/seed\d+@example\.com/i.test(text)) {
		errors.push("llms.txt 不应包含测试邮箱");
	}
	if (/\[hide(?:at)?\]/i.test(text)) {
		errors.push("llms.txt 不应包含 [hide] 原始短代码");
	}
	const forbidden = (process.env.GEO_CHECK_LLMS_FORBIDDEN ?? "")
		.split(",")
		.map((item) => item.trim())
		.filter((item) => item !== "");
	for (const marker of forbidden) {
		if (text.includes(marker)) {
			errors.push(`llms.txt 不应包含禁止内容: ${marker}`);
		}
	}
	if (typeof page.expectMinLinks === "number" && links.length < page.expectMinLinks) {
		errors.push(`llms.txt 链接数 ${links.length} 小于期望 ${page.expectMinLinks}`);
	}
	return errors;
}

function getBoundaryIndexes(count: number): number[] {
	if (count <= 0) return [];
	const indexes = new Set<number>([0, count - 1]);
	for (const boundary of [99, 100, 199, 200]) {
		if (boundary < count) {
			indexes.add(boundary);
		}
		if (boundary + 1 < count) {
			indexes.add(boundary + 1);
		}
	}
	return [...indexes].filter((index) => index >= 0 && index < count).sort((a, b) => a - b);
}

async function checkLlmsBoundaryLinks(result: FetchResult): Promise<string[]> {
	const errors: string[] = [];
	let text: string;
	try {
		text = new TextDecoder("utf-8", { fatal: true }).decode(result.bytes);
	} catch {
		return errors;
	}
	const links = getMarkdownLinkUrls(text).filter((link) => /^https?:\/\//i.test(link));
	const checks = await Promise.all(
		getBoundaryIndexes(links.length).map(async (index) => {
			const link = links[index];
			try {
				const response = await requestUrl(link);
				return response.status === 200 ? "" : `llms.txt 第 ${index + 1} 条链接返回 ${response.status}: ${link}`;
			} catch (error) {
				return `llms.txt 第 ${index + 1} 条链接请求失败: ${link} (${(error as Error).message})`;
			}
		})
	);
	for (const message of checks) {
		if (message !== "") {
			errors.push(message);
		}
	}
	return errors;
}

interface DocumentSections {
	htmlCount: number;
	headCount: number;
	bodyCount: number;
	headClose: number;
	bodyOpen: number;
	head: string;
	body: string;
}

function getDocumentSections(html: string): DocumentSections {
	const lower = html.toLowerCase();
	const headOpen = lower.indexOf("<head");
	const headClose = lower.indexOf("</head>");
	const bodyOpen = lower.indexOf("<body");
	const bodyClose = lower.indexOf("</body>");
	const headTagEnd = headOpen >= 0 ? lower.indexOf(">", headOpen) : -1;
	return {
		htmlCount: (html.match(/<html\b/gi) ?? []).length,
		headCount: (html.match(/<head\b/gi) ?? []).length,
		bodyCount: (html.match(/<body\b/gi) ?? []).length,
		headClose,
		bodyOpen,
		head: headTagEnd >= 0 && headClose > headTagEnd ? html.slice(headTagEnd + 1, headClose) : "",
		body: bodyOpen >= 0 && bodyClose > bodyOpen ? html.slice(bodyOpen, bodyClose + "</body>".length) : ""
	};
}

function validateDocumentStructure(html: string): string[] {
	const errors: string[] = [];
	const sections = getDocumentSections(html);
	if (sections.htmlCount !== 1 || sections.headCount !== 1 || sections.bodyCount !== 1) {
		errors.push(`文档结构异常: html=${sections.htmlCount}, head=${sections.headCount}, body=${sections.bodyCount}`);
		return errors;
	}
	if (sections.head === "" || sections.body === "") {
		errors.push("缺少完整的 head/body 闭合标签");
		return errors;
	}
	if (sections.headClose > sections.bodyOpen) {
		errors.push("</head> 位于 <body> 之后");
		return errors;
	}

	const { head, body } = sections;

	// head 必需标签
	if (!/<title\b/i.test(head)) {
		errors.push("<head> 缺少 title");
	}
	if (!/<link\b[^>]*rel=["']canonical["']/i.test(head)) {
		errors.push("<head> 缺少 canonical link");
	}
	if (!/<meta\b[^>]*name=["']robots["']/i.test(head)) {
		errors.push("<head> 缺少 robots meta");
	}
	if (!/<link\b[^>]*rel=["']icon["']/i.test(head)) {
		errors.push("<head> 缺少 favicon link");
	}
	if (!/<link\b[^>]*rel=["']stylesheet["']/i.test(head)) {
		errors.push("<head> 缺少 CSS link");
	}
	if (!/<link\b[^>]*rel=["']modulepreload["']/i.test(head)) {
		errors.push("<head> 缺少 modulepreload link");
	}
	if (!/<script\b/i.test(head)) {
		errors.push("<head> 缺少主题 head 脚本");
	}
	if (/<script\b[^>]*globalError\.js/i.test(body)) {
		errors.push("主题 head 脚本 globalError.js 位于 <body>");
	}

	// head 内不得有裸文本（例如 Typecho 输出型 API 泄漏的关键词）
	const headText = head
		.replace(/<!--[\s\S]*?-->/g, "")
		.replace(/<(script|style|title|noscript)\b[\s\S]*?<\/\1>/gi, "")
		.replace(/<[^>]+>/g, "")
		.trim();
	if (headText !== "") {
		errors.push(`<head> 内存在裸文本: ${headText.slice(0, 80)}`);
	}

	// keywords meta 必须完整且非空
	const keywords = getMetaContent(head, "keywords");
	if (keywords !== null && keywords.trim() === "") {
		errors.push("meta keywords 内容为空");
	}
	if (/typecho,php,blog/i.test(html) && (keywords === null || keywords.trim() === "")) {
		errors.push("站点关键词未包含在 head 的 meta keywords 中");
	}

	// body 内不得出现应由 head 持有的标签（JSON-LD script 允许）
	if (/<title\b/i.test(body)) {
		errors.push("<body> 内出现 title 标签");
	}
	if (/<meta\b/i.test(body)) {
		errors.push("<body> 内出现 meta 标签");
	}
	if (/<link\b/i.test(body)) {
		errors.push("<body> 内出现 link 标签");
	}

	return errors;
}

function validatePage(page: PageExpectation, result: FetchResult): string[] {
	const errors: string[] = [];
	const type = page.type ?? "home";
	const isError = type === "error";
	const expectStatus = page.expectStatus ?? (isError ? 404 : 200);
	if (result.status !== expectStatus) {
		errors.push(`期望状态码 ${expectStatus}，实际 ${result.status}`);
	}
	if (page.statusOnly || type === "robots" || type === "llms") {
		if (type === "robots") {
			if (!/User-agent:/i.test(result.body)) {
				errors.push("robots.txt 缺少 User-agent");
			}
			const sitemapLines = result.body.split(/\r?\n/).filter((line) => /^sitemap:/i.test(line.trim()));
			for (const line of sitemapLines) {
				if (!/^Sitemap:\s*https?:\/\//i.test(line.trim())) {
					errors.push(`无效的 Sitemap 声明: ${line}`);
				}
			}
		}
		if (type === "llms") {
			errors.push(...validateLlms(page, result));
		}
		return errors;
	}
	if (type === "feed") {
		if (!/<rss\b|<feed\b/i.test(result.body)) {
			errors.push("Feed 响应不是有效的 RSS/Atom");
		}
		return errors;
	}
	if (type === "ajax") {
		if (/<script\b[^>]*application\/ld\+json/i.test(result.body) || /@graph/.test(result.body)) {
			errors.push("AJAX 响应不应输出结构化实体图");
		}
		if (/<html\b/i.test(result.body)) {
			errors.push("AJAX 响应应为列表片段而不是完整 HTML");
		}
		return errors;
	}

	const html = result.body;
	errors.push(...validateDocumentStructure(html));
	const canonicalUrls = getCanonicalUrls(html);
	if (canonicalUrls.length > 1) {
		errors.push(`canonical 数量超过 1: ${canonicalUrls.length}`);
	}
	if (canonicalUrls.length === 1 && !/^https?:\/\//i.test(canonicalUrls[0])) {
		errors.push(`canonical 不是绝对 URL: ${canonicalUrls[0]}`);
	}
	if (!isError && canonicalUrls.length !== 1) {
		errors.push(`期望 1 个 canonical，实际 ${canonicalUrls.length}`);
	}

	// 空 meta description
	if (/<meta\b[^>]*name=["']description["'][^>]*content=["']\s*["']/i.test(html)) {
		errors.push("存在空的 meta description");
	}

	// robots meta
	const robots = getMetaContent(html, "robots");
	if (!robots) {
		errors.push("缺少 robots meta");
	} else {
		const indexable = page.indexable ?? !(type === "error" || type === "search");
		const expected = indexable ? "index,follow" : "noindex,follow";
		if (robots.replace(/\s+/g, "") !== expected) {
			errors.push(`robots meta 期望 ${expected}，实际 ${robots}`);
		}
	}

	// JSON-LD
	const jsonLd = getGraphEntities(html);
	for (const error of jsonLd.errors) {
		errors.push(error);
	}
	const shouldHaveGraph = page.indexable !== false || type === "error";
	if (shouldHaveGraph && jsonLd.types.length === 0) {
		errors.push("缺少 JSON-LD @graph 结构化数据");
	}
	if (isError) {
		if (jsonLd.types.includes("BlogPosting") || jsonLd.types.includes("ItemList")) {
			errors.push("404 页面不应输出 BlogPosting 或 ItemList");
		}
		for (const forbidden of ["FAQPage", "HowTo", "Review", "AggregateRating"]) {
			if (jsonLd.types.includes(forbidden)) {
				errors.push(`不应输出无依据的结构化类型: ${forbidden}`);
			}
		}
	}
	if (type === "post") {
		if (!jsonLd.types.includes("BlogPosting")) {
			errors.push("文章页缺少 BlogPosting");
		}
		if (!/class=["'][^"']*article-content["']/i.test(html)) {
			errors.push("文章页缺少可见正文容器");
		}
		if (!/<time\b[^>]*datetime=["'][^"']+["']/i.test(html)) {
			errors.push("文章页缺少可见发布时间");
		}
		if (!/rel=["']author["']/i.test(html)) {
			errors.push("文章页缺少可见作者");
		}
	}
	if (type === "page") {
		if (jsonLd.types.includes("BlogPosting")) {
			errors.push("独立页不应标记为 BlogPosting");
		}
	}
	if (
		type === "home" ||
		type === "archive" ||
		type === "category" ||
		type === "tag" ||
		type === "author" ||
		type === "date"
	) {
		if (jsonLd.types.length > 0 && !jsonLd.types.includes("ItemList")) {
			errors.push("列表页缺少 ItemList");
		}
		if (!hasArticleLinks(html) && !/article-empty/i.test(html)) {
			errors.push("首屏 SSR 缺少真实文章链接");
		}
	}
	return errors;
}

function buildDefaultPages(baseUrl: string): PageExpectation[] {
	const pages: PageExpectation[] = [
		{ url: `${baseUrl}/`, type: "home", indexable: true },
		{ url: `${baseUrl}/robots.txt`, type: "robots", statusOnly: true },
		{ url: `${baseUrl}/feed/`, type: "feed", statusOnly: true },
		{ url: `${baseUrl}/search/geo-check/`, type: "search", indexable: false },
		{ url: `${baseUrl}/geo-check-not-found-${Date.now()}/`, type: "error", indexable: false }
	];
	// llms.txt 可后台关闭，默认不强制检查；设置 GEO_CHECK_LLMS=1 或使用专项页面清单显式启用
	if (process.env.GEO_CHECK_LLMS === "1" || process.env.GEO_CHECK_LLMS === "true") {
		pages.splice(2, 0, { url: `${baseUrl}/llms.txt`, type: "llms", statusOnly: true });
	}
	return pages;
}

function loadPages(args: string[], cliBase?: string): { baseUrl: string; pages: PageExpectation[] } {
	const envBase = process.env.GEO_BASE_URL;
	let baseUrl = (cliBase || envBase || "https://jj.test").replace(/\/+$/, "");
	const jsonArg = args.find((arg) => arg.endsWith(".json"));
	if (jsonArg) {
		const filePath = resolve(process.cwd(), jsonArg);
		if (!existsSync(filePath)) {
			throw new Error(`页面清单不存在: ${filePath}`);
		}
		const parsed = JSON.parse(readFileSync(filePath, "utf-8")) as PagesFile | PageExpectation[];
		const pages = Array.isArray(parsed) ? parsed : parsed.pages;
		if (!Array.isArray(pages) || pages.length === 0) {
			throw new Error("页面清单为空或格式不正确");
		}
		if (!Array.isArray(parsed) && parsed.baseUrl) {
			baseUrl = parsed.baseUrl.replace(/\/+$/, "");
		}
		return {
			baseUrl,
			pages: pages.map((page) => ({
				...page,
				url: page.url.startsWith("http") ? page.url : `${baseUrl}/${page.url.replace(/^\/+/, "")}`
			}))
		};
	}
	return { baseUrl, pages: buildDefaultPages(baseUrl) };
}

async function main(): Promise<void> {
	const args = process.argv.slice(2);
	const positional = args.filter((arg) => !arg.endsWith(".json"));
	const jsonArg = args.find((arg) => arg.endsWith(".json"));
	const orderedArgs = jsonArg ? [jsonArg, ...positional] : positional;
	const { baseUrl, pages } = loadPages(orderedArgs, positional[0]);

	console.log(`[geo-check] baseUrl: ${baseUrl}, pages: ${pages.length}`);
	let failed = 0;
	let passed = 0;

	const results = await Promise.all(
		pages.map(async (page) => {
			const headers: Record<string, string> = {};
			const type = page.type ?? "home";
			if (type === "ajax") {
				headers["X-Requested-With"] = "XMLHttpRequest";
			}
			try {
				const result = await requestUrl(page.url, headers);
				const errors = validatePage(page, result);
				if (type === "llms" && typeof page.expectMinLinks === "number") {
					errors.push(...(await checkLlmsBoundaryLinks(result)));
				}
				return { page, type, result, errors };
			} catch (error) {
				return { page, type, result: null, errors: [`请求失败 ${(error as Error).message}`] };
			}
		})
	);

	for (const item of results) {
		if (item.errors.length === 0 && item.result) {
			passed++;
			console.log(`PASS ${item.type} ${item.page.url} (${item.result.status})`);
		} else {
			failed++;
			const status = item.result ? ` (${item.result.status})` : "";
			console.error(`FAIL ${item.type} ${item.page.url}${status}`);
			for (const error of item.errors) {
				console.error(`  - ${error}`);
			}
		}
	}

	console.log(`[geo-check] 通过 ${passed}，失败 ${failed}`);
	if (failed > 0) {
		process.exitCode = 1;
	}
}

main().catch((error) => {
	console.error(`[geo-check] ${(error as Error).message}`);
	process.exitCode = 1;
});
