/**
 * Capture README screenshots and a short walkthrough video from the workbench
 * demo app. Start the demo first (see the "Demo app" section in README.md), then
 * run `npm run docs:capture`.
 */
import { chromium } from 'playwright'
import { copyFile, mkdir } from 'node:fs/promises'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const shots = join(here, 'screenshots')
const baseUrl = process.env.DEMO_URL ?? 'http://127.0.0.1:8123'

await mkdir(shots, { recursive: true })

const browser = await chromium.launch({
    headless: true,
    args: ['--enable-webgl', '--ignore-gpu-blocklist'],
})

const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 1,
    recordVideo: {
        dir: join(here, '.video'),
        size: { width: 1280, height: 720 },
    },
})

const page = await context.newPage()
const pageErrors = []

page.on('pageerror', (error) => {
    pageErrors.push(error.message)
})

async function settle(timeout = 30_000) {
    await page.waitForLoadState('networkidle')
    await page.waitForSelector('.network-explorer__canvas', { timeout })
    await page.waitForTimeout(2200)
}

async function settleCards() {
    await page.waitForLoadState('networkidle')
    await page.waitForSelector('.network-explorer__card', { timeout: 30_000 })
    await page.waitForTimeout(1200)
}

async function screenshot(name) {
    await page.screenshot({ path: join(shots, name), fullPage: false })
    console.log(`captured ${name}`)
}

async function search(query) {
    const input = page.locator('.network-explorer__search-input')
    await input.waitFor({ timeout: 15_000 })
    await input.fill(query)
    await page.locator('.network-explorer__search-button').click()
    await page.waitForTimeout(1200)
}

async function openReferralGraph() {
    const card = page.locator('.network-explorer__card').first()
    await card.waitFor({ timeout: 30_000 })
    await page.waitForTimeout(900)
    await card.click()
    await page.waitForTimeout(2400)
    await page.waitForSelector('.network-explorer__canvas', { timeout: 30_000 })
}

try {
    await page.goto(`${baseUrl}/admin/entity-relationship-map`)
    await settle()
    await page.mouse.move(760, 520)
    await page.waitForTimeout(700)
    await screenshot('entity-map-admin.png')

    await search('demo-entity')
    await page.waitForTimeout(700)

    await page.goto(`${baseUrl}/admin/referral-network-explorer`)
    await settleCards()
    await screenshot('referral-overview-admin.png')
    await openReferralGraph()
    await page.mouse.move(820, 520)
    await page.waitForTimeout(600)
    await screenshot('referral-graph-admin.png')

    await page.goto(`${baseUrl}/client/entity-relationship-map`)
    await settle()
    await screenshot('entity-map-client.png')

    await page.goto(`${baseUrl}/client/referral-network-explorer`)
    await settleCards()
    await openReferralGraph()
    await page.waitForTimeout(600)
    await screenshot('referral-graph-client.png')

    const fallbacks = await page.locator('.network-explorer__canvas--2d').count()
    console.log(`2D fallback canvases on the last page: ${fallbacks}`)

    if (pageErrors.length > 0) {
        throw new Error(`Frontend errors during capture: ${pageErrors.join(' | ')}`)
    }
} finally {
    const video = page.video()
    await context.close()
    await browser.close()

    if (video) {
        const raw = await video.path()
        const target = join(here, 'network-explorer-walkthrough.webm')
        await copyFile(raw, target)
        console.log(`captured ${target}`)
    }
}
