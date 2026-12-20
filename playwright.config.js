import { defineConfig } from '@playwright/test'

export default defineConfig({
    testDir: './e2e',
    outputDir: './test-results',
    workers: 1,
    timeout: 60000,
    expect: { timeout: 15000 },
    use: {
        baseURL: `http://127.0.0.1:${process.env.E2E_PORT ?? 8046}`,
        channel: 'chrome',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'desktop', use: { viewport: { width: 1600, height: 900 } } },
        { name: 'celular', use: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } },
    ],
})
