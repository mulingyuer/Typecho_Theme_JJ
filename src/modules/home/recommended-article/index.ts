/*
 * @Author: mulingyuer
 * @Date: 2023-12-21 21:00:27
 * @LastEditTime: 2024-04-01 04:02:52
 * @LastEditors: mulingyuer
 * @Description: 首页右侧推荐文章
 * @FilePath: /Typecho_Theme_JJ/src/modules/home/recommended-article/index.ts
 * 怎么可能会有bug！！！
 */
import "./style.scss";

// 图片加载失败时一次性回退到固定空图，避免「占位 GIF + 真实图」双请求与无限重试。
// 卡片最多 3 张，加载策略完全交给浏览器原生 loading / decoding 属性。
const EMPTY_IMG_SELECTOR = ".recommended-article-item-img";
const ERROR_BOUND_ATTR = "data-error-bound";

function isDefaultSrc(img: HTMLImageElement, emptySrc: string): boolean {
	return img.src === emptySrc;
}

function bindImageError(img: HTMLImageElement) {
	const emptySrc = img.dataset.emptySrc;
	if (!emptySrc) return;
	// 只捕获一次：真实图失败 -> 切到默认图；默认图再失败 -> is-error 隐藏
	img.addEventListener(
		"error",
		() => {
			if (!isDefaultSrc(img, emptySrc)) {
				img.src = emptySrc;
				return;
			}
			img.classList.add("is-error");
		},
		{ once: true }
	);
}

function bindRecommendedArticleImageError() {
	const imgs = Array.from(document.querySelectorAll<HTMLImageElement>(EMPTY_IMG_SELECTOR));
	imgs.forEach((img) => {
		// JavaScript 启动前图片已失败的兜底，避免漏掉早期错误
		const emptySrc = img.dataset.emptySrc || "";
		if (img.complete && img.naturalWidth === 0) {
			if (emptySrc && !isDefaultSrc(img, emptySrc)) {
				img.src = emptySrc;
			} else {
				img.classList.add("is-error");
			}
			return;
		}
		if (img.getAttribute(ERROR_BOUND_ATTR) === "1") return;
		img.setAttribute(ERROR_BOUND_ATTR, "1");
		bindImageError(img);
	});
}

bindRecommendedArticleImageError();
