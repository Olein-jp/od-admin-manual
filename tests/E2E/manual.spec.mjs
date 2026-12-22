import { execFileSync } from 'node:child_process';
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';

const base = new URL(process.env.OD_MANUAL_TEST_URL);
if (!['localhost', '127.0.0.1'].includes(base.hostname)) {
	throw new Error('検証専用のローカル WordPress を指定してください。');
}

const url = (path) => new URL(path, base).href;
const viewer = '/wp-admin/admin.php?page=od-admin-manual';
const settings = '/wp-admin/admin.php?page=od-admin-manual-settings';

test.use({ channel: process.env.OD_MANUAL_BROWSER_CHANNEL || undefined });

async function login(page, username, password) {
	await page.goto(url('/wp-login.php'));
	const loginField = page.locator('#user_login');
	// WordPress の遅延フォーカスが入力と競合しないように待つ。
	await expect(loginField).toBeFocused();
	await loginField.fill(username);
	await page.locator('#user_pass').fill(password);
	await page.locator('#wp-submit').click();
	await expect(page).toHaveURL(/wp-admin/);
}

test('T-012/T-016 タブレット、スマートフォン、キーボード、印刷、日本語表示', async ({ page, browser, browserName }) => {
	const errors = [];
	page.on('pageerror', (error) => errors.push(error.message));
	await page.setViewportSize({ width: 1360, height: 900 });
	await page.emulateMedia({ reducedMotion: 'reduce' });
	await login(page, 'admin', 'password');
	await page.goto(url(settings));
	await page.locator('#od-admin-manual-files').setInputFiles({
		name: 'example.zip',
		mimeType: 'application/zip',
		buffer: await readFile('dist/od-admin-manual-example.zip'),
	});
	await page.getByRole('button', { name: 'Preview import' }).click();
	await expect(page.getByRole('heading', { name: 'Import preview' })).toBeVisible();
	await page.getByRole('button', { name: 'Confirm import' }).click();
	await expect(page.getByText('The manual was imported.')).toBeVisible();

	// 表示設定を明示して、HTTP 統合テスト後も同じ初期条件で確認する。
	await page.locator('#od-admin-manual-menu').fill('');
	await page.locator('#od-admin-manual-title').fill('');
	await page.locator('#od-admin-manual-capability').fill('edit_posts');
	for (const option of ['toc', 'navigation', 'search', 'updated']) {
		await page.locator('input[name="od_admin_manual_settings[' + option + ']"]').check();
	}
	await page.getByRole('button', { name: 'Save Changes' }).click();

	await page.goto(url(viewer));
	await expect(page.getByRole('heading', { name: 'Site Manual' })).toBeVisible();
	const navigation = page.getByRole('navigation', { name: 'Manual contents' });
	await expect(navigation.getByRole('link', { name: 'はじめに' })).toHaveAttribute('aria-current', 'page');
	await expect(page.getByRole('navigation', { name: 'On this page' })).toBeVisible();
	await expect(page.locator('.od-admin-manual-layout')).toHaveCSS('display', 'flex');

	for (const width of [768, 390]) {
		const narrow = await page.context().newPage();
		narrow.on('pageerror', (error) => errors.push(error.message));
		try {
			await narrow.setViewportSize({ width, height: 800 });
			await narrow.goto(url(viewer));
			await expect(narrow.locator('.od-admin-manual-layout')).toHaveCSS('display', 'block');
			await narrow.locator('.od-admin-manual-sidebar summary').focus();
			await narrow.keyboard.press('Space');
			const contents = narrow.getByRole('navigation', { name: 'Manual contents' });
			await expect(contents).toBeHidden();
			await narrow.keyboard.press('Space');
			// WebKit の既定設定では Option+Tab でリンクも含めて移動する。
			await narrow.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
			await expect(contents.getByRole('link', { name: 'はじめに' })).toBeFocused();
			expect(await narrow.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
		} finally {
			await narrow.close();
		}
	}

	await navigation.getByRole('link', { name: 'ログイン方法' }).click();
	const image = page.getByRole('img', { name: 'WordPress のユーザー名とパスワードの入力欄' });
	await expect(image).toBeVisible();
	expect(await image.evaluate((element) => element.naturalWidth)).toBeGreaterThan(0);
	await page.emulateMedia({ media: 'print' });
	await expect(image).toBeVisible();
	await expect(navigation).toBeHidden();
	await expect(page.locator('#adminmenumain')).toBeHidden();
	await expect(page.getByRole('searchbox')).toBeHidden();
	if (browser.browserType().name() === 'chromium') {
		const pdf = await page.pdf();
		expect(pdf.subarray(0, 4).toString()).toBe('%PDF');
	}
	expect(errors).toEqual([]);

	const locale = await browser.newContext();
	try {
		const japanese = await locale.newPage();
		await login(japanese, 'manual-editor', 'manual-test-pass');
		await japanese.goto(url(viewer));
		await expect(japanese.getByRole('heading', { name: '運用マニュアル' })).toBeVisible();
		await expect(japanese.getByRole('searchbox', { name: 'マニュアルを検索' })).toBeVisible();
	} finally {
		await locale.close();
	}
});

test('T-012/T-017 長い本文の移動先、表、コード、印刷とプレビュー警告', async ({ page, browser }) => {
	const longWord = 'LongIdentifier'.repeat(16);
	const source = [
		'# Reading guide',
		'## Overview',
		...Array(40).fill('This paragraph describes how to use the manual.'),
		'## Details',
		'### Reference values',
		'| Header | Value |\n| --- | --- |\n| Identifier | ' + longWord + ' |',
		'```text\n' + longWord + '\n```',
		'[Missing reference](./missing.md)',
	].join('\n\n');

	await login(page, 'admin', 'password');
	await page.goto(url(settings));
	await page.locator('#od-admin-manual-files').setInputFiles({
		name: 'reading-guide.md',
		mimeType: 'text/markdown',
		buffer: Buffer.from(source),
	});
	await page.getByRole('button', { name: 'Preview import' }).click();
	await expect(page.getByRole('heading', { name: 'Warnings' })).toBeVisible();
	await expect(page.getByText('A linked page or path is unavailable.')).toBeVisible();
	await page.getByRole('button', { name: 'Confirm import' }).click();
	await expect(page.getByText('The manual was imported.')).toBeVisible();

	await page.setViewportSize({ width: 390, height: 800 });
	await page.goto(url(viewer));
	const current = page.getByRole('navigation', { name: 'Manual contents' }).getByRole('link', { name: 'Reading guide' });
	await current.click();
	await expect(current).toHaveAttribute('aria-current', 'page');
	await expect(page.getByRole('searchbox', { name: 'Search the manual' })).toBeVisible();
	await expect(page.getByRole('heading', { name: 'Reading guide', level: 2 })).toBeVisible();

	const link = page.getByRole('navigation', { name: 'On this page' }).getByRole('link', { name: 'Details', exact: true });
	await link.focus();
	await page.keyboard.press('Enter');
	await expect(page).toHaveURL(/#details$/);
	const destination = page.getByRole('heading', { name: 'Details', level: 3 });
	await expect(destination).toBeFocused();
	await expect(destination).toBeInViewport();
	await expect(page.getByRole('heading', { name: 'Reference values', level: 4 })).toBeVisible();
	const header = page.getByRole('table').getByRole('columnheader', { name: 'Header' });
	await expect(header).toBeVisible();
	expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);

	await page.emulateMedia({ media: 'print' });
	await expect(current).toBeHidden();
	await expect(page.getByRole('navigation', { name: 'On this page' })).toBeHidden();
	await expect(page.getByRole('table').getByRole('cell', { name: longWord })).toBeVisible();
	expect(await header.evaluate((element) => {
		const text = document.createRange();
		text.selectNodeContents(element);
		return text.getClientRects().length;
	})).toBe(1);
	const code = page.locator('.od-admin-manual-body pre');
	await expect(code).toBeVisible();
	expect(await code.evaluate((element) => element.scrollWidth)).toBeLessThanOrEqual(await code.evaluate((element) => element.clientWidth));
	if (browser.browserType().name() === 'chromium') {
		const pdf = await page.pdf();
		expect(pdf.subarray(0, 4).toString()).toBe('%PDF');
	}
});

test('T-005 対応画像形式の代替テキストと管理画面での表示', async ({ page }) => {
	const fixtures = fileURLToPath(new URL('../Fixtures/image-formats/', import.meta.url));
	const archive = execFileSync('zip', ['-qr', '-', 'image-formats.md', 'images'], { cwd: fixtures });
	await login(page, 'admin', 'password');
	await page.goto(url(settings));
	await page.locator('#od-admin-manual-files').setInputFiles({
		name: 'image-formats.zip',
		mimeType: 'application/zip',
		buffer: archive,
	});
	await page.getByRole('button', { name: 'Preview import' }).click();
	await expect(page.getByRole('heading', { name: 'Import preview' })).toBeVisible();
	await page.getByRole('button', { name: 'Confirm import' }).click();
	await expect(page.getByText('The manual was imported.')).toBeVisible();
	await page.goto(url(viewer));
	await expect(page.getByRole('heading', { name: '画像形式の検証' })).toBeVisible();

	for (const format of ['PNG', 'JPG', 'JPEG', 'GIF', 'WebP', 'AVIF']) {
		const alt = `${format} の確認画像`;
		const image = page.getByRole('img', { name: alt, exact: true });
		await expect(image).toHaveAttribute('alt', alt);
		await image.scrollIntoViewIfNeeded();
		await expect(image).toBeVisible();
		await expect.poll(() => image.evaluate((element) => [element.naturalWidth, element.naturalHeight]), {
			message: `${format} の画像をデコードできる`,
		}).toEqual([32, 24]);
	}
});

test('T-018 配布用 PDF の登録、日英のボタンとダウンロード', async ({ page, browser, browserName }) => {
	test.skip(browserName !== 'chromium', '検証用 PDF を Chromium で生成する。');
	await page.setContent('<h1>Manual download</h1>');
	const pdf = await page.pdf();
	await login(page, 'admin', 'password');
	await page.goto(url(settings));
	await page.getByLabel('PDF or ZIP file').setInputFiles({
		name: 'guide.pdf',
		mimeType: 'application/pdf',
		buffer: pdf,
	});
	await page.getByRole('button', { name: 'Save download file' }).click();
	await expect(page.getByText('Current file: guide.pdf (PDF)', { exact: true })).toBeVisible();

	try {
		await page.goto(url(viewer));
		const link = page.getByRole('link', { name: 'Download PDF' });
		await expect(link).toBeVisible();
		await page.emulateMedia({ media: 'print' });
		await expect(link).toBeHidden();
		await page.emulateMedia({ media: 'screen' });
		const [download] = await Promise.all([page.waitForEvent('download'), link.click()]);
		expect(download.suggestedFilename()).toBe('guide.pdf');
		expect(await readFile(await download.path())).toEqual(pdf);

		const locale = await browser.newContext();
		try {
			const japanese = await locale.newPage();
			await login(japanese, 'manual-editor', 'manual-test-pass');
			await japanese.goto(url(viewer));
			await expect(japanese.getByRole('link', { name: 'PDFをダウンロード' })).toBeVisible();
		} finally {
			await locale.close();
		}
	} finally {
		await page.goto(url(settings));
		await page.getByRole('button', { name: 'Remove download file' }).click();
		await expect(page.getByText('The download file was removed.', { exact: true })).toBeVisible();
	}
});
