// Pure layout and colour helpers for the network explorer.
//
// Nothing in this module touches the DOM, WebGL, or three.js, so it can be
// imported directly by the Node unit tests (`npm test`).

export const GOLDEN_ANGLE = Math.PI * (3 - Math.sqrt(5))

export function clamp(value, min, max) {
    if (!Number.isFinite(value)) {
        return min
    }

    return Math.min(max, Math.max(min, value))
}

/**
 * Centre of the i-th ring on a golden-angle (phyllotaxis) spiral.
 * Returns a point in the x/z plane; rings are laid out flat.
 */
export function phyllotaxisPoint(index, spacing = 1) {
    const i = Math.max(0, Number(index) || 0)
    const step = Math.max(0, Number(spacing) || 0)
    const angle = i * GOLDEN_ANGLE
    const radius = step * Math.sqrt(i + 0.5)

    return {
        x: Math.cos(angle) * radius,
        y: 0,
        z: Math.sin(angle) * radius,
        radius,
        angle,
    }
}

/**
 * Evenly distributes `total` points on the surface of a sphere using the
 * Fibonacci spiral, scaled to `radius` around the origin.
 */
export function fibonacciSpherePoint(index, total, radius = 1) {
    const count = Math.max(1, Math.floor(Number(total) || 1))
    const i = clamp(Math.floor(Number(index) || 0), 0, count - 1)
    const y = 1 - (i / Math.max(1, count - 1)) * 2
    const ringRadius = Math.sqrt(Math.max(0, 1 - y * y))
    const theta = i * GOLDEN_ANGLE

    return {
        x: Math.cos(theta) * ringRadius * radius,
        y: y * radius,
        z: Math.sin(theta) * ringRadius * radius,
    }
}

/**
 * Radius of a ring, growing with the number of entities and attributes it holds.
 */
export function ringRadius(entityCount, attributeCount) {
    const entities = Math.max(0, Number(entityCount) || 0)
    const attributes = Math.max(0, Number(attributeCount) || 0)

    return Math.max(34, 14 + entities * 7 + Math.sqrt(attributes) * 3.2)
}

export function entityRadius(attributeCount) {
    return 2.4 + Math.sqrt(Math.max(0, Number(attributeCount) || 0)) * 1.15
}

export function referralRadius(downstreamReach, directReferrals, isRoot = false) {
    const reach = Math.max(0, Number(downstreamReach) || 0)
    const direct = Math.max(0, Number(directReferrals) || 0)
    const radius = 2 + Math.sqrt(reach) * 1.1 + direct * 0.12 + (isRoot ? 3 : 0)

    return Math.min(radius, 18)
}

/**
 * Vertical position of a referral layer. Depth 0 (root) sits on top.
 */
export function layerY(depth, maxDepth, spacing = 26) {
    const d = Math.max(0, Number(depth) || 0)
    const max = Math.max(0, Number(maxDepth) || 0)

    return (max / 2 - d) * Math.max(1, Number(spacing) || 1)
}

/**
 * Spreads `count` nodes on a disc so a single referral layer reads as a ring
 * instead of a stacked line.
 */
export function layerSpread(index, count, radius = 40) {
    const total = Math.max(1, Math.floor(Number(count) || 1))
    const i = clamp(Math.floor(Number(index) || 0), 0, total - 1)
    const angle = i * GOLDEN_ANGLE
    const distance = radius * Math.sqrt((i + 0.5) / total)

    return {
        x: Math.cos(angle) * distance,
        z: Math.sin(angle) * distance,
    }
}

export function severityFor(attributeCount, thresholds = {}) {
    const attributes = Math.max(0, Number(attributeCount) || 0)
    const critical = Number(thresholds.critical ?? 100)
    const warning = Number(thresholds.warning ?? 40)

    if (attributes >= critical) {
        return 'critical'
    }

    if (attributes >= warning) {
        return 'warning'
    }

    return 'normal'
}

const SEVERITY_COLOURS = {
    critical: '#ef4444',
    warning: '#f59e0b',
    normal: '#3b82f6',
}

export function entityColor(attributeCount, thresholds = {}) {
    return SEVERITY_COLOURS[severityFor(attributeCount, thresholds)] ?? SEVERITY_COLOURS.normal
}

/**
 * Referral node colour: purple roots, red self-referrals, blue nodes flagged as
 * on a shared entity, grey otherwise.
 */
export function referralColor(node = {}) {
    if (node.isRoot) {
        return '#a855f7'
    }

    if (node.selfReferral) {
        return '#ef4444'
    }

    if (node.onSharedEntity) {
        return '#3b82f6'
    }

    return '#94a3b8'
}

const EDGE_COLD = '#8aa0b8'
const EDGE_HOT = '#e23b4e'

/**
 * Edge weight encoded as a red/blue blend. Merged line segments share a single
 * material opacity, so an edge's perceived weight is baked into its colour.
 */
export function edgeColor(weight, maxWeight = 8) {
    const ceiling = Math.max(1, Number(maxWeight) || 8)
    const w = Math.max(0, Number(weight) || 0)
    const t = clamp((w - 1) / Math.max(1, ceiling - 1), 0, 1)

    return mixHex(EDGE_COLD, EDGE_HOT, t)
}

export function hexToRgb(hex) {
    const value = String(hex ?? '').replace('#', '')

    if (value.length === 3) {
        return {
            r: parseInt(value[0] + value[0], 16),
            g: parseInt(value[1] + value[1], 16),
            b: parseInt(value[2] + value[2], 16),
        }
    }

    const parsed = parseInt(value.slice(0, 6), 16)

    if (!Number.isFinite(parsed)) {
        return { r: 0, g: 0, b: 0 }
    }

    return {
        r: (parsed >> 16) & 255,
        g: (parsed >> 8) & 255,
        b: parsed & 255,
    }
}

export function rgbToHex({ r, g, b }) {
    const channel = (value) => clamp(Math.round(value), 0, 255).toString(16).padStart(2, '0')

    return '#' + channel(r) + channel(g) + channel(b)
}

export function mixHex(from, to, t) {
    const ratio = clamp(Number(t) || 0, 0, 1)
    const a = hexToRgb(from)
    const b = hexToRgb(to)

    return rgbToHex({
        r: a.r + (b.r - a.r) * ratio,
        g: a.g + (b.g - a.g) * ratio,
        b: a.b + (b.b - a.b) * ratio,
    })
}

export function formatCount(value) {
    const number = Number(value) || 0

    return number.toLocaleString()
}

/**
 * Radius of a person node: in-degree grows the dot, out-degree grows it a
 * little, and the ego root is slightly larger so it reads as the centre.
 */
export function followRadius(inDegree, outDegree, isRoot = false) {
    const followers = Math.max(0, Number(inDegree) || 0)
    const following = Math.max(0, Number(outDegree) || 0)
    const radius = 2.4 + Math.sqrt(followers) * 1.15 + Math.sqrt(following) * 0.35 + (isRoot ? 3 : 0)

    return Math.min(radius, 16)
}

const FOLLOW_COLOURS = {
    root: '#a855f7',
    mutual: '#22c55e',
    outward: '#ef4444',
    normal: '#3b82f6',
}

/**
 * Person colour: purple ego root, green when the person has mutual follows,
 * red when they follow many accounts that do not follow back, blue otherwise.
 */
export function followColor({ isRoot = false, mutualCount = 0, outDegree = 0, inDegree = 0 } = {}) {
    if (isRoot) {
        return FOLLOW_COLOURS.root
    }

    if (mutualCount > 0) {
        return FOLLOW_COLOURS.mutual
    }

    if (outDegree >= 3 && inDegree === 0) {
        return FOLLOW_COLOURS.outward
    }

    return FOLLOW_COLOURS.normal
}

/**
 * Position on the ring for a given hop distance from the ego root. Hop 0 is
 * the centre; each further hop is a wider ring in the x/z plane.
 */
export function egoRingPoint(index, count, hop, spacing = 34) {
    const total = Math.max(1, Math.floor(Number(count) || 1))
    const i = clamp(Math.floor(Number(index) || 0), 0, total - 1)
    const distance = Math.max(0, Number(hop) || 0) * Math.max(1, Number(spacing) || 1)
    const angle = i * GOLDEN_ANGLE

    return {
        x: Math.cos(angle) * distance,
        y: 0,
        z: Math.sin(angle) * distance,
    }
}


/**
 * Radius of a player node in a shared graph: how many things they took part in
 * grows the dot, and a few distinct partners grow it a little more.
 */
export function coPlayRadius(sharedCount, partnerCount = 0) {
    const shared = Math.max(0, Number(sharedCount) || 0)
    const partners = Math.max(0, Number(partnerCount) || 0)
    const radius = 2.4 + Math.sqrt(shared) * 1.1 + Math.sqrt(partners) * 0.6

    return Math.min(radius, 18)
}

const SHARED_COLOURS = {
    repeat: '#22c55e',
    solo: '#ef4444',
    normal: '#3b82f6',
}

/**
 * Player colour: green when they keep meeting the same partners, red when they
 * only ever play with one other account (a likely smurf/alt), blue otherwise.
 */
export function coPlayColor({ partnerCount = 0, repeatPartnerCount = 0 } = {}) {
    const partners = Math.max(0, Number(partnerCount) || 0)
    const repeats = Math.max(0, Number(repeatPartnerCount) || 0)

    if (partners === 1) {
        return SHARED_COLOURS.solo
    }

    if (repeats > 0) {
        return SHARED_COLOURS.repeat
    }

    return SHARED_COLOURS.normal
}
