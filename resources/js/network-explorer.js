// Entry point for the framework-free renderer mounted by Filament's
// `HasJsRenderer`. Filament imports this module and calls the default export
// with `{ host, props, utilities }`; we return `{ update, destroy }`.
//
// It fetches the milestone 3 endpoints, builds the pure scene data, then hands
// it to the WebGL renderer or the 2D canvas fallback.

import { createCanvas2DRenderer } from './lib/fallback-2d.js'
import { buildEntityScene, buildFollowScene, buildReferralScene, buildSharedScene } from './lib/graph-data.js'
import { formatCount } from './lib/layout.js'
import {
    createDetailPanel,
    createPersonOpener,
    createSearchBar,
    createTooltip,
    el,
    injectStyles,
    renderFollowCommunities,
    renderFollowInsights,
    renderInsights,
    renderNetworkCards,
    renderSharedGroups,
    renderSharedInsights,
} from './lib/ui.js'
import { createWebGLRenderer, isWebGLAvailable } from './lib/webgl-renderer.js'

function normalise(configuration = {}) {
    const thresholds = configuration.thresholds ?? {}

    return {
        kind: normaliseKind(configuration.kind),
        mode: configuration.mode ?? 'admin',
        focus: typeof configuration.focus === 'string' && configuration.focus !== '' ? configuration.focus : null,
        redactIdentifiers: configuration.redact_identifiers === true,
        thresholds: {
            shared: Number(thresholds.shared_attributes ?? 2),
            critical: Number(thresholds.critical ?? 100),
            warning: Number(thresholds.warning ?? 40),
        },
        endpoints: {
            overview: configuration.endpoints?.overview ?? null,
            network: configuration.endpoints?.network ?? null,
            cluster: configuration.endpoints?.cluster ?? null,
            entityAttributes: configuration.endpoints?.entity_attributes ?? null,
            search: configuration.endpoints?.search ?? null,
            followOverview: configuration.endpoints?.follow_overview ?? null,
            followEgo: configuration.endpoints?.follow_ego ?? null,
            sharedOverview: configuration.endpoints?.shared_overview ?? null,
            sharedGroup: configuration.endpoints?.shared_group ?? null,
        },
    }
}

function normaliseKind(value) {
    if (value === 'referral-explorer' || value === 'follow-explorer' || value === 'shared-explorer') {
        return value
    }

    return 'entity-map'
}

function replaceToken(url, token, value) {
    if (!url) {
        return url
    }

    return url.replace(token, encodeURIComponent(String(value)))
}

function withQuery(url, key, value) {
    if (!url) {
        return url
    }

    const separator = url.includes('?') ? '&' : '?'

    return `${url}${separator}${key}=${encodeURIComponent(String(value))}`
}

function prefersReducedMotion() {
    return typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches
}

function currentlyDark() {
    const root = document.documentElement

    return root.classList.contains('dark')
        || root.getAttribute('data-theme') === 'dark'
        || root.style.colorScheme === 'dark'
}

export default function mount({ host, props }) {
    injectStyles()

    let configuration = normalise(props?.configuration)
    let destroyed = false
    let controller = null
    let renderer = null
    let currentScene = null
    let overview = null
    let entityClusters = []
    const clusterDetails = new Map()
    let clusterCursor = 0
    const CLUSTER_BATCH = 24
    let themeObserver = null
    let mediaQuery = null
    let onMotionChange = null
    let entityController = null
    let focusOpened = false
    let reducedMotion = prefersReducedMotion()
    const usesWebGL = isWebGLAvailable()

    const root = el('div', 'network-explorer')

    const toolbar = el('div', 'network-explorer__toolbar')
    const stats = el('p', 'network-explorer__stats')
    const spacer = el('span', 'network-explorer__spacer')
    toolbar.append(stats, spacer)

    const backButton = el('button', 'network-explorer__button', '← Back to overview')
    backButton.type = 'button'
    backButton.hidden = true
    toolbar.append(backButton)

    const resetButton = el('button', 'network-explorer__button', 'Reset view')
    resetButton.type = 'button'
    resetButton.hidden = true
    toolbar.append(resetButton)

    const loadMoreButton = el('button', 'network-explorer__button', 'Load more rings')
    loadMoreButton.type = 'button'
    loadMoreButton.hidden = true
    toolbar.append(loadMoreButton)

    let searchBar = null

    if (configuration.kind === 'entity-map') {
        searchBar = createSearchBar(toolbar, {
            placeholder: 'Search entities, attributes, models',
            onSubmit: (query) => runSearch(query),
        })
    }

    if (configuration.kind === 'follow-explorer') {
        createPersonOpener(toolbar, {
            placeholder: 'Open a person by id',
            onSubmit: (person) => openFollowPerson(person),
        })
    }

    const badges = el('p', 'network-explorer__badges')
    const status = el('p', 'network-explorer__status', 'Loading overview…')
    status.setAttribute('aria-live', 'polite')

    const insightsPanel = el('div', 'network-explorer__insights')
    insightsPanel.hidden = true

    const cards = el('div', 'network-explorer__cards')
    cards.hidden = configuration.kind === 'entity-map'

    const stage = el('div', 'network-explorer__stage')
    stage.hidden = configuration.kind !== 'entity-map'

    const tooltip = createTooltip(stage)
    const detail = createDetailPanel(stage)

    const legendRow = el('div', 'network-explorer__legend')
    const note = el('p', 'network-explorer__note')

    root.append(toolbar, badges, status, insightsPanel, cards, stage, legendRow, note)

    host.append(root)

    status.textContent = usesWebGL
        ? 'Loading overview…'
        : 'WebGL is unavailable — using the 2D canvas fallback.'

    function renderConfiguration() {
        const { critical, warning } = configuration.thresholds

        badges.textContent = configuration.redactIdentifiers ? 'Client view · identifiers are hidden' : ''
        badges.hidden = !configuration.redactIdentifiers

        legendRow.replaceChildren(
            ...(configuration.kind === 'entity-map'
                ? [
                    legendSwatch('critical', '#ef4444', `≥ ${critical} attributes`),
                    legendSwatch('warning', '#f59e0b', `≥ ${warning} attributes`),
                    legendSwatch('normal', '#3b82f6', 'entity'),
                ]
                : (configuration.kind === 'follow-explorer'
                    ? [
                        legendSwatch('root', '#a855f7', 'ego root'),
                        legendSwatch('mutual', '#22c55e', 'mutual follow'),
                        legendSwatch('outward', '#ef4444', 'follows many, no follow-back'),
                        legendSwatch('other', '#3b82f6', 'person'),
                    ]
                    : (configuration.kind === 'shared-explorer'
                        ? [
                            legendSwatch('repeat', '#22c55e', 'repeat partners'),
                            legendSwatch('solo', '#ef4444', 'only one partner'),
                            legendSwatch('other', '#3b82f6', 'player'),
                        ]
                        : [
                        legendSwatch('root', '#a855f7', 'root'),
                        legendSwatch('self', '#ef4444', 'self-referral'),
                        legendSwatch('entity', '#3b82f6', 'on shared entity'),
                        legendSwatch('other', '#94a3b8', 'user'),
                    ]))),
        )
    }

    function legendSwatch(key, colour, label) {
        const item = document.createElement('span')
        const swatch = document.createElement('span')
        swatch.className = 'network-explorer__swatch'
        swatch.style.background = colour
        swatch.dataset.kind = key
        item.append(swatch, document.createTextNode(label))

        return item
    }

    function setStats(pairs) {
        stats.replaceChildren()

        for (const pair of pairs) {
            const entry = document.createElement('span')
            const strong = el('strong', null, formatCount(pair[1]))
            entry.append(strong, document.createTextNode(` ${pair[0]}`))
            stats.append(entry)
        }
    }

    async function fetchJson(url, signal) {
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

    function ensureRenderer(scene) {
        currentScene = scene

        if (!renderer) {
            const options = {
                container: stage,
                scene,
                isDark: currentlyDark(),
                reducedMotion,
                onHover: handleHover,
                onSelect: handleSelect,
            }

            renderer = usesWebGL ? createWebGLRenderer(options) : createCanvas2DRenderer(options)
            resetButton.hidden = false

            if (!usesWebGL) {
                note.textContent = '3D is unavailable in this browser; showing a 2D projection with the same data.'
            }
        }

        renderer.update(scene)
    }

    function handleHover(node, event) {
        if (!node || !event) {
            tooltip.hide()
            return
        }

        if (configuration.kind === 'entity-map') {
            const meta = node.meta ?? {}
            tooltip.show(
                node.label ?? meta.id ?? 'Entity',
                [
                    `${meta.os ?? 'unknown'} · ${formatCount(meta.attributeCount ?? 0)} attributes`,
                    `Ring #${meta.ringRank ?? '—'}`,
                ],
                event.clientX,
                event.clientY,
            )

            return
        }

        const meta = node.meta ?? {}

        if (configuration.kind === 'shared-explorer') {
            const lines = [
                `${formatCount(meta.sharedCount ?? 0)} matches played · ${formatCount(meta.partnerCount ?? 0)} partners`,
                `${formatCount(meta.repeatPartnerCount ?? 0)} repeat partners`,
            ]

            tooltip.show(node.id, lines, event.clientX, event.clientY)

            return
        }

        if (configuration.kind === 'follow-explorer') {
            const lines = [
                `Hop ${meta.hop ?? 0} · ${formatCount(meta.inDegree ?? 0)} followers · ${formatCount(meta.outDegree ?? 0)} following`,
                `${formatCount(meta.mutualCount ?? 0)} mutual · ${((meta.followBackRate ?? 0) * 100).toFixed(0)}% follow back`,
            ]

            if ((meta.moreIn ?? 0) > 0 || (meta.moreOut ?? 0) > 0) {
                lines.push([
                    (meta.moreIn ?? 0) > 0 ? `+${formatCount(meta.moreIn)} more followers` : null,
                    (meta.moreOut ?? 0) > 0 ? `+${formatCount(meta.moreOut)} more following` : null,
                ].filter(Boolean).join(' · '))
            }

            tooltip.show(node.id, lines, event.clientX, event.clientY)

            return
        }

        const lines = [
            meta.depth === null || meta.depth === undefined ? 'Root user' : `Depth ${meta.depth}`,
            `${formatCount(meta.direct ?? 0)} direct · ${formatCount(meta.downstream ?? 0)} downstream`,
        ]

        if (meta.selfReferral) {
            lines.push('Self-referral')
        }

        if (meta.onSharedEntity) {
            lines.push('On a shared entity')
        }

        tooltip.show(node.id, lines, event.clientX, event.clientY)
    }

    async function handleSelect(node) {
        if (configuration.kind === 'entity-map') {
            await openEntity(node)
            return
        }

        if (configuration.kind === 'follow-explorer') {
            const meta = node.meta ?? {}

            if (meta.id) {
                await openFollowPerson(meta.id)
            }

            return
        }

        if (configuration.kind === 'shared-explorer') {
            const meta = node.meta ?? {}

            detail.open({
                heading: `Player ${meta.id}`,
                rows: [
                    { label: 'Matches played', value: formatCount(meta.sharedCount ?? 0) },
                    { label: 'Distinct partners', value: formatCount(meta.partnerCount ?? 0) },
                    { label: 'Repeat partners', value: formatCount(meta.repeatPartnerCount ?? 0) },
                ],
            })

            return
        }

        const meta = node.meta ?? {}
        detail.open({
            heading: `User ${meta.id}`,
            rows: [
                { label: 'Depth', value: meta.depth === null || meta.depth === undefined ? 'Root' : String(meta.depth) },
                { label: 'Direct referrals', value: formatCount(meta.direct ?? 0) },
                { label: 'Downstream reach', value: formatCount(meta.downstream ?? 0) },
                { label: 'On shared entity', value: meta.onSharedEntity ? 'Yes' : 'No' },
                { label: 'Self-referral', value: meta.selfReferral ? 'Yes' : 'No' },
            ],
        })
    }

    async function openEntity(node) {
        const meta = node.meta ?? {}
        detail.loading(`Entity ${meta.id}`)

        const url = replaceToken(configuration.endpoints.entityAttributes, '__ENTITY__', meta.id)

        if (!url) {
            renderEntityDetail(node, [])
            return
        }

        entityController?.abort()
        entityController = new AbortController()

        try {
            const payload = await fetchJson(url, entityController.signal)
            const entity = payload.entity ?? meta
            renderEntityDetail(
                {
                    meta: {
                        ...meta,
                        id: entity.id ?? meta.id,
                        model: entity.model ?? meta.model,
                        os: entity.os ?? meta.os,
                        attributeCount: entity.attribute_count ?? meta.attributeCount,
                        fingerprint: entity.fingerprint ?? meta.fingerprint,
                    },
                },
                Array.isArray(payload.attributes) ? payload.attributes : [],
            )
        } catch (error) {
            if (error.name === 'AbortError') {
                return
            }

            detail.open({
                heading: `Entity ${meta.id}`,
                rows: [
                    { label: 'Model', value: meta.model || '—' },
                    { label: 'Attributes', value: formatCount(meta.attributeCount ?? 0) },
                ],
                listTitle: 'Attributes',
                items: ['Unable to load attribute list.'],
            })
        }
    }

    function renderEntityDetail(node, attributes) {
        const meta = node.meta ?? {}
        const rows = [
            { label: 'Model', value: meta.model || '—' },
            { label: 'OS', value: meta.os || '—' },
            { label: 'Attributes', value: formatCount(meta.attributeCount ?? attributes.length) },
            { label: 'Ring', value: `#${meta.ringRank ?? '—'}` },
        ]

        if (meta.fingerprint) {
            rows.push({ label: 'Fingerprint', value: meta.fingerprint })
        }

        detail.open({
            heading: meta.model || `Entity ${meta.id}`,
            rows,
            listTitle: 'Attributes',
            items: attributes.length > 0 ? attributes.map(String) : ['No attributes on record.'],
        })
    }

    async function runSearch(query) {
        const url = withQuery(configuration.endpoints.search, 'q', query)

        if (!url) {
            return
        }

        searchBar.setLoading()
        controller?.abort()
        controller = new AbortController()

        try {
            const payload = await fetchJson(url, controller.signal)
            const results = Array.isArray(payload.results) ? payload.results : []

            searchBar.setResults(results, (entry) => {
                searchBar.clearResults()
                handleSearchPick(entry)
            })
        } catch (error) {
            if (error.name !== 'AbortError') {
                searchBar.setResults([], () => {})
                status.textContent = 'Search failed. Please try again.'
            }
        }
    }

    function handleSearchPick(entry) {
        if (entry.type === 'entity') {
            const scene = currentScene
            const node = scene?.nodes?.find((candidate) => candidate.id === entry.id)

            if (node && renderer) {
                renderer.focusNode(entry.id)
                openEntity(node)
                return
            }
        }

        detail.open({
            heading: `${entry.type ?? 'Result'} ${entry.id}`,
            rows: [{ label: 'Type', value: entry.type ?? '—' }],
        })
    }

    function renderOverview() {
        if (!overview) {
            return
        }

        if (configuration.kind === 'shared-explorer') {
            const shared = overview.shared ?? {}
            const totals = shared.totals ?? {}

            setStats([
                ['players', totals.nodes ?? 0],
                ['pairs', totals.pairs ?? 0],
                ['groups', totals.groups ?? 0],
            ])

            renderSharedInsights(insightsPanel, shared.insights, (groupId) => {
                void openSharedGroup({ id: groupId })
            })
            renderSharedGroups(cards, shared.groups, (group) => {
                void openSharedGroup(group)
            })

            cards.hidden = false
            insightsPanel.hidden = false
            stage.hidden = true
            backButton.hidden = true
            resetButton.hidden = true
            loadMoreButton.hidden = true
            status.hidden = true
            note.textContent = 'Opening a group draws the players and the pairs they share. Dot size = matches played; line strength = matches together.'
            entityClusters = []

            return
        }

        if (configuration.kind === 'follow-explorer') {
            const follow = overview.follow ?? {}
            const totals = follow.totals ?? {}

            setStats([
                ['people', totals.people ?? 0],
                ['communities', totals.communities ?? 0],
                ['follows', totals.follows ?? 0],
                ['mutual follows', totals.mutual_follows ?? 0],
            ])

            renderFollowInsights(insightsPanel, follow.insights, (person) => {
                void openFollowPerson(person)
            })

            renderFollowCommunities(cards, follow.communities, (person) => {
                void openFollowPerson(person)
            })

            cards.hidden = false
            stage.hidden = true
            backButton.hidden = true
            resetButton.hidden = true
            loadMoreButton.hidden = true
            status.hidden = true
            note.textContent = 'Opening a person shows their bounded k-hop ego network.'

            return
        }

        if (configuration.kind === 'entity-map') {
            insightsPanel.hidden = true

            const totals = overview.entity_map?.totals ?? {}
            setStats([
                ['clusters', totals.clusters ?? 0],
                ['entities', totals.entities ?? 0],
                ['attributes', totals.attributes ?? 0],
            ])

            entityClusters = Array.isArray(overview.entity_map?.clusters) ? overview.entity_map.clusters : []
            clusterDetails.clear()
            clusterCursor = 0
            loadMoreButton.hidden = true
            stage.hidden = false
            rebuildEntityScene()

            if (entityClusters.length === 0) {
                status.textContent = 'No entity clusters have been imported yet.'
                status.hidden = false
                return
            }

            status.textContent = 'Loading rings…'
            status.hidden = false
            insightsPanel.hidden = true
            void loadClusterBatch()

            return
        }

        const totals = overview.referral?.totals ?? {}
        setStats([
            ['networks', totals.networks ?? 0],
            ['users', totals.users ?? 0],
        ])

        renderInsights(insightsPanel, overview.referral?.insights, (networkId) => {
            const networks = Array.isArray(overview.referral?.networks) ? overview.referral.networks : []
            const match = networks.find((network) => String(network.id) === String(networkId))

            selectNetwork(match ?? { id: networkId })
        })

        renderNetworkCards(cards, overview.referral?.networks ?? [], (network) => {
            selectNetwork(network)
        })
        controller?.abort()
        entityController?.abort()
        cards.hidden = false
        stage.hidden = true
        backButton.hidden = true
        resetButton.hidden = true
        status.hidden = true
    }

    function rebuildEntityScene() {
        const clusters = entityClusters.map((cluster) => {
            const detail = clusterDetails.get(cluster.id)

            return detail
                ? { ...cluster, entities: Array.isArray(detail.entities) ? detail.entities : [], edges: Array.isArray(detail.edges) ? detail.edges : [] }
                : { ...cluster, entities: [], edges: [] }
        })

        const scene = buildEntityScene({ clusters }, configuration.thresholds)
        ensureRenderer(scene)

        const loaded = clusterDetails.size
        status.textContent = loaded < entityClusters.length
            ? `Loaded ${loaded} of ${entityClusters.length} rings…`
            : ''
        status.hidden = loaded >= entityClusters.length && scene.nodes.length !== 0
        loadMoreButton.hidden = clusterCursor >= entityClusters.length
    }

    async function loadClusterBatch() {
        if (destroyed || configuration.kind !== 'entity-map') {
            return
        }

        const batch = entityClusters.slice(clusterCursor, clusterCursor + CLUSTER_BATCH)
        clusterCursor += batch.length

        if (batch.length === 0) {
            loadMoreButton.hidden = true
            return
        }

        loadMoreButton.hidden = true

        await Promise.all(batch.map(async (cluster) => {
            const url = replaceToken(configuration.endpoints.cluster, '__CLUSTER__', cluster.id)

            if (!url) {
                return
            }

            try {
                const payload = await fetchJson(url)
                const detail = payload.cluster

                if (!destroyed && detail && typeof detail === 'object') {
                    clusterDetails.set(cluster.id, detail)
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    console.error('Network explorer cluster failed:', error)
                }
            }
        }))

        if (!destroyed) {
            rebuildEntityScene()
        }
    }

    async function openSharedGroup(group) {
        const url = replaceToken(configuration.endpoints.sharedGroup, '__GROUP__', group.id)

        if (!url) {
            return
        }

        detail.close()
        controller?.abort()
        controller = new AbortController()
        status.hidden = false
        status.textContent = `Loading co-play group ${group.id}…`

        try {
            const payload = await fetchJson(url, controller.signal)
            const scene = buildSharedScene(payload, configuration.thresholds)
            const detailGroup = payload.group ?? group

            cards.hidden = true
            insightsPanel.hidden = true
            stage.hidden = false
            backButton.hidden = false
            ensureRenderer(scene)

            setStats([
                ['players shown', scene.nodes.length],
                ['pairs shown', scene.segments.length],
                ['group size', detailGroup.size ?? scene.nodes.length],
            ])

            const omitted = []

            if ((detailGroup.omitted_nodes ?? 0) > 0) {
                omitted.push(`+${formatCount(detailGroup.omitted_nodes)} players`)
            }

            if ((detailGroup.omitted_edges ?? 0) > 0) {
                omitted.push(`+${formatCount(detailGroup.omitted_edges)} pairs`)
            }

            status.hidden = false
            status.textContent = omitted.length > 0
                ? `Sampled view — ${omitted.join(' · ')} not shown.`
                : ''

            note.textContent = `Group ${detailGroup.id ?? group.id} · ${scene.nodes.length} players · line strength grows with matches played together`
            resetButton.hidden = false
        } catch (error) {
            if (error.name === 'AbortError') {
                return
            }

            status.hidden = false
            status.textContent = 'Unable to load that co-play group.'
        }
    }

    async function openFollowPerson(person) {
        const url = replaceToken(configuration.endpoints.followEgo, '__PERSON__', person)

        if (!url) {
            return
        }

        detail.close()
        controller?.abort()
        controller = new AbortController()
        status.hidden = false
        status.textContent = `Loading the network around ${person}…`

        try {
            const payload = await fetchJson(url, controller.signal)
            const scene = buildFollowScene(payload, configuration.thresholds)
            const ego = payload.ego ?? {}

            cards.hidden = true
            insightsPanel.hidden = true
            stage.hidden = false
            backButton.hidden = false
            ensureRenderer(scene)

            setStats([
                ['people shown', scene.nodes.length],
                ['follows shown', scene.segments.length],
                ['hops', ego.hops ?? 1],
            ])

            const omitted = []

            if ((ego.omitted_nodes ?? 0) > 0) {
                omitted.push(`+${formatCount(ego.omitted_nodes)} people`)
            }

            if ((ego.omitted_edges ?? 0) > 0) {
                omitted.push(`+${formatCount(ego.omitted_edges)} follows`)
            }

            status.hidden = false
            status.textContent = omitted.length > 0
                ? `Sampled view — ${omitted.join(' · ')} not shown.`
                : ''

            note.textContent = `Ego network of ${ego.root ?? person} · arrows point follower → followee · green edges are mutual follows`
            resetButton.hidden = false
        } catch (error) {
            if (error.name === 'AbortError') {
                return
            }

            status.hidden = false
            status.textContent = 'Unable to load that person. Check the id and try again.'
        }
    }

    // Opens the deep-linked network, person or group once, after the first overview load.
    function openFocus() {
        const focus = configuration.focus

        if (!focus || focusOpened) {
            return
        }

        focusOpened = true

        if (configuration.kind === 'referral-explorer') {
            void selectNetwork({ id: focus })
        } else if (configuration.kind === 'follow-explorer') {
            void openFollowPerson(focus)
        } else if (configuration.kind === 'shared-explorer') {
            void openSharedGroup({ id: focus })
        }
    }

    async function loadOverview() {
        if (configuration.kind === 'shared-explorer') {
            const sharedUrl = configuration.endpoints.sharedOverview

            if (!sharedUrl) {
                status.textContent = 'No co-play overview endpoint configured.'
                return
            }

            controller?.abort()
            controller = new AbortController()

            try {
                overview = await fetchJson(sharedUrl, controller.signal)
                status.textContent = ''
                renderOverview()
                openFocus()
            } catch (error) {
                if (error.name === 'AbortError') {
                    return
                }

                status.hidden = false
                status.textContent = 'Unable to load co-play insights.'
            }

            return
        }

        if (configuration.kind === 'follow-explorer') {
            const followUrl = configuration.endpoints.followOverview

            if (!followUrl) {
                status.textContent = 'No following overview endpoint configured.'
                return
            }

            controller?.abort()
            controller = new AbortController()

            try {
                overview = await fetchJson(followUrl, controller.signal)
                status.textContent = ''
                renderOverview()
                openFocus()
            } catch (error) {
                if (error.name === 'AbortError') {
                    return
                }

                status.hidden = false
                status.textContent = 'Unable to load following insights.'
            }

            return
        }

        const url = configuration.endpoints.overview

        if (!url) {
            status.textContent = 'No overview endpoint configured.'
            return
        }

        controller?.abort()
        controller = new AbortController()

        try {
            overview = await fetchJson(url, controller.signal)
            status.textContent = ''
            renderOverview()
            openFocus()
        } catch (error) {
            if (error.name === 'AbortError') {
                return
            }

            status.hidden = false
            status.textContent = 'Unable to load overview data.'
        }
    }

    async function selectNetwork(network) {
        const url = replaceToken(configuration.endpoints.network, '__NETWORK__', network.id)

        if (!url) {
            return
        }

        detail.close()
        controller?.abort()
        controller = new AbortController()
        status.hidden = false
        status.textContent = `Loading network ${network.id}…`

        try {
            const payload = await fetchJson(url, controller.signal)
            const scene = buildReferralScene(payload, configuration.thresholds)

            cards.hidden = true
            insightsPanel.hidden = true
            stage.hidden = false
            backButton.hidden = false
            ensureRenderer(scene)

            const summary = payload.summary ?? network
            setStats([
                ['users', summary.size ?? scene.nodes.length],
                ['max depth', summary.max_depth ?? 0],
                ['max reach', summary.max_tot ?? 0],
            ])
            status.textContent = ''
            status.hidden = true
            note.textContent = `Network ${summary.id} · ${scene.nodes.length} nodes · arrows point referrer → invitee`
        } catch (error) {
            if (error.name === 'AbortError') {
                return
            }

            status.textContent = 'Unable to load that network.'
        }
    }

    function goBack() {
        if (configuration.kind !== 'referral-explorer' && configuration.kind !== 'follow-explorer' && configuration.kind !== 'shared-explorer') {
            return
        }

        cards.hidden = false
        stage.hidden = true
        backButton.hidden = true
        resetButton.hidden = true
        note.textContent = ''
        detail.close()
        renderOverview()
    }

    function resetView() {
        renderer?.resetCamera()
    }

    backButton.addEventListener('click', goBack)
    loadMoreButton.addEventListener('click', () => {
        void loadClusterBatch()
    })
    resetButton.addEventListener('click', resetView)

    const observerCallback = () => {
        if (renderer) {
            renderer.setTheme(currentlyDark())
        }
    }

    themeObserver = new MutationObserver(observerCallback)
    themeObserver.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class', 'data-theme', 'style'],
    })

    if (typeof window.matchMedia === 'function') {
        mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)')
        onMotionChange = (event) => {
            reducedMotion = event.matches
            renderer?.setReducedMotion(reducedMotion)
        }

        if (typeof mediaQuery.addEventListener === 'function') {
            mediaQuery.addEventListener('change', onMotionChange)
        } else if (typeof mediaQuery.addListener === 'function') {
            mediaQuery.addListener(onMotionChange)
        }
    }

    renderConfiguration()
    loadOverview()

    return {
        update(nextProps) {
            const next = normalise(nextProps?.configuration)

            if (JSON.stringify(next) === JSON.stringify(configuration)) {
                return
            }

            configuration = next
            renderConfiguration()
            loadOverview()
        },
        destroy() {
            destroyed = true
            controller?.abort()
            entityController?.abort()
            themeObserver?.disconnect()
            themeObserver = null

            if (mediaQuery && onMotionChange) {
                if (typeof mediaQuery.removeEventListener === 'function') {
                    mediaQuery.removeEventListener('change', onMotionChange)
                } else if (typeof mediaQuery.removeListener === 'function') {
                    mediaQuery.removeListener(onMotionChange)
                }
            }

            mediaQuery = null
            renderer?.dispose()
            renderer = null
            tooltip.hide()
            root.remove()
        },
    }
}
