/*
 * @Author: mulingyuer
 * @Date: 2023-03-24 12:29:16
 * @LastEditTime: 2024-04-27 18:46:08
 * @LastEditors: mulingyuer
 * @Description: 评论表单
 * @FilePath: /Typecho_Theme_JJ/src/modules/comment/comment-form/index.ts
 * 怎么可能会有bug！！！
 */
import "./style.scss";
import { debounce, generatedGravatar } from "@/utils/tool";

class CommentAvatar {
	private form = document.getElementById("comment-form") as HTMLFormElement;
	private emailInput = this.form.querySelector<HTMLInputElement>("input[name=mail]");
	private avatarImg = this.form.querySelector<HTMLImageElement>(".comment-form-avatar img");
	/** PHP 侧输出的生效头像源前缀 */
	private originPreFix = this.form.closest<HTMLElement>(".comment-form-wrap")?.dataset.gravatarPrefix;
	/** 初始头像，用于空值/无效邮箱回退 */
	private defaultAvatar = "";
	/** 防抖句柄（可取消，避免销毁后定时器改旧 DOM） */
	private debouncedUpdate: ReturnType<typeof debounce> | null = null;

	constructor() {
		if (!this.emailInput || !this.avatarImg) return;

		this.defaultAvatar = this.avatarImg.getAttribute("src") ?? "";
		this.debouncedUpdate = debounce(() => this.updateAvatar(), 300);
		this.emailInput.addEventListener("input", this.onInput);
	}

	/** 输入邮箱后动态切换头像：原生 validity 校验，空值/无效回退默认头像 */
	private onInput = () => {
		this.debouncedUpdate?.();
	};

	private updateAvatar() {
		const email = this.emailInput?.value.trim() ?? "";
		const img = this.avatarImg;
		if (!img) return;

		const valid =
			!!this.emailInput && email !== "" && !this.emailInput.validity.typeMismatch && this.emailInput.validity.valid;
		if (!valid) {
			if (this.defaultAvatar) img.setAttribute("src", this.defaultAvatar);
			return;
		}

		img.setAttribute(
			"src",
			generatedGravatar({
				email,
				originPreFix: this.originPreFix
			})
		);
	}

	/** 实例销毁：移除监听并取消未执行的防抖 */
	public destroy() {
		if (!this.emailInput) return;
		this.emailInput.removeEventListener("input", this.onInput);
		this.debouncedUpdate?.cancel();
		this.debouncedUpdate = null;
	}
}

class CommentTextarea {
	private wrapper = document.querySelector<HTMLElement>("#comment-form .comment-form-combination");
	private textarea = document.getElementById("textarea") as HTMLTextAreaElement | null;
	private isSubmitting = false;
	private submitResetTimer: number | null = null;

	constructor() {
		if (!this.wrapper || !this.textarea) return;

		this.wrapper.addEventListener("click", this.focus);
		this.textarea.addEventListener("focus", this.focus);
		document.addEventListener("click", this.blur);

		const form = this.textarea.closest("form");
		form?.addEventListener("submit", this.onSubmit);
		window.addEventListener("pageshow", this.onPageShow);
	}

	/** 点击组合容器使该实例获得 focused（不限定第二个表单） */
	private focus = () => {
		if (this.wrapper?.classList.contains("focused")) return;
		this.wrapper?.classList.add("focused");
	};

	/** 点击其他区域移除该实例 focused */
	private blur = (event: MouseEvent) => {
		const target = event.target as HTMLElement;
		if (this.wrapper?.contains(target)) return;
		this.wrapper?.classList.remove("focused");
	};

	/** 提交锁：原生校验通过后禁止重复提交，不禁用 textarea 与取消回复 */
	private onSubmit = (event: Event) => {
		const form = event.target as HTMLFormElement;
		if (this.isSubmitting) {
			event.preventDefault();
			return;
		}
		if (!form.checkValidity()) return;
		this.isSubmitting = true;
		const btn = form.querySelector<HTMLButtonElement>(".comment-form-submit");
		if (btn) {
			btn.disabled = true;
			btn.dataset.submitting = "true";
		}
		this.submitResetTimer = window.setTimeout(() => this.resetSubmitLock(), 15000);
	};

	/** 页面恢复（pageshow persisted）时解除提交锁 */
	private onPageShow = (event: PageTransitionEvent) => {
		if (!event.persisted) return;
		this.resetSubmitLock();
	};

	private resetSubmitLock() {
		this.isSubmitting = false;
		if (this.submitResetTimer !== null) {
			window.clearTimeout(this.submitResetTimer);
			this.submitResetTimer = null;
		}
		const form = this.textarea?.closest("form");
		const btn = form?.querySelector<HTMLButtonElement>(".comment-form-submit");
		if (btn) {
			btn.disabled = false;
			delete btn.dataset.submitting;
		}
	}

	public destroy() {
		this.wrapper?.removeEventListener("click", this.focus);
		this.textarea?.removeEventListener("focus", this.focus);
		document.removeEventListener("click", this.blur);
		this.textarea?.closest("form")?.removeEventListener("submit", this.onSubmit);
		window.removeEventListener("pageshow", this.onPageShow);
		this.resetSubmitLock();
	}
}

let commentFormInstances: Array<{ destroy(): void }> = [];

function bootCommentForm() {
	commentFormInstances = [new CommentAvatar(), new CommentTextarea()];
}

/** 页面存在评论表单时才创建实例（评论关闭页/其他页面快速退出，不抛错） */
if (document.getElementById("comment-form")) {
	bootCommentForm();
}

window.addEventListener("pagehide", (event) => {
	if (event.persisted) return;
	commentFormInstances.forEach((instance) => instance.destroy());
	commentFormInstances = [];
});
