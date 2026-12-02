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

function bindRecommendedArticleImageError() {
	const imgs = Array.from(document.querySelectorAll<HTMLImageElement>(EMPTY_IMG_SELECTOR));
	imgs.forEach((img) => {
		if (img.dataset.errorBound === "1") return;
		img.dataset.errorBound = "1";
		img.addEventListener(
			"error",
			() => {
				const emptySrc = img.dataset.emptySrc;
				if (!emptySrc || img.src === emptySrc) return;
				img.src = emptySrc;
			},
			{ once: true }
		);
	});
}

bindRecommendedArticleImageError();
