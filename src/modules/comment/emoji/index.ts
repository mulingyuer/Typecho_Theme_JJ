/*
 * @Author: mulingyuer
 * @Date: 2023-03-25 22:25:07
 * @LastEditTime: 2024-04-21 04:13:19
 * @LastEditors: mulingyuer
 * @Description: 表情
 * @FilePath: /Typecho_Theme_JJ/src/modules/comment/emoji/index.ts
 * 怎么可能会有bug！！！
 */
import { arrow, computePosition, flip, offset, shift } from "@floating-ui/dom";
import { emojiData } from "./data";
import { singletonFaceReplace } from "./faceReplace";
import "./style.scss";
import type { EmojiData, EmojiImageItem, EmojiTextItem } from "./types";
import type { AbstractStrategy } from "./abstract.strategy";

class Emoji {
	/** head容器 */
	private headWrap!: HTMLElement;
	/** head item数组 */
	private headItemArr: Array<HTMLElement> = [];
	/** 表情容器 */
	private emojiWrap!: HTMLElement;
	/** 表情item数组 */
	private emojiItemArr: Array<HTMLElement> = [];
	/** 评论容器textarea（实例作用域，仅取当前表情面板所属表单） */
	private textarea: HTMLTextAreaElement | null = null;
	/** emoji-picker */
	private emojiPicker!: HTMLElement;
	/** 表情按钮 */
	private emojiBtn!: HTMLElement;
	/** 是否显示表情 */
	private isShowEmoji: boolean = false;
	/** 是否在隐藏动画中 */
	private isHideEmojiAnimation: boolean = false;
	/** 箭头 */
	private arrow: HTMLElement | null = null;
	/** 策略实例（destroy 释放 SimpleBar/LazyImg） */
	private strategies: AbstractStrategy[] = [];
	/** 是否已销毁 */
	private destroyed = false;
	/** 隐藏动画未触发时的兜底句柄 */
	private hideTimer: number | null = null;
	/** 隐藏动画完成回调，用于销毁时移除监听 */
	private hideFinishHandler: (() => void) | null = null;

	constructor(root: HTMLElement) {
		const headWrap = root.querySelector<HTMLElement>(".emoji-picker-head");
		const emojiWrap = root.querySelector<HTMLElement>(".emoji-picker-slide");
		const emojiPicker = root.querySelector<HTMLElement>(".emoji-picker");
		const emojiBtn = root.querySelector<HTMLElement>(".emoji-btn");
		const arrowElement = root.querySelector<HTMLElement>(".emoji-picker-arrow");
		if (!headWrap || !emojiWrap || !emojiPicker || !emojiBtn) return;

		this.headWrap = headWrap;
		this.emojiWrap = emojiWrap;
		this.emojiPicker = emojiPicker;
		this.emojiBtn = emojiBtn;
		this.arrow = arrowElement;

		// 文本域：向外找最近的表单，避免命中页面第二个/动态插入的表单
		const form = root.closest("form");
		this.textarea =
			root.querySelector<HTMLTextAreaElement>(".comment-form-textarea") ??
			form?.querySelector(".comment-form-textarea") ??
			null;

		//容器渲染
		this.render();

		// 获取相关dom
		this.headItemArr = [...this.headWrap.querySelectorAll<HTMLElement>(".emoji-picker-head-item")];
		this.emojiItemArr = [...this.emojiWrap.querySelectorAll<HTMLElement>(".emoji-picker-body-item")];

		//绑定事件
		this.emojiBtn.addEventListener("click", this.onEmojiBtnClick);
		document.addEventListener("click", this.onDocumentClick);
		this.emojiPicker.addEventListener("click", this.onPickerClick);
		document.addEventListener("keydown", this.onDocumentKeydown);

		// 重置
		this.resetEmojiTab();
	}

	/** dom渲染 */
	private render() {
		emojiData.forEach((item) => {
			const strategy = new item.strategy();
			strategy.onHeadClickListener(this.onHeadClick);
			strategy.onEmojiClickListener(this.onEmojiClick);
			strategy.render(this.headWrap, this.emojiWrap, item);
			this.strategies.push(strategy);
		});
	}

	/** 表情点击事件 */
	private onEmojiClick = (event: MouseEvent, type: EmojiData[number]["type"], data: EmojiImageItem | EmojiTextItem) => {
		let value = "";

		switch (type) {
			case "image":
				value = `[${(data as EmojiImageItem).key}]`;
				break;
			case "text":
				value = (data as EmojiTextItem).val;
				break;
		}

		this.insertText(value);
	};

	/** textarea插入文本：替换选区，插入后恢复光标到插入内容之后并派发 input */
	private insertText(text: string) {
		const textarea = this.textarea;
		if (!textarea) return;

		const value = textarea.value;
		const start = textarea.selectionStart;
		const end = textarea.selectionEnd;

		textarea.value =
			start === end
				? `${value.slice(0, start)}${text}${value.slice(start)}`
				: `${value.slice(0, start)}${text}${value.slice(end)}`;

		const caret = start + text.length;
		textarea.focus();
		textarea.setSelectionRange(caret, caret);
		textarea.dispatchEvent(new Event("input", { bubbles: true }));
	}

	/** 重置表情tab */
	private resetEmojiTab() {
		const [firstHead] = this.headItemArr;
		this.headItemArr.forEach((head) => {
			head.classList.remove("active");
			head.removeAttribute("aria-selected");
		});
		if (firstHead) {
			firstHead.classList.add("active");
			firstHead.setAttribute("aria-selected", "true");
		}

		this.emojiWrap.style.transform = `translateX(0px)`;
	}

	/** head点击事件 */
	private onHeadClick = (event: MouseEvent, data: EmojiData[number]) => {
		const { index } = data;
		const headItem = this.headItemArr[index];
		if (!headItem) return;

		//去除选中
		this.headItemArr.forEach((head) => {
			head.classList.remove("active");
			head.removeAttribute("aria-selected");
		});
		headItem.classList.add("active");
		headItem.setAttribute("aria-selected", "true");

		// 位移表情列表
		const emojiItem = this.emojiItemArr.slice(0, index);
		const offsetLeft = emojiItem.reduce((prev, curr) => {
			return prev + curr.offsetWidth;
		}, 0);
		this.emojiWrap.style.transform = `translateX(-${offsetLeft}px)`;
	};

	/** 表情按钮点击事件 */
	private onEmojiBtnClick = () => {
		if (this.isHideEmojiAnimation || this.destroyed) return;
		if (!this.isShowEmoji) {
			this.isShowEmoji = true;
			this.emojiBtn.classList.add("active");
			this.emojiBtn.setAttribute("aria-expanded", "true");
			this.showEmoji();
		} else {
			this.closeEmoji();
		}
	};

	/** 点击其他区域关闭表情 */
	private onDocumentClick = (event: Event) => {
		if (this.isHideEmojiAnimation || !this.isShowEmoji || this.destroyed) return;
		const target = event.target as HTMLElement;
		if (this.emojiPicker?.contains(target)) return;
		if (this.emojiBtn?.contains(target)) return;
		this.closeEmoji();
	};

	/** Escape 关闭 */
	private onDocumentKeydown = (event: KeyboardEvent) => {
		if (event.key !== "Escape" || !this.isShowEmoji || this.destroyed) return;
		this.closeEmoji();
	};

	/** 面板内点击不冒泡触发文档关闭 */
	private onPickerClick = (event: MouseEvent) => {
		event.stopPropagation();
	};

	/** 关闭面板并同步状态 */
	private closeEmoji() {
		if (this.destroyed) return;
		this.isShowEmoji = false;
		this.emojiBtn?.classList.remove("active");
		this.emojiBtn?.setAttribute("aria-expanded", "false");
		this.hideEmoji();
	}

	/** 显示表情 */
	private showEmoji() {
		if (!this.emojiPicker) return;
		this.emojiPicker.style.display = "block";
		if (this.emojiBtn && this.arrow) this.popoverUpdate(this.emojiBtn, this.emojiPicker, this.arrow);
		this.emojiPicker.classList.add("visible");
	}

	/** 隐藏表情 */
	private hideEmoji() {
		if (!this.emojiPicker) return;
		this.isHideEmojiAnimation = true;
		this.emojiPicker.classList.remove("visible");
		const finish = () => {
			if (this.hideTimer !== null) {
				window.clearTimeout(this.hideTimer);
				this.hideTimer = null;
			}
			this.emojiPicker.removeEventListener("transitionend", finish);
			this.hideFinishHandler = null;
			this.emojiPicker.style.display = "";
			this.isHideEmojiAnimation = false;
		};
		this.hideFinishHandler = finish;
		this.emojiPicker.addEventListener("transitionend", finish);
		this.hideTimer = window.setTimeout(finish, 250);
	}

	/** 气泡菜单更新 */
	private popoverUpdate(btn: HTMLElement, childWrap: HTMLElement, arrowWrap: HTMLElement) {
		computePosition(btn, childWrap, {
			placement: "bottom-start",
			middleware: [
				offset({ mainAxis: 12, crossAxis: -12 }),
				flip({ crossAxis: false }),
				shift(),
				arrow({ element: arrowWrap })
			]
		}).then(({ x, y, middlewareData, placement }) => {
			if (this.destroyed || !btn.isConnected || !childWrap.isConnected || !arrowWrap.isConnected) return;
			Object.assign(childWrap.style, {
				left: `${x ?? 0}px`,
				top: `${y ?? 0}px`
			});
			//箭头
			const side = placement.split("-")[0];
			if (middlewareData.arrow) {
				arrowWrap.classList.remove("top", "bottom", "left", "right");
				arrowWrap.classList.add(side);
			}
		});
	}

	/** 实例销毁：移除监听、释放策略资源 */
	public destroy() {
		if (this.destroyed) return;
		this.destroyed = true;
		if (this.hideTimer !== null) {
			window.clearTimeout(this.hideTimer);
			this.hideTimer = null;
		}
		if (this.hideFinishHandler) {
			this.emojiPicker?.removeEventListener("transitionend", this.hideFinishHandler);
			this.hideFinishHandler = null;
		}
		this.emojiBtn?.removeEventListener("click", this.onEmojiBtnClick);
		document.removeEventListener("click", this.onDocumentClick);
		document.removeEventListener("keydown", this.onDocumentKeydown);
		this.emojiPicker?.removeEventListener("click", this.onPickerClick);
		this.strategies.forEach((strategy) => strategy.destroy());
		this.strategies = [];
	}
}

let emojiInstances: Emoji[] = [];

/** 页面存在表情面板时才初始化（无表单页面快速退出） */
function bootEmoji() {
	if (!document.getElementById("comment-form") || document.querySelectorAll(".emoji").length === 0) return;

	// 评论列表仅在有面板时处理一次
	const commentList = document.querySelector<HTMLElement>(".comment-list");
	if (commentList) singletonFaceReplace.start(commentList);

	emojiInstances = Array.from(document.querySelectorAll<HTMLElement>(".emoji"), (node) => new Emoji(node));
}

bootEmoji();

window.addEventListener("pagehide", (event) => {
	if (event.persisted) return;
	emojiInstances.forEach((instance) => instance.destroy());
	emojiInstances = [];
});
