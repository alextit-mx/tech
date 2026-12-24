import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './tests/e2e',
    workers: 1,
    reporter: 'list',
    outputDir: '/tmp/techcomputer-r43-playwright',
    use: {
        baseURL: 'http://127.0.0.1:8137',
        browserName: 'chromium',
        launchOptions: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE
            ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE }
            : {},
    },
    webServer: {
        command: 'bash tests/e2e/serve.sh',
        url: 'http://127.0.0.1:8137/up',
        reuseExistingServer: false,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
        timeout: 60_000,
    },
});
