// Small DOM helpers, the injected stylesheet, and the shared UI chrome
// (tooltip, detail drawer/bottom sheet, search, network cards). No framework
// dependency; everything is plain DOM.

const STYLE_ID = 'network-explorer-styles'

export const STYLES = `
.network-explorer {
    --ne-bg: #eef1f6;
    --ne-panel: #ffffff;
    --ne-text: #0f172a;
    --ne-muted: #5b6b82;
    --ne-border: rgba(15, 23, 42, 0.14);
    --ne-accent: #2563eb;
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
    width: 100%;
    color: var(--ne-text);
    font-size: 0.875rem;
}
.dark .network-explorer {
    --ne-bg: #0b1220;
    --ne-panel: #111a2b;
    --ne-text: #e2e8f0;
    --ne-muted: #94a3b8;
    --ne-border: rgba(148, 163, 184, 0.24);
    --ne-accent: #60a5fa;
}
.network-explorer__toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.6rem;
}
.network-explorer__stats {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem 0.9rem;
    color: var(--ne-muted);
    margin: 0;
}
.network-explorer__stats strong { color: var(--ne-text); }
.network-explorer__badges {
    color: var(--ne-muted);
    margin: 0;
    font-size: 0.78rem;
}
.network-explorer__status { margin: 0; color: var(--ne-muted); }
.network-explorer__spacer { flex: 1 1 auto; }
.network-explorer__button,
.network-explorer__search-input,
.network-explorer__search-button {
    min-height: 44px;
    border-radius: 0.55rem;
    border: 1px solid var(--ne-border);
    background: var(--ne-panel);
    color: var(--ne-text);
    font: inherit;
    padding: 0 0.85rem;
    cursor: pointer;
}
.network-explorer__search { display: flex; gap: 0.4rem; }
.network-explorer__search-input { min-width: 12rem; cursor: text; }
.network-explorer__search-button:hover,
.network-explorer__button:hover { border-color: var(--ne-accent); }
.network-explorer__search-results {
    position: absolute;
    z-index: 5;
    margin-top: 0.25rem;
    min-width: 16rem;
    max-height: 16rem;
    overflow: auto;
    border: 1px solid var(--ne-border);
    border-radius: 0.6rem;
    background: var(--ne-panel);
    box-shadow: 0 12px 30px rgba(15, 23, 42, 0.18);
}
.network-explorer__search-results:empty { display: none; }
.network-explorer__search-result {
    display: block;
    width: 100%;
    min-height: 44px;
    padding: 0.5rem 0.75rem;
    text-align: left;
    background: transparent;
    border: 0;
    color: var(--ne-text);
    font: inherit;
    cursor: pointer;
}
.network-explorer__search-result:hover { background: rgba(37, 99, 235, 0.12); }
.network-explorer__search-result small { color: var(--ne-muted); }
.network-explorer__stage {
    position: relative;
    width: 100%;
    height: clamp(320px, 72vh, 900px);
    border-radius: 0.75rem;
    overflow: hidden;
    background: var(--ne-bg);
    border: 1px solid var(--ne-border);
    touch-action: none;
}
.network-explorer__canvas { display: block; width: 100%; height: 100%; }
.network-explorer__tooltip {
    position: absolute;
    z-index: 6;
    max-width: 16rem;
    padding: 0.45rem 0.6rem;
    border-radius: 0.5rem;
    background: rgba(15, 23, 42, 0.92);
    color: #f8fafc;
    font-size: 0.78rem;
    line-height: 1.35;
    pointer-events: none;
    transform: translate(12px, 12px);
}
.dark .network-explorer__tooltip { background: rgba(2, 6, 23, 0.95); }
.network-explorer__tooltip strong { display: block; margin-bottom: 0.15rem; }
.network-explorer__panel {
    position: absolute;
    z-index: 7;
    top: 0;
    right: 0;
    bottom: 0;
    width: min(360px, 86%);
    display: flex;
    flex-direction: column;
    background: var(--ne-panel);
    border-left: 1px solid var(--ne-border);
    box-shadow: -18px 0 40px rgba(15, 23, 42, 0.16);
}
.network-explorer__panel[hidden] { display: none; }
.network-explorer__panel-header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.65rem 0.75rem;
    border-bottom: 1px solid var(--ne-border);
}
.network-explorer__panel-title { margin: 0; font-size: 0.95rem; font-weight: 600; }
.network-explorer__close {
    margin-left: auto;
    min-width: 44px;
    min-height: 44px;
    border-radius: 0.5rem;
    border: 1px solid var(--ne-border);
    background: transparent;
    color: var(--ne-text);
    font-size: 1.2rem;
    cursor: pointer;
}
.network-explorer__panel-body { padding: 0.75rem; overflow: auto; }
.network-explorer__rows { display: grid; grid-template-columns: auto 1fr; gap: 0.35rem 0.75rem; margin: 0 0 0.75rem; }
.network-explorer__rows dt { color: var(--ne-muted); }
.network-explorer__rows dd { margin: 0; word-break: break-word; }
.network-explorer__list-title { margin: 0.75rem 0 0.4rem; font-weight: 600; }
.network-explorer__chips { display: flex; flex-wrap: wrap; gap: 0.35rem; margin: 0; padding: 0; list-style: none; }
.network-explorer__chip {
    padding: 0.2rem 0.5rem;
    border-radius: 999px;
    background: rgba(37, 99, 235, 0.14);
    color: var(--ne-text);
    font-size: 0.76rem;
}
.network-explorer__insights {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 0.6rem;
}
.network-explorer__insights[hidden] { display: none; }
.network-explorer__insight {
    padding: 0.55rem 0.7rem;
    border-radius: 0.6rem;
    border: 1px solid var(--ne-border);
    background: var(--ne-panel);
}
.network-explorer__insight-title { margin: 0 0 0.35rem; font-size: 0.82rem; font-weight: 600; }
.network-explorer__insights .network-explorer__chips { margin: 0; }
.network-explorer__insights .network-explorer__chip { background: rgba(148, 163, 184, 0.16); }
.network-explorer__insight-link {
    border: 0;
    background: transparent;
    color: var(--ne-accent);
    font: inherit;
    padding: 0;
    cursor: pointer;
    text-align: left;
}
.network-explorer__cards {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 0.6rem;
    max-height: clamp(240px, 60vh, 640px);
    overflow: auto;
    padding-bottom: 0.25rem;
}
.network-explorer__card {
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
    min-height: 44px;
    text-align: left;
    padding: 0.65rem 0.75rem;
    border-radius: 0.6rem;
    border: 1px solid var(--ne-border);
    background: var(--ne-panel);
    color: var(--ne-text);
    font: inherit;
    cursor: pointer;
}
.network-explorer__card:hover { border-color: var(--ne-accent); }
.network-explorer__card-title { display: flex; justify-content: space-between; align-items: baseline; gap: 0.5rem; font-weight: 600; }
.network-explorer__card-title > :first-child { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.network-explorer__card-title > :last-child { flex-shrink: 0; white-space: nowrap; color: var(--ne-muted); font-weight: 500; }
.network-explorer__card-meta { display: flex; flex-wrap: wrap; gap: 0.3rem 0.6rem; color: var(--ne-muted); font-size: 0.76rem; margin-top: 0.25rem; }
.network-explorer__card-members { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-top: 0.45rem; }
.network-explorer__card-members .network-explorer__insight-link { min-height: 32px; padding: 0.2rem 0.55rem; border: 1px solid var(--ne-border); border-radius: 999px; background: var(--ne-panel); color: var(--ne-text); font: inherit; cursor: pointer; }
.network-explorer__card-members .network-explorer__insight-link:hover { border-color: var(--ne-accent); }
.network-explorer__swatch { display: inline-block; width: 0.65rem; height: 0.65rem; border-radius: 999px; margin-right: 0.3rem; vertical-align: middle; }
.network-explorer__legend { display: flex; flex-wrap: wrap; gap: 0.4rem 1rem; color: var(--ne-muted); font-size: 0.76rem; }
.network-explorer__note { color: var(--ne-muted); font-size: 0.78rem; margin: 0; }
@media (max-width: 768px) {
    .network-explorer__stage { height: 60vh; }
    .network-explorer__panel {
        top: auto;
        left: 0;
        width: 100%;
        max-height: 55%;
        border-left: 0;
        border-top: 1px solid var(--ne-border);
        border-radius: 0.75rem 0.75rem 0 0;
    }
    .network-explorer__search-input { min-width: 0; flex: 1 1 auto; }
}
@media (prefers-reduced-motion: reduce) {
    .network-explorer * { scroll-behavior: auto; }
}
`

export function injectStyles() {
    if (typeof document === 'undefined' || document.getElementById(STYLE_ID)) {
        return
    }

    const style = document.createElement('style')
    style.id = STYLE_ID
    style.textContent = STYLES
    document.head.append(style)
}

export function el(tag, className, text) {
    const node = document.createElement(tag)

    if (className) {
        node.className = className
    }

    if (text !== undefined && text !== null) {
        node.textContent = String(text)
    }

    return node
}

export function createTooltip(stage) {
    const node = el('div', 'network-explorer__tooltip')
    node.hidden = true
    stage.append(node)

    return {
        show(title, lines, clientX, clientY) {
            node.replaceChildren()

            const heading = el('strong', null, title)
            node.append(heading)

            for (const line of lines ?? []) {
                node.append(el('div', null, line))
            }

            const rect = stage.getBoundingClientRect()
            node.hidden = false

            const preferRight = clientX - rect.left < rect.width * 0.6
            let left = preferRight ? clientX - rect.left : clientX - rect.left - node.offsetWidth - 24
            let top = clientY - rect.top

            left = Math.max(6, Math.min(rect.width - node.offsetWidth - 6, left))
            top = Math.max(6, Math.min(rect.height - node.offsetHeight - 6, top))

            node.style.left = `${left}px`
            node.style.top = `${top}px`
        },
        hide() {
            node.hidden = true
        },
    }
}

export function createDetailPanel(stage) {
    const panel = el('aside', 'network-explorer__panel')
    panel.hidden = true

    const header = el('div', 'network-explorer__panel-header')
    const title = el('h3', 'network-explorer__panel-title', 'Details')
    const close = el('button', 'network-explorer__close', '×')
    close.type = 'button'
    close.setAttribute('aria-label', 'Close details')

    const body = el('div', 'network-explorer__panel-body')

    header.append(title, close)
    panel.append(header, body)
    stage.append(panel)

    close.addEventListener('click', () => {
        panel.hidden = true
    })

    return {
        get element() {
            return panel
        },
        open({ heading, rows = [], listTitle = null, items = [], image = null }) {
            title.textContent = heading ?? 'Details'
            body.replaceChildren()

            if (rows.length > 0) {
                const list = el('dl', 'network-explorer__rows')

                for (const row of rows) {
                    list.append(el('dt', null, row.label), el('dd', null, row.value))
                }

                body.append(list)
            }

            if (items.length > 0) {
                if (listTitle) {
                    body.append(el('p', 'network-explorer__list-title', listTitle))
                }

                const chips = el('ul', 'network-explorer__chips')
                for (const item of items) {
                    chips.append(el('li', 'network-explorer__chip', item))
                }
                body.append(chips)
            }

            if (image) {
                body.append(image)
            }

            panel.hidden = false
        },
        loading(heading) {
            title.textContent = heading ?? 'Details'
            body.replaceChildren(el('p', 'network-explorer__note', 'Loading…'))
            panel.hidden = false
        },
        close() {
            panel.hidden = true
        },
    }
}

export function createSearchBar(container, { placeholder = 'Search', onSubmit }) {
    const wrapper = el('div', 'network-explorer__search')
    const input = el('input', 'network-explorer__search-input')
    input.type = 'search'
    input.placeholder = placeholder
    input.setAttribute('aria-label', placeholder)

    const button = el('button', 'network-explorer__search-button', 'Search')
    button.type = 'button'

    const results = el('div', 'network-explorer__search-results')

    wrapper.append(input, button, results)
    container.append(wrapper)

    const submit = () => {
        const query = input.value.trim()

        if (query !== '') {
            onSubmit(query)
        }
    }

    button.addEventListener('click', submit)
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault()
            submit()
        }
    })

    return {
        get element() {
            return wrapper
        },
        get results() {
            return results
        },
        setLoading() {
            results.replaceChildren(el('p', 'network-explorer__note', 'Searching…'))
        },
        setResults(entries, onPick) {
            results.replaceChildren()

            if (entries.length === 0) {
                results.append(el('p', 'network-explorer__note', 'No matches.'))
                return
            }

            for (const entry of entries) {
                const item = el('button', 'network-explorer__search-result')
                item.type = 'button'
                item.append(el('span', null, entry.label ?? entry.id))
                item.append(el('small', null, ` ${entry.type ?? ''}`))
                item.addEventListener('click', () => onPick(entry))
                results.append(item)
            }
        },
        clearResults() {
            results.replaceChildren()
        },
        value() {
            return input.value
        },
    }
}

export function renderInsights(container, insights, onSelectNetwork) {
    container.replaceChildren()

    if (!insights || typeof insights !== 'object') {
        container.hidden = true
        return
    }

    const sections = []
    const number = (value) => Number(value ?? 0)
    const percent = (value) => `${(number(value) * 100).toFixed(1)}%`

    const section = (title, items, interactive) => {
        if (items.length === 0) {
            return
        }

        const wrapper = el('div', 'network-explorer__insight')
        wrapper.append(el('h3', 'network-explorer__insight-title', title))

        const list = el('ul', 'network-explorer__chips')

        for (const item of items) {
            const chip = el('li', 'network-explorer__chip')

            if (interactive) {
                const button = el('button', 'network-explorer__insight-link', item.label)
                button.type = 'button'
                button.addEventListener('click', () => onSelectNetwork(item.id))
                chip.append(button)
            } else {
                chip.textContent = item.label
            }

            list.append(chip)
        }

        wrapper.append(list)
        sections.push(wrapper)
    }

    const referrers = Array.isArray(insights.top_referrers) ? insights.top_referrers : []
    section('Top referrers', referrers.slice(0, 5).map((entry) => ({
        label: `${entry.id} · ${number(entry.direct)} direct · ${number(entry.downstream)} downstream`,
    })))

    const networks = Array.isArray(insights.biggest_networks) ? insights.biggest_networks : []
    section('Biggest networks', networks.slice(0, 5).map((entry) => ({
        id: entry.id,
        label: `Network ${entry.id} · ${number(entry.size)} people`,
    })), typeof onSelectNetwork === 'function')

    const bursts = Array.isArray(insights.bursts) ? insights.bursts : []
    section(`Referral bursts (${number(insights.burst_window_hours)}h)`, bursts.slice(0, 5).map((entry) => ({
        label: `${entry.id} · ${number(entry.count)} signups`,
    })))

    const rates = []

    if (insights.signup_to_referral) {
        const seconds = number(insights.signup_to_referral.average_seconds)
        rates.push({ label: `Average signup to referral: ${(seconds / 3600).toFixed(1)}h` })
    }

    if (insights.self_referral) {
        rates.push({ label: `Self-referrals: ${number(insights.self_referral.count)} (${percent(insights.self_referral.rate)})` })
    }

    if (insights.shared_entity) {
        rates.push({ label: `On shared details: ${number(insights.shared_entity.count)} (${percent(insights.shared_entity.rate)})` })
    }

    section('Rates', rates)

    if (sections.length === 0) {
        container.hidden = true
        return
    }

    container.append(...sections)
    container.hidden = false
}

export function renderNetworkCards(container, networks, onSelect) {
    container.replaceChildren()

    if (networks.length === 0) {
        container.append(el('p', 'network-explorer__note', 'No referral networks found.'))
        return
    }

    for (const network of networks) {
        const card = el('button', 'network-explorer__card')
        card.type = 'button'

        const top = el('span', 'network-explorer__card-title')
        top.append(el('span', null, String(network.id)))
        top.append(el('span', null, `${network.size ?? 0} users`))
        top.firstChild.title = top.firstChild.textContent

        const meta = el('span', 'network-explorer__card-meta')
        meta.append(el('span', null, `Max depth ${network.max_depth ?? 0}`))
        meta.append(el('span', null, `Max reach ${network.max_tot ?? 0}`))

        if (network.self_ref) {
            const badge = el('span', null)
            const swatch = el('span', 'network-explorer__swatch')
            swatch.style.background = '#ef4444'
            badge.append(swatch, document.createTextNode(`${network.self_ref} self-referrals`))
            meta.append(badge)
        }

        if (network.on_entity) {
            const badge = el('span', null)
            const swatch = el('span', 'network-explorer__swatch')
            swatch.style.background = '#3b82f6'
            badge.append(swatch, document.createTextNode(`${network.on_entity} on entities`))
            meta.append(badge)
        }

        card.append(top, meta)
        card.addEventListener('click', () => onSelect(network))
        container.append(card)
    }
}

export function legend(entries) {
    const row = el('div', 'network-explorer__legend')

    for (const entry of entries) {
        const item = el('span')
        const swatch = el('span', 'network-explorer__swatch')
        swatch.style.background = entry.color
        item.append(swatch, document.createTextNode(entry.label))
        row.append(item)
    }

    return row
}

export function renderFollowInsights(container, insights, onSelectPerson) {
    container.replaceChildren()

    if (!insights || typeof insights !== 'object') {
        container.hidden = true
        return
    }

    const number = (value) => Number(value ?? 0)
    const percent = (value) => `${(number(value) * 100).toFixed(1)}%`
    const sections = []

    const section = (title, items) => {
        if (items.length === 0) {
            return
        }

        const wrapper = el('div', 'network-explorer__insight')
        wrapper.append(el('h3', 'network-explorer__insight-title', title))

        const list = el('ul', 'network-explorer__chips')

        for (const item of items) {
            const chip = el('li', 'network-explorer__chip')

            if (item.id && typeof onSelectPerson === 'function') {
                const button = el('button', 'network-explorer__insight-link', item.label)
                button.type = 'button'
                button.addEventListener('click', () => onSelectPerson(item.id))
                chip.append(button)
            } else {
                chip.textContent = item.label
            }

            list.append(chip)
        }

        wrapper.append(list)
        sections.push(wrapper)
    }

    const mostFollowed = Array.isArray(insights.most_followed) ? insights.most_followed : []
    section('Most followed', mostFollowed.slice(0, 5).map((entry) => ({
        id: entry.id,
        label: `${entry.id} · ${number(entry.count)} followers`,
    })))

    const growing = Array.isArray(insights.fastest_growing) ? insights.fastest_growing : []
    section(`Fastest growing (${number(insights.growth_window_days)} days)`, growing.slice(0, 5).map((entry) => ({
        id: entry.id,
        label: `${entry.id} · +${number(entry.gained)} new followers`,
    })))

    const spam = Array.isArray(insights.spam_like) ? insights.spam_like : []
    section('Follows many, few follow back', spam.slice(0, 5).map((entry) => ({
        id: entry.id,
        label: `${entry.id} · follows ${number(entry.following)} · ${percent(entry.follow_back_rate)} follow back`,
    })))

    const rings = Array.isArray(insights.follow_rings) ? insights.follow_rings : []

    if (rings.length > 0) {
        const wrapper = el('div', 'network-explorer__insight')
        wrapper.append(el('h3', 'network-explorer__insight-title', 'Tight follow rings'))

        for (const ring of rings.slice(0, 3)) {
            const row = el('p', 'network-explorer__note', `${number(ring.size)} accounts, all follow each other:`)
            const list = el('ul', 'network-explorer__chips')
            const members = Array.isArray(ring.members) ? ring.members : []

            for (const member of members) {
                const chip = el('li', 'network-explorer__chip')
                const button = el('button', 'network-explorer__insight-link', member)
                button.type = 'button'

                if (typeof onSelectPerson === 'function') {
                    button.addEventListener('click', () => onSelectPerson(member))
                }

                chip.append(button)
                list.append(chip)
            }

            wrapper.append(row, list)
        }

        sections.push(wrapper)
    }

    const totals = insights.totals ?? {}
    const rates = [
        { label: `Mutual follows: ${number(totals.mutual_edges)} (${percent(totals.mutual_rate)})` },
        { label: `People: ${number(totals.nodes)} · follows: ${number(totals.edges)}` },
        { label: `Communities: ${number(totals.communities)}` },
    ]
    section('Rates', rates)

    if (sections.length === 0) {
        container.hidden = true
        return
    }

    container.append(...sections)
    container.hidden = false
}

export function renderFollowCommunities(container, communities, onSelectPerson) {
    container.replaceChildren()

    if (!Array.isArray(communities) || communities.length === 0) {
        container.append(el('p', 'network-explorer__note', 'No follow communities found. Run a rebuild first.'))
        return
    }

    const number = (value) => Number(value ?? 0)

    for (const community of communities) {
        const card = el('div', 'network-explorer__card')
        const top = el('span', 'network-explorer__card-title')
        top.append(el('span', null, String(community.id)))
        top.append(el('span', null, `${number(community.size)} people`))
        top.firstChild.title = top.firstChild.textContent

        const meta = el('span', 'network-explorer__card-meta')
        meta.append(el('span', null, `${number(community.edges)} follows`))
        meta.append(el('span', null, `${number(community.mutual)} mutual`))
        meta.append(el('span', null, `density ${(number(community.density) * 100).toFixed(0)}%`))

        const members = el('span', 'network-explorer__card-members')
        const list = Array.isArray(community.members) ? community.members : []

        for (const member of list) {
            const button = el('button', 'network-explorer__insight-link', member.id)
            button.type = 'button'
            button.title = `${number(member.in)} followers · ${number(member.out)} following`

            if (typeof onSelectPerson === 'function') {
                button.addEventListener('click', () => onSelectPerson(member.id))
            }

            members.append(button)
        }

        card.append(top, meta, members)
        container.append(card)
    }
}


export function renderSharedInsights(container, insights, onSelectGroup) {
    container.replaceChildren()

    if (!insights || typeof insights !== 'object') {
        container.hidden = true
        return
    }

    const number = (value) => Number(value ?? 0)
    const percent = (value) => `${(number(value) * 100).toFixed(1)}%`
    const sections = []

    const section = (title, items) => {
        if (items.length === 0) {
            return
        }

        const wrapper = el('div', 'network-explorer__insight')
        wrapper.append(el('h3', 'network-explorer__insight-title', title))

        const list = el('ul', 'network-explorer__chips')

        for (const item of items) {
            const chip = el('li', 'network-explorer__chip')

            if (item.id && typeof onSelectGroup === 'function') {
                const button = el('button', 'network-explorer__insight-link', item.label)
                button.type = 'button'
                button.addEventListener('click', () => onSelectGroup(item.id))
                chip.append(button)
            } else {
                chip.textContent = item.label
            }

            list.append(chip)
        }

        wrapper.append(list)
        sections.push(wrapper)
    }

    const squads = Array.isArray(insights.regular_squads) ? insights.regular_squads : []
    section('Regular squads', squads.slice(0, 5).map((entry) => ({
        id: entry.id,
        label: `${number(entry.size)} players · ${percent(entry.density)} connected · ${number(entry.average_weight)} matches each`,
    })))

    const pairs = Array.isArray(insights.suspicious_pairs) ? insights.suspicious_pairs : []
    section('Always together', pairs.slice(0, 5).map((entry) => ({
        label: `${entry.a} ↔ ${entry.b} · ${number(entry.weight)} matches · ${number(entry.partners_a)}/${number(entry.partners_b)} partners`,
    })))

    const solo = Array.isArray(insights.solo_accounts) ? insights.solo_accounts : []
    section('Only play with one account', solo.slice(0, 5).map((entry) => ({
        label: `${entry.id} · only with ${entry.partner} (${number(entry.shared)} matches)`,
    })))

    const rates = []
    const totals = insights.totals ?? {}
    rates.push({ label: `Players: ${number(totals.nodes)} · pairs: ${number(totals.pairs)} · groups: ${number(totals.groups)}` })
    rates.push({ label: `At least ${number(totals.min_shared)} shared ${number(totals.min_shared) === 1 ? 'match' : 'matches'} per pair` })

    if (totals.window_days) {
        rates.push({ label: `Window: last ${number(totals.window_days)} days` })
    }

    if (insights.device_overlap) {
        rates.push({
            label: `Also on a shared device: ${number(insights.device_overlap.count)} (${percent(insights.device_overlap.rate)})${insights.overlap_graph ? ` · ${insights.overlap_graph}` : ''}`,
        })
    }

    section('Summary', rates)

    if (sections.length === 0) {
        container.hidden = true
        return
    }

    container.append(...sections)
    container.hidden = false
}

export function renderSharedGroups(container, groups, onSelect) {
    container.replaceChildren()

    if (!Array.isArray(groups) || groups.length === 0) {
        container.append(el('p', 'network-explorer__note', 'No co-play groups found. Run a rebuild first.'))
        return
    }

    const number = (value) => Number(value ?? 0)

    for (const group of groups) {
        const card = el('button', 'network-explorer__card')
        card.type = 'button'

        const top = el('span', 'network-explorer__card-title')
        top.append(el('span', null, String(group.id)))
        top.append(el('span', null, `${number(group.size)} players`))
        top.firstChild.title = top.firstChild.textContent

        const meta = el('span', 'network-explorer__card-meta')
        meta.append(el('span', null, `${number(group.edges)} pairs`))
        meta.append(el('span', null, `density ${(number(group.density) * 100).toFixed(0)}%`))
        meta.append(el('span', null, `${number(group.average_weight)} matches per pair`))

        const members = el('span', 'network-explorer__card-members')
        const list = Array.isArray(group.members) ? group.members : []

        for (const member of list) {
            const chip = el('span', 'network-explorer__insight-link', String(member.id))
            chip.title = `${number(member.shared)} matches · ${number(member.partners)} partners`
            members.append(chip)
        }

        card.append(top, meta, members)
        card.addEventListener('click', () => onSelect(group))
        container.append(card)
    }
}

export function createPersonOpener(container, { placeholder = 'Open a person', onSubmit }) {
    const wrapper = el('div', 'network-explorer__search')
    const input = el('input', 'network-explorer__search-input')
    input.type = 'search'
    input.placeholder = placeholder
    input.setAttribute('aria-label', placeholder)

    const button = el('button', 'network-explorer__search-button', 'Open')
    button.type = 'button'

    const submit = () => {
        const value = input.value.trim()

        if (value !== '') {
            onSubmit(value)
        }
    }

    button.addEventListener('click', submit)
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault()
            submit()
        }
    })

    wrapper.append(input, button)
    container.append(wrapper)

    return {
        get element() {
            return wrapper
        },
        value() {
            return input.value
        },
    }
}
