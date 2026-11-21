/**
 * Capture README screenshots and a short walkthrough video from the workbench
 * demo app. Start the demo first (see "Try the demo" in README.md), then run
 * `npm run docs:capture`.
 */
import { chromium } from 'playwright'
import { spawnSync } from 'node:child_process'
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
    viewport: { width: 1280, height: 800 },
    deviceScaleFactor: 1,
    recordVideo: {
        dir: join(here, '.video'),
        size: { width: 1280, height: 800 },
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
    await page.waitForTimeout(2500)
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

async function canvasCentre() {
    const box = await page.locator('.network-explorer__canvas').boundingBox()

    return { x: box.x + box.width / 2, y: box.y + box.height / 2 }
}

async function orbit(dx) {
    const { x, y } = await canvasCentre()
    await page.mouse.move(x, y)
    await page.mouse.down()

    for (let step = 1; step <= 20; step++) {
        await page.mouse.move(x + (dx * step) / 20, y + (dx * step) / 80)
        await page.waitForTimeout(40)
    }

    await page.mouse.up()
    await page.waitForTimeout(600)
}

async function zoom(delta) {
    const { x, y } = await canvasCentre()
    await page.mouse.move(x, y)

    for (let step = 0; step < 6; step++) {
        await page.mouse.wheel(0, delta)
        await page.waitForTimeout(120)
    }

    await page.waitForTimeout(500)
}

async function search(query) {
    const input = page.locator('.network-explorer__search-input')
    await input.waitFor({ timeout: 15_000 })
    await input.click()
    await input.pressSequentially(query, { delay: 90 })
    await page.locator('.network-explorer__search-button').click()
    await page.waitForTimeout(2200)
}

async function openFirstSearchResult() {
    const result = page.locator('.network-explorer__search-result').first()
    await result.waitFor({ timeout: 15_000 })
    await result.hover()
    await page.waitForTimeout(500)
    await result.click()
    await page.waitForSelector('.network-explorer__panel:visible', { timeout: 15_000 })
    await page.waitForTimeout(1800)
}

async function openReferralGraph(index = 0) {
    const card = page.locator('.network-explorer__card').nth(index)
    await card.waitFor({ timeout: 30_000 })
    await card.hover()
    await page.waitForTimeout(700)
    await card.click()
    await page.waitForSelector('.network-explorer__canvas', { timeout: 30_000 })
    await page.waitForTimeout(2800)
}

try {
    // Group map: overview, orbit, zoom, then search opens a detail panel.
    await page.goto(`${baseUrl}/admin/entity-relationship-map`)
    await settle()
    await page.waitForTimeout(1500)
    await zoom(-140)
    await screenshot('entity-map-admin.png')
    await orbit(260)
    await search('Pixel')
    await openFirstSearchResult()
    await screenshot('entity-detail-admin.png')

    // Referral explorer: network cards, then one network as a graph.
    await page.goto(`${baseUrl}/admin/referral-network-explorer`)
    await settleCards()
    await screenshot('referral-overview-admin.png')
    await openReferralGraph()
    await orbit(-220)
    await screenshot('referral-graph-admin.png')

    // Following explorer: community insights, then a bounded ego network.
    await page.goto(`${baseUrl}/admin/following-network-explorer`)
    await page.waitForLoadState('networkidle')
    await page.waitForSelector('.network-explorer__insights .network-explorer__insight-link', { timeout: 30_000 })
    await page.waitForTimeout(1200)
    await screenshot('follow-overview-admin.png')
    await page.locator('.network-explorer__insights .network-explorer__insight-link').first().click()
    await page.waitForSelector('.network-explorer__canvas', { timeout: 30_000 })
    await page.waitForTimeout(2800)
    await orbit(180)
    await screenshot('follow-ego-admin.png')

    // Co-play explorer: group summaries, then one group as a graph.
    await page.goto(`${baseUrl}/admin/shared-network-explorer`)
    await settleCards()
    await screenshot('shared-overview-admin.png')
    await openReferralGraph()
    await orbit(200)
    await screenshot('shared-group-admin.png')

    // Quick look dialog and yearly activity insights.
    await page.goto(`${baseUrl}/admin/network-quick-look`)
    await page.waitForLoadState('networkidle')
    await page.locator('.fi-wi-widget', { hasText: 'Co play' }).locator('[wire\\:click^="mountAction"]').first().click()
    await page.waitForSelector('.fi-network-quick-look', { timeout: 30_000 })
    await page.waitForTimeout(800)
    await screenshot('quick-look-dialog-admin.png')

    await page.goto(`${baseUrl}/admin/network-activity-insights`)
    await page.waitForLoadState('networkidle')
    await page.waitForTimeout(1500)
    await screenshot('activity-insights-admin.png')

    // Client panel: same views, identifiers hidden.
    await page.goto(`${baseUrl}/client/entity-relationship-map`)
    await settle()
    await screenshot('entity-map-client.png')

    await page.goto(`${baseUrl}/client/referral-network-explorer`)
    await settleCards()
    await openReferralGraph()
    await screenshot('referral-graph-client.png')

    await page.goto(`${baseUrl}/client/following-network-explorer`)
    await page.waitForLoadState('networkidle')
    await page.waitForSelector('.network-explorer__insights', { timeout: 30_000 })
    await page.waitForTimeout(1200)
    await screenshot('follow-overview-client.png')

    await page.goto(`${baseUrl}/client/shared-network-explorer`)
    await settleCards()
    await openReferralGraph()
    await screenshot('shared-group-client.png')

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
        await encodeVideo(await video.path())
    }
}

/**
 * Playwright records WebM. GitHub only plays GIFs inline in a README, so ship a
 * small MP4 (linked) plus a GIF preview (embedded). Both need ffmpeg.
 */
async function encodeVideo(raw) {
    const mp4 = join(here, 'network-explorer-walkthrough.mp4')
    const gif = join(here, 'network-explorer-walkthrough.gif')
    const ffmpeg = (args) => spawnSync('ffmpeg', ['-y', '-v', 'error', '-i', raw, ...args], { stdio: 'inherit' })

    if (ffmpeg(['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '28', '-movflags', '+faststart', mp4]).status !== 0) {
        const fallback = join(here, 'network-explorer-walkthrough.webm')
        await copyFile(raw, fallback)
        console.log(`ffmpeg unavailable; captured ${fallback} only`)

        return
    }

    ffmpeg([
        '-vf',
        'fps=6,scale=720:-1:flags=lanczos,split[a][b];[a]palettegen=max_colors=64[p];[b][p]paletteuse=dither=bayer:bayer_scale=5',
        '-loop',
        '0',
        gif,
    ])
    console.log(`captured ${mp4} and ${gif}`)
}
