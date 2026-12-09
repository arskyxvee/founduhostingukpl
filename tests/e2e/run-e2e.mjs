import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const BASE_URL = (process.env.BASE_URL || 'https://founduhostingukpl-production.up.railway.app').replace(/\/$/, '');
const SCREENSHOT_DIR = path.resolve('tests/e2e/screenshots');
const TINY_PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
    'base64'
);

fs.mkdirSync(SCREENSHOT_DIR, { recursive: true });
const samplePhotoPath = path.join(SCREENSHOT_DIR, '_sample-upload.png');
fs.writeFileSync(samplePhotoPath, TINY_PNG);

const results = [];

async function runScenario(name, stepsCount, fn) {
    const start = Date.now();
    try {
        await fn();
        const ms = Date.now() - start;
        results.push({ name, steps: stepsCount, status: 'PASS', durationMs: ms });
        console.log(`[PASS] ${name} (${ms} ms)`);
    } catch (err) {
        const ms = Date.now() - start;
        results.push({ name, steps: stepsCount, status: 'FAIL', durationMs: ms, error: err.message });
        console.error(`[FAIL] ${name} (${ms} ms): ${err.message}`);
    }
}

const browser = await chromium.launch({ headless: true });

try {
    const suffix = Date.now();
    const testEmail = `qa.e2e.${suffix}@mhs.unsoed.ac.id`;
    const testItemName = `E2E Test Powerbank ${suffix}`;

    const studentContext = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await studentContext.newPage();

    await runScenario('User Registration Flow (@mhs.unsoed.ac.id)', 8, async () => {
        await page.goto(`${BASE_URL}/register`, { waitUntil: 'networkidle' });
        await page.fill('#name', 'QA Tester Mahasiswa');
        await page.fill('#email', 'invalid@gmail.com');
        await page.fill('#whatsapp', '081234567899');
        await page.fill('#password', 'password123');
        await page.fill('#password_confirmation', 'password123');
        await page.click('button:has-text("Daftar")');
        await page.waitForSelector('.invalid-feedback');
        await page.screenshot({ path: path.join(SCREENSHOT_DIR, '01-register-validation-error.png'), fullPage: true });

        await page.fill('#email', testEmail);
        await page.fill('#password', 'password123');
        await page.fill('#password_confirmation', 'password123');
        await Promise.all([
            page.waitForURL(/\/dashboard/),
            page.click('button:has-text("Daftar")'),
        ]);
        await page.screenshot({ path: path.join(SCREENSHOT_DIR, '02-student-dashboard.png'), fullPage: true });
    });

    await runScenario('Report Found Item with Photo Upload', 7, async () => {
        await page.goto(`${BASE_URL}/items/create`, { waitUntil: 'networkidle' });
        await page.fill('#name', testItemName);
        await page.fill('#description', 'Pengujian E2E otomatis FoundU dengan upload foto.');
        await page.selectOption('#category_id', { index: 1 });
        await page.selectOption('#pickup_point_id', { index: 1 });
        await page.fill('#location_found', 'Gedung Kuliah Bersama Lt 1');
        await page.setInputFiles('#photo', samplePhotoPath);
        await page.screenshot({ path: path.join(SCREENSHOT_DIR, '03-create-item-form.png'), fullPage: true });
        await Promise.all([
            page.waitForURL(/\/items$/),
            page.click('button:has-text("Simpan")'),
        ]);
        await page.waitForSelector(`text=${testItemName}`);
        await page.screenshot({ path: path.join(SCREENSHOT_DIR, '04-items-list-created.png'), fullPage: true });
    });

    await runScenario('Search & Filter Items + View Detail', 5, async () => {
        await page.fill('input[name="search"]', testItemName);
        await Promise.all([
            page.waitForURL(/search=/),
            page.click('button:has-text("Filter")'),
        ]);
        await page.waitForSelector(`text=${testItemName}`);
        await page.screenshot({ path: path.join(SCREENSHOT_DIR, '05-search-filter-result.png'), fullPage: true });
        await Promise.all([
            page.waitForURL(/\/items\/\d+/),
            page.click('a:has-text("Detail")'),
        ]);
        await page.waitForSelector(`h2:has-text("${testItemName}")`);
        await page.screenshot({ path: path.join(SCREENSHOT_DIR, '06-item-detail.png'), fullPage: true });
    });

    await runScenario('Claim Found Item Flow', 5, async () => {
        await page.click('button:has-text("Tandai Terklaim")');
        await page.waitForSelector('#claimModal.show');
        await page.fill('#proof_text', 'Diverifikasi oleh pemilik asli dalam pengujian E2E.');
        await page.screenshot({ path: path.join(SCREENSHOT_DIR, '07-claim-modal.png'), fullPage: true });
        await Promise.all([
            page.waitForLoadState('networkidle'),
            page.click('#claimModal button[type="submit"]'),
        ]);
        await page.waitForSelector('text=Terklaim');
        await page.screenshot({ path: path.join(SCREENSHOT_DIR, '08-item-claimed.png'), fullPage: true });
    });

    await runScenario('Cleanup Test Item & Delete Test Account', 5, async () => {
        page.once('dialog', (dialog) => dialog.accept());
        await Promise.all([
            page.waitForURL(/\/items$/),
            page.click('button:has-text("Hapus")'),
        ]);

        // Clean up temporary student test account via Profile page
        await page.goto(`${BASE_URL}/profile`, { waitUntil: 'networkidle' });
        const deleteTrigger = page.locator('button:has-text("Hapus Akun"), button:has-text("Delete Account")').first();
        if (await deleteTrigger.count() > 0) {
            await deleteTrigger.click();
            const pwdInput = page.locator('input[name="password"]').last();
            if (await pwdInput.isVisible()) {
                await pwdInput.fill('password123');
                await page.locator('button:has-text("Hapus Akun"), button:has-text("Delete Account")').last().click();
            }
        }
    });

    await studentContext.close();

    const adminContext = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const adminPage = await adminContext.newPage();

    await runScenario('Admin Login & Dashboard Inspection', 5, async () => {
        await adminPage.goto(`${BASE_URL}/login`, { waitUntil: 'networkidle' });
        await adminPage.fill('#email', process.env.ADMIN_EMAIL || 'admin@foundu.test');
        await adminPage.fill('#password', process.env.ADMIN_PASSWORD || 'password');
        await Promise.all([
            adminPage.waitForURL(/\/admin\/dashboard|\/dashboard/),
            adminPage.click('button:has-text("Masuk")'),
        ]);
        await adminPage.goto(`${BASE_URL}/admin/dashboard`, { waitUntil: 'networkidle' });
        await adminPage.screenshot({ path: path.join(SCREENSHOT_DIR, '09-admin-dashboard.png'), fullPage: true });
        await adminPage.goto(`${BASE_URL}/admin/categories`, { waitUntil: 'networkidle' });
        await adminPage.screenshot({ path: path.join(SCREENSHOT_DIR, '10-admin-categories.png'), fullPage: true });
    });

    await adminContext.close();
} finally {
    fs.rmSync(samplePhotoPath, { force: true });
    await browser.close();
}

const passed = results.filter((r) => r.status === 'PASS').length;
const failed = results.filter((r) => r.status === 'FAIL').length;

console.log('\n=== E2E TEST SUMMARY ===');
console.table(results);
console.log(`Total: ${results.length}, Passed: ${passed}, Failed: ${failed}, Success Rate: ${((passed / results.length) * 100).toFixed(1)}%`);
console.log(`Screenshots saved in: ${SCREENSHOT_DIR}`);

if (failed > 0) {
    process.exit(1);
}
