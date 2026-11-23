import { buildFollowScene } from '../graph-data.js'
import { FOLLOW_COLOURS, formatCount } from '../layout.js'
import { percent } from '../text.js'

export const followExplorer = {
    id: 'follow-explorer',
    overviewEndpoint: 'follow_overview',

    legend({ t }) {
        return [
            { color: FOLLOW_COLOURS.root, label: t('legend.selected') },
            { color: FOLLOW_COLOURS.mutual, label: t('legend.mutual') },
            { color: FOLLOW_COLOURS.outward, label: t('legend.outward') },
            { color: FOLLOW_COLOURS.normal, label: t('legend.person') },
        ]
    },

    // A client panel only has handles, so there is no id to type there.
    // Only when there is no name search, which also matches ids.
    opener({ t, client, nodeSearch }) {
        return client || nodeSearch ? null : { placeholder: t('search.person'), button: t('actions.open') }
    },

    // Needs `NetworkGraph::nodes()`: without it there is nothing to search by.
    search({ t, client, nodeSearch }) {
        return client || !nodeSearch ? null : { placeholder: t('search.people'), types: ['user'], graph: true, open: 'graph' }
    },

    overview(payload, { t, label, stat }) {
        const { communities = [], insights = {}, totals = {} } = payload.follow ?? {}

        return {
            stats: [
                stat('stats.people', totals.people),
                stat('stats.communities', totals.communities),
                stat('stats.follows', totals.follows),
                stat('stats.mutual_follows', totals.mutual_follows),
            ],
            highlights: [
                {
                    title: t('insights.most_followed'),
                    rows: (insights.most_followed ?? []).map((entry) => ({
                        open: entry.id,
                        label: label(entry.id),
                        value: t('stats_inline.followers', { count: formatCount(entry.count) }),
                    })),
                },
                {
                    title: t('insights.fastest_growing', { days: insights.growth_window_days ?? 7 }),
                    rows: (insights.fastest_growing ?? []).map((entry) => ({
                        open: entry.id,
                        label: label(entry.id),
                        value: `+${formatCount(entry.gained)}`,
                    })),
                },
                {
                    title: t('insights.spam_like'),
                    rows: (insights.spam_like ?? []).map((entry) => ({
                        open: entry.id,
                        label: label(entry.id),
                        value: t('stats_inline.follow_back', { count: formatCount(entry.following), rate: percent(entry.follow_back_rate) }),
                    })),
                },
                {
                    title: t('insights.rings'),
                    rows: (insights.follow_rings ?? []).map((ring) => ({
                        chips: (ring.members ?? []).map((id) => ({ open: id, label: label(id) })),
                    })),
                },
            ],
            heading: t('overview.communities'),
            empty: t('empty.follow'),
            cards: communities.map((community) => ({
                title: label(community.id),
                value: t('stats_inline.people', { count: formatCount(community.size) }),
                meta: [
                    t('stats_inline.follows', { count: formatCount(community.edges) }),
                    t('stats_inline.mutual', { count: formatCount(community.mutual) }),
                    t('stats_inline.connected', { rate: percent(community.density) }),
                ],
                chips: (community.members ?? []).map((member) => ({ open: member.id, label: label(member.id) })),
            })),
        }
    },

    async open(id, ctx) {
        const payload = await ctx.get('follow_ego', { __PERSON__: id })
        const ego = payload.ego ?? {}
        const scene = buildFollowScene(payload, ctx.thresholds)
        const root = scene.nodes.find((node) => node.isRoot)
        const followers = root?.meta.inDegree ?? 0
        const hidden = root?.meta.moreIn ?? 0

        const notShown = []

        if (hidden > 0) {
            notShown.push(ctx.t('status.followers', { shown: formatCount(followers - hidden), total: formatCount(followers) }))
        }

        if (ego.omitted_nodes > 0) {
            notShown.push(ctx.t('status.people', { count: formatCount(ego.omitted_nodes) }))
        }

        if (ego.omitted_edges > 0) {
            notShown.push(ctx.t('status.follows', { count: formatCount(ego.omitted_edges) }))
        }

        ctx.scene({
            scene,
            title: ctx.label(ego.root ?? id),
            stats: [
                ctx.stat('stats.people_shown', scene.nodes.length),
                ctx.stat('stats.follows_shown', scene.segments.length),
                ctx.stat('stats.hops', ego.hops ?? 1),
            ],
            status: notShown.join(' · '),
        })
    },

    tooltip({ id, meta }, { t, label }) {
        const lines = [
            t('stats_inline.followers_following', { followers: formatCount(meta.inDegree), following: formatCount(meta.outDegree) }),
            t('stats_inline.mutual', { count: formatCount(meta.mutualCount) }),
        ]

        if (meta.moreIn > 0) {
            lines.push(t('stats_inline.more_followers', { count: formatCount(meta.moreIn) }))
        }

        if (meta.moreOut > 0) {
            lines.push(t('stats_inline.more_following', { count: formatCount(meta.moreOut) }))
        }

        return { title: label(id), lines }
    },

    select({ id }, { open }) {
        return open(id)
    },
}
