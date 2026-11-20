// Network Explorer JS renderer (milestone 3 placeholder).
//
// Filament's HasJsRenderer loads this module and calls the default export with
// `{ host, props, utilities }`. The three.js visualisations replace the DOM
// preview in milestone 4; the data plumbing is already wired here so the
// endpoints, thresholds and client-mode redaction flag can be verified end to
// end.
export default function mount({ host, props }) {
    let configuration = props?.configuration ?? {}
    let controller = null

    const root = document.createElement('div')
    root.className = 'network-explorer'

    const header = document.createElement('div')
    header.className = 'network-explorer__header'

    const title = document.createElement('p')
    title.className = 'network-explorer__title'
    title.textContent = 'Network explorer'

    const badges = document.createElement('p')
    badges.className = 'network-explorer__badges'

    const status = document.createElement('p')
    status.className = 'network-explorer__status'
    status.textContent = 'Loading overview…'

    const body = document.createElement('div')
    body.className = 'network-explorer__body'

    header.append(title, badges)
    root.append(header, status, body)
    host.append(root)

    function renderConfiguration() {
        const mode = configuration.mode ?? 'admin'
        const redacted = configuration.redact_identifiers ? 'identifiers redacted' : 'full identifiers'
        const thresholds = configuration.thresholds ?? {}
        const shared = thresholds.shared_accounts ?? '—'
        const critical = thresholds.critical ?? '—'
        const warning = thresholds.warning ?? '—'

        badges.textContent = `${mode} · ${redacted} · shared ≥ ${shared} · critical ≥ ${critical} · warning ≥ ${warning}`
    }

    function renderOverview(data) {
        body.replaceChildren()

        const card = document.createElement('div')
        card.className = 'network-explorer__card'

        if (configuration.kind === 'referral-explorer') {
            const totals = data.referral?.totals ?? {}
            const networks = data.referral?.networks ?? []
            card.textContent = `${totals.networks ?? networks.length} networks · ${totals.users ?? 0} users`

            const list = document.createElement('ul')
            for (const network of networks.slice(0, 8)) {
                const item = document.createElement('li')
                item.textContent = `Network ${network.id} · ${network.size} users`
                list.append(item)
            }
            body.append(card, list)
        } else {
            const totals = data.device_map?.totals ?? {}
            const clusters = data.device_map?.clusters ?? []
            card.textContent = `${totals.clusters ?? clusters.length} clusters · ${totals.devices ?? 0} devices · ${totals.accounts ?? 0} accounts`

            const list = document.createElement('ul')
            for (const cluster of clusters.slice(0, 8)) {
                const item = document.createElement('li')
                item.textContent = `Ring #${cluster.rank} · ${cluster.device_count} devices · ${cluster.account_count} accounts · ${cluster.severity}`
                list.append(item)
            }
            body.append(card, list)
        }
    }

    async function loadOverview() {
        const endpoint = configuration.endpoints?.overview

        if (!endpoint) {
            status.textContent = 'No overview endpoint configured.'
            return
        }

        controller?.abort()
        controller = new AbortController()

        try {
            const response = await fetch(endpoint, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })

            if (!response.ok) {
                throw new Error(`Overview request failed with ${response.status}`)
            }

            renderOverview(await response.json())
            status.textContent = 'Overview loaded.'
            status.hidden = true
        } catch (error) {
            if (error.name === 'AbortError') {
                return
            }

            status.hidden = false
            status.textContent = 'Unable to load overview data.'
            console.error('Network explorer overview failed:', error)
        }
    }

    function update(nextProps) {
        configuration = nextProps?.configuration ?? {}
        renderConfiguration()
        loadOverview()
    }

    renderConfiguration()
    loadOverview()

    return {
        update,
        destroy() {
            controller?.abort()
            root.remove()
        },
    }
}
