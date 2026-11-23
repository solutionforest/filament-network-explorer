import { buildEntityScene } from '../graph-data.js'
import { formatCount, SEVERITY_COLOURS } from '../layout.js'

const BATCH = 24

export const entityMap = {
    id: 'entity-map',

    legend({ t, thresholds }) {
        return [
            { color: SEVERITY_COLOURS.critical, label: t('legend.critical', { critical: thresholds.critical }) },
            { color: SEVERITY_COLOURS.warning, label: t('legend.warning', { warning: thresholds.warning, critical: thresholds.critical - 1 }) },
            { color: SEVERITY_COLOURS.normal, label: t('legend.normal', { warning: thresholds.warning }) },
        ]
    },

    search({ t, client }) {
        return { placeholder: t(client ? 'search.entities_client' : 'search.entities') }
    },

    // The map has no card overview: it draws the groups straight away, in batches.
    // A focus id draws that one ring, including a device that shares no accounts.
    async start(ctx) {
        if (ctx.focus) {
            const payload = await ctx.get('cluster', { __CLUSTER__: ctx.focus })
            const cluster = payload.cluster

            if (!cluster) {
                ctx.empty({ stats: [], message: ctx.t('empty.entity_map') })

                return
            }

            ctx.scene({
                scene: buildEntityScene({ clusters: [cluster] }, ctx.thresholds),
                title: cluster.entities?.[0]?.model || ctx.label(cluster.id),
                stats: [
                    ctx.stat('stats.entities', cluster.entity_count),
                    ctx.stat('stats.attributes', cluster.attribute_count),
                ],
            })

            return
        }

        const payload = await ctx.get('overview')
        const { clusters = [], totals = {} } = payload.entity_map ?? {}
        const loaded = new Map()

        const stats = [
            ctx.stat('stats.groups', totals.clusters),
            ctx.stat('stats.entities', totals.entities),
            ctx.stat('stats.attributes', totals.attributes),
        ]

        if (clusters.length === 0) {
            ctx.empty({ stats, message: ctx.t('empty.entity_map') })

            return
        }

        async function loadMore() {
            const batch = clusters.filter((cluster) => !loaded.has(cluster.id)).slice(0, BATCH)
            ctx.busy()

            const results = await Promise.allSettled(
                batch.map(async (cluster) => {
                    const detail = await ctx.get('cluster', { __CLUSTER__: cluster.id })
                    loaded.set(cluster.id, detail.cluster)
                }),
            )

            if (ctx.stale()) {
                return
            }

            if (loaded.size === 0) {
                throw results.find((result) => result.status === 'rejected').reason
            }

            // Only groups that have loaded are drawn, so no ring is ever empty.
            const drawn = clusters
                .filter((cluster) => loaded.has(cluster.id))
                .map((cluster) => ({ ...cluster, ...loaded.get(cluster.id) }))
            const remaining = clusters.length - loaded.size

            ctx.scene({
                scene: buildEntityScene({ clusters: drawn }, ctx.thresholds),
                stats,
                status: remaining > 0 ? ctx.t('status.groups', { shown: loaded.size, total: clusters.length }) : '',
                more: remaining > 0
                    ? { label: ctx.t('actions.more_groups', { count: Math.min(BATCH, remaining) }), run: loadMore }
                    : null,
            })
        }

        await loadMore()
    },

    tooltip({ label, meta }, { t }) {
        return {
            title: label,
            lines: [
                [meta.os, t('stats_inline.attributes', { count: formatCount(meta.attributeCount) })].filter(Boolean).join(' · '),
                t('detail.group_number', { number: meta.ringRank }),
            ],
        }
    },

    async select(node, ctx) {
        const meta = node.meta ?? {}
        ctx.detail.loading(meta.model || ctx.label(node.id))

        // A search hit may be in a group that is not drawn, so always fetch.
        const payload = await ctx.getDetail('entity_attributes', { __ENTITY__: node.id })
        const entity = payload.entity ?? {}
        const attributes = payload.attributes ?? []
        const rows = [
            [ctx.t('detail.id'), ctx.label(node.id)],
            [ctx.t('detail.model'), entity.model || '—'],
            [ctx.t('detail.os'), entity.os || '—'],
            [ctx.t('detail.attributes'), formatCount(entity.attribute_count ?? attributes.length)],
        ]

        if (meta.ringRank) {
            rows.push([ctx.t('detail.group'), `#${meta.ringRank}`])
        }

        if (entity.fingerprint) {
            rows.push([ctx.t('detail.fingerprint'), entity.fingerprint])
        }

        ctx.detail.open({
            heading: entity.model || ctx.label(node.id),
            rows,
            listTitle: ctx.t('detail.attributes'),
            items: attributes.map((id) => ctx.label(id)),
        })
    },
}
