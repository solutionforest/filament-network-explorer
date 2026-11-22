/**
 * Capture the README screenshots and the captioned tutorial video from the
 * workbench demo. Start the demo first (see "Try the demo" in README.md), then
 * run `npm run docs:capture`. Use `-- --screenshots` to skip the video.
 *
 * A screenshot is only written after it has been checked: no browser or HTTP
 * error, nothing still loading, no sideways scroll, the whole picture inside
 * the viewport, and as many dots and stats as the API returned. A picture that
 * is wrong fails the run instead of landing in the README.
 */
import { chromium } from 'playwright'
import { spawnSync } from 'node:child_process'
import { mkdir, rm } from 'node:fs/promises'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const shots = join(here, 'screenshots')
const baseUrl = process.env.DEMO_URL ?? 'http://127.0.0.1:8123'
const desktop = { width: 1280, height: 800 }
const phone = { width: 390, height: 844 }

const steps = {
    async map(page) {
        await page.locator('.network-explorer__stage[data-nodes]').waitFor()

        const more = page.locator('.network-explorer__graph-bar button')

        // Load every group, so the dots match the totals above them.
        while (await more.isVisible()) {
            const before = await page.locator('.network-explorer__stage').getAttribute('data-nodes')
            await more.click()
            await page.waitForFunction((count) => document.querySelector('.network-explorer__stage').dataset.nodes !== count, before)
        }
    },
    async entity(page) {
        await steps.map(page)
        await page.locator('.network-explorer__search-input').fill('Pixel')
        await page.locator('.network-explorer__search-button').click()
        await page.locator('.network-explorer__search-result').first().click()
        await page.locator('.network-explorer__rows').waitFor()
    },
    async firstCard(page) {
        await page.locator('.network-explorer__card--action').first().click()
        await page.locator('.network-explorer__stage[data-nodes]').waitFor()
    },
    async firstPerson(page) {
        await page.locator('.network-explorer__insight-link').first().click()
        await page.locator('.network-explorer__stage[data-nodes]').waitFor()
    },
    async overview(page) {
        await page.locator('.network-explorer__cards').waitFor()
    },
    async quickLook(page) {
        await page.locator('.fi-wi-widget', { hasText: 'Co-play' }).locator('.fi-ne-picker-item').first().click()
        await page.locator('.fi-network-quick-look').waitFor()
    },
    async drawer(page) {
        await page.getByPlaceholder('Search').fill('Creator 1')

        const row = page.locator('tr', { hasText: 'Creator 1' }).first()
        await row.waitFor()
        await page.waitForTimeout(1200)
        await row.locator('[wire\\:click*="relatedGraph"]').first().click()
        await page.locator('.fi-network-related-graph .network-explorer__stage[data-nodes]').waitFor()
    },
}

// `nodes` and `stats` say what the picture must agree with in the API response.
const entityTotals = {
    endpoint: /\/network-explorer\/overview$/,
    nodes: (data) => data.entity_map.totals.entities,
    stats: (data) => [data.entity_map.totals.clusters, data.entity_map.totals.entities],
}
const network = {
    endpoint: /\/network-explorer\/networks\//,
    nodes: (data) => data.nodes.length,
    stats: (data) => [data.summary.size, data.summary.max_depth],
}
const ego = {
    endpoint: /\/follows\/people\//,
    nodes: (data) => data.ego.nodes.length,
    stats: (data) => [data.ego.nodes.length, data.ego.edges.length],
}
const group = {
    endpoint: /\/shared\/groups\//,
    nodes: (data) => data.group.nodes.length,
    stats: (data) => [data.group.size, data.group.edges.length],
}

const screenshots = [
    { file: 'entity-map-admin', url: '/admin/entity-relationship-map', run: steps.map, expect: entityTotals },
    { file: 'entity-detail-admin', url: '/admin/entity-relationship-map', run: steps.entity, expect: entityTotals },
    { file: 'entity-map-client', url: '/client/entity-relationship-map', run: steps.map, expect: entityTotals },
    { file: 'referral-overview-admin', url: '/admin/referral-network-explorer', run: steps.overview },
    { file: 'referral-graph-admin', url: '/admin/referral-network-explorer', run: steps.firstCard, expect: network },
    { file: 'referral-graph-client', url: '/client/referral-network-explorer', run: steps.firstCard, expect: network },
    { file: 'referral-graph-dark', url: '/admin/referral-network-explorer', run: steps.firstCard, expect: network, dark: true },
    { file: 'follow-overview-admin', url: '/admin/following-network-explorer', run: steps.overview },
    { file: 'follow-overview-client', url: '/client/following-network-explorer', run: steps.overview },
    { file: 'follow-ego-admin', url: '/admin/following-network-explorer', run: steps.firstPerson, expect: ego },
    { file: 'shared-overview-admin', url: '/admin/shared-network-explorer', run: steps.overview },
    { file: 'shared-group-admin', url: '/admin/shared-network-explorer', run: steps.firstCard, expect: group },
    { file: 'shared-group-client', url: '/client/shared-network-explorer', run: steps.firstCard, expect: group },
    { file: 'shared-group-mobile', url: '/admin/shared-network-explorer', run: steps.firstCard, expect: group, viewport: phone, scroll: true },
    { file: 'quick-look-dialog-admin', url: '/admin/network-quick-look', run: steps.quickLook },
    { file: 'related-graph-drawer-admin', url: '/admin/follow-people', run: steps.drawer, expect: ego },
]

async function settle(page) {
    await page.waitForLoadState('networkidle')
    await page.waitForFunction(() => !document.querySelector('.network-explorer[aria-busy="true"]'))
    // Let the dialog animation and the first frames finish.
    await page.waitForTimeout(1500)
}

async function capture(browser, shot) {
    const context = await browser.newContext({
        viewport: shot.viewport ?? desktop,
        // No auto-rotate, so every run draws the same angle.
        reducedMotion: 'reduce',
        // Filament follows the system theme until the user picks one.
        colorScheme: shot.dark ? 'dark' : 'light',
    })

    const page = await context.newPage()
    const problems = []
    let payload = null

    page.on('pageerror', (error) => problems.push(`page error: ${error.message}`))
    page.on('response', async (response) => {
        if (response.status() >= 400) {
            problems.push(`HTTP ${response.status()} ${response.url()}`)
        } else if (shot.expect?.endpoint.test(new URL(response.url()).pathname)) {
            payload = await response.json()
        }
    })

    await page.goto(baseUrl + shot.url)
    await page.waitForLoadState('networkidle')
    await shot.run(page)

    if (shot.scroll) {
        await page.locator('.network-explorer__stage').scrollIntoViewIfNeeded()
    }

    await page.mouse.move(1, 1)
    await settle(page)

    const seen = await page.evaluate(() => {
        const visible = (node) => node && node.getClientRects().length > 0
        const stage = [...document.querySelectorAll('.network-explorer__stage')].find(visible)
        const box = stage?.getBoundingClientRect()

        return {
            dark: document.documentElement.classList.contains('dark'),
            overflow: document.documentElement.scrollWidth - window.innerWidth,
            nodes: stage ? Number(stage.dataset.nodes) : null,
            cut: box ? box.top < 0 || box.bottom > window.innerHeight + 1 : false,
            flat: Boolean(stage?.querySelector('.network-explorer__canvas--2d')),
            stats: [...document.querySelectorAll('.network-explorer__stat strong')].map((node) => Number(node.textContent.replace(/\D/g, ''))),
            tooltip: [...document.querySelectorAll('.network-explorer__tooltip')].some(visible),
            message: [...document.querySelectorAll('.network-explorer__status')].filter(visible).map((node) => node.textContent).join(' '),
        }
    })

    if (seen.dark !== Boolean(shot.dark)) problems.push(`expected the ${shot.dark ? 'dark' : 'light'} theme`)
    if (seen.overflow > 0) problems.push(`page scrolls sideways by ${seen.overflow}px`)
    if (seen.cut) problems.push('the picture is cut off by the viewport')
    if (seen.flat) problems.push('drawn with the 2D fallback')
    if (seen.tooltip) problems.push('a tooltip covers the picture')
    if (seen.message) problems.push(`status message showing: ${seen.message}`)

    if (shot.expect) {
        if (!payload) {
            problems.push('never saw the API response')
        } else {
            const nodes = shot.expect.nodes(payload)

            if (seen.nodes !== nodes) problems.push(`${seen.nodes} dots, the API returned ${nodes}`)

            for (const value of shot.expect.stats(payload)) {
                if (!seen.stats.includes(value)) problems.push(`stat ${value} from the API is not shown`)
            }
        }
    }

    if (problems.length === 0) {
        await page.screenshot({ path: join(shots, `${shot.file}.png`) })
        console.log(`captured and checked ${shot.file}`)
    }

    await context.close()

    return problems.map((problem) => `${shot.file}: ${problem}`)
}

async function recordTour(browser) {
    const directory = join(here, '.video')
    const context = await browser.newContext({ viewport: desktop, recordVideo: { dir: directory, size: desktop } })
    const page = await context.newPage()
    const errors = []

    page.on('pageerror', (error) => errors.push(`video: ${error.message}`))

    async function title(heading, subtitle) {
        await page.setContent(`
            <body style="margin:0;height:100vh;display:grid;place-items:center;background:#0f172a;color:#f8fafc;font-family:system-ui,sans-serif">
                <div style="text-align:center;max-width:900px;padding:0 2rem">
                    <div style="font-size:48px;font-weight:700">${heading}</div>
                    <div style="margin-top:1rem;font-size:24px;color:#cbd5e1">${subtitle}</div>
                </div>
            </body>`)
        await page.waitForTimeout(3500)
    }

    async function say(text, pause = 4000) {
        await page.evaluate((value) => {
            let bar = document.getElementById('tutorial-caption')

            if (!bar) {
                bar = document.createElement('div')
                bar.id = 'tutorial-caption'
                // Along the top, so it never hides the picture or a dialog button.
                bar.style.cssText = 'position:fixed;left:50%;top:8px;transform:translateX(-50%);z-index:2147483647;max-width:80%;padding:10px 20px;border-radius:10px;background:#0f172a;color:#f8fafc;font:600 19px/1.35 system-ui,sans-serif;pointer-events:none;text-align:center'
                document.body.append(bar)
            }

            bar.textContent = value
        }, text)
        await page.waitForTimeout(pause)
    }

    async function visit(path) {
        await page.goto(baseUrl + path)
        await page.waitForLoadState('networkidle')
    }

    async function drag(distance) {
        const box = await page.locator('.network-explorer__canvas').boundingBox()
        const x = box.x + box.width / 2
        const y = box.y + box.height / 2

        await page.mouse.move(x, y)
        await page.mouse.down()

        for (let step = 1; step <= 24; step++) {
            await page.mouse.move(x + (distance * step) / 24, y)
            await page.waitForTimeout(45)
        }

        await page.mouse.up()
    }

    await title('Filament Network Explorer', 'See how your users, devices and players are connected')

    await visit('/admin/entity-relationship-map')
    await steps.map(page)
    await say('1 · Relationship map: each ring is a group of entities that share attributes.')
    await drag(240)
    await say('Drag to rotate. Scroll, pinch or use + and − to zoom.')
    await steps.entity(page)
    await say('2 · Search, then pick a result to see everything it shares.')

    await visit('/admin/referral-network-explorer')
    await say('3 · Referral explorer: the biggest networks come first.')
    await steps.firstCard(page)
    await say('Arrows point from inviter to invitee. Red is a self-referral.')
    await drag(-200)
    await say('Blue is also on a shared entity.', 3000)
    await page.locator('.network-explorer__toolbar > button').click()
    await say('Back returns to the list.', 2500)

    await visit('/admin/following-network-explorer')
    await say('4 · Following explorer: highlights first. Click a name to open it.')
    await steps.firstPerson(page)
    await say('Their network, two steps out. Green means a mutual follow.')

    await visit('/admin/shared-network-explorer')
    await say('5 · Co-play explorer: who plays together, and how often.')
    await steps.firstCard(page)
    await say('A redder line means they played together more.')

    await visit('/admin/network-quick-look')
    await say('6 · Quick look: pick a name for a summary.', 3000)
    await steps.quickLook(page)
    await say('Their links, and what they redeemed in each year.')
    await page.getByRole('link', { name: 'Open full view' }).click()
    await page.locator('.network-explorer__stage[data-nodes]').waitFor()
    await say('7 · Open full view jumps to the explorer, focused on that person.')

    await visit('/admin/follow-people')
    await say('8 · Related graph works from any table row.', 3000)
    await steps.drawer(page)
    await say('The same explorer, in a slide-over.')

    await visit('/client/entity-relationship-map')
    await steps.map(page)
    await say('9 · Client panel: the same pictures, with identifiers hidden.')
    await visit('/client/following-network-explorer')
    await steps.overview(page)
    await say('Each person keeps one short label on every screen.')

    await title('Add it to your panel', '->plugin(NetworkExplorerPlugin::make())')

    const video = page.video()
    await context.close()

    if (errors.length === 0) {
        encodeVideo(await video.path())
    }

    await rm(directory, { recursive: true, force: true })

    return errors
}

/**
 * Playwright records WebM. GitHub only plays GIFs inline in a README, so ship
 * a small MP4 (linked) plus a GIF preview (embedded).
 */
function encodeVideo(raw) {
    const ffmpeg = (output, args) => {
        if (spawnSync('ffmpeg', ['-y', '-v', 'error', '-i', raw, ...args, join(here, output)], { stdio: 'inherit' }).status !== 0) {
            throw new Error(`ffmpeg could not write ${output}. Is it installed?`)
        }

        console.log(`captured ${output}`)
    }

    ffmpeg('tutorial.mp4', ['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '28', '-movflags', '+faststart'])
    ffmpeg('tutorial.gif', [
        '-vf',
        'setpts=PTS/3,fps=4,scale=640:-1:flags=lanczos,split[a][b];[a]palettegen=max_colors=64[p];[b][p]paletteuse=dither=none',
        '-loop',
        '0',
    ])
}

await mkdir(shots, { recursive: true })

const browser = await chromium.launch({ args: ['--enable-webgl', '--ignore-gpu-blocklist'] })
const failures = []

try {
    for (const shot of screenshots) {
        failures.push(...(await capture(browser, shot)))
    }

    if (!process.argv.includes('--screenshots') && failures.length === 0) {
        failures.push(...(await recordTour(browser)))
    }
} finally {
    await browser.close()
}

if (failures.length > 0) {
    console.error(failures.join('\n'))
    process.exitCode = 1
}
