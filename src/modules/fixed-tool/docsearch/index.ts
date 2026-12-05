/*
 * @Author: mulingyuer
 * @Date: 2023-06-04 16:19:55
 * @LastEditTime: 2026-12-04 18:40:00
 * @LastEditors: mulingyuer
 * @Description: docsearch（关键词搜索，配置由 fixed-tool.php 通过 data-* 输出）
 * @FilePath: \Typecho_Theme_JJ\src\modules\fixed-tool\docsearch\index.ts
 * 怎么可能会有bug！！！
 */
import docsearch from "@docsearch/js/docsearch";
import "@docsearch/css";
import "./style.scss";

/** 旧版 Cookie 中保存的配置副本，迁移到 data-* 后仅做一次清理 */
const LEGACY_COOKIE_KEY = "jj_docsearch";

function clearLegacyCookie() {
	const encodedKey = encodeURIComponent(LEGACY_COOKIE_KEY);
	const hasLegacyCookie = document.cookie.split(";").some((item) => item.trim().startsWith(`${encodedKey}=`));
	if (!hasLegacyCookie) return;

	document.cookie = `${encodedKey}=; Max-Age=0; Path=/; SameSite=Lax`;
}

/** 中文翻译：键名以 DocSearch v5 类型定义为准 */
const translations = {
	button: {
		buttonText: "搜索",
		buttonAriaLabel: "搜索"
	},
	modal: {
		searchBox: {
			clearButtonTitle: "清空搜索框中的搜索词",
			clearButtonAriaLabel: "清空搜索框中的搜索词",
			closeButtonText: "取消",
			closeButtonAriaLabel: "取消",
			placeholderText: "输入关键词搜索",
			searchInputLabel: "搜索"
		},
		startScreen: {
			recentSearchesTitle: "最近",
			noRecentSearchesText: "暂无最近搜索记录",
			saveRecentSearchButtonTitle: "保存当前搜索",
			removeRecentSearchButtonTitle: "删除这条搜索记录",
			favoriteSearchesTitle: "收藏",
			removeFavoriteSearchButtonTitle: "删除这条收藏记录"
		},
		errorScreen: {
			titleText: "无法获取搜索结果",
			helpText: "您可能需要检查一下您的网络连接"
		},
		footer: {
			selectText: "查看",
			selectKeyAriaLabel: "回车",
			navigateText: "上下箭头选择",
			navigateUpKeyAriaLabel: "向上箭头",
			navigateDownKeyAriaLabel: "向下箭头",
			closeText: "关闭",
			closeKeyAriaLabel: "Esc键",
			poweredByText: "搜索引擎"
		},
		noResultsScreen: {
			noResultsText: "没有搜索结果",
			suggestedQueryText: "尝试搜索",
			reportMissingResultsText: "您认为这个查询应该返回结果吗？",
			reportMissingResultsLinkText: "请告诉我们"
		},
		resultsScreen: {
			resultsSectionTitle: "搜索结果"
		}
	}
} as const;

/** 配置读取：只来自固定工具栏容器上的 data-*，不读取 Cookie */
interface DocSearchConfig {
	appId: string;
	apiKey: string;
	indexName: string;
}

class FixedDocSearch {
	/** 容器 */
	private container: HTMLElement | null = null;
	/** 实例，提供 open/close/destroy 生命周期 */
	private instance: ReturnType<typeof docsearch> | null = null;

	constructor() {
		clearLegacyCookie();

		this.container = document.querySelector<HTMLElement>(".docsearch-wrapper");
		if (!this.container) return;

		this.init(this.readConfig());
	}

	/** 从容器 dataset 读取并校验配置 */
	private readConfig(): DocSearchConfig | null {
		const { appId, apiKey, indexName } = this.container?.dataset ?? {};
		const config: DocSearchConfig = {
			appId: (appId ?? "").trim(),
			apiKey: (apiKey ?? "").trim(),
			indexName: (indexName ?? "").trim()
		};

		if (this.isEmptyStr(config.appId) || this.isEmptyStr(config.apiKey) || this.isEmptyStr(config.indexName))
			return null;
		return config;
	}

	/** 初始化 */
	private init(config: DocSearchConfig | null) {
		if (
			!config ||
			this.isEmptyStr(config.appId) ||
			this.isEmptyStr(config.apiKey) ||
			this.isEmptyStr(config.indexName)
		) {
			return;
		}
		if (!this.container) return;

		try {
			this.instance = docsearch({
				container: this.container,
				appId: config.appId,
				apiKey: config.apiKey,
				// v5 推荐用法：单个索引映射为 indices 数组（indexName 已弃用）
				indices: [config.indexName],
				placeholder: "输入关键词搜索",
				maxResultsPerGroup: 15, //最大搜索结果数
				translations
			});
		} catch (error) {
			console.error(`初始化 DocSearch 失败（${this.container.className}）`, error instanceof Error ? error.name : "");
		}
	}

	/** 销毁实例，供模块生命周期管理使用 */
	public destroy() {
		this.instance?.destroy();
		this.instance = null;
	}

	/** 判断是否是空字符串 */
	private isEmptyStr(str: string | null | undefined): boolean {
		return !str || str.trim() === "";
	}
}

export default FixedDocSearch;
