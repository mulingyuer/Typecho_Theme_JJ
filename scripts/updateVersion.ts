/*
 * @Author: mulingyuer
 * @Date: 2023-10-22 01:13:21
 * @LastEditTime: 2026-09-26 17:15:11
 * @LastEditors: mulingyuer
 * @Description: 更新版本号
 * @FilePath: \Typecho_Theme_JJ\scripts\updateVersion.ts
 * 怎么可能会有bug！！！
 */
import { readFileSync, writeFileSync } from "fs";
import { fileURLToPath } from "url";

/** package.json type */
interface PackageData {
	name: string;
	version: string;
}

/** 语义版本号校验（与 bumpp 输出格式一致：主.次.补丁，可带预发布/构建后缀） */
const SEMVER_REG = /^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/;

/** package.json文件路径 */
const packagePath = fileURLToPath(new URL("../package.json", import.meta.url));
/** 主题首页模板文件路径（源码） */
const themeEntryPath = fileURLToPath(new URL("../src/pages/home/home.php", import.meta.url));

/** 获取package.json文件中的version字段 */
function getVersion(): string {
	let fileStr: string;
	try {
		fileStr = readFileSync(packagePath, "utf-8");
	} catch (error) {
		console.error("❌：读取 package.json 失败：", error);
		process.exit(1);
	}

	let data: PackageData;
	try {
		data = JSON.parse(fileStr) as PackageData;
	} catch (error) {
		console.error("❌：解析 package.json 失败：", error);
		process.exit(1);
	}

	const version = typeof data.version === "string" ? data.version.trim() : "";
	if (!SEMVER_REG.test(version)) {
		console.error(`❌：package.json 中的版本号无效或为空：${JSON.stringify(data.version)}`);
		process.exit(1);
	}

	return version;
}

/** 替换主题index.php中的版本号 */
function replaceThemeVersion(version: string): void {
	let fileStr: string;
	try {
		fileStr = readFileSync(themeEntryPath, "utf-8");
	} catch (error) {
		console.error(`❌：读取主题文件失败：${themeEntryPath}`, error);
		process.exit(1);
	}

	const reg = /@version\s.*/;
	if (!reg.test(fileStr)) {
		console.error(`❌：主题文件中未找到 @version 占位符：${themeEntryPath}`);
		process.exit(1);
	}

	try {
		fileStr = fileStr.replace(reg, `@version ${version}`);
		writeFileSync(themeEntryPath, fileStr, "utf-8");
		console.log(`✅ 更新主题版本号成功，新版本为：${version}`);
	} catch (error) {
		console.error("❌：写入主题文件失败：", error);
		process.exit(1);
	}
}

(function init() {
	const newVersion = getVersion();
	replaceThemeVersion(newVersion);
})();
