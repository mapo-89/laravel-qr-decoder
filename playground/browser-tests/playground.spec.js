import { test, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

const fixture = fileURLToPath(new URL('../../python/fixtures/self-test.png', import.meta.url));
const densePayload = 'https://example.com/payment?token=' + 'a1b2c3d4'.repeat(12);
const payload = '\n  QR payload\r\n\t日本語  ';

function deferred() {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return {promise, resolve};
}

async function selectLanguage(page, language) {
    await page.locator('#language-dropdown summary').click();
    await page.locator(`#language-dropdown button[lang="${language}"]`).click();
    await expect(page.locator('html')).toHaveAttribute('lang', language);
}

test('uses the preferred browser language and preserves an explicit selection', async ({browser, baseURL}) => {
    const context = await browser.newContext({locale: 'de-DE'});
    try {
        const page = await context.newPage();
        await page.goto(baseURL);
        await expect(page.locator('html')).toHaveAttribute('lang', 'de');
        await selectLanguage(page, 'en');
        await page.reload();
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    } finally {
        await context.close();
    }
});

test('cycles all theme symbols, stores the preference and follows the system', async ({page}) => {
    await page.emulateMedia({colorScheme: 'dark'});
    await page.goto('/');
    const root = page.locator('html');
    const visibleIcon = page.locator('#theme svg:visible');
    await expect(root).toHaveAttribute('data-theme', 'dark');
    await expect(visibleIcon).toHaveAttribute('data-theme-icon', 'light');
    await page.locator('#theme').click();
    await expect(root).toHaveAttribute('data-theme', 'light');
    await expect(visibleIcon).toHaveAttribute('data-theme-icon', 'dark');
    await page.reload();
    await expect(root).toHaveAttribute('data-theme', 'light');
    await page.locator('#theme').click();
    await expect(root).toHaveAttribute('data-theme', 'dark');
    await expect(visibleIcon).toHaveAttribute('data-theme-icon', 'system');
    await page.locator('#theme').click();
    await page.emulateMedia({colorScheme: 'light'});
    await expect(root).toHaveAttribute('data-theme', 'light');
    await expect(visibleIcon).toHaveCount(1);
    await expect(visibleIcon).toHaveAttribute('data-theme-icon', 'light');
});

test('decodes a real upload and keeps it through diagnostics and language changes', async ({page}) => {
    await page.goto('/');
    await page.locator('#image').setInputFiles(fixture);
    await expect(page.locator('#preview')).toBeVisible();
    await expect(page.locator('#dimensions')).toContainText('px');
    await page.locator('#decode-button').click();
    await expect(page.locator('#result')).toHaveValue('qr-decoder-self-test');
    const preview = await page.locator('#preview').getAttribute('src');
    // Hold an ordinary diagnosis response with its old session cookies until
    // a language choice has completed. The explicit locale cookie must survive.
    const ready = deferred(), release = deferred();
    await page.route('**/doctor', async route => {
        const response = await route.fetch();
        ready.resolve();
        await release.promise;
        await route.fulfill({response});
    });
    await page.locator('#doctor-button').click();
    await ready.promise;
    try {
        await expect(page.locator('#doctor-button')).toBeDisabled();
        await selectLanguage(page, 'de');
    } finally {
        release.resolve();
    }
    await expect(page.locator('#doctor-status')).toHaveText('Umgebung bereit');
    await expect(page.locator('#result')).toHaveValue('qr-decoder-self-test');
    await expect(page.locator('#preview')).toHaveAttribute('src', preview);
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('lang', 'de');
});

test('the last sample selection wins even when an older fetch finishes last', async ({page}) => {
    await page.goto('/');
    const ready = deferred(), release = deferred();
    await page.route('**/examples/self-test', async route => {
        const response = await route.fetch();
        ready.resolve();
        await release.promise;
        await route.fulfill({response});
    });
    await page.locator('[data-sample=self-test]').click();
    await ready.promise;
    const oldResponse = page.waitForResponse(response => response.url().endsWith('/examples/self-test'));
    try {
        await page.locator('[data-sample=dense]').click();
        await expect(page.locator('#result')).toHaveValue(densePayload);
    } finally {
        release.resolve();
    }
    await oldResponse;
    await expect(page.locator('#result')).toHaveValue(densePayload);
    await expect(page.locator('#decode-button')).toBeEnabled();
});

test('an older sample cannot start decoding while the newest sample is still loading', async ({page}) => {
    await page.goto('/');
    const firstReady = deferred(), firstRelease = deferred();
    const lastReady = deferred(), lastRelease = deferred();
    let decodes = 0;
    page.on('request', request => { if (request.url().endsWith('/decode')) decodes++; });
    await page.route('**/examples/self-test', async route => {
        const response = await route.fetch();
        firstReady.resolve();
        await firstRelease.promise;
        await route.fulfill({response});
    });
    await page.route('**/examples/dense', async route => {
        const response = await route.fetch();
        lastReady.resolve();
        await lastRelease.promise;
        await route.fulfill({response});
    });
    try {
        await page.locator('[data-sample=self-test]').click();
        await firstReady.promise;
        await page.locator('[data-sample=dense]').click();
        await lastReady.promise;
        const response = page.waitForResponse(value => value.url().endsWith('/examples/self-test'));
        firstRelease.resolve();
        await (await response).finished();
        // Allow the fetch continuation to process the completed response.
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await expect(page.locator('#preview')).toBeHidden();
        await expect(page.locator('#decode-button')).toBeDisabled();
        expect(decodes).toBe(0);
    } finally {
        firstRelease.resolve();
        lastRelease.resolve();
    }
    await expect(page.locator('#result')).toHaveValue(densePayload);
    expect(decodes).toBe(1);
});

test('drag-and-drop validates file size and copies/downloads the original text', async ({page, context}) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.goto('/');
    await page.locator('#image').setInputFiles({name: 'too-large.png', mimeType: 'image/png', buffer: Buffer.alloc(5 * 1024 * 1024 + 1)});
    await expect(page.locator('#upload-error')).toHaveText('The file exceeds the 5 MB limit.');
    const bytes = [...await readFile(fixture)];
    const transfer = await page.evaluateHandle(data => {
        const transfer = new DataTransfer();
        transfer.items.add(new File([new Uint8Array(data)], 'qr.png', {type: 'image/png'}));
        return transfer;
    }, bytes);
    await page.locator('#dropzone').dispatchEvent('drop', {dataTransfer: transfer});
    await expect(page.locator('#preview')).toBeVisible();
    // The API contract is separately exercised above. Use a precise payload to
    // test browser clipboard/download without the textarea's newline conversion.
    await page.route('**/decode', route => route.fulfill({json: {result: payload, elapsed: 1}}));
    await page.locator('#decode-button').click();
    await expect(page.locator('#result-status')).toContainText('QR code detected');
    await page.locator('#copy').click();
    await expect(page.locator('#copy')).toHaveText('Copied');
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(payload);
    const download = page.waitForEvent('download');
    await page.locator('#download').click();
    const downloaded = await download;
    expect(downloaded.suggestedFilename()).toBe('qr-result.txt');
    expect(await readFile(await downloaded.path(), 'utf8')).toBe(payload);
});

test('invalid preview and failed retry cannot leave a successful result visible', async ({page}) => {
    await page.goto('/');
    await page.locator('[data-sample=self-test]').click();
    await expect(page.locator('#result')).toHaveValue('qr-decoder-self-test');
    await page.route('**/decode', route => route.fulfill({status: 422, json: {errors: {image: ['Upload failed']}}}));
    await page.locator('#decode-button').click();
    await expect(page.locator('#upload-error')).toContainText('Please upload');
    await expect(page.locator('#result-panel')).toBeHidden();
    await expect(page.locator('#result-status')).not.toContainText('QR code detected');
    await page.unroute('**/decode');
    await page.locator('#image').setInputFiles({name: 'invalid.png', mimeType: 'image/png', buffer: Buffer.from('not an image')});
    await expect(page.locator('#upload-error')).toContainText('Please upload');
    await expect(page.locator('#preview')).toBeHidden();
    await expect(page.locator('#result-panel')).toBeHidden();
});

test('real blank and ambiguous images return different outcomes', async ({page}) => {
    await page.goto('/');
    for (const ambiguous of [false, true]) {
        const image = await page.evaluate(async mixed => {
            const canvas = document.createElement('canvas');
            canvas.width = 640;
            canvas.height = 320;
            const context = canvas.getContext('2d');
            context.fillStyle = 'white';
            context.fillRect(0, 0, 640, 320);
            if (mixed) {
                context.imageSmoothingEnabled = false;
                for (const [index, name] of ['self-test', 'dense'].entries()) {
                    const image = new Image();
                    image.src = '/examples/' + name;
                    await image.decode();
                    context.drawImage(image, index * 320 + 20, 20, 256, 256);
                }
            }
            return canvas.toDataURL('image/png').split(',')[1];
        }, ambiguous);
        await page.locator('#image').setInputFiles({name: 'fixture.png', mimeType: 'image/png', buffer: Buffer.from(image, 'base64')});
        await page.locator('#decode-button').click();
        if (ambiguous) {
            await expect(page.locator('#result-status')).toHaveText('Image contains different QR codes.');
            await expect(page.locator('#result-panel')).toBeHidden();
        } else {
            await expect(page.locator('#result-status')).toContainText('No QR code detected');
            await expect(page.locator('#result')).toHaveValue('');
        }
    }
});
