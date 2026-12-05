/*
 * @Author: mulingyuer
 * @Date: 2023-09-03 20:19:43
 * @LastEditTime: 2023-09-03 21:06:19
 * @LastEditors: mulingyuer
 * @Description: 将主题打包成zip文件
 * @FilePath: /Typecho_Theme_JJ/scripts/zip.ts
 * 怎么可能会有bug！！！
 */
import { statSync, existsSync, readdirSync, createWriteStream } from "fs";
import archiver from "archiver";
import { join } from "path";
import { fileURLToPath } from "url";

/** 根目录 */
const rootPath = fileURLToPath(new URL("../", import.meta.url));
/** 产物目录（完整 Typecho 主题） */
const distPath = fileURLToPath(new URL("../dist", import.meta.url));
/** 打包产物路径 */
const zipPath = join(rootPath, "Typecho_Theme_JJ.zip");

/** 主题关键文件，缺失时视为产物不完整 */
const REQUIRED_FILES = ["index.php", "functions.php"] as const;

/** 校验失败时直接以非零退出 */
function fail(message: string, detail?: unknown): never {
	console.error(`❌：${message}`, detail ?? "");
	process.exit(1);
}

/** 校验 dist/ 产物是否完整 */
function validateDist(): void {
	let stat: ReturnType<typeof statSync>;
	try {
		stat = statSync(distPath);
	} catch {
		fail("dist/ 目录不存在，请先运行 pnpm build");
	}
	if (!stat.isDirectory()) {
		fail("dist/ 不是一个目录");
	}

	let entries: string[];
	try {
		entries = readdirSync(distPath);
	} catch (error) {
		fail("读取 dist/ 目录失败：", error);
	}
	if (entries.length === 0) {
		fail("dist/ 目录为空，请先运行 pnpm build");
	}

	for (const file of REQUIRED_FILES) {
		const filePath = join(distPath, file);
		if (!existsSync(filePath)) {
			fail(`dist/ 缺少关键主题文件：${file}`);
		}
	}
}

/** init */
(function init() {
	validateDist();

	const output = createWriteStream(zipPath);
	const archive = archiver("zip", {
		zlib: { level: 9 }
	});

	let finished = false;

	const failStream = (message: string, detail?: unknown): void => {
		if (finished) return;
		finished = true;
		fail(message, detail);
	};

	archive.on("error", (error) => failStream("归档过程中发生错误：", error));
	output.on("error", (error) => failStream("写入 zip 文件时发生错误：", error));

	output.on("close", () => {
		if (finished) return;
		finished = true;
		let size = archive.pointer() / (1024 * 1024);
		size = Math.floor(size * 100) / 100;
		console.log(`🔯：打包zip完成，zip大小为：${size} MB`);
	});

	archive.on("end", () => {
		if (!finished && archive.pointer() === 0) {
			failStream("未能写入任何内容到 zip，打包失败");
		}
	});

	// 使用管道方式导出到文件
	archive.pipe(output);

	// 将 dist/ 内容统一打包到 Typecho_Theme_JJ 目录中，保证解压后目录结构一致
	archive.directory(`${distPath}/`, "Typecho_Theme_JJ");

	// 将归档内容最终化
	archive.finalize();
})();
