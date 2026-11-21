/**
 * Capture the README screenshots and the captioned user tutorial video from
 * the workbench demo app. Start the demo first (see "Try the demo" in
 * README.md), then run `npm run docs:capture`.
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

async function card(title, subtitle) {
    await page.setContent(`
        <body style="margin:0;height:100vh;display:grid;place-items:center;background:#0f172a;color:#f8fafc;font-family:Inter,system-ui,sans-serif">
            <div style="text-align:center;max-width:900px;padding:0 2rem">
                <div style="font-size:48px;font-weight:700;letter-spacing:-0.02em">${title}</div>
                <div style="margin-top:1rem;font-size:24px;color:#cbd5e1">${subtitle}</div>
            </div>
        </body>`)
    await page.waitForTimeout(3000)
}

async function caption(text) {
    await page.evaluate((value) => {
        let bar = document.getElementById('tutorial-caption')

        if (!bar) {
            bar = document.createElement('div')
            bar.id = 'tutorial-caption'
            bar.style.cssText = 'position:fixed;left:50%;bottom:28px;transform:translateX(-50%);z-index:2147483647;max-width:88%;padding:12px 22px;border-radius:12px;background:rgba(15,23,42,.92);color:#f8fafc;font:600 20px/1.35 Inter,system-ui,sans-serif;box-shadow:0 10px 30px rgba(0,0,0,.3);pointer-events:none;text-align:center'
            document.body.append(bar)
        }

        bar.textContent = value
    }, text)
    await page.waitForTimeout(2200)
}

async function hideCaption() {
    await page.evaluate(() => document.getElementById('tutorial-caption')?.remove())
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
    await card('Filament Network Explorer', 'A 2-minute tour: see how users, devices and players are connected')

    // 1. Relationship map: overview, orbit, zoom, then search opens a detail panel.
    await page.goto(`${baseUrl}/admin/entity-relationship-map`)
    await settle()
    await caption('1 · Relationship map: items that share details. Drag to rotate, scroll to zoom.')
    await zoom(-140)
    await hideCaption()
    await screenshot('entity-map-admin.png')
    await caption('1 · Relationship map: items that share details. Drag to rotate, scroll to zoom.')
    await orbit(260)
    await caption('2 · Search for an item, then click it to see everything it shares.')
    await search('Pixel')
    await openFirstSearchResult()
    await hideCaption()
    await screenshot('entity-detail-admin.png')
    await caption('2 · Search for an item, then click it to see everything it shares.')

    // 2. Referral explorer: network cards, then one network as a graph.
    await page.goto(`${baseUrl}/admin/referral-network-explorer`)
    await settleCards()
    await screenshot('referral-overview-admin.png')
    await caption('3 · Referral explorer: pick a network to see who invited whom.')
    await openReferralGraph()
    await orbit(-220)
    await hideCaption()
    await screenshot('referral-graph-admin.png')
    await caption('Purple started the tree · red is a self-referral · blue also shares a device.')

    // 3. Following explorer: community insights, then a bounded ego network.
    await page.goto(`${baseUrl}/admin/following-network-explorer`)
    await page.waitForLoadState('networkidle')
    await page.waitForSelector('.network-explorer__insights .network-explorer__insight-link', { timeout: 30_000 })
    await page.waitForTimeout(1200)
    await screenshot('follow-overview-admin.png')
    await caption('4 · Following explorer: insights first, then click a person to open their network.')
    await page.locator('.network-explorer__insights .network-explorer__insight-link').first().click()
    await page.waitForSelector('.network-explorer__canvas', { timeout: 30_000 })
    await page.waitForTimeout(2800)
    await orbit(180)
    await hideCaption()
    await screenshot('follow-ego-admin.png')

    // 4. Co-play explorer: group summaries, then one group as a graph.
    await page.goto(`${baseUrl}/admin/shared-network-explorer`)
    await settleCards()
    await screenshot('shared-overview-admin.png')
    await caption('5 · Co-play explorer: who plays with whom, and how often.')
    await openReferralGraph()
    await orbit(200)
    await hideCaption()
    await screenshot('shared-group-admin.png')

    // 5. Quick look: a dialog with relationships and yearly rewards, then the full view.
    await page.goto(`${baseUrl}/admin/network-quick-look`)
    await page.waitForLoadState('networkidle')
    await caption('6 · Quick look: click a name for a summary and their rewards per year.')
    await page.locator('.fi-wi-widget', { hasText: 'Co play' }).locator('[wire\\:click^="mountAction"]').first().click()
    await page.waitForSelector('.fi-network-quick-look', { timeout: 30_000 })
    await page.waitForTimeout(800)
    await hideCaption()
    await screenshot('quick-look-dialog-admin.png')
    await caption('6 · Quick look: click a name for a summary and their rewards per year.')
    await page.waitForTimeout(1500)
    await caption('7 · "Open full view" jumps to the explorer, focused on that person.')
    await page.getByRole('link', { name: 'Open full view' }).click()
    await page.waitForLoadState('networkidle')
    await page.waitForSelector('.network-explorer__canvas', { timeout: 30_000 })
    await page.waitForTimeout(2800)
    await caption('7 · "Open full view" jumps to the explorer, focused on that person.')

    // 6. Related graph action: a table row opens that person's graph in a drawer.
    await page.goto(`${baseUrl}/admin/follow-people`)
    await page.waitForLoadState('networkidle')
    await page.getByPlaceholder('Search').fill('Creator 1')
    await page.waitForTimeout(1500)
    await caption('8 · Related graph: open any row without leaving the table, focused on that person.')
    await page.locator('tr', { hasText: 'Creator 1' }).first().locator('[wire\\:click*="relatedGraph"]').first().click()
    await page.waitForSelector('.fi-network-related-graph .network-explorer__canvas', { timeout: 30_000 })
    await page.waitForTimeout(2800)
    await hideCaption()
    await screenshot('related-graph-drawer-admin.png')
    await caption('8 · Related graph: open any row without leaving the table, focused on that person.')

    // 7. Client panel: same views, identifiers hidden.
    await page.goto(`${baseUrl}/client/entity-relationship-map`)
    await settle()
    await screenshot('entity-map-client.png')
    await caption('9 · Client panel: the same pictures, with ids and details hidden.')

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
    await caption('9 · Client panel: the same pictures, with ids and details hidden.')

    const fallbacks = await page.locator('.network-explorer__canvas--2d').count()
    console.log(`2D fallback canvases on the last page: ${fallbacks}`)

    if (pageErrors.length > 0) {
        throw new Error(`Frontend errors during capture: ${pageErrors.join(' | ')}`)
    }

    await card('Add it to your panel', 'composer require solutionforest/filament-network-explorer')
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
    const mp4 = join(here, 'tutorial.mp4')
    const gif = join(here, 'tutorial.gif')
    const ffmpeg = (args) => spawnSync('ffmpeg', ['-y', '-v', 'error', '-i', raw, ...args], { stdio: 'inherit' })

    if (ffmpeg(['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '28', '-movflags', '+faststart', mp4]).status !== 0) {
        const fallback = join(here, 'tutorial.webm')
        await copyFile(raw, fallback)
        console.log(`ffmpeg unavailable; captured ${fallback} only`)

        return
    }

    ffmpeg([
        '-vf',
        'fps=5,scale=640:-1:flags=lanczos,split[a][b];[a]palettegen=max_colors=48[p];[b][p]paletteuse=dither=bayer:bayer_scale=5',
        '-loop',
        '0',
        gif,
    ])
    console.log(`captured ${mp4} and ${gif}`)
}
