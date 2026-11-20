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
    layerSpread,
    layerY,
    mixHex,
    phyllotaxisPoint,
    referralColor,
    referralRadius,
    rgbToHex,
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

test('layer spread keeps points within the disc radius', () => {
    for (let index = 0; index < 20; index++) {
        const point = layerSpread(index, 20, 30)
        assert.ok(Math.hypot(point.x, point.z) <= 30 + 1e-9)
    }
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
