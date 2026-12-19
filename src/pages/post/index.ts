/*
 * @Author: mulingyuer
 * @Date: 2022-12-18 23:34:05
 * @LastEditTime: 2024-09-16 15:44:12
 * @LastEditors: mulingyuer
 * @Description: post
 * @FilePath: /Typecho_Theme_JJ/src/pages/post/index.ts
 * 怎么可能会有bug！！！
 */
import "@/main";
import "./style.scss";
import "@/modules/article-content";
import "@/modules/article-relevant-info";
import "@/modules/copyright";
import "@/modules/article-author";
import "@/modules/post/latest-posts";
import "@/modules/post/directory-tree";
import "@/modules/comment";
import "@/modules/post/articles-related";
import "@/modules/article-tool";
import "@/modules/post/next-article";
import "@/modules/post/mobile-directory-tree";
import emitter from "@/utils/mittEvent";
import "@/modules/recommended-article";

class PostRightSticky {
	/** 容器 */
	private wrap = document.querySelector(".post-right-sticky");

	constructor() {
		emitter.on("HEADER_SHOW", this.listenHeaderShow);
	}

	/** 监听header的显示隐藏 */
	private listenHeaderShow = (status: boolean) => {
		if (status) {
			this.wrap?.classList.add("heighten");
		} else {
			this.wrap?.classList.remove("heighten");
		}
	};
}

new PostRightSticky();
