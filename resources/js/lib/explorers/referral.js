import { buildReferralScene } from '../graph-data.js'
import { formatCount, REFERRAL_COLOURS } from '../layout.js'
import { percent } from '../text.js'

export const referralExplorer = {
    id: 'referral-explorer',
    overviewEndpoint: 'overview',

    legend({ t }) {
        return [
            { color: REFERRAL_COLOURS.root, label: t('legend.root') },
            { color: REFERRAL_COLOURS.self, label: t('legend.self') },
            { color: REFERRAL_COLOURS.shared, label: t('legend.on_entity') },
            { color: REFERRAL_COLOURS.normal, label: t('legend.user') },
        ]
    },

    // Needs `NetworkGraph::nodes()`: without it there is nothing to search by.
    search({ t, client, nodeSearch }) {
        return client || !nodeSearch ? null : { placeholder: t('search.people'), types: ['user'], graph: true, open: 'graph' }
    },

    overview(payload, { t, label, stat }) {
        const { networks = [], insights, totals = {} } = payload.referral ?? {}
        const highlights = [
            {
                title: t('insights.top_referrers'),
                rows: (insights?.top_referrers ?? []).map((entry) => ({
                    label: label(entry.id),
                    value: t('stats_inline.direct_downstream', { direct: formatCount(entry.direct), downstream: formatCount(entry.downstream) }),
                })),
            },
            {
                title: t('insights.biggest_networks'),
                rows: (insights?.biggest_networks ?? []).map((entry) => ({
                    open: entry.id,
                    label: label(entry.id),
                    value: t('stats_inline.users', { count: formatCount(entry.size) }),
                })),
            },
            {
                title: t('insights.bursts', { hours: insights?.burst_window_hours ?? 24 }),
                rows: (insights?.bursts ?? []).map((entry) => ({
                    label: label(entry.id),
                    value: t('stats_inline.signups', { count: formatCount(entry.count) }),
                })),
            },
        ]

        const rates = []

        if (insights?.signup_to_referral?.average_seconds) {
            rates.push({ label: t('insights.signup_to_referral'), value: `${(insights.signup_to_referral.average_seconds / 3600).toFixed(1)}h` })
        }

        if (insights?.self_referral) {
            rates.push({ label: t('insights.self_referrals'), value: percent(insights.self_referral.rate, 1) })
        }

        if (insights?.shared_entity) {
            rates.push({ label: t('insights.on_entity'), value: percent(insights.shared_entity.rate, 1) })
        }

        highlights.push({ title: t('insights.rates'), rows: rates })

        return {
            stats: [stat('stats.networks', totals.networks), stat('stats.users', totals.users)],
            highlights,
            heading: t('overview.networks'),
            empty: t('empty.referral'),
            cards: networks.map((network) => ({
                open: network.id,
                title: label(network.id),
                value: t('stats_inline.users', { count: formatCount(network.size) }),
                meta: [
                    t('stats_inline.levels', { count: network.max_depth ?? 0 }),
                    t('stats_inline.reach', { count: formatCount(network.max_tot) }),
                ],
                flags: [
                    network.self_ref && { color: REFERRAL_COLOURS.self, label: t('stats_inline.self', { count: network.self_ref }) },
                    network.on_entity && { color: REFERRAL_COLOURS.shared, label: t('stats_inline.on_entity', { count: network.on_entity }) },
                ].filter(Boolean),
            })),
        }
    },

    async open(id, ctx) {
        const payload = await ctx.get('network', { __NETWORK__: id })
        const summary = payload.summary ?? {}
        const scene = buildReferralScene(payload, ctx.thresholds)
        const size = summary.size ?? scene.nodes.length

        ctx.scene({
            scene,
            title: ctx.label(summary.id ?? id),
            stats: [
                ctx.stat('stats.users', size),
                ctx.stat('stats.max_depth', summary.max_depth),
                ctx.stat('stats.max_reach', summary.max_tot),
            ],
            status: scene.nodes.length < size
                ? ctx.t('status.users', { shown: formatCount(scene.nodes.length), total: formatCount(size) })
                : '',
        })
    },

    tooltip({ id, meta }, { t, label }) {
        const lines = [
            meta.depth ? t('stats_inline.depth', { count: meta.depth }) : t('legend.root'),
            t('stats_inline.direct_downstream', { direct: formatCount(meta.direct), downstream: formatCount(meta.downstream) }),
        ]

        if (meta.selfReason) {
            lines.push(meta.selfReason)
        } else if (meta.selfReferral) {
            lines.push(t('legend.self'))
        }

        if (meta.onSharedEntity) {
            lines.push(t('legend.on_entity'))
        }

        return { title: label(id), lines }
    },

    select({ id, meta }, { t, label, detail }) {
        detail.open({
            heading: label(id),
            rows: [
                [t('detail.depth'), String(meta.depth ?? 0)],
                [t('detail.direct'), formatCount(meta.direct)],
                [t('detail.downstream'), formatCount(meta.downstream)],
                [t('detail.on_entity'), t(meta.onSharedEntity ? 'yes' : 'no')],
                [t('detail.self'), meta.selfReason || t(meta.selfReferral ? 'yes' : 'no')],
            ],
        })
    },
}
