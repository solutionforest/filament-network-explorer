// Pure scene builders. They turn the JSON returned by the HTTP endpoints into
// flat, renderer-agnostic node/segment/arrow arrays. No three.js or DOM access,
// so the layout maths here is covered by the Node unit tests.

import {
    entityColor,
    entityRadius,
    edgeColor,
    fibonacciSpherePoint,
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
        knownDepths.length === 0 ? 0 : Math.max(...knownDepths),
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
