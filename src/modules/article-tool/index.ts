/*
 * @Author: mulingyuer
 * @Date: 2023-03-24 17:37:54
 * @LastEditTime: 2023-03-29 21:02:13
 * @LastEditors: mulingyuer
 * @Description: 文章工具栏
 * @FilePath: \Typecho_Theme_JJ\src\modules\article_tool\index.ts
 * 怎么可能会有bug！！！
 */
import "./style.scss";
import { postLike } from "@/api/article";
import type { LikeResult } from "@/api/types";
import { ElMessage } from "element-plus";
import QRCode from "qrcode";

class ArticleTool {
	/** 点赞按钮 */
	private likeBtn: HTMLElement | null = document.querySelector(".article-like-btn");
	/** 微信分享二维码图片 */
	private wxImg: HTMLImageElement | null = document.querySelector(".article-tool-wx-qrcode-img");
	/** 沉浸按钮 */
	private immersionBtn: HTMLElement | null = document.querySelector(".immersion-mode-btn");
	/** 是否开启沉浸模式 */
	private isImmersion: boolean = false;
	/** 点赞请求进行中标记，用于阻止连续点击 */
	private likeBusy: boolean = false;
	/** 沉浸模式需要隐藏的元素className */
	private immersionHideClassName: string = ".immersion-hide";
	/** 沉浸模式需要隐藏的元素数组 */
	private immersionHideElements: HTMLElement[] = [];

	constructor() {
		/** 点赞 */
		if (this.likeBtn) {
			this.likeBtn.addEventListener("click", this.onLikeClick);
			this.likeBtn.addEventListener("keydown", this.onLikeKeydown);
		}
		/** 微信分享 */
		if (this.wxImg) {
			this.createWxQrcode();
		}
		/** 沉浸模式 */
		if (this.immersionBtn) {
			this.immersionHideElements = Array.from(document.querySelectorAll(this.immersionHideClassName));
			this.immersionBtn.addEventListener("click", this.onImmersionClick);
		}
	}

	/** 点赞按钮键盘事件：Enter / Space 触发与 click 一致的行为 */
	private onLikeKeydown = (event: KeyboardEvent) => {
		if (event.key !== "Enter" && event.key !== " ") {
			return;
		}
		event.preventDefault();
		this.onLikeClick();
	};

	/** 点赞事件 */
	private onLikeClick = () => {
		const btn = this.likeBtn;
		if (!btn) {
			return;
		}
		// 已点赞：不重复提交
		if (btn.getAttribute("data-liked") === "1") {
			ElMessage.info({ message: "你已经点过赞了", plain: true });
			return;
		}
		// 请求进行中：忽略本次点击
		if (this.likeBusy) {
			return;
		}
		this.likeBusy = true;

		const url = location.href.split("?")[0];
		postLike(url)
			.then((res: LikeResult) => {
				if (res.status !== 1) {
					ElMessage.error({ message: "点赞失败，请稍后再试", plain: true });
					return;
				}
				const alreadyLiked = res.liked && res.msg === "你已经点过赞了";
				if (!alreadyLiked) {
					const likes = Number(res.likes);
					if (Number.isFinite(likes) && likes >= 0) {
						btn.setAttribute("badge", String(likes));
						btn.setAttribute("data-count", String(likes));
					}
				}
				btn.setAttribute("data-liked", "1");
				btn.setAttribute("aria-pressed", "true");
				btn.classList.add("active");
				if (alreadyLiked) {
					ElMessage.info({ message: res.msg, plain: true });
				} else {
					ElMessage.success({ message: res.msg || "点赞成功", plain: true });
				}
			})
			.catch((error) => {
				console.error("点赞失败", error);
				ElMessage.error({ message: "点赞失败，请稍后再试", plain: true });
			})
			.finally(() => {
				this.likeBusy = false;
			});
	};

	/** 生成微信二维码 */
	private createWxQrcode() {
		const href = location.href;
		QRCode.toDataURL(href, { margin: 0 })
			.then((url) => {
				this.wxImg?.setAttribute("src", url);
			})
			.catch((error) => {
				console.error("微信分享二维码生成失败", error);
			});
	}

	/** 沉浸按钮点击事件 */
	private onImmersionClick = () => {
		if (!this.isImmersion) {
			//开启沉浸模式
			this.isImmersion = true;
			this.immersionBtn?.classList.add("active");
			this.immersionHideElements.forEach((item) => {
				item.style.display = "none";
			});
		} else {
			//关闭沉浸模式
			this.isImmersion = false;
			this.immersionBtn?.classList.remove("active");
			this.immersionHideElements.forEach((item) => {
				item.style.display = "";
			});
		}
	};
}
new ArticleTool();
