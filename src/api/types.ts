/*
 * @Author: mulingyuer
 * @Date: 2026-09-27 19:48:41
 * @LastEditTime: 2026-09-27 19:49:47
 * @LastEditors: mulingyuer
 * @Description:  api 层共享类型
 * @FilePath: \Typecho_Theme_JJ\src\api\types.ts
 * 怎么可能会有bug！！！
 */

/** 点赞接口返回结果 */
export interface LikeResult {
	status: number;
	msg: string;
	likes: number;
	liked: boolean;
}
