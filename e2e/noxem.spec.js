import { expect, test } from '@playwright/test'

const FAKE = `http://127.0.0.1:${process.env.E2E_NOXEM_PORT ?? 9046}/controle`
const MOVIE = 'e2e/arquivos/filme.mp4'

const control = async (request, data) => (await request.post(FAKE, { data })).json()
const remoteTitles = async (request) => (await (await request.get(FAKE)).json()).videos.map((video) => video.title)
const row = (page, title) => page.locator('tbody tr', { hasText: title })

async function fillFilm(page, title) {
    await page.goto('/videos/create')
    await page.locator('input[x-model="film.title"]').fill(title)
    await page.locator('select[x-model="film.genre"]').selectOption('drama')
    await page.locator('label', { has: page.locator('input[type=radio][value="12"]') }).click()
    await page.locator('input[type=file][accept*="image"]').setInputFiles('e2e/arquivos/capa.jpg')
    await page.locator('input[type=file][accept*=".mp4"]').first().setInputFiles(MOVIE)
    await expect(page.getByText('Conferindo o vídeo…')).toBeHidden()
}

async function waitReady(page, title) {
    await expect(async () => {
        await page.goto('/videos')
        await expect(row(page, title).getByText('Noxem Cloud', { exact: true })).toBeVisible({ timeout: 1000 })
    }).toPass({ timeout: 55000, intervals: [5000] })
}

async function fixedLink(page) {
    const field = page.locator('#queue-results input[readonly]')
    await expect(field).toHaveValue(/\/filme\//)
    return field.inputValue()
}

const playing = (video) => expect.poll(() => video.evaluate((element) => element.currentTime), { timeout: 15000 }).toBeGreaterThan(0.3)

test.beforeEach(async ({ page, request }) => {
    await control(request, { failPart: null })
    await page.goto('/login')
    await page.locator('[name=email]').fill('joaolucasdev182@gmail.com')
    await page.locator('[name=password]').fill(process.env.E2E_PASSWORD)
    await page.locator('[name=password]').press('Enter')
    await page.waitForURL('**/dashboard')
})

test('envia direto para a Noxem, espera o preparo, toca pela CDN e exclui', async ({ page, request, browser }, info) => {
    test.setTimeout(120000)
    const title = `Filme ${info.project.name}`
    await fillFilm(page, title)
    await page.getByRole('button', { name: /Carregar/ }).click()
    const url = await fixedLink(page)

    const { puts } = await (await request.get(FAKE)).json()
    expect(puts.length).toBeGreaterThan(3)
    expect(puts.every((put) => put.authorization === null)).toBe(true)

    const visitor = await browser.newContext()
    const film = await visitor.newPage()
    await film.goto(url)
    await expect(film.getByText('Este filme está sendo preparado.')).toBeVisible()

    await waitReady(page, title)
    await film.goto(url)
    await film.locator('[data-film-start]').click()
    await playing(film.locator('video'))
    expect(await film.locator('video').evaluate((element) => element.videoWidth)).toBe(360)
    await visitor.close()

    await row(page, title).getByTitle('Assistir (prévia)').click()
    await playing(page.locator('[role=dialog] video'))
    await page.keyboard.press('Escape')

    expect(await remoteTitles(request)).toContain(title)
    page.on('dialog', (dialog) => dialog.accept())
    await row(page, title).getByTitle('Excluir vídeo').click()
    await expect(page.getByText('excluído')).toBeVisible()
    expect(await remoteTitles(request)).not.toContain(title)
})

test('envio que falha continua de onde parou', async ({ page, request }, info) => {
    const title = `Retomada ${info.project.name}`
    await control(request, { failPart: 4 })
    await fillFilm(page, title)
    await page.getByRole('button', { name: /Carregar/ }).click()
    await expect(page.getByText(/O armazenamento da Noxem Cloud recusou o vídeo \(erro 500\)/).first()).toBeVisible({ timeout: 30000 })

    await control(request, { failPart: null })
    await page.getByRole('button', { name: 'Continuar o envio' }).click()
    await fixedLink(page)

    const { puts } = await (await request.get(FAKE)).json()
    expect(puts.map((put) => put.part)).toContain(4)
    expect(puts.map((put) => put.part)).not.toContain(1)
})

test('desistir do envio apaga o vídeo da Noxem', async ({ page, request }, info) => {
    await control(request, { failPart: 2 })
    const before = (await remoteTitles(request)).length
    await fillFilm(page, `Desistência ${info.project.name}`)
    await page.getByRole('button', { name: /Carregar/ }).click()
    await page.getByRole('button', { name: 'Pular este filme' }).click({ timeout: 30000 })
    await expect.poll(async () => (await remoteTitles(request)).length).toBe(before)
})

test('importa os vídeos da Noxem sem duplicar e ordena por todas as colunas', async ({ page }) => {
    await page.goto('/videos')
    await page.getByRole('button', { name: 'Importar da Noxem' }).click()
    await expect(page.getByText(/importados? da Noxem|Nenhum vídeo novo/)).toBeVisible()
    await page.getByRole('button', { name: 'Importar da Noxem' }).click()
    await expect(page.getByText('Nenhum vídeo novo')).toBeVisible()
    await expect(row(page, 'Barco Fantasma')).toHaveCount(1)

    const cover = await page.request.get(await row(page, 'Barco Fantasma').locator('img').getAttribute('src'))
    expect(cover.headers()['content-type']).toContain('image/png')

    for (const column of ['Vídeo', 'Tipo', 'Duração', 'Espaço', 'Cadastro', 'Visualizações']) {
        const header = page.getByRole('columnheader', { name: column })
        if (!(await header.isVisible())) continue
        for (const direction of ['ascending', 'descending']) {
            await header.getByRole('link').click()
            await expect(header).toHaveAttribute('aria-sort', direction)
        }
    }
    await page.screenshot({ path: `test-results/lista-${test.info().project.name}.png`, fullPage: true })
})
