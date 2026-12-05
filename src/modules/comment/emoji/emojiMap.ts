/*
 * @Description: 轻量图片表情索引：只保存 key -> EmojiImageItem，不依赖选择器策略、
 * SimpleBar、LazyImg，供评论列表、最近评论、通知页的文本节点替换复用。
 * @FilePath: /Typecho_Theme_JJ/src/modules/comment/emoji/emojiMap.ts
 */
import { BTv } from "./data/bTv";
import { HotWord } from "./data/hotWord";
import { YellowFace } from "./data/yellowFace";
import type { EmojiImageItem } from "./types";

/** 首次定义优先，重复 key 在开发环境明确告警，不静默覆盖 */
const SOURCES: Array<{ name: string; list: EmojiImageItem[] }> = [
	{ name: "yellowFace", list: YellowFace },
	{ name: "hotWord", list: HotWord },
	{ name: "bTv", list: BTv }
];

export const emojiImgList: EmojiImageItem[] = SOURCES.flatMap((source) => source.list);

/** key -> 图片表情数据（隐藏项同样参与文本替换） */
export const emojiImgMap: ReadonlyMap<string, EmojiImageItem> = (function build() {
	const map = new Map<string, EmojiImageItem>();
	SOURCES.forEach((source) => {
		source.list.forEach((item) => {
			if (!item || typeof item.key !== "string" || item.key === "") return;
			if (map.has(item.key)) {
				if (import.meta.env.DEV) {
					console.warn(`[emojiMap] 重复表情 key "${item.key}"（来源 ${source.name}），保留首次定义`);
				}
				return;
			}
			map.set(item.key, item);
		});
	});
	return map;
})();
