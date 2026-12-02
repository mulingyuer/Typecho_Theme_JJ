/*
 * @Author: mulingyuer
 * @Date: 2023-03-26 04:06:58
 * @LastEditTime: 2024-04-21 02:45:32
 * @LastEditors: mulingyuer
 * @Description: 文本替换成表情
 * @FilePath: /Typecho_Theme_JJ/src/modules/comment/emoji/faceReplace.ts
 * 怎么可能会有bug！！！
 */
import { SingletonFactory } from "@/utils/singletonFactory";
import { emojiImgMap } from "./emojiMap";
import { getThemeConfig } from "@/utils/themeConfig";
import { joinPath } from "@/utils/tool";

/** 文本节点已处理标记 */
const processedTextNodes = new WeakSet<Text>();
/** 同一文本节点内容快照：内容变化时允许重新处理 */
const textNodeSnapshot = new WeakMap<Text, string>();

/** 已生成图片的固定类名，TreeWalker 过滤用 */
export const EMOJI_IMG_CLASS = "emoji-img";

/** 受控正则：匹配完整 [key]，避免半开方括号与跨标签片段 */
const EMOJI_PATTERN = /\[([^[\]]+)\]/g;

class SingletonFaceReplace {
	themeConfig = getThemeConfig();

	/** 开始 */
	public start(dom: HTMLElement | Array<HTMLElement>) {
		const list: HTMLElement[] = Array.isArray(dom) ? dom : [dom];
		if (list.length === 0) return;
		list.forEach((item) => {
			if (item instanceof HTMLElement) this.replace(item);
		});
	}

	/** 替换表情 */
	private replace(dom: HTMLElement) {
		const walker = document.createTreeWalker(dom, NodeFilter.SHOW_TEXT, {
			acceptNode: (node: Node) => {
				const parent = node.parentElement;
				if (!parent) return NodeFilter.FILTER_REJECT;
				if (parent.closest("script,style,textarea,code,pre")) return NodeFilter.FILTER_REJECT;
				const text = node.nodeValue ?? "";
				if (!text || text.indexOf("[") === -1) return NodeFilter.FILTER_REJECT;
				return NodeFilter.FILTER_ACCEPT;
			}
		});

		const targets: Text[] = [];
		let node: Text | null = walker.nextNode() as Text | null;
		while (node) {
			targets.push(node);
			node = walker.nextNode() as Text | null;
		}

		targets.forEach((textNode) => this.replaceTextNode(textNode));
	}

	/** 处理单个文本节点 */
	private replaceTextNode(textNode: Text) {
		const raw = textNode.nodeValue ?? "";
		const snapshot = textNodeSnapshot.get(textNode);
		// 内容未变化的已处理节点直接跳过
		if (processedTextNodes.has(textNode) && snapshot === raw) return;

		if (!raw || raw.indexOf("[") === -1) {
			textNodeSnapshot.set(textNode, raw);
			processedTextNodes.add(textNode);
			return;
		}

		const parent = textNode.parentElement;
		if (!parent) return;

		const fragment = document.createDocumentFragment();
		let lastIndex = 0;
		let matched = false;

		EMOJI_PATTERN.lastIndex = 0;
		let result: RegExpExecArray | null;
		while ((result = EMOJI_PATTERN.exec(raw)) !== null) {
			const [full, key] = result;
			const data = emojiImgMap.get(key);
			if (!data) continue;

			const index = result.index;
			if (index > lastIndex) {
				fragment.appendChild(document.createTextNode(raw.slice(lastIndex, index)));
			}

			fragment.appendChild(this.createEmojiImg(data, key));
			matched = true;
			lastIndex = index + full.length;
		}

		if (!matched) {
			processedTextNodes.add(textNode);
			textNodeSnapshot.set(textNode, raw);
			return;
		}

		if (lastIndex < raw.length) {
			fragment.appendChild(document.createTextNode(raw.slice(lastIndex)));
		}

		parent.replaceChild(fragment, textNode);
	}

	/** 创建表情图片节点（安全属性赋值，字符串不进 innerHTML） */
	private createEmojiImg(data: { src: string; renderClassName?: string }, key: string): HTMLImageElement {
		const img = document.createElement("img");
		img.className = data.renderClassName ? `${EMOJI_IMG_CLASS} ${data.renderClassName}` : EMOJI_IMG_CLASS;
		img.setAttribute("src", joinPath(this.themeConfig?.themePath ?? "", data.src));
		img.setAttribute("alt", `[${key}]`);
		img.setAttribute("loading", "lazy");
		img.setAttribute("decoding", "async");
		return img;
	}
}

export const singletonFaceReplace = SingletonFactory.getInstance(SingletonFaceReplace);
