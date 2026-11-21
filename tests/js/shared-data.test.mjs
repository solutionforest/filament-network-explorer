import assert from 'node:assert/strict'
import { test } from 'node:test'

import { buildSharedScene } from '../../resources/js/lib/graph-data.js'
import { coPlayColor, coPlayRadius, edgeColor } from '../../resources/js/lib/layout.js'

function groupPayload() {
    return {
        group: {
            id: '1',
            size: 3,
            edges: 2,
            nodes: [
                { id: '1', shared: 10, partners: 2, repeats: 2 },
                { id: '2', shared: 8, partners: 1, repeats: 1 },
                { id: '3', shared: 2, partners: 2, repeats: 0 },
            ],
            edges: [[0, 1, 6], [1, 2, 1]],
        },
    }
}

test('shared scene builds sized nodes and weighted segments', () => {
    const scene = buildSharedScene(groupPayload())

    assert.equal(scene.kind, 'shared')
    assert.equal(scene.nodes.length, 3)
    assert.equal(scene.segments.length, 2)
    assert.equal(scene.nodes[0].meta.sharedCount, 10)
    assert.equal(scene.nodes[0].meta.partnerCount, 2)
    assert.equal(scene.nodes[0].color, coPlayColor({ partnerCount: 2, repeatPartnerCount: 2 }))
    assert.equal(scene.nodes[1].color, '#ef4444')
    assert.equal(scene.nodes[2].color, '#3b82f6')
    assert.ok(scene.nodes[0].radius > scene.nodes[2].radius)
    assert.equal(scene.segments[0].color, edgeColor(6, 6))
    assert.ok(Number.isFinite(scene.segments[0].ax))
    assert.ok(scene.bounds.radius > 0)
})

test('shared scene ignores edges that reference missing nodes', () => {
    const payload = groupPayload()
    payload.group.edges.push([0, 9, 3])

    const scene = buildSharedScene(payload)
    assert.equal(scene.segments.length, 2)
})

test('shared scene tolerates an empty payload', () => {
    const scene = buildSharedScene(undefined)

    assert.equal(scene.nodes.length, 0)
    assert.equal(scene.segments.length, 0)
})

test('shared radius and colour helpers clamp their inputs', () => {
    assert.equal(coPlayRadius(0, 0), 2.4)
    assert.equal(coPlayRadius(-5, -2), 2.4)
    assert.ok(coPlayRadius(10_000, 10_000) <= 18)
    assert.equal(coPlayColor({ partnerCount: 1, repeatPartnerCount: 0 }), '#ef4444')
    assert.equal(coPlayColor({ partnerCount: 4, repeatPartnerCount: 2 }), '#22c55e')
    assert.equal(coPlayColor({}), '#3b82f6')
})
