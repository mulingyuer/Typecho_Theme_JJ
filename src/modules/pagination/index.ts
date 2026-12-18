/*
 * @Author: mulingyuer
 * @Date: 2026-10-08 00:30:39
 * @LastEditTime: 2026-10-10 21:53:10
 * @LastEditors: mulingyuer
 * @Description: 通用分页加载器
 * @FilePath: \Typecho_Theme_JJ\src\modules\pagination\index.ts
 * 怎么可能会有bug！！！
 */
import "./style.scss";
import { ElMessage } from "element-plus";
import { Observer } from "@/utils/observer";
import { request, NoMoreError, exponentialDelay } from "@/request";
import type { PaginationLoaderOptions } from "./types";

export type { PaginationLoaderOptions };

export class PaginationLoader {
	/** 分页根元素 */
	private pagination: HTMLElement;
	/** 列表容器 */
	private listContainer: HTMLElement;
	/** 列表项选择器 */
	private itemSelector: string;
	/** 请求函数 */
	private fetcher: (url: string) => Promise<string>;
	/** 追加后钩子 */
	private afterAppend?: (items: HTMLElement[]) => void;
	/** 监听器 */
	private observer: Observer;
	/** 是否正在加载下一页 */
	private isLoading = false;
	/** 是否没有了 */
	private isEnd = false;
	/** 是否启用过滤空页自动续载（默认关闭，仅首页置顶去重场景开启） */
	private continueFilteredPages: boolean;
	/** 响应片段中卡片容器选择器 */
	private responseListSelector?: string;
	/** 是否因响应异常停止自动加载 */
	private isAborted = false;
	/** 分页节点最近一次 IntersectionObserver 状态 */
	private isIntersecting = false;
	/** 已成功加载的规范化绝对 URL（包含初始页面） */
	private loadedUrls = new Set<string>();

	constructor(options: PaginationLoaderOptions) {
		this.pagination = options.pagination;
		this.listContainer = options.listContainer;
		this.itemSelector = options.itemSelector;
		this.fetcher = options.fetcher ?? PaginationLoader.defaultFetcher;
		this.afterAppend = options.afterAppend;
		this.continueFilteredPages = options.continueFilteredPages === true;
		this.responseListSelector = options.responseListSelector;
		this.observer = new Observer(options.observerOptions ?? { rootMargin: "0px 0px 100px 0px" });

		if (this.continueFilteredPages) {
			const initialUrl = this.normalizeUrl(location.href);
			if (initialUrl) this.loadedUrls.add(initialUrl);
		}

		// 首屏已无更多，直接标记结束
		if (this.pagination.classList.contains("no-more")) {
			this.isEnd = true;
			return;
		}
		// 监听分页是否出现在视口
		this.observer.observe(this.pagination, this.observerCallback, this);
	}

	/** 默认请求：幂等 GET，开重试 */
	private static defaultFetcher(url: string): Promise<string> {
		return request<string>({
			url,
			"axios-retry": {
				retries: 2,
				retryDelay: exponentialDelay
			}
		});
	}

	/** observer回调 */
	private observerCallback = (entry: IntersectionObserverEntry) => {
		this.isIntersecting = entry.isIntersecting;
		if (entry.isIntersecting && !this.isLoading && !this.isEnd && !this.isAborted) {
			this.isLoading = true;
			this.loadNextPage();
		}
	};

	/** 加载下一页数据 */
	private loadNextPage() {
		if (this.continueFilteredPages) {
			this.loadFilteredPage(this.getNextPageUrl());
			return;
		}
		const url = this.getNextPageUrl();
		if (typeof url === "string" && url.trim() !== "") {
			this.fetcher(url)
				.then((res) => {
					this.renderHtml(res);
				})
				.catch((err) => {
					this.isLoading = false;
					if (err instanceof NoMoreError) {
						this.isEnd = true;
						this.pagination.classList.add("no-more");
						return;
					}
					console.error("加载下一页失败", err);
				});
		} else {
			// 没有下一页了
			this.isEnd = true;
			this.isLoading = false;
			this.pagination.classList.add("no-more");
		}
	}

	/** 获取下一页的链接 */
	private getNextPageUrl() {
		const next = this.pagination.querySelector("a.next");
		return next?.getAttribute("href");
	}

	/** 渲染返回的html到页面上 */
	private renderHtml(html: string) {
		let div = document.createElement("div");
		div.innerHTML = html;
		const items = Array.from(div.querySelectorAll<HTMLElement>(this.itemSelector));
		items.forEach((item) => {
			this.listContainer.appendChild(item);
		});
		// 追加后钩子：图片懒加载、表情替换等
		if (items.length > 0 && this.afterAppend) {
			this.afterAppend(items);
		}
		// 更新分页（从返回的整页 HTML 中提取新的分页区）
		const paginationContent = div.querySelector(".jj-pagination");
		if (paginationContent) {
			this.pagination.innerHTML = paginationContent.innerHTML;
			this.pagination.className = paginationContent.className;
			// 若新分页已标记 no-more，同步结束状态
			if (paginationContent.classList.contains("no-more")) {
				this.isEnd = true;
			}
		}
		this.isLoading = false;
		// @ts-ignore
		div = null; // 手动垃圾回收
	}

	/** 规范化 URL：解析为绝对地址并去除 hash */
	private normalizeUrl(url: string, base: string = location.href): string | null {
		try {
			const parsed = new URL(url, base);
			parsed.hash = "";
			return parsed.href;
		} catch {
			return null;
		}
	}

	/** 是否指向当前页或已成功加载过的页面 */
	private isVisitedUrl(url: string): boolean {
		const currentUrl = this.normalizeUrl(location.href);
		return url === currentUrl || this.loadedUrls.has(url);
	}

	/** 异常停止：保留诊断信息并给出可见提示，不伪装成正常到底 */
	private abortFilteredLoad(message: string, detail: Record<string, unknown>) {
		this.isAborted = true;
		this.isLoading = false;
		console.error(`[PaginationLoader] ${message}`, detail);
		ElMessage.error({ message, plain: true });
	}

	/** 正常到底 */
	private finishFilteredLoad() {
		this.isEnd = true;
		this.isLoading = false;
		if (!this.pagination.classList.contains("no-more")) {
			this.pagination.classList.add("no-more");
		}
	}

	/** 过滤续载模式：请求指定下一页 */
	private loadFilteredPage(rawUrl: string | null | undefined) {
		if (typeof rawUrl !== "string" || rawUrl.trim() === "") {
			this.finishFilteredLoad();
			return;
		}
		const requestUrl = this.normalizeUrl(rawUrl);
		if (!requestUrl) {
			this.abortFilteredLoad("分页链接无效，已停止自动加载", { rawUrl });
			return;
		}
		if (this.isVisitedUrl(requestUrl)) {
			this.abortFilteredLoad("分页链接异常，已停止自动加载", {
				nextUrl: requestUrl,
				currentUrl: location.href
			});
			return;
		}
		this.fetcher(requestUrl)
			.then((res) => {
				this.renderFilteredHtml(res, requestUrl);
			})
			.catch((err) => {
				this.isLoading = false;
				if (err instanceof NoMoreError) {
					this.isEnd = true;
					this.pagination.classList.add("no-more");
					return;
				}
				console.error("加载下一页失败", err);
			});
	}

	/** 过滤续载模式：解析并渲染本次响应 */
	private renderFilteredHtml(html: string, requestUrl: string) {
		const doc = new DOMParser().parseFromString(html, "text/html");
		const responseList = this.responseListSelector ? doc.querySelector<HTMLElement>(this.responseListSelector) : null;
		const responsePagination = doc.querySelector<HTMLElement>(".jj-pagination");

		if (!responseList || !responsePagination) {
			this.abortFilteredLoad("分页数据异常，已停止自动加载", {
				url: requestUrl,
				hasListContainer: Boolean(responseList),
				hasPagination: Boolean(responsePagination)
			});
			return;
		}

		const items = Array.from(responseList.querySelectorAll<HTMLElement>(this.itemSelector));
		items.forEach((item) => {
			this.listContainer.appendChild(item);
		});
		if (items.length > 0 && this.afterAppend) {
			this.afterAppend(items);
		}

		// 先更新分页 DOM，再记录已成功加载的规范化 URL
		this.pagination.innerHTML = responsePagination.innerHTML;
		this.pagination.className = responsePagination.className;
		this.loadedUrls.add(requestUrl);

		const isNoMore = responsePagination.classList.contains("no-more");
		const nextHref = responsePagination.querySelector("a.next")?.getAttribute("href")?.trim() ?? "";
		if (isNoMore || nextHref === "") {
			this.finishFilteredLoad();
			return;
		}

		// 以本次响应地址为基准解析下一页 URL
		const nextUrl = this.normalizeUrl(nextHref, requestUrl);
		if (!nextUrl) {
			this.abortFilteredLoad("分页链接无效，已停止自动加载", { url: requestUrl, nextHref });
			return;
		}
		if (this.isVisitedUrl(nextUrl)) {
			this.abortFilteredLoad("分页链接异常，已停止自动加载", {
				url: requestUrl,
				nextUrl,
				currentUrl: location.href
			});
			return;
		}
		// 规范化后的绝对地址写回 DOM，后续观察器触发时不再依赖相对路径基准
		this.pagination.querySelector("a.next")?.setAttribute("href", nextUrl);

		const filteredCount = Number.parseInt(responseList.getAttribute("data-filtered-count") ?? "0", 10) || 0;
		if (filteredCount <= 0) {
			// 正常页：恢复完全由观察器驱动
			this.isLoading = false;
			return;
		}

		if (items.length === 0) {
			// 整页被过滤：节点仍在阈值内则保持加载锁立即串行请求下一页
			if (this.isIntersecting) {
				this.loadFilteredPage(nextUrl);
			} else {
				this.isLoading = false;
			}
			return;
		}

		// 部分过滤：等布局更新后重新检查观察状态，避免分页节点已离开阈值仍继续加载
		this.isLoading = false;
		this.scheduleFilteredRecheck();
	}

	/** 部分过滤后，程序化触发下一轮判断（布局稳定后再读取最新观察状态） */
	private scheduleFilteredRecheck() {
		window.requestAnimationFrame(() => {
			window.requestAnimationFrame(() => {
				if (this.isEnd || this.isAborted || this.isLoading || !this.isIntersecting) return;
				this.isLoading = true;
				this.loadFilteredPage(this.getNextPageUrl());
			});
		});
	}
}

export default PaginationLoader;
