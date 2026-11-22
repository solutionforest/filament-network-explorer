import assert from 'node:assert/strict'
import { test } from 'node:test'

import {
    clamp,
    entityColor,
    entityRadius,
    edgeColor,
    fibonacciSpherePoint,
    GOLDEN_ANGLE,
    hexToRgb,
    hopRingRadii,
    layerY,
    mixHex,
    phyllotaxisPoint,
    referralColor,
    referralRadius,
    rgbToHex,
    radialTreePositions,
    ringPoint,
    ringRadius,
    severityFor,
} from '../../resources/js/lib/layout.js'

const closeTo = (actual, expected, epsilon = 1e-6) => {
    assert.ok(
        Math.abs(actual - expected) <= epsilon,
        `expected ${actual} to be within ${epsilon} of ${expected}`,
    )
}

test('clamp handles bounds and non-finite input', () => {
    assert.equal(clamp(5, 0, 10), 5)
    assert.equal(clamp(-1, 0, 10), 0)
    assert.equal(clamp(11, 0, 10), 10)
    assert.equal(clamp(Number.NaN, 2, 10), 2)
})

test('phyllotaxis points follow the golden-angle spiral', () => {
    closeTo(GOLDEN_ANGLE, Math.PI * (3 - Math.sqrt(5)))

    const point = phyllotaxisPoint(0, 10)
    closeTo(point.radius, 10 * Math.sqrt(0.5))
    closeTo(Math.hypot(point.x, point.z), point.radius)

    const fourth = phyllotaxisPoint(4, 10)
    closeTo(fourth.radius, 10 * Math.sqrt(4.5))
    closeTo(fourth.angle, 4 * GOLDEN_ANGLE)
})

test('fibonacci sphere points sit on the requested sphere', () => {
    for (let index = 0; index < 12; index++) {
        const point = fibonacciSpherePoint(index, 12, 5)
        const magnitude = Math.hypot(point.x, point.y, point.z)
        closeTo(magnitude, 5, 1e-9)
    }

    const first = fibonacciSpherePoint(0, 3, 2)
    closeTo(first.y, 2)

    const last = fibonacciSpherePoint(2, 3, 2)
    closeTo(last.y, -2)
})

test('entity and ring radii grow with their inputs', () => {
    assert.ok(entityRadius(100) > entityRadius(4))
    closeTo(entityRadius(0), 2.4)
    assert.ok(ringRadius(10, 100) >= ringRadius(2, 10))
    assert.ok(ringRadius(0, 0) >= 34)
})

test('referral radius grows with reach and is capped', () => {
    assert.ok(referralRadius(50) > referralRadius(1))
    assert.equal(referralRadius(100000, 1000, true), 18)
    assert.ok(referralRadius(3, 0, true) > referralRadius(3, 0, false))
})

test('layer positions place the root above deeper layers', () => {
    assert.ok(layerY(0, 4, 26) > layerY(4, 4, 26))
    closeTo(layerY(2, 4, 26), 0)
})

test('radial tree keeps each branch in its own slice of the circle', () => {
    //      0
    //   1     2
    //  3 4   5 6
    const depths = [0, 1, 1, 2, 2, 2, 2]
    const edges = [[0, 1], [0, 2], [1, 3], [1, 4], [2, 5], [2, 6]]
    const points = radialTreePositions(depths, edges)
    const angle = (index) => (Math.atan2(points[index].z, points[index].x) + Math.PI * 2) % (Math.PI * 2)

    closeTo(Math.hypot(points[0].x, points[0].z), 0)
    assert.ok(Math.max(angle(3), angle(4)) < Math.min(angle(5), angle(6)))
    assert.ok(angle(1) > angle(3) && angle(1) < angle(4))
    assert.ok(points[0].y > points[1].y && points[1].y > points[3].y)
})

test('radial tree survives cycles, orphans and deep chains', () => {
    const cyclic = radialTreePositions([0, 1, 2, 4], [[0, 1], [1, 2], [2, 0], [1, 1]])
    assert.equal(cyclic.length, 4)

    for (const point of cyclic) {
        assert.ok(Number.isFinite(point.x) && Number.isFinite(point.y) && Number.isFinite(point.z))
    }

    const depths = Array.from({ length: 50_000 }, (_, index) => index)
    const chain = radialTreePositions(depths, depths.slice(1).map((index) => [index - 1, index]))
    assert.equal(chain.length, 50_000)
})

test('hop rings grow outwards and make room for their dots', () => {
    const radii = hopRingRadii([1, 100, 3])

    assert.equal(radii[0], 0)
    assert.ok(2 * Math.PI * radii[1] >= 100 * 14 - 1e-6)
    assert.ok(radii[2] > radii[1])
    closeTo(Math.hypot(ringPoint(3, 8, 50).x, ringPoint(3, 8, 50).z), 50)
})

test('severity bands and colours follow the configured thresholds', () => {
    const thresholds = { critical: 100, warning: 40 }

    assert.equal(severityFor(150, thresholds), 'critical')
    assert.equal(severityFor(50, thresholds), 'warning')
    assert.equal(severityFor(10, thresholds), 'normal')

    assert.equal(entityColor(150, thresholds), '#ef4444')
    assert.equal(entityColor(50, thresholds), '#f59e0b')
    assert.equal(entityColor(10, thresholds), '#3b82f6')
})

test('referral colours prefer root, then self-referral, then shared entity', () => {
    assert.equal(referralColor({ isRoot: true, selfReferral: true, onSharedEntity: true }), '#a855f7')
    assert.equal(referralColor({ selfReferral: true, onSharedEntity: true }), '#ef4444')
    assert.equal(referralColor({ onSharedEntity: true }), '#3b82f6')
    assert.equal(referralColor({}), '#94a3b8')
})

test('edge weight blends from cold to hot', () => {
    assert.equal(edgeColor(1, 8), '#8aa0b8')
    assert.notEqual(edgeColor(8, 8), edgeColor(1, 8))
    assert.equal(edgeColor(999, 8), edgeColor(8, 8))
})

test('hex helpers round-trip', () => {
    assert.deepEqual(hexToRgb('#ff0000'), { r: 255, g: 0, b: 0 })
    assert.deepEqual(hexToRgb('#0f0'), { r: 0, g: 255, b: 0 })
    assert.equal(rgbToHex({ r: 255, g: 0, b: 0 }), '#ff0000')
    assert.equal(mixHex('#000000', '#ffffff', 0.5), '#808080')
})
