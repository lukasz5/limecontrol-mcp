// SPDX-License-Identifier: GPL-2.0-or-later
// Browser part: native ZIP installation and the token page. Prints one JSON line with the result.
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');

const base = process.argv[2], action = process.argv[3], input = JSON.parse(process.argv[4] || '{}');
if (!['127.0.0.1', 'localhost'].includes(new URL(base).hostname)) throw new Error('Loopback LimeSurvey required');
const panel = base + '/index.php/plugins/direct?plugin=LimeControlMcp&function=tokens';

async function csrf(page) {
    const token = page.locator('input[type=hidden][name*=CSRF i]').first();
    return { [await token.getAttribute('name')]: await token.inputValue() };
}
async function login(page) {
    await page.goto(base + '/index.php/admin/authentication/sa/login');
    await page.locator('#user').fill(process.env.LCMCP_ADMIN_USER);
    await page.locator('#password').fill(process.env.LCMCP_ADMIN_PASSWORD);
    const language = page.locator('select[name=loginlang]');
    if (await language.count()) await language.selectOption(input.lang || 'en', { force: true });
    // Enter, not a click: the animated button can keep Playwright waiting on a busy machine.
    await page.locator('#password').press('Enter');
    await page.locator('#user').waitFor({ state: 'detached' });
}
async function install(page) {
    const manager = base + '/index.php/admin/pluginmanager/sa', file = input.file || process.env.LCMCP_PACKAGE;
    // The page loads notifications in the background. LimeSurvey keeps the upload folder in the session,
    // so a request still running during the upload could overwrite it.
    await page.goto(manager + '/index', { waitUntil: 'networkidle' });
    const upload = await page.request.post(manager + '/upload', { multipart: { ...await csrf(page),
        the_file: { name: path.basename(file), mimeType: 'application/zip', buffer: fs.readFileSync(file) } } });
    assert.match(upload.url(), /uploadConfirm/i, 'Upload did not reach the native confirmation page');
    await page.goto(upload.url());
    await page.locator('form[action*=installUploadedPlugin]').locator('button[type=submit],input[type=submit]').last().click();
    if (input.update) return {};
    await page.goto(manager + '/index?pageSize=100');
    const row = page.locator('tr').filter({ hasText: 'LimeControlMcp' }).first();
    await row.waitFor();
    const id = await row.getAttribute('data-id');
    assert.equal((await page.request.post(manager + '/activate', { form: { ...await csrf(page), pluginId: id } })).status(), 200);
    await page.goto(manager + '/configure?id=' + id);
    assert.equal(await page.locator('a[href*="LimeControlMcp"][href*="tokens"]').count(), 1, 'Settings page has no link to the tokens');
    return {};
}
async function create(page) {
    const out = {};
    for (const token of input.tokens) {
        await page.goto(panel);
        await page.locator('#name').fill(token.name);
        await page.locator(`input[name=level][value="${token.level}"]`).check();
        for (const sid of token.surveys) await page.locator(`input[name="surveys[]"][value="${sid}"]`).check();
        if (token.drafts) await page.locator('input[name=drafts]').check();
        await page.locator('#minimum').fill(String(token.minimum));
        await page.locator('form:has(#name) button').click();
        out[token.name] = await page.locator('#token-value').inputValue();
        out.endpoint = await page.locator('#endpoint').inputValue();
    }
    if (process.env.LCMCP_SCREENSHOT) {
        await page.goto(panel);
        await page.screenshot({ path: process.env.LCMCP_SCREENSHOT, fullPage: true });
        await page.setViewportSize({ width: 360, height: 800 });
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Horizontal scrolling at 360 px');
    }
    return out;
}
async function guards(page) {
    await page.goto(panel);
    await page.locator('#name').fill('No surveys');
    await page.locator('form:has(#name) button').click();
    assert.equal(await page.locator('[role=alert]').count(), 1, 'A token without surveys was accepted');
    await page.goto(panel);
    await page.locator('#name').fill('Drafts and texts');
    await page.locator('input[name=drafts]').check();
    await page.locator('input[name=level][value="4"]').check();
    await page.locator('form:has(#name) button').click();
    assert.equal(await page.locator('[role=alert]').count(), 1, 'A token with drafts and texts was accepted');
    const forged = await page.request.post(panel, { form: { name: 'x', level: 4, 'surveys[]': 1, minimum: 1, days: 0 } });
    assert.ok(forged.status() >= 400, 'POST without CSRF token accepted');
    const guest = await (await page.context().browser().newContext()).newPage();
    await guest.goto(panel);
    assert.match(guest.url(), /authentication/, 'Guests must be sent to the login page');
    return {};
}
async function changes(page) {
    await page.goto(panel);
    if (process.env.LCMCP_SCREENSHOT) await page.screenshot({ path: process.env.LCMCP_SCREENSHOT.replace('.png', '-changes.png'), fullPage: true });
    return { rows: await page.locator('section[aria-labelledby=changes] tbody tr').allInnerTexts() };
}
async function revoke(page) {
    await page.goto(panel);
    const button = page.getByRole('button', { name: 'Revoke token ' + input.name, exact: true });
    await button.click();
    await button.waitFor({ state: 'detached' });
    return {};
}

(async () => {
    const executablePath = [process.env.CHROMIUM, '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'].find(file => file && fs.existsSync(file));
    const browser = await chromium.launch(executablePath ? { executablePath } : {});
    const page = await (await browser.newContext({ locale: 'en-US' })).newPage();
    try {
        await login(page);
        console.log('RESULT ' + JSON.stringify(await { install, create, guards, changes, revoke }[action](page)));
    } catch (error) {
        console.error('Page:', page.url(), (await page.locator('body').innerText().catch(() => '')).slice(-800));
        throw error;
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
