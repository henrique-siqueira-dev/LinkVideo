import { expect, test } from '@playwright/test'

test('administrador entra com a ADMIN_PASSWORD e gerencia vídeos', async ({ page }) => {
    await page.goto('/login')
    await page.locator('[name=email]').fill('admin@linkvideo.com')
    await page.locator('[name=password]').fill(process.env.E2E_ADMIN_PASSWORD)
    await page.locator('[name=password]').press('Enter')
    await page.waitForURL('**/dashboard')
    expect((await page.goto('/videos')).status()).toBe(200)
})
