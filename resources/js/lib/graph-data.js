// Pure scene builders. They turn the JSON returned by the HTTP endpoints into
// flat, renderer-agnostic node/segment/arrow arrays. No three.js or DOM access,
// so the layout maths here is covered by the Node unit tests.

import {
    GOLDEN_ANGLE,
    coPlayColor,
    coPlayRadius,
    entityColor,
    entityRadius,
    edgeColor,
    egoRingPoint,
    fibonacciSpherePoint,
    followColor,
    followRadius,
    layerSpread,
    layerY,
    phyllotaxisPoint,
    referralColor,
    referralRadius,
    ringRadius,
} from './layout.js'

function toNumber(value, fallback = 0) {
    const number = Number(value)

    return Number.isFinite(number) ? number : fallback
}

function boundsOf(points) {
    if (points.length === 0) {
        return { min: [-1, -1, -1], max: [1, 1, 1], center: [0, 0, 0], radius: 1 }
    }

    const min = [Infinity, Infinity, Infinity]
    const max = [-Infinity, -Infinity, -Infinity]

    for (const point of points) {
        for (let axis = 0; axis < 3; axis++) {
            const value = point[axis]
            min[axis] = Math.min(min[axis], value)
            max[axis] = Math.max(max[axis], value)
        }
    }

    const center = [
        (min[0] + max[0]) / 2,
        (min[1] + max[1]) / 2,
        (min[2] + max[2]) / 2,
    ]
    const radius = Math.max(
        1,
        Math.hypot(max[0] - min[0], max[1] - min[1], max[2] - min[2]) / 2,
    )

    return { min, max, center, radius }
}

/**
 * Builds the entity relationship map scene from the `entity_map` block of the
 * overview payload.
 */
export function buildEntityScene(entityMap, thresholds = {}) {
    const clusters = Array.isArray(entityMap?.clusters) ? entityMap.clusters : []

    const ringRadii = clusters.map((cluster) =>
        ringRadius(toNumber(cluster.entity_count), toNumber(cluster.attribute_count)),
    )
    const meanRadius = ringRadii.length === 0
        ? 45
        : ringRadii.reduce((total, value) => total + value, 0) / ringRadii.length
    const spacing = Math.max(90, meanRadius * 1.9)

    const nodes = []
    const segments = []
    const rings = []
    const indexByCluster = []

    clusters.forEach((cluster, clusterIndex) => {
        const centre = phyllotaxisPoint(clusterIndex, spacing)
        const radius = ringRadii[clusterIndex]
        const entities = Array.isArray(cluster.entities) ? cluster.entities : []
        const localIndex = new Map()

        rings.push({
            index: clusterIndex,
            id: String(cluster.id ?? ''),
            rank: toNumber(cluster.rank),
            x: centre.x,
            y: 0,
            z: centre.z,
            radius,
            entityCount: toNumber(cluster.entity_count),
            attributeCount: toNumber(cluster.attribute_count),
            sharedAttributeCount: toNumber(cluster.shared_attribute_count),
            duplicateNameCount: toNumber(cluster.duplicate_name_count),
            severity: String(cluster.severity ?? 'normal'),
        })

        entities.forEach((entity, entityIndex) => {
            const point = fibonacciSpherePoint(entityIndex, entities.length, radius * 0.62)
            const nodeIndex = nodes.length
            const attributeCount = toNumber(entity.attribute_count)

            localIndex.set(entityIndex, nodeIndex)

            nodes.push({
                id: String(entity.id ?? ''),
                x: centre.x + point.x,
                y: centre.y + point.y,
                z: centre.z + point.z,
                radius: entityRadius(attributeCount),
                color: entityColor(attributeCount, thresholds),
                ringIndex: clusterIndex,
                halo: attributeCount >= toNumber(thresholds.critical, 100),
                label: String(entity.model || entity.id || 'Entity'),
                meta: {
                    id: String(entity.id ?? ''),
                    model: String(entity.model ?? ''),
                    os: String(entity.os ?? ''),
                    attributeCount,
                    fingerprint: String(entity.fingerprint ?? ''),
                    ringRank: toNumber(cluster.rank),
                },
            })
        })

        const edges = Array.isArray(cluster.edges) ? cluster.edges : []

        for (const edge of edges) {
            if (!Array.isArray(edge) || edge.length < 2) {
                continue
            }

            const from = localIndex.get(toNumber(edge[0]))
            const to = localIndex.get(toNumber(edge[1]))

            if (from === undefined || to === undefined) {
                continue
            }

            const weight = toNumber(edge[2], 1)
            const a = nodes[from]
            const b = nodes[to]

            segments.push({
                ax: a.x, ay: a.y, az: a.z,
                bx: b.x, by: b.y, bz: b.z,
                color: edgeColor(weight),
            })
        }

        indexByCluster.push(localIndex)
    })

    const points = nodes.map((node) => [node.x, node.y, node.z])

    return {
        kind: 'entity-map',
        nodes,
        segments,
        arrows: [],
        rings,
        bounds: boundsOf(points),
    }
}

/**
 * Builds the layered referral explorer scene from a network payload
 * (`{ summary, nodes, edges }`).
 */
export function buildReferralScene(payload, thresholds = {}) {
    const summary = payload?.summary ?? {}
    const rawNodes = Array.isArray(payload?.nodes) ? payload.nodes : []
    const rawEdges = Array.isArray(payload?.edges) ? payload.edges : []
    const roots = new Set((Array.isArray(summary.roots) ? summary.roots : []).map(String))

    const depths = rawNodes.map((node) =>
        node?.depth === null || node?.depth === undefined ? null : toNumber(node.depth),
    )
    const knownDepths = depths.filter((depth) => depth !== null)
    const maxDepth = Math.max(
        toNumber(summary.max_depth),
        knownDepths.reduce((max, depth) => (depth > max ? depth : max), 0),
    )
    const spacing = maxDepth > 6 ? 26 : 40

    const depthCounts = new Map()

    for (const depth of depths) {
        const key = depth === null ? 0 : depth
        depthCounts.set(key, (depthCounts.get(key) ?? 0) + 1)
    }

    const seenDepths = new Map()
    const nodes = []

    rawNodes.forEach((node, nodeIndex) => {
        const id = String(node?.id ?? '')
        const depth = depths[nodeIndex]
        const layerKey = depth === null ? 0 : depth
        const layerIndex = seenDepths.get(layerKey) ?? 0
        const layerCount = depthCounts.get(layerKey) ?? 1
        const layerRadius = Math.max(24, Math.sqrt(layerCount) * 14)
        const spread = layerSpread(layerIndex, layerCount, layerRadius)
        const isRoot = roots.has(id) || (depth === null && rawNodes.length > 1 && layerCount === 1)

        seenDepths.set(layerKey, layerIndex + 1)

        const downstream = toNumber(node?.tot)
        const direct = toNumber(node?.dir)
        const selfReferral = node?.self === true
        const onSharedEntity = node?.ent === true

        nodes.push({
            id,
            x: spread.x,
            y: layerY(layerKey, maxDepth, spacing),
            z: spread.z,
            radius: referralRadius(downstream, direct, isRoot),
            color: referralColor({ isRoot, selfReferral, onSharedEntity }),
            depth,
            isRoot,
            label: id,
            meta: {
                id,
                depth,
                direct,
                downstream,
                selfReferral,
                onSharedEntity,
            },
        })
    })

    const segments = []
    const arrows = []

    for (const edge of rawEdges) {
        if (!Array.isArray(edge) || edge.length < 2) {
            continue
        }

        const from = nodes[toNumber(edge[0])]
        const to = nodes[toNumber(edge[1])]

        if (!from || !to) {
            continue
        }

        const color = to.meta.selfReferral ? '#ef4444' : '#7c8ba1'

        segments.push({
            ax: from.x, ay: from.y, az: from.z,
            bx: to.x, by: to.y, bz: to.z,
            color,
        })

        arrows.push({
            ax: from.x, ay: from.y, az: from.z,
            bx: to.x, by: to.y, bz: to.z,
            color,
        })
    }

    const points = nodes.map((node) => [node.x, node.y, node.z])

    return {
        kind: 'referral',
        nodes,
        segments,
        arrows,
        rings: [],
        summary,
        bounds: boundsOf(points),
    }
}

/**
 * Builds the following explorer scene from an ego-network payload
 * (`{ root, hops, nodes, edges }`).
 *
 * Nodes are placed on concentric rings by hop distance. Every edge gets an
 * arrow (follower -> followee); mutual edges are highlighted in green.
 */
export function buildFollowScene(payload, thresholds = {}) {
    const ego = payload?.ego ?? payload ?? {}
    const rawNodes = Array.isArray(ego.nodes) ? ego.nodes : []
    const rawEdges = Array.isArray(ego.edges) ? ego.edges : []
    const rootId = String(ego.root ?? rawNodes[0]?.id ?? '')
    const hops = Math.max(1, toNumber(ego.hops, 1))
    const spacing = Math.max(28, 120 / hops)

    const byHop = new Map()

    rawNodes.forEach((node, index) => {
        const hop = node?.hop === null || node?.hop === undefined ? 0 : toNumber(node.hop)
        const key = Math.max(0, Math.min(hops, hop))

        if (!byHop.has(key)) {
            byHop.set(key, [])
        }

        byHop.get(key).push(index)
    })

    const nodes = []
    const seenByHop = new Map()

    for (const node of rawNodes) {
        const id = String(node?.id ?? '')
        const hop = node?.hop === null || node?.hop === undefined ? 0 : toNumber(node.hop)
        const layerKey = Math.max(0, Math.min(hops, hop))
        const layer = byHop.get(layerKey) ?? []
        const layerIndex = seenByHop.get(layerKey) ?? 0
        const point = egoRingPoint(layerIndex, layer.length, hop, spacing)

        seenByHop.set(layerKey, layerIndex + 1)
        const inDegree = toNumber(node?.in)
        const outDegree = toNumber(node?.out)
        const mutualCount = toNumber(node?.mut)
        const isRoot = id === rootId

        nodes.push({
            id,
            x: point.x,
            y: point.y,
            z: point.z,
            radius: followRadius(inDegree, outDegree, isRoot),
            color: followColor({ isRoot, mutualCount, outDegree, inDegree }),
            hop,
            isRoot,
            label: id,
            meta: {
                id,
                hop,
                inDegree,
                outDegree,
                mutualCount,
                followBackRate: toNumber(node?.fb),
                moreIn: toNumber(node?.more_in),
                moreOut: toNumber(node?.more_out),
                communityId: String(node?.comm ?? ''),
            },
        })
    }

    const indexById = new Map(nodes.map((node, index) => [node.id, index]))
    const segments = []
    const arrows = []

    for (const edge of rawEdges) {
        if (!Array.isArray(edge) || edge.length < 2) {
            continue
        }

        const from = nodes[toNumber(edge[0])]
        const to = nodes[toNumber(edge[1])]

        if (!from || !to) {
            continue
        }

        const mutual = toNumber(edge[2]) === 1
        const color = mutual ? '#22c55e' : '#7c8ba1'
        const segment = {
            ax: from.x, ay: from.y, az: from.z,
            bx: to.x, by: to.y, bz: to.z,
            color,
        }

        segments.push(segment)
        arrows.push({ ...segment })
    }

    return {
        kind: 'follow',
        nodes,
        segments,
        arrows,
        rings: [],
        indexById,
        rootId,
        hops,
        truncated: ego.truncated === true,
        omittedNodes: toNumber(ego.omitted_nodes),
        omittedEdges: toNumber(ego.omitted_edges),
        bounds: boundsOf(nodes.map((node) => [node.x, node.y, node.z])),
    }
}


/**
 * Builds a shared (co-play) scene from one group payload
 * (`{ group: { id, nodes, edges } }`).
 *
 * Players sit on a golden-angle disc so the group reads as one cluster. Dot
 * size grows with the number of matches played and line colour strength grows
 * with the number of matches the pair played together.
 */
export function buildSharedScene(payload, thresholds = {}) {
    const group = payload?.group ?? payload ?? {}
    const rawNodes = Array.isArray(group.nodes) ? group.nodes : []
    const rawEdges = Array.isArray(group.edges) ? group.edges : []
    const total = Math.max(1, rawNodes.length)
    const radius = Math.max(36, Math.sqrt(total) * 26)
    const maxWeight = rawNodes.length === 0
        ? 1
        : rawEdges.reduce((max, edge) => Math.max(max, toNumber(Array.isArray(edge) ? edge[2] : 0, 1)), 1)

    const nodes = rawNodes.map((node, index) => {
        const shared = toNumber(node?.shared)
        const partners = toNumber(node?.partners)
        const repeats = toNumber(node?.repeats)
        const distance = radius * Math.sqrt((index + 0.5) / total)
        const angle = index * GOLDEN_ANGLE

        return {
            id: String(node?.id ?? ''),
            x: Math.cos(angle) * distance,
            y: (index % 3) * 4,
            z: Math.sin(angle) * distance,
            radius: coPlayRadius(shared, partners),
            color: coPlayColor({ partnerCount: partners, repeatPartnerCount: repeats }),
            label: String(node?.id ?? ''),
            meta: {
                id: String(node?.id ?? ''),
                sharedCount: shared,
                partnerCount: partners,
                repeatPartnerCount: repeats,
            },
        }
    })

    const segments = []
    const arrows = []

    for (const edge of rawEdges) {
        if (!Array.isArray(edge) || edge.length < 2) {
            continue
        }

        const from = nodes[toNumber(edge[0], -1)]
        const to = nodes[toNumber(edge[1], -1)]

        if (!from || !to) {
            continue
        }

        segments.push({
            ax: from.x, ay: from.y, az: from.z,
            bx: to.x, by: to.y, bz: to.z,
            color: edgeColor(toNumber(edge[2], 1), maxWeight),
        })
    }

    return {
        kind: 'shared',
        nodes,
        segments,
        arrows,
        rings: [],
        summary: group,
        bounds: boundsOf(nodes.map((node) => [node.x, node.y, node.z])),
    }
}
