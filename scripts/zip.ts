/*
 * @Author: mulingyuer
 * @Date: 2023-09-03 20:19:43
 * @LastEditTime: 2023-09-03 21:06:19
 * @LastEditors: mulingyuer
 * @Description: 将主题打包成zip文件
 * @FilePath: /Typecho_Theme_JJ/scripts/zip.ts
 * 怎么可能会有bug！！！
 */
import { statSync, existsSync, readdirSync, createWriteStream, readFileSync, unlinkSync } from "fs";
import archiver from "archiver";
import { join } from "node:path";
import { fileURLToPath } from "node:url";

/** 根目录 */
const rootPath = fileURLToPath(new URL("../", import.meta.url));
/** 产物目录（完整 Typecho 主题） */
const distPath = fileURLToPath(new URL("../dist", import.meta.url));
/** 打包产物路径 */
const zipPath = join(rootPath, "Typecho_Theme_JJ.zip");

/** 主题关键文件，缺失时视为产物不完整 */
const REQUIRED_FILES = ["index.php", "functions.php"] as const;
/** zip 包内主题目录名（解压后顶层目录） */
const ZIP_TOP_DIR = "Typecho_Theme_JJ";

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

/** 统计 dist/ 下文件数（递归） */
function countFiles(dir: string): number {
	let count = 0;
	for (const entry of readdirSync(dir, { withFileTypes: true })) {
		const p = join(dir, entry.name);
		if (entry.isDirectory()) {
			count += countFiles(p);
		} else {
			count++;
		}
	}
	return count;
}

/** 从本地 zip 文件的 central directory 读取条目名（不引入额外依赖） */
function readZipEntries(file: string): string[] {
	const data = readFileSync(file);
	// ZIP 条目名最大 65535 字节，EOCD + 注释最大 65535 + 22 字节
	const MAX_NAME = 65_535;
	const minEOCD = data.length - (22 + MAX_NAME);
	let eocd = -1;
	for (let i = data.length - 22; i >= Math.max(0, minEOCD); i--) {
		if (data.readUInt32LE(i) === 0x06054b50) {
			eocd = i;
			break;
		}
	}
	if (eocd < 0) return [];
	const count = data.readUInt16LE(eocd + 10);
	let offset = data.readUInt32LE(eocd + 16);
	const names: string[] = [];
	for (let i = 0; i < count && offset + 46 <= data.length; i++) {
		if (data.readUInt32LE(offset) !== 0x02014b50) break;
		const nameLen = data.readUInt16LE(offset + 28);
		const extraLen = data.readUInt16LE(offset + 30);
		const commentLen = data.readUInt16LE(offset + 32);
		names.push(data.toString("utf8", offset + 46, offset + 46 + nameLen));
		offset += 46 + nameLen + extraLen + commentLen;
	}
	return names;
}

/** 压缩流关闭后校验 zip 结构：顶层目录、关键文件、文件数一致 */
function validateZip() {
	if (!existsSync(zipPath)) {
		fail("打包完成后未找到 zip 文件");
	}
	const names = readZipEntries(zipPath);
	if (names.length === 0) {
		fail("zip 中未解析到任何条目，压缩包可能损坏");
	}
	const topDirs = new Set(names.map((n) => n.split("/")[0]));
	const topDir = [...topDirs][0];
	if (topDirs.size !== 1 || topDir !== ZIP_TOP_DIR) {
		fail(`zip 顶层目录必须唯一且为 ${ZIP_TOP_DIR}/，实际为：${[...topDirs].join(", ")}`);
	}
	for (const file of REQUIRED_FILES) {
		if (!names.includes(`${ZIP_TOP_DIR}/${file}`)) {
			fail(`zip 内缺少关键主题文件：${ZIP_TOP_DIR}/${file}`);
		}
	}
	// zip 条目包含目录占位项，需只统计文件条目（与 dist 文件数对齐）
	const distCount = countFiles(distPath);
	const zipFileCount = names.filter((n) => !n.endsWith("/")).length;
	if (zipFileCount !== distCount) {
		fail(`zip 内文件数（${zipFileCount}）与 dist 文件数（${distCount}）不一致，打包可能不完整`);
	}
	const sizeMB = Math.floor((statSync(zipPath).size / (1024 * 1024)) * 100) / 100;
	console.log(`🔯：打包zip完成，zip大小为：${sizeMB} MB，顶层目录：${ZIP_TOP_DIR}/，文件数：${zipFileCount}`);
}

/** init */
(function init() {
	validateDist();

	const fileCount = countFiles(distPath);
	// 上一次失败的残留产物先清理，避免误校验到旧包
	if (existsSync(zipPath)) {
		try {
			unlinkSync(zipPath);
		} catch {
			// 删除失败不阻断，写入时的 error 事件会报错退出
		}
	}

	const output = createWriteStream(zipPath);
	const archive = archiver("zip", {
		zlib: { level: 9 }
	});

	let done = false;

	const failStream = (message: string, detail?: unknown): void => {
		if (done) return;
		done = true;
		fail(message, detail);
	};

	archive.on("error", (error) => failStream("归档过程中发生错误：", error));
	output.on("error", (error) => failStream("写入 zip 文件时发生错误：", error));

	archive.on("end", () => {
		if (done && archive.pointer() === 0) {
			failStream("未能写入任何内容到 zip，打包失败");
		}
	});

	output.on("close", () => {
		if (done) return;
		done = true;
		try {
			validateZip();
		} catch (error) {
			fail("zip 结构校验失败：", error);
		}
	});

	// 使用管道方式导出到文件
	archive.pipe(output);

	// 将 dist/ 内容统一打包到 Typecho_Theme_JJ 目录中，保证解压后目录结构一致
	archive.directory(`${distPath}/`, ZIP_TOP_DIR);

	// 将归档内容最终化
	archive.finalize();
	console.log(`📦：开始打包，dist 文件数：${fileCount}`);
})();
