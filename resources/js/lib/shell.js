// The part every explorer shares: layout, loading, errors, navigation and the
// renderer's life cycle. An explorer only describes its data, see ./explorers.

import { createCanvas2DRenderer } from './fallback-2d.js'
import { formatCount } from './layout.js'
import { createLabeller, createTranslator } from './text.js'
import {
    button,
    createDetailPanel,
    createLookup,
    createTooltip,
    el,
    renderCards,
    renderHighlights,
    renderLegend,
    renderStats,
} from './ui.js'
import { createWebGLRenderer, isWebGLAvailable } from './webgl-renderer.js'

const LABEL_LIMIT = 12

function endpoint(configuration, name, parameters = {}) {
    let url = configuration.endpoints?.[name]

    if (!url) {
        throw new Error(`Network explorer endpoint [${name}] is not configured.`)
    }

    for (const [token, value] of Object.entries(parameters)) {
        url = url.replace(token, encodeURIComponent(String(value)))
    }

    return url
}

async function requestJson(url, signal) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        signal,
    })

    if (!response.ok) {
        throw new Error(`Request failed with ${response.status}`)
    }

    return response.json()
}

function currentlyDark() {
    return document.documentElement.classList.contains('dark')
}

/**
 * The nodes that get a name in the picture: roots first, then the largest.
 */
export function pickLabels(nodes, limit = LABEL_LIMIT) {
    return [...nodes]
        .sort((a, b) => Number(b.isRoot === true) - Number(a.isRoot === true) || b.radius - a.radius)
        .slice(0, limit)
}

export function mountExplorer(definition, host, configuration) {
    const t = createTranslator(configuration.translations)
    const labels = createLabeller()
    const thresholds = {
        shared: Number(configuration.thresholds?.shared_attributes ?? 2),
        critical: Number(configuration.thresholds?.critical ?? 100),
        warning: Number(configuration.thresholds?.warning ?? 40),
    }
    const client = configuration.redact_identifiers === true
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)')
    const has3D = isWebGLAvailable()

    let destroyed = false
    let overview = null
    let renderer = null
    let navigation = new AbortController()
    let detailRequest = new AbortController()
    let searchRequest = new AbortController()
    let retry = () => start()

    const root = el('div', 'network-explorer')
    root.dataset.explorer = definition.id

    const toolbar = el('div', 'network-explorer__toolbar')
    const back = button('network-explorer__button', `← ${t('actions.back')}`, () => {
        navigate(async () => showOverview())
    })
    const title = el('h3', 'network-explorer__title')
    const stats = el('p', 'network-explorer__stats')
    const tools = el('div', 'network-explorer__tools')
    toolbar.append(back, title, stats, tools)
    back.hidden = true
    title.hidden = true

    if (client) {
        tools.append(el('span', 'network-explorer__badge', t('client_view')))
    }

    const message = el('div', 'network-explorer__status')
    message.setAttribute('role', 'status')

    const overviewArea = el('div', 'network-explorer__overview')
    const highlights = el('div', 'network-explorer__insights')
    const list = el('div', 'network-explorer__list')
    overviewArea.hidden = true
    overviewArea.append(highlights, list)

    const graphArea = el('div', 'network-explorer__graph')
    const bar = el('div', 'network-explorer__graph-bar')
    const legend = el('div', 'network-explorer__legend')
    const notice = el('p', 'network-explorer__notice')
    const more = button('network-explorer__button network-explorer__button--small')
    const stage = el('div', 'network-explorer__stage')
    const controls = el('div', 'network-explorer__controls')
    const labelLayer = el('div', 'network-explorer__labels')
    labelLayer.setAttribute('aria-hidden', 'true')

    graphArea.hidden = true
    bar.append(legend, notice, more)
    stage.tabIndex = 0
    stage.setAttribute('role', 'application')
    stage.setAttribute('aria-label', t('canvas_label'))

    for (const [symbol, key, run] of [
        ['+', 'actions.zoom_in', () => renderer?.zoomBy(0.8)],
        ['−', 'actions.zoom_out', () => renderer?.zoomBy(1.25)],
        ['⟲', 'actions.reset', () => renderer?.resetCamera()],
    ]) {
        const control = button('network-explorer__control', symbol, run)
        control.title = t(key)
        control.setAttribute('aria-label', t(key))
        controls.append(control)
    }

    stage.append(labelLayer, controls, el('p', 'network-explorer__hint', t(has3D ? 'hint' : 'hint_2d')))
    const tooltip = createTooltip(stage)
    const detail = createDetailPanel(stage, t)
    graphArea.append(bar, stage)

    root.append(toolbar, message, overviewArea, graphArea)
    host.append(root)

    const base = {
        t,
        thresholds,
        client,
        focus: configuration.focus || null,
        nodeSearch: configuration.node_search === true,
        label: (id) => labels.label(id),
        stat: (key, value) => ({ value: formatCount(value), label: t(key, { count: value ?? 0 }) }),
        detail,
        open,
    }

    renderLegend(legend, definition.legend?.(base) ?? [])
    setUpLookups()

    function setBusy(busy) {
        root.setAttribute('aria-busy', String(busy))
    }

    function say(text, onRetry = null) {
        message.replaceChildren()

        if (text) {
            message.append(el('span', null, text))
        }

        if (onRetry) {
            message.append(button('network-explorer__button network-explorer__button--small', t('actions.retry'), onRetry))
        }

        message.hidden = !text
    }

    function context(signal) {
        return {
            ...base,
            stale: () => destroyed || signal.aborted,
            busy() {
                setBusy(true)
                more.disabled = true
            },
            async get(name, parameters) {
                const payload = await requestJson(endpoint(configuration, name, parameters), signal)
                labels.learn(payload)

                return payload
            },
            scene(options) {
                if (!signal.aborted) {
                    showScene(options)
                }
            },
            empty({ stats: values, message: text }) {
                if (!signal.aborted) {
                    renderStats(stats, values)
                    setBusy(false)
                    say(text)
                }
            },
        }
    }

    /**
     * One navigation at a time: starting one cancels the one before it.
     */
    async function navigate(task) {
        navigation.abort()
        detailRequest.abort()
        navigation = new AbortController()

        const { signal } = navigation
        retry = () => navigate(task)

        detail.close()
        tooltip.hide()
        setBusy(true)
        say(t('loading'))

        try {
            await task(context(signal))

            if (!signal.aborted) {
                setBusy(false)
            }
        } catch (error) {
            if (signal.aborted) {
                return
            }

            setBusy(false)
            more.disabled = false
            say(t('errors.load'), () => retry())
        }
    }

    function start() {
        return navigate(async (ctx) => {
            if (definition.start) {
                await definition.start(ctx)

                return
            }

            const payload = await ctx.get(definition.overviewEndpoint)

            if (ctx.stale()) {
                return
            }

            overview = definition.overview(payload, ctx)

            if (configuration.focus) {
                await definition.open(configuration.focus, ctx)
            } else {
                showOverview()
            }
        })
    }

    function open(id) {
        return navigate((ctx) => definition.open(id, ctx))
    }

    function showOverview() {
        if (!overview) {
            return
        }

        setBusy(false)
        say('')
        back.hidden = true
        title.hidden = true
        graphArea.hidden = true
        overviewArea.hidden = false

        renderStats(stats, overview.stats)
        renderHighlights(highlights, overview.highlights ?? [], open)
        renderCards(list, { ...overview, showMore: t('actions.show_more') }, open)
    }

    function showScene({ scene, title: heading, stats: values = [], status = '', more: next = null }) {
        setBusy(false)
        say('')
        overviewArea.hidden = true
        graphArea.hidden = false
        back.hidden = !overview
        title.hidden = !heading
        title.textContent = heading ?? ''

        renderStats(stats, values)
        notice.textContent = status
        notice.hidden = !status

        more.hidden = !next
        more.disabled = false
        more.textContent = next?.label ?? ''
        more.onclick = next
            ? () => Promise.resolve(next.run()).catch(() => {
                more.disabled = false
                setBusy(false)
                say(t('errors.load'), () => more.click())
            })
            : null

        if (!renderer) {
            const options = {
                container: stage,
                isDark: currentlyDark(),
                reducedMotion: motion.matches,
                onHover: hover,
                onSelect: select,
                onDraw: placeLabels,
            }

            renderer = has3D ? createWebGLRenderer(options) : createCanvas2DRenderer(options)
        }

        setLabels(scene.nodes)
        renderer.update(scene)
        shown = scene.nodes
        stage.dataset.nodes = String(scene.nodes.length)
    }

    let named = []
    let shown = []

    function setLabels(nodes, pinned = null) {
        const picked = pickLabels(nodes).filter((node) => node !== pinned)

        named = (pinned ? [pinned, ...picked] : picked).map((node) => {
            const tag = el('span', 'network-explorer__label', labels.label(node.label ?? node.id))

            return { node, tag, width: 0 }
        })

        labelLayer.replaceChildren(...named.map((entry) => entry.tag))
    }

    /**
     * Put the names above their dots and drop any that would overlap.
     */
    function placeLabels(project) {
        const width = stage.clientWidth
        const height = stage.clientHeight
        const taken = []

        for (const entry of named) {
            const point = project(entry.node)
            entry.width ||= entry.tag.offsetWidth

            const half = entry.width / 2 + 2
            const bottom = point ? point.y - point.radius - 3 : 0
            // A name near a side slides inwards instead of disappearing.
            const x = point ? Math.max(half, Math.min(width - half, point.x)) : 0
            const onScreen = point && point.x >= 0 && point.x <= width
            const box = onScreen && { left: x - half, right: x + half, top: bottom - 18, bottom }
            const fits = box
                && box.top >= 0
                && box.bottom <= height
                && !taken.some((other) => box.left < other.right && box.right > other.left && box.top < other.bottom && box.bottom > other.top)

            entry.tag.style.visibility = fits ? 'visible' : 'hidden'

            if (fits) {
                taken.push(box)
                entry.tag.style.transform = `translate(${x}px, ${bottom}px) translate(-50%, -100%)`
            }
        }
    }

    function hover(node, event) {
        if (!node || !event || !definition.tooltip) {
            tooltip.hide()

            return
        }

        tooltip.show(definition.tooltip(node, base), event.clientX, event.clientY)
    }

    async function select(node) {
        tooltip.hide()
        detailRequest.abort()
        detailRequest = new AbortController()

        const { signal } = detailRequest

        try {
            await definition.select?.(node, {
                ...base,
                async getDetail(name, parameters) {
                    const payload = await requestJson(endpoint(configuration, name, parameters), signal)
                    labels.learn(payload)

                    return payload
                },
            })
        } catch (error) {
            if (!signal.aborted) {
                detail.failed()
            }
        }
    }

    function setUpLookups() {
        const opener = definition.opener?.(base)

        if (opener) {
            createLookup(tools, { placeholder: opener.placeholder, submitLabel: opener.button, onSubmit: open })
        }

        const search = definition.search?.(base)

        if (!search) {
            return
        }

        const lookup = createLookup(tools, {
            placeholder: search.placeholder,
            submitLabel: t('actions.search'),
            onSubmit: async (query) => {
                searchRequest.abort()
                searchRequest = new AbortController()

                const { signal } = searchRequest
                lookup.message(t('search.searching'))

                try {
                    const url = endpoint(configuration, 'search')
                    const separator = url.includes('?') ? '&' : '?'
                    const graph = search.graph && configuration.graph ? `&graph=${encodeURIComponent(configuration.graph)}` : ''
                    const payload = await requestJson(`${url}${separator}q=${encodeURIComponent(query)}${graph}`, signal)
                    labels.learn(payload)

                    const types = search.types ?? ['entity']
                    const entries = (payload.results ?? [])
                        .filter((entry) => types.includes(entry.type))
                        .map((entry) => ({
                            entry,
                            label: client ? labels.label(entry.id) : (entry.label ?? entry.id),
                            hint: client ? '' : (entry.context ?? entry.id),
                        }))

                    if (entries.length === 0) {
                        lookup.message(t('search.none'))

                        return
                    }

                    lookup.results(entries, (entry) => {
                        if (search.open === 'graph') {
                            open(entry.id)

                            return
                        }

                        const node = renderer?.focusNode(entry.id)

                        if (node) {
                            setLabels(shown, node)
                        }
                        select(node || { id: entry.id })
                    })
                } catch (error) {
                    if (!signal.aborted) {
                        lookup.message(t('errors.search'))
                    }
                }
            },
        })

        lookup.element.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                lookup.clear()
            }
        })
    }

    stage.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && detail.isOpen()) {
            // Close the details, not the slide-over around them.
            event.stopPropagation()
            detail.close()

            return
        }

        if (event.target !== stage) {
            return
        }

        const moves = {
            ArrowLeft: () => renderer?.rotateBy(-0.15),
            ArrowRight: () => renderer?.rotateBy(0.15),
            '+': () => renderer?.zoomBy(0.8),
            '=': () => renderer?.zoomBy(0.8),
            '-': () => renderer?.zoomBy(1.25),
            0: () => renderer?.resetCamera(),
        }

        if (moves[event.key]) {
            event.preventDefault()
            moves[event.key]()
        }
    })

    const theme = new MutationObserver(() => renderer?.setTheme(currentlyDark()))
    theme.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })

    const onMotionChange = (event) => renderer?.setReducedMotion(event.matches)
    motion.addEventListener('change', onMotionChange)

    start()

    return function destroy() {
        destroyed = true
        navigation.abort()
        detailRequest.abort()
        searchRequest.abort()
        theme.disconnect()
        motion.removeEventListener('change', onMotionChange)
        renderer?.dispose()
        root.remove()
    }
}
