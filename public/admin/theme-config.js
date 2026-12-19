/*!
 * 主题配置页分类化交互（原生 JavaScript）
 * 只移动 Typecho 原生 .typecho-option 节点，不重建输入控件，不接管表单提交。
 * 任意构建步骤失败时保留原生表单（不显示 .jj-theme-config-enhanced）。
 */
(function (window, document) {
	"use strict";

	/** 分类 ID -> 导航标题（唯一清单，顺序即渲染顺序） */
	var GROUP_ITEMS = [
		{
			id: "content-recommend",
			title: "内容与推荐",
			fields: [
				"stickyCidList",
				"stickyCidTag",
				"homeRecommendedArticleCidList",
				"homeRecommendedArticleTag",
				"defaultMarkdownTheme"
			]
		},
		{
			id: "pagination",
			title: "翻页设置",
			fields: ["paginationType", "notificationPaginationType"]
		},
		{
			id: "avatar",
			title: "头像设置",
			fields: ["gravatarSource", "gravatarSourceCustom"]
		},
		{
			id: "docsearch",
			title: "站内搜索",
			fields: ["isOpenDocSearch", "docSearchAppId", "docSearchApiKey", "docSearchIndexName"]
		},
		{
			id: "page-effects",
			title: "页面效果",
			fields: ["isOpenCursorTrail"]
		},
		{
			id: "seo",
			title: "SEO 设置",
			fields: [
				"siteSubtitle",
				"seoShareImage",
				"seoShareImageWidth",
				"seoShareImageHeight",
				"robots",
				"seoNoindexPages",
				"seoVerifyBaidu",
				"seoVerifyGoogle",
				"seoVerifyBing",
				"seoSitemapUrl"
			]
		},
		{
			id: "geo",
			title: "GEO 设置",
			fields: [
				"seoJsonLd",
				"seoOrgName",
				"seoOrgType",
				"seoOrgLogo",
				"seoOrgLogoWidth",
				"seoOrgLogoHeight",
				"seoOrgSameAs",
				"seoAuthorName",
				"seoAuthorUrl",
				"seoAuthorAvatar",
				"seoAuthorBio",
				"seoAuthorSameAs",
				"seoLlms",
				"seoFileRefreshInterval"
			]
		},
		{
			id: "site-info",
			title: "站点信息",
			fields: ["filing", "address", "customCopyright", "seoLanguage"]
		},
		{
			id: "custom-code",
			title: "自定义代码",
			fields: ["headInsertCode", "bodyInsertCode"]
		}
	];

	var OTHER_GROUP = { id: "other", title: "其他设置", fields: [] };
	var STORAGE_KEY = "jj-theme-config-group";
	var HASH_PREFIX = "#jj-theme-config-";

	/**
	 * 读取节点内第一个带 name 的控件名。
	 * 多选框（如 robots）真实 name 为 `name[]`，这里去掉末尾方括号，
	 * 与分类清单中的配置键（不带 []）保持一致，否则会被误判为未分类而落入「其他设置」。
	 * @param {Element} option
	 * @returns {string|null}
	 */
	function readFieldName(option) {
		var control = option.querySelector("[name]");
		if (!control) {
			return null;
		}
		var name = control.getAttribute("name");
		if (!name) {
			return null;
		}
		return name.replace(/\[\]$/, "");
	}

	/**
	 * 创建分类按钮
	 * @param {{ id: string, title: string }} group
	 * @param {string} panelId
	 * @returns {HTMLButtonElement}
	 */
	function createTab(group, panelId) {
		var tab = document.createElement("button");
		tab.type = "button";
		tab.className = "jj-theme-config-tab";
		tab.id = "jj-theme-config-tab-" + group.id;
		tab.textContent = group.title;
		tab.setAttribute("role", "tab");
		tab.setAttribute("aria-controls", panelId);
		tab.setAttribute("aria-selected", "false");
		tab.tabIndex = -1;
		tab.dataset.groupId = group.id;
		return tab;
	}

	/**
	 * 读取 sessionStorage 中的分类（捕获隐私模式异常）
	 * @returns {string|null}
	 */
	function readStoredGroup() {
		try {
			return window.sessionStorage.getItem(STORAGE_KEY);
		} catch (error) {
			return null;
		}
	}

	/**
	 * 保存分类到 sessionStorage
	 * @param {string} groupId
	 */
	function storeGroup(groupId) {
		try {
			window.sessionStorage.setItem(STORAGE_KEY, groupId);
		} catch (error) {
			/* 存储不可用时静默忽略，不影响交互 */
		}
	}

	/**
	 * 同步 URL hash（不触发滚动）
	 * @param {string} groupId
	 */
	function syncHash(groupId) {
		try {
			if (window.history && typeof window.history.replaceState === "function") {
				window.history.replaceState(window.history.state, document.title, HASH_PREFIX + groupId);
			}
		} catch (error) {
			/* 非安全上下文下忽略 */
		}
	}

	/**
	 * 让当前 tab 在横向滚动导航中可见
	 * @param {HTMLElement} tab
	 */
	function syncTabVisibility(tab) {
		if (!tab || !tab.scrollIntoView) {
			return;
		}
		try {
			tab.scrollIntoView({ block: "nearest", inline: "nearest" });
		} catch (error) {
			/* 旧浏览器忽略 */
		}
	}

	/**
	 * 初始化
	 */
	function init() {
			if (document.removeEventListener) {
			document.removeEventListener("DOMContentLoaded", init);
		}

		var form = document.querySelector("form.jj-theme-config");
		if (!form) {
			return;
		}
		if (form.querySelector(".jj-theme-config-shell")) {
			return;
		}

		var submitOption = form.querySelector(".typecho-option-submit");
		if (!submitOption) {
			return;
		}

		var groups = GROUP_ITEMS.slice();
		var panels = [];
		var fieldMap = new Map();
		var namedOptions = [];
		var optionNodes = form.querySelectorAll(".typecho-option");
		var i;

		for (i = 0; i < optionNodes.length; i++) {
			var option = optionNodes[i];
			if (option.classList.contains("typecho-option-submit")) {
				continue;
			}
			var name = readFieldName(option);
			if (!name) {
				continue;
			}
			if (!fieldMap.has(name)) {
				fieldMap.set(name, option);
			}
			namedOptions.push({ name: name, node: option });
		}

		var assigned = new Set();

		for (i = 0; i < groups.length; i++) {
			var group = groups[i];
			var panelFields = [];
			for (var f = 0; f < group.fields.length; f++) {
				var fieldName = group.fields[f].replace(/\[\]$/, "");
				var node = fieldMap.get(fieldName);
				if (!node || assigned.has(fieldName)) {
					continue;
				}
				assigned.add(fieldName);
				panelFields.push(node);
			}
			panels.push({ id: group.id, title: group.title, fields: panelFields });
		}

		// 未分类字段统一移入“其他设置”，不隐藏、不删除
		var otherFields = [];
		var unknownNames = [];
		for (var n = 0; n < namedOptions.length; n++) {
			if (!assigned.has(namedOptions[n].name)) {
				otherFields.push(namedOptions[n].node);
				unknownNames.push(namedOptions[n].name);
			}
		}
		if (otherFields.length > 0) {
			if (window.console && typeof window.console.warn === "function") {
				window.console.warn(
					"[theme-config] 以下配置字段未在分类清单中，已自动归入「其他设置」：" +
						unknownNames.join(", ")
				);
			}
			groups.push(OTHER_GROUP);
			panels.push({ id: OTHER_GROUP.id, title: OTHER_GROUP.title, fields: otherFields });
		}

		if (panels.length === 0) {
			return;
		}

		var shell = document.createElement("div");
		shell.className = "jj-theme-config-shell";

		var nav = document.createElement("nav");
		nav.className = "jj-theme-config-nav";
		nav.setAttribute("role", "tablist");
		nav.setAttribute("aria-label", "配置分类");

		var main = document.createElement("div");
		main.className = "jj-theme-config-main";

		var tabs = [];
		var panelNodes = new Map();

		for (i = 0; i < panels.length; i++) {
			var panelMeta = panels[i];
			var panelId = "jj-theme-config-panel-" + panelMeta.id;

			var section = document.createElement("section");
			section.className = "jj-theme-config-panel";
			section.id = panelId;
			section.setAttribute("role", "tabpanel");
			section.hidden = true;

			var heading = document.createElement("h2");
			heading.className = "jj-theme-config-panel-title";
			heading.textContent = panelMeta.title;
			section.appendChild(heading);

			for (var pf = 0; pf < panelMeta.fields.length; pf++) {
				// 只移动现有节点，不克隆、不重建输入控件
				section.appendChild(panelMeta.fields[pf]);
			}

			var tab = createTab({ id: panelMeta.id, title: panelMeta.title }, panelId);
			nav.appendChild(tab);
			tabs.push(tab);
			panelNodes.set(panelMeta.id, section);
			main.appendChild(section);
		}

		// 公共操作区：保存按钮始终位于所有分类之外
		var actions = document.createElement("div");
		actions.className = "jj-theme-config-actions";
		actions.appendChild(submitOption);
		main.appendChild(actions);

		shell.appendChild(nav);
		shell.appendChild(main);
		form.insertBefore(shell, form.firstChild);

		function findGroupIndex(groupId) {
			for (var idx = 0; idx < groups.length; idx++) {
				if (groups[idx].id === groupId) {
					return idx;
				}
			}
			return -1;
		}

		/**
		 * 激活分类
		 * @param {string} groupId
		 * @param {{ focus?: boolean, persist?: boolean }} [options]
		 * @returns {string} 实际激活的分类 ID
		 */
		function activateGroup(groupId, options) {
			var cfg = options || {};
			var index = findGroupIndex(groupId);
			if (index < 0) {
				index = 0;
			}
			var activeId = groups[index].id;
			var activePanel = panelNodes.get(activeId);

			for (var idx = 0; idx < tabs.length; idx++) {
				var tab = tabs[idx];
				var panel = panelNodes.get(groups[idx].id);
				var selected = groups[idx].id === activeId;
				tab.setAttribute("aria-selected", selected ? "true" : "false");
				tab.tabIndex = selected ? 0 : -1;
				if (panel) {
					panel.hidden = !selected;
				}
			}

			if (activePanel && !activePanel.hidden) {
				syncTabVisibility(tabs[index]);
			}

			if (cfg.persist !== false) {
				storeGroup(activeId);
				syncHash(activeId);
			}

			if (cfg.focus && tabs[index]) {
				tabs[index].focus();
			}

			return activeId;
		}

		/** 依据 hash / sessionStorage / 首个分类确定初始分类 */
		function resolveInitialGroup() {
			var hash = window.location.hash;
			if (hash && hash.indexOf(HASH_PREFIX) === 0) {
				var hashGroup = hash.slice(HASH_PREFIX.length);
				if (findGroupIndex(hashGroup) >= 0) {
					return hashGroup;
				}
			}
			var stored = readStoredGroup();
			if (stored && findGroupIndex(stored) >= 0) {
				return stored;
			}
			return groups[0].id;
		}

		/** 优先打开包含校验错误的分类 */
		function findErrorGroup() {
			for (var idx = 0; idx < panels.length; idx++) {
				var section = panelNodes.get(panels[idx].id);
				if (section && section.querySelector(".message.error")) {
					return panels[idx].id;
				}
			}
			return null;
		}

		// 扩宽后台配置列：只处理直接承载表单的 Typecho col-* 栅格列
		// （该节点 PHP 侧无法访问），不冒泡到 .row，避免影响后台布局容器。
		(function widenConfigContainer() {
			var col = form.parentNode;
			if (!col || !col.classList) {
				return;
			}
			for (var c = 0; c < col.classList.length; c++) {
				if (/^col-(mb|tb|wd)?-\d+$/.test(col.classList[c])) {
					col.classList.add("jj-theme-config-column");
					return;
				}
			}
		})();

		nav.addEventListener("click", function (event) {
			var target = event.target;
			var tab = target && target.closest ? target.closest(".jj-theme-config-tab") : null;
			if (!tab || !nav.contains(tab)) {
				return;
			}
			activateGroup(tab.dataset.groupId);
		});

		nav.addEventListener("keydown", function (event) {
			var current = nav.querySelector('.jj-theme-config-tab[aria-selected="true"]');
			if (!current) {
				return;
			}
			var currentIndex = tabs.indexOf(current);
			if (currentIndex < 0) {
				return;
			}
			var nextIndex = -1;
			switch (event.key) {
				case "ArrowLeft":
				case "ArrowUp":
					nextIndex = (currentIndex - 1 + tabs.length) % tabs.length;
					break;
				case "ArrowRight":
				case "ArrowDown":
					nextIndex = (currentIndex + 1) % tabs.length;
					break;
				case "Home":
					nextIndex = 0;
					break;
				case "End":
					nextIndex = tabs.length - 1;
					break;
				default:
					return;
			}
			event.preventDefault();
			activateGroup(groups[nextIndex].id, { focus: true });
		});

		// 头像源联动：仅 custom 时显示自定义前缀
		var gravatarSource = fieldMap.get("gravatarSource");
		var gravatarCustom = fieldMap.get("gravatarSourceCustom");
		if (gravatarSource && gravatarCustom) {
			var syncGravatarCustom = function () {
				var value = "";
				var select = gravatarSource.querySelector("select");
				if (select) {
					value = select.value;
				} else {
					var checked = gravatarSource.querySelector('input[name="gravatarSource"]:checked');
					value = checked ? checked.value : "";
				}
				gravatarCustom.hidden = value !== "custom";
			};
			gravatarSource.addEventListener("change", syncGravatarCustom);
			syncGravatarCustom();
		}

		// 初始分类：校验错误优先
		var errorGroup = findErrorGroup();
		var errorPanel = errorGroup ? panelNodes.get(errorGroup) : null;
		var errorMessage = errorPanel ? errorPanel.querySelector(".message.error") : null;
		var errorOption =
			errorMessage && errorMessage.closest
				? errorMessage.closest(".typecho-option")
				: null;
		var errorControl = errorOption || errorMessage;

		activateGroup(errorGroup || resolveInitialGroup(), {
			focus: false,
			persist: errorGroup ? false : true
		});

		if (errorPanel && errorControl) {
			var focusTarget = null;
			if (errorControl.querySelector) {
				focusTarget =
					errorControl.querySelector('input[name]:not([type="hidden"])') ||
					errorControl.querySelector("select") ||
					errorControl.querySelector("textarea");
			}
			if (!focusTarget) {
				focusTarget = errorControl;
			}
			try {
				if (focusTarget.scrollIntoView) {
					focusTarget.scrollIntoView({ block: "center", inline: "nearest" });
				}
				if (focusTarget.focus) {
					window.setTimeout(function () {
						try {
							focusTarget.focus({ preventScroll: true });
						} catch (focusError) {
							focusTarget.focus();
						}
					}, 0);
				}
			} catch (scrollError) {
				/* 忽略滚动/焦点异常 */
			}
		}

		// 所有构建步骤成功后才启用增强布局
		form.classList.add("jj-theme-config-enhanced");
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", init);
	} else {
		init();
	}
})(window, document);
