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
	| "robots";

interface PageExpectation {
	url: string;
	type?: PageType;
	indexable?: boolean;
	expectStatus?: number;
	/** 仅做基础状态码检查（如 robots/feed） */
	statusOnly?: boolean;
}

interface PagesFile {
	baseUrl?: string;
	pages: PageExpectation[];
}

interface FetchResult {
	status: number;
	body: string;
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
				res.setEncoding("utf8");
				const chunks: string[] = [];
				res.on("data", (chunk: string) => chunks.push(chunk));
				res.on("end", () => {
					resolvePromise({
						status,
						body: chunks.join(""),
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

function validatePage(page: PageExpectation, result: FetchResult): string[] {
	const errors: string[] = [];
	const type = page.type ?? "home";
	const isError = type === "error";
	const expectStatus = page.expectStatus ?? (isError ? 404 : 200);
	if (result.status !== expectStatus) {
		errors.push(`期望状态码 ${expectStatus}，实际 ${result.status}`);
	}
	if (page.statusOnly || type === "robots") {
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
	return [
		{ url: `${baseUrl}/`, type: "home", indexable: true },
		{ url: `${baseUrl}/robots.txt`, type: "robots", statusOnly: true },
		{ url: `${baseUrl}/feed/`, type: "feed", statusOnly: true },
		{ url: `${baseUrl}/search/geo-check/`, type: "search", indexable: false },
		{ url: `${baseUrl}/geo-check-not-found-${Date.now()}/`, type: "error", indexable: false }
	];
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
				return { page, type, result, errors: validatePage(page, result) };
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
