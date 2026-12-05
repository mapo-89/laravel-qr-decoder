import { defineConfig } from '@playwright/test';

const port = Number(process.env.QR_PLAYGROUND_TEST_PORT || 8766);
const baseURL = `http://127.0.0.1:${port}`;

export default defineConfig({
    testDir: './browser-tests',
    workers: 1,
    use: {baseURL, browserName: 'chromium', acceptDownloads: true, locale: 'en-US'},
    webServer: {
        command: `php serve.php ${port}`,
        url: baseURL,
        reuseExistingServer: false,
        timeout: 30000,
    },
});
