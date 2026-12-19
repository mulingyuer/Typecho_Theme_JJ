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

	/** 主题更新检查：GitHub 最新稳定 Release（仅管理员后台请求） */
	var RELEASE_API_URL = "https://api.github.com/repos/mulingyuer/Typecho_Theme_JJ/releases/latest";
	var RELEASE_URL_PREFIX = "https://github.com/mulingyuer/Typecho_Theme_JJ/releases/";
	var UPDATE_CACHE_KEY = "jj-theme-update:v1";
	var UPDATE_CACHE_TTL = 6 * 60 * 60 * 1000;
	var UPDATE_FETCH_TIMEOUT = 6000;
	var SEMVER_REG =
		/^[vV]?((?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-((?:0|[1-9]\d*|[0-9A-Za-z-]*[A-Za-z-][0-9A-Za-z-]*)(?:\.(?:0|[1-9]\d*|[0-9A-Za-z-]*[A-Za-z-][0-9A-Za-z-]*))*))?(?:\+([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?)$/;

	/** 主题配置导出 / 导入 */
	var CONFIG_FORMAT = "jj-theme-config";
	var CONFIG_SCHEMA_VERSION = 1;
	var MAX_IMPORT_FILE_SIZE = 2 * 1024 * 1024;

	/**
	 * 输出可检索的警告（不抛出异常，不影响配置页）
	 * @param {string} message
	 * @param {*} [detail]
	 */
	function warn(message, detail) {
		if (window.console && typeof window.console.warn === "function") {
			if (typeof detail === "undefined") {
				window.console.warn("[theme-update] " + message);
			} else {
				window.console.warn("[theme-update] " + message, detail);
			}
		}
	}

	/**
	 * 解析 SemVer（允许一个可选 v 前缀，忽略构建元数据）
	 * @param {*} value
	 * @returns {{ core: number[], prerelease: string[] } | null}
	 */
	function parseVersion(value) {
		if (typeof value !== "string") {
			return null;
		}
		var match = SEMVER_REG.exec(value.trim());
		if (!match) {
			return null;
		}
		return {
			core: match[1].split(".").map(function (part) {
				return parseInt(part, 10);
			}),
			prerelease: match[2] ? match[2].split(".") : []
		};
	}

	/**
	 * 比较预发布标识符序列（SemVer 2.0.0 规则）
	 * @param {string[]} left
	 * @param {string[]} right
	 * @returns {number}
	 */
	function comparePrerelease(left, right) {
		// 无预发布后缀的正式版高于带预发布后缀的版本
		if (left.length === 0 && right.length === 0) {
			return 0;
		}
		if (left.length === 0) {
			return 1;
		}
		if (right.length === 0) {
			return -1;
		}
		var length = Math.min(left.length, right.length);
		for (var i = 0; i < length; i++) {
			var a = left[i];
			var b = right[i];
			if (a === b) {
				continue;
			}
			var aNumeric = /^\d+$/.test(a);
			var bNumeric = /^\d+$/.test(b);
			if (aNumeric && bNumeric) {
				return parseInt(a, 10) > parseInt(b, 10) ? 1 : -1;
			}
			// 数字标识符低于非数字标识符
			if (aNumeric !== bNumeric) {
				return aNumeric ? -1 : 1;
			}
			return a > b ? 1 : -1;
		}
		// 前缀相同时，较短的标识符序列更低
		if (left.length === right.length) {
			return 0;
		}
		return left.length > right.length ? 1 : -1;
	}

	/**
	 * 比较两个 SemVer；任一非法返回 null
	 * @param {*} leftValue
	 * @param {*} rightValue
	 * @returns {number | null}
	 */
	function compareVersions(leftValue, rightValue) {
		var left = parseVersion(leftValue);
		var right = parseVersion(rightValue);
		if (!left || !right) {
			return null;
		}
		for (var i = 0; i < 3; i++) {
			if (left.core[i] !== right.core[i]) {
				return left.core[i] > right.core[i] ? 1 : -1;
			}
		}
		return comparePrerelease(left.prerelease, right.prerelease);
	}

	/**
	 * 只信任本仓库 Releases 下的 https 地址
	 * @param {*} url
	 * @returns {boolean}
	 */
	function isAllowedReleaseUrl(url) {
		return typeof url === "string" && url.indexOf(RELEASE_URL_PREFIX) === 0;
	}

	/**
	 * 读取并校验更新缓存；无效或过期返回 null
	 * @param {string} currentVersion
	 * @returns {{ latestVersion: string, releaseUrl: string } | null}
	 */
	function readUpdateCache(currentVersion) {
		var raw;
		try {
			raw = window.localStorage.getItem(UPDATE_CACHE_KEY);
		} catch (error) {
			return null;
		}
		if (!raw) {
			return null;
		}
		var data;
		try {
			data = JSON.parse(raw);
		} catch (error) {
			return null;
		}
		if (!data || typeof data !== "object") {
			return null;
		}
		var now = Date.now();
		if (
			typeof data.checkedAt !== "number" ||
			!isFinite(data.checkedAt) ||
			data.checkedAt > now + 60000 ||
			now - data.checkedAt > UPDATE_CACHE_TTL
		) {
			return null;
		}
		// 缓存绑定当前安装版本，升级后立即失效
		if (data.currentVersion !== currentVersion) {
			return null;
		}
		if (typeof data.latestVersion !== "string" || !parseVersion(data.latestVersion)) {
			return null;
		}
		if (!isAllowedReleaseUrl(data.releaseUrl)) {
			return null;
		}
		return { latestVersion: data.latestVersion, releaseUrl: data.releaseUrl };
	}

	/**
	 * 写入更新缓存（存储不可用时静默忽略）
	 * @param {string} currentVersion
	 * @param {{ latestVersion: string, releaseUrl: string }} release
	 */
	function writeUpdateCache(currentVersion, release) {
		try {
			window.localStorage.setItem(
				UPDATE_CACHE_KEY,
				JSON.stringify({
					checkedAt: Date.now(),
					currentVersion: currentVersion,
					latestVersion: release.latestVersion,
					releaseUrl: release.releaseUrl
				})
			);
		} catch (error) {
			/* 隐私模式或容量不足时忽略 */
		}
	}

	/**
	 * 请求 GitHub 最新稳定 Release（带超时与字段校验）
	 * @returns {Promise<{ latestVersion: string, releaseUrl: string }>}
	 */
	function fetchLatestRelease() {
		var controller = typeof window.AbortController === "function" ? new window.AbortController() : null;
		var timer = null;
		var options = {
			method: "GET",
			headers: { Accept: "application/vnd.github+json" },
			credentials: "omit"
		};
		if (controller) {
			options.signal = controller.signal;
			timer = window.setTimeout(function () {
				controller.abort();
			}, UPDATE_FETCH_TIMEOUT);
		}
		return window
			.fetch(RELEASE_API_URL, options)
			.then(function (response) {
				if (!response.ok) {
					throw new Error("HTTP " + response.status);
				}
				return response.json();
			})
			.then(function (data) {
				if (!data || typeof data !== "object") {
					throw new Error("响应格式非法");
				}
				// 只接受正式发布（偏好设置为 latest，仍显式拒绝 draft / prerelease）
				if (data.draft === true || data.prerelease === true) {
					throw new Error("最新 Release 为预发布或草稿");
				}
				if (typeof data.tag_name !== "string" || !parseVersion(data.tag_name)) {
					throw new Error("版本标签非法：" + String(data.tag_name));
				}
				if (!isAllowedReleaseUrl(data.html_url)) {
					throw new Error("Release 地址不在白名单内");
				}
				return {
					latestVersion: data.tag_name.trim().replace(/^[vV]/, ""),
					releaseUrl: data.html_url
				};
			})
			.then(
				function (release) {
					if (timer !== null) {
						window.clearTimeout(timer);
					}
					return release;
				},
				function (error) {
					if (timer !== null) {
						window.clearTimeout(timer);
					}
					throw error;
				}
			);
	}

	/**
	 * 渲染更新提示卡片（只使用 textContent，禁止插入远端 HTML）
	 * @param {HTMLFormElement} form
	 * @param {HTMLDivElement} shell
	 * @param {string} currentVersion
	 * @param {string} latestVersion
	 * @param {string} releaseUrl
	 */
	function renderUpdateNotice(form, shell, currentVersion, latestVersion, releaseUrl) {
		if (form.querySelector(".jj-theme-update")) {
			return;
		}
		var notice = document.createElement("aside");
		notice.className = "jj-theme-update";
		notice.setAttribute("role", "status");
		notice.setAttribute("aria-live", "polite");

		var content = document.createElement("div");
		content.className = "jj-theme-update-content";

		var title = document.createElement("strong");
		title.className = "jj-theme-update-title";
		title.textContent = "发现新版本 v" + latestVersion;

		var description = document.createElement("p");
		description.className = "jj-theme-update-description";
		description.textContent = "当前版本 v" + currentVersion + "，最新版本 v" + latestVersion;

		content.appendChild(title);
		content.appendChild(description);
		notice.appendChild(content);

		if (isAllowedReleaseUrl(releaseUrl)) {
			var link = document.createElement("a");
			link.className = "jj-theme-update-link";
			link.href = releaseUrl;
			link.target = "_blank";
			link.rel = "noopener noreferrer";
			link.textContent = "查看更新";
			notice.appendChild(link);
		}

		form.insertBefore(notice, shell);
	}

	/**
	 * 检查主题更新：先缓存后网络，失败只告警不阻塞配置页
	 * @param {HTMLFormElement} form
	 * @param {HTMLDivElement} shell
	 */
	function checkThemeUpdate(form, shell) {
		var currentVersion = form.getAttribute("data-jj-theme-version");
		if (!currentVersion || !parseVersion(currentVersion) || !window.fetch) {
			warn("主题版本无效或不支持 fetch，跳过更新检查");
			return;
		}

		var cached = readUpdateCache(currentVersion);
		if (cached) {
			if (compareVersions(cached.latestVersion, currentVersion) === 1) {
				renderUpdateNotice(form, shell, currentVersion, cached.latestVersion, cached.releaseUrl);
			}
			return;
		}

		fetchLatestRelease()
			.then(function (release) {
				writeUpdateCache(currentVersion, release);
				if (compareVersions(release.latestVersion, currentVersion) === 1) {
					renderUpdateNotice(form, shell, currentVersion, release.latestVersion, release.releaseUrl);
				}
			})
			.catch(function (error) {
				warn("检查主题更新失败", error);
			});
	}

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
	 * 判断是否为普通对象（排除 null、数组等）
	 * @param {*} value
	 * @returns {boolean}
	 */
	function isPlainObject(value) {
		return Object.prototype.toString.call(value) === "[object Object]";
	}

	/**
	 * @param {Object} object
	 * @param {string} key
	 * @returns {boolean}
	 */
	function hasOwn(object, key) {
		return Object.prototype.hasOwnProperty.call(object, key);
	}

	/**
	 * 序列化单个 .typecho-option 字段（不使用 FormData，避免遗漏未勾选的 Checkbox）
	 * @param {Element} option
	 * @returns {string|string[]}
	 */
	function serializeOption(option) {
		var controls = option.querySelectorAll("input[name], textarea[name], select[name]");
		var checkbox = option.querySelectorAll('input[type="checkbox"][name]');
		var radio = option.querySelectorAll('input[type="radio"][name]');
		var multiple = option.querySelector("select[multiple]");
		var i;

		if (checkbox.length) {
			var checked = [];
			for (i = 0; i < checkbox.length; i++) {
				if (checkbox[i].checked) {
					checked.push(checkbox[i].value);
				}
			}
			return checked;
		}

		if (radio.length) {
			var radioChecked = option.querySelector('input[type="radio"]:checked');
			return radioChecked ? radioChecked.value : "";
		}

		if (multiple) {
			var selected = [];
			for (i = 0; i < multiple.options.length; i++) {
				if (multiple.options[i].selected) {
					selected.push(multiple.options[i].value);
				}
			}
			return selected;
		}

		var control = controls[0];
		return control ? String(control.value || "") : "";
	}

	/**
	 * 收集当前表单全部已注册字段的值
	 * @param {Map<string, Element>} fieldMap
	 * @returns {Object}
	 */
	function collectThemeConfig(fieldMap) {
		var config = {};
		fieldMap.forEach(function (option, name) {
			config[name] = serializeOption(option);
		});
		return config;
	}

	/**
	 * 校验并归一化导入数据，返回字段映射对象
	 * @param {*} payload
	 * @returns {Object}
	 */
	function normalizeImportPayload(payload) {
		if (!isPlainObject(payload)) {
			throw new Error("配置文件根节点必须是对象");
		}
		if (!hasOwn(payload, "format")) {
			// 兼容旧版字段映射文件
			return payload;
		}
		if (payload.format !== CONFIG_FORMAT) {
			throw new Error("这不是 JJ 主题配置文件");
		}
		if (hasOwn(payload, "schemaVersion") && payload.schemaVersion !== CONFIG_SCHEMA_VERSION) {
			throw new Error("不支持的配置格式版本");
		}
		if (!isPlainObject(payload.config)) {
			throw new Error("配置文件缺少有效的 config 对象");
		}
		return payload.config;
	}

	/**
	 * 回填后触发 input / change，联动页面已有交互逻辑
	 * @param {ArrayLike<Element>} controls
	 */
	function dispatchControlEvents(controls) {
		for (var i = 0; i < controls.length; i++) {
			var control = controls[i];
			if (
				!control ||
				typeof control.dispatchEvent !== "function" ||
				typeof window.Event !== "function"
			) {
				continue;
			}
			try {
				control.dispatchEvent(new window.Event("input", { bubbles: true }));
				control.dispatchEvent(new window.Event("change", { bubbles: true }));
			} catch (error) {
				/* 旧浏览器不支持 Event 构造器时忽略 */
			}
		}
	}

	/**
	 * 校验并回填单个字段；dryRun 为 true 时只校验不修改控件
	 * 无效值返回 false 且不修改现有值
	 * @param {Element} option
	 * @param {*} value
	 * @param {boolean} [dryRun]
	 * @returns {boolean}
	 */
	function applyOptionValue(option, value, dryRun) {
		var checkbox = option.querySelectorAll('input[type="checkbox"][name]');
		var radio = option.querySelectorAll('input[type="radio"][name]');
		var multiple = option.querySelector("select[multiple]");
		var i;

		if (checkbox.length) {
			if (!Array.isArray(value)) {
				return false;
			}
			var allowed = [];
			for (i = 0; i < checkbox.length; i++) {
				allowed.push(checkbox[i].value);
			}
			var selected = [];
			for (i = 0; i < value.length; i++) {
				if (
					typeof value[i] === "string" &&
					allowed.indexOf(value[i]) >= 0 &&
					selected.indexOf(value[i]) < 0
				) {
					selected.push(value[i]);
				}
			}
			if (dryRun) {
				return true;
			}
			for (i = 0; i < checkbox.length; i++) {
				checkbox[i].checked = selected.indexOf(checkbox[i].value) >= 0;
			}
			dispatchControlEvents(checkbox);
			return true;
		}

		if (radio.length) {
			if (typeof value !== "string") {
				return false;
			}
			var matched = false;
			for (i = 0; i < radio.length; i++) {
				if (radio[i].value === value) {
					matched = true;
					break;
				}
			}
			if (!matched) {
				return false;
			}
			if (dryRun) {
				return true;
			}
			for (i = 0; i < radio.length; i++) {
				radio[i].checked = radio[i].value === value;
			}
			dispatchControlEvents(radio);
			return true;
		}

		if (multiple) {
			if (!Array.isArray(value)) {
				return false;
			}
			if (dryRun) {
				return true;
			}
			for (i = 0; i < multiple.options.length; i++) {
				multiple.options[i].selected = value.indexOf(multiple.options[i].value) >= 0;
			}
			dispatchControlEvents([multiple]);
			return true;
		}

		var control = option.querySelector("input[name], textarea[name], select[name]");
		if (!control || (typeof value !== "string" && typeof value !== "number")) {
			return false;
		}
		var nextValue = String(value);
		if (control.tagName === "SELECT") {
			var optionMatched = false;
			for (i = 0; i < control.options.length; i++) {
				if (control.options[i].value === nextValue) {
					optionMatched = true;
					break;
				}
			}
			if (!optionMatched) {
				return false;
			}
		}
		if (dryRun) {
			return true;
		}
		control.value = nextValue;
		dispatchControlEvents([control]);
		return true;
	}

	/**
	 * 生成导出文件名时间戳
	 * @param {Date} date
	 * @returns {string}
	 */
	function formatFileTimestamp(date) {
		function pad(value) {
			return value < 10 ? "0" + value : String(value);
		}
		return (
			date.getFullYear() +
			pad(date.getMonth() + 1) +
			pad(date.getDate()) +
			"-" +
			pad(date.getHours()) +
			pad(date.getMinutes()) +
			pad(date.getSeconds())
		);
	}

	/**
	 * 创建并挂载导出 / 导入操作区；不支持所需 API 时保持原生表单
	 * @param {HTMLFormElement} form
	 * @param {HTMLElement} actions
	 * @param {HTMLElement} submitOption
	 * @param {Map<string, Element>} fieldMap
	 */
	function setupConfigTransfer(form, actions, submitOption, fieldMap) {
		var urlApi = window.URL || window.webkitURL;
		var supportsTransfer =
			typeof window.Blob === "function" &&
			typeof window.FileReader === "function" &&
			!!urlApi &&
			typeof urlApi.createObjectURL === "function" &&
			typeof urlApi.revokeObjectURL === "function";
		if (!supportsTransfer) {
			return;
		}

		var transfer = document.createElement("div");
		transfer.className = "jj-theme-config-transfer";

		var exportButton = document.createElement("button");
		exportButton.type = "button";
		exportButton.className = "btn";
		exportButton.textContent = "导出配置";

		var importButton = document.createElement("button");
		importButton.type = "button";
		importButton.className = "btn";
		importButton.textContent = "导入配置";

		var fileInput = document.createElement("input");
		fileInput.type = "file";
		fileInput.accept = ".json,application/json";
		fileInput.hidden = true;

		var status = document.createElement("p");
		status.className = "jj-theme-config-transfer-status";
		status.setAttribute("role", "status");
		status.setAttribute("aria-live", "polite");
		status.hidden = true;

		function setStatus(state, message) {
			status.setAttribute("data-state", state);
			status.textContent = message;
			status.hidden = false;
		}

		exportButton.addEventListener("click", function () {
			try {
				var exportedAt = new Date();
				var payload = {
					format: CONFIG_FORMAT,
					schemaVersion: CONFIG_SCHEMA_VERSION,
					themeVersion: form.getAttribute("data-jj-theme-version") || "",
					exportedAt: exportedAt.toISOString(),
					config: collectThemeConfig(fieldMap)
				};
				var blob = new window.Blob([JSON.stringify(payload, null, 2)], {
					type: "application/json;charset=utf-8"
				});
				var url = urlApi.createObjectURL(blob);
				var link = document.createElement("a");
				link.href = url;
				link.download = "jj-theme-config-" + formatFileTimestamp(exportedAt) + ".json";
				link.style.display = "none";
				document.body.appendChild(link);
				link.click();
				document.body.removeChild(link);
				window.setTimeout(function () {
					urlApi.revokeObjectURL(url);
				}, 0);
				setStatus("success", "已导出当前配置，请妥善保存导出的 JSON 文件。");
			} catch (error) {
				warn("导出主题配置失败", error);
				setStatus("error", "导出配置失败，请重试。");
			}
		});

		importButton.addEventListener("click", function () {
			fileInput.click();
		});

		function importConfigFile(file) {
			if (file.size > MAX_IMPORT_FILE_SIZE) {
				setStatus("error", "文件过大，导入文件不能超过 2 MB。");
				return;
			}
			var reader = new window.FileReader();
			reader.onerror = function () {
				setStatus("error", "读取文件失败，请确认文件可读后重试。");
			};
			reader.onload = function () {
				var payload;
				try {
					payload = JSON.parse(String(reader.result || ""));
				} catch (parseError) {
					setStatus("error", "导入失败：JSON 解析失败，请检查文件内容。");
					return;
				}
				try {
					var config = normalizeImportPayload(payload);
					var pending = [];
					var skipped = 0;
					var unknown = 0;

					Object.keys(config).forEach(function (key) {
						if (!fieldMap.has(key)) {
							unknown++;
						}
					});

					fieldMap.forEach(function (option, name) {
						if (!hasOwn(config, name)) {
							return;
						}
						var value = config[name];
						if (!applyOptionValue(option, value, true)) {
							skipped++;
							return;
						}
						pending.push({ option: option, value: value });
					});

					// 整份数据校验完成后再统一回填
					pending.forEach(function (item) {
						applyOptionValue(item.option, item.value, false);
					});

					var message = "已导入 " + pending.length + " 项";
					if (unknown > 0) {
						message += "，忽略 " + unknown + " 个未知字段";
					}
					if (skipped > 0) {
						message += "，跳过 " + skipped + " 个无效字段";
					}
					message += "，请检查后点击“保存设置”。";

					if (skipped > 0 || unknown > 0 || pending.length === 0) {
						setStatus("warning", message);
					} else {
						setStatus("success", message);
					}
				} catch (error) {
					var reason =
						error && typeof error.message === "string" ? error.message : "配置文件解析失败";
					setStatus("error", "导入失败：" + reason);
				}
			};
			reader.readAsText(file, "utf-8");
		}

		fileInput.addEventListener("change", function () {
			var file = fileInput.files && fileInput.files[0];
			fileInput.value = "";
			if (!file) {
				return;
			}
			importConfigFile(file);
		});

		transfer.appendChild(exportButton);
		transfer.appendChild(importButton);
		transfer.appendChild(fileInput);
		transfer.appendChild(status);
		actions.insertBefore(transfer, submitOption);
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
		setupConfigTransfer(form, actions, submitOption, fieldMap);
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

		// 更新提示插入在分类 shell 之前，避免切换分类后不可见
		checkThemeUpdate(form, shell);
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", init);
	} else {
		init();
	}
})(window, document);
