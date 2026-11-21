import assert from 'node:assert/strict'
import { test } from 'node:test'

import { buildEntityScene, buildReferralScene } from '../../resources/js/lib/graph-data.js'
import { edgeColor } from '../../resources/js/lib/layout.js'

const thresholds = { critical: 100, warning: 40 }

function sourceEntityMap() {
    return {
        clusters: [
            {
                id: 'cluster-1',
                rank: 1,
                entity_count: 2,
                attribute_count: 3,
                shared_attribute_count: 2,
                duplicate_name_count: 0,
                severity: 'warning',
                entities: [
                    { id: 'entity-a', model: 'Pixel 8', os: 'android', attribute_count: 120 },
                    { id: 'entity-b', model: 'iPhone', os: 'ios', attribute_count: 2 },
                ],
                edges: [[0, 1, 2]],
            },
            {
                id: 'cluster-2',
                rank: 2,
                entity_count: 1,
                attribute_count: 1,
                shared_attribute_count: 0,
                duplicate_name_count: 0,
                severity: 'normal',
                entities: [
                    { id: 'entity-c', model: 'Pixel 8', os: 'android', attribute_count: 1 },
                ],
                edges: [],
            },
        ],
    }
}

test('entity scene builds nodes, rings and weighted segments', () => {
    const scene = buildEntityScene(sourceEntityMap(), thresholds)

    assert.equal(scene.kind, 'entity-map')
    assert.equal(scene.nodes.length, 3)
    assert.equal(scene.rings.length, 2)
    assert.equal(scene.segments.length, 1)

    const highCount = scene.nodes.find((node) => node.id === 'entity-a')
    assert.equal(highCount.halo, true)
    assert.equal(highCount.color, '#ef4444')
    assert.equal(highCount.ringIndex, 0)
    assert.equal(highCount.meta.ringRank, 1)

    for (const node of scene.nodes) {
        assert.ok(Number.isFinite(node.x) && Number.isFinite(node.y) && Number.isFinite(node.z))
        assert.ok(node.radius > 0)
    }

    const segment = scene.segments[0]
    assert.ok(Number.isFinite(segment.ax))
    assert.equal(segment.color, edgeColor(2))
    assert.equal(scene.bounds.radius > 0, true)
})

test('entity scene ignores edges that reference missing entities', () => {
    const map = sourceEntityMap()
    map.clusters[0].edges.push([0, 9, 4])

    const scene = buildEntityScene(map, thresholds)
    assert.equal(scene.segments.length, 1)
})

test('entity scene tolerates an empty payload', () => {
    const scene = buildEntityScene(undefined, thresholds)

    assert.equal(scene.nodes.length, 0)
    assert.equal(scene.segments.length, 0)
    assert.equal(scene.rings.length, 0)
    assert.equal(scene.bounds.radius, 1)
})

function sourceNetwork() {
    return {
        summary: {
            id: 'network-1',
            size: 4,
            roots: ['user-1'],
            max_depth: 2,
            max_tot: 3,
        },
        nodes: [
            { id: 'user-1', dir: 2, tot: 3 },
            { id: 'user-2', depth: 1, dir: 1, tot: 1 },
            { id: 'user-3', depth: 2, self: true },
            { id: 'user-4', depth: 1, ent: true },
        ],
        edges: [[0, 1], [1, 2], [0, 3], [3, 9]],
    }
}

test('referral scene lays nodes out by depth and builds arrows', () => {
    const scene = buildReferralScene(sourceNetwork(), thresholds)

    assert.equal(scene.kind, 'referral')
    assert.equal(scene.nodes.length, 4)
    assert.equal(scene.segments.length, 3)
    assert.equal(scene.arrows.length, 3)

    const root = scene.nodes.find((node) => node.id === 'user-1')
    assert.equal(root.isRoot, true)
    assert.equal(root.color, '#a855f7')
    assert.equal(root.depth, null)

    const self = scene.nodes.find((node) => node.id === 'user-3')
    assert.equal(self.color, '#ef4444')

    const entity = scene.nodes.find((node) => node.id === 'user-4')
    assert.equal(entity.color, '#3b82f6')

    const depthOne = scene.nodes.find((node) => node.id === 'user-2')
    const depthTwo = scene.nodes.find((node) => node.id === 'user-3')
    assert.ok(depthOne.y > depthTwo.y)

    for (const arrow of scene.arrows) {
        assert.ok(Number.isFinite(arrow.ax) && Number.isFinite(arrow.bz))
    }
})

test('referral scene skips edges that reference missing nodes and handles empty input', () => {
    const scene = buildReferralScene(sourceNetwork(), thresholds)
    assert.equal(scene.segments.length, 3)

    const empty = buildReferralScene(undefined, thresholds)
    assert.equal(empty.nodes.length, 0)
    assert.equal(empty.segments.length, 0)
    assert.equal(empty.arrows.length, 0)
    assert.equal(empty.bounds.radius, 1)
})

test('referral scene handles networks larger than the call-stack argument limit', () => {
    const count = 200_000
    const nodes = Array.from({ length: count }, (_, index) => ({ id: `user-${index}`, depth: index % 50 }))
    const scene = buildReferralScene(
        { summary: { id: 'network-big', size: count, roots: ['user-0'], max_depth: 0 }, nodes, edges: [] },
        thresholds,
    )

    assert.equal(scene.nodes.length, count)
})
