/*
 * @Author: mulingyuer
 * @Date: 2023-12-21 21:00:27
 * @LastEditTime: 2026-12-19 19:55:28
 * @LastEditors: mulingyuer
 * @Description: 首页与文章详情页共用右侧推荐文章
 * @FilePath: /Typecho_Theme_JJ/src/modules/recommended-article/index.ts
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

	const handleError = () => {
		if (!isDefaultSrc(img, emptySrc)) {
			img.src = emptySrc;
			return;
		}
		img.classList.add("is-error");
		img.removeEventListener("error", handleError);
	};

	// 不能用 { once: true }：真实图切到默认图后还需捕获默认图的第二次失败
	img.addEventListener("error", handleError);

	// JavaScript 启动前图片已失败的兜底，避免漏掉早期错误
	if (img.complete && img.naturalWidth === 0) {
		handleError();
	}
}

function bindRecommendedArticleImageError() {
	const imgs = Array.from(document.querySelectorAll<HTMLImageElement>(EMPTY_IMG_SELECTOR));
	imgs.forEach((img) => {
		if (img.getAttribute(ERROR_BOUND_ATTR) === "1") return;
		img.setAttribute(ERROR_BOUND_ATTR, "1");
		bindImageError(img);
	});
}

bindRecommendedArticleImageError();
