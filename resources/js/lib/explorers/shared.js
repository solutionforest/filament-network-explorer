import { buildSharedScene } from '../graph-data.js'
import { EDGE_HOT, formatCount, SHARED_COLOURS } from '../layout.js'
import { percent } from '../text.js'

export const sharedExplorer = {
    id: 'shared-explorer',
    overviewEndpoint: 'shared_overview',

    legend({ t }) {
        return [
            { color: SHARED_COLOURS.repeat, label: t('legend.repeat') },
            { color: SHARED_COLOURS.solo, label: t('legend.solo') },
            { color: SHARED_COLOURS.normal, label: t('legend.player') },
            { color: EDGE_HOT, line: true, label: t('legend.stronger') },
        ]
    },

    // Needs `NetworkGraph::nodes()`: without it there is nothing to search by.
    search({ t, client, nodeSearch }) {
        return client || !nodeSearch ? null : { placeholder: t('search.people'), types: ['user'], graph: true, open: 'graph' }
    },

    overview(payload, { t, label, stat }) {
        const { groups = [], insights = {}, totals = {} } = payload.shared ?? {}
        const rules = [{ label: t('insights.min_shared'), value: formatCount(totals.min_shared) }]

        if (totals.window_days) {
            rules.push({ label: t('insights.window'), value: t('stats_inline.days', { count: totals.window_days }) })
        }

        if (insights.device_overlap) {
            rules.push({
                label: t('insights.overlap'),
                value: `${formatCount(insights.device_overlap.count)} (${percent(insights.device_overlap.rate)})`,
            })
        }

        return {
            stats: [stat('stats.players', totals.nodes), stat('stats.pairs', totals.pairs), stat('stats.groups', totals.groups)],
            highlights: [
                {
                    title: t('insights.squads'),
                    rows: (insights.regular_squads ?? []).map((squad) => ({
                        open: squad.id,
                        label: label(squad.members?.[0] ?? squad.id),
                        value: t('stats_inline.squad', { players: squad.size, matches: formatCount(squad.average_weight) }),
                    })),
                },
                {
                    title: t('insights.always_together'),
                    rows: (insights.suspicious_pairs ?? []).map((pair) => ({
                        label: `${label(pair.a)} ↔ ${label(pair.b)}`,
                        value: t('stats_inline.matches', { count: formatCount(pair.weight) }),
                    })),
                },
                {
                    title: t('insights.solo'),
                    rows: (insights.solo_accounts ?? []).map((account) => ({
                        label: `${label(account.id)} → ${label(account.partner)}`,
                        value: t('stats_inline.matches', { count: formatCount(account.shared) }),
                    })),
                },
                { title: t('insights.rules'), rows: rules },
            ],
            heading: t('overview.groups'),
            empty: t('empty.shared'),
            cards: groups.map((group) => ({
                open: group.id,
                title: label(group.id),
                value: t('stats_inline.players', { count: formatCount(group.size) }),
                meta: [
                    t('stats_inline.pairs', { count: formatCount(group.edges) }),
                    t('stats_inline.connected', { rate: percent(group.density) }),
                    t('stats_inline.matches_per_pair', { count: formatCount(group.average_weight) }),
                ],
                members: (group.members ?? []).map((member) => label(member.id)).join(', '),
            })),
        }
    },

    async open(id, ctx) {
        const payload = await ctx.get('shared_group', { __GROUP__: id })
        const group = payload.group ?? {}
        const scene = buildSharedScene(payload, ctx.thresholds)
        const size = group.size ?? scene.nodes.length
        const notShown = []

        if (group.omitted_nodes > 0) {
            notShown.push(ctx.t('status.players', { count: formatCount(group.omitted_nodes) }))
        }

        if (group.omitted_edges > 0) {
            notShown.push(ctx.t('status.pairs', { count: formatCount(group.omitted_edges) }))
        }

        ctx.scene({
            scene,
            title: ctx.label(group.id ?? id),
            stats: [
                ctx.stat('stats.players', size),
                ctx.stat('stats.pairs_shown', scene.segments.length),
                ctx.stat('stats.matches_per_pair', group.average_weight),
            ],
            status: notShown.join(' · '),
        })
    },

    tooltip({ id, meta }, { t, label }) {
        return {
            title: label(id),
            lines: [
                t('stats_inline.matches', { count: formatCount(meta.sharedCount) }),
                t('stats_inline.partners', { count: formatCount(meta.partnerCount) }),
            ],
        }
    },

    select({ id, meta }, { t, label, detail }) {
        detail.open({
            heading: label(id),
            rows: [
                [t('detail.matches'), formatCount(meta.sharedCount)],
                [t('detail.partners'), formatCount(meta.partnerCount)],
                [t('detail.repeat_partners'), formatCount(meta.repeatPartnerCount)],
            ],
        })
    },
}
