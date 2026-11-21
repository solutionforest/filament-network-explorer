import assert from 'node:assert/strict'
import { test } from 'node:test'

import { buildFollowScene } from '../../resources/js/lib/graph-data.js'
import { followColor, followRadius } from '../../resources/js/lib/layout.js'

function egoPayload() {
    return {
        ego: {
            root: 'user-1',
            hops: 2,
            truncated: true,
            omitted_nodes: 7,
            omitted_edges: 3,
            nodes: [
                { id: 'user-1', hop: 0, in: 5, out: 2, mut: 1, fb: 0.5, more_in: 4 },
                { id: 'user-2', hop: 1, in: 0, out: 1, mut: 1, fb: 1 },
                { id: 'user-3', hop: 1, in: 1, out: 4, mut: 0, fb: 0 },
                { id: 'user-4', hop: 2, in: 0, out: 0 },
            ],
            edges: [
                [1, 0, 1],
                [0, 3, 0],
                [2, 9, 0],
            ],
        },
    }
}

test('follow scene lays nodes out by hop and builds directional arrows', () => {
    const scene = buildFollowScene(egoPayload())

    assert.equal(scene.kind, 'follow')
    assert.equal(scene.nodes.length, 4)
    assert.equal(scene.segments.length, 2)
    assert.equal(scene.arrows.length, 2)
    assert.equal(scene.truncated, true)
    assert.equal(scene.omittedNodes, 7)
    assert.equal(scene.omittedEdges, 3)

    const root = scene.nodes.find((node) => node.id === 'user-1')
    assert.equal(root.isRoot, true)
    assert.equal(root.color, '#a855f7')
    assert.equal(root.x, 0)
    assert.equal(root.z, 0)
    assert.equal(root.meta.moreIn, 4)

    const mutual = scene.nodes.find((node) => node.id === 'user-2')
    assert.equal(mutual.color, '#22c55e')
    assert.ok(Math.hypot(mutual.x, mutual.z) > 0)

    for (const node of scene.nodes) {
        assert.ok(Number.isFinite(node.x) && Number.isFinite(node.y) && Number.isFinite(node.z))
        assert.ok(node.radius > 0)
    }

    assert.equal(scene.segments[0].color, '#22c55e')
    assert.equal(scene.segments[1].color, '#7c8ba1')
    assert.equal(scene.bounds.radius > 0, true)
})

test('follow scene tolerates an empty payload', () => {
    const scene = buildFollowScene(undefined)

    assert.equal(scene.nodes.length, 0)
    assert.equal(scene.segments.length, 0)
    assert.equal(scene.bounds.radius, 1)
})

test('follow colours and radii grow with degrees', () => {
    assert.equal(followColor({ isRoot: true }), '#a855f7')
    assert.equal(followColor({ mutualCount: 2 }), '#22c55e')
    assert.equal(followColor({ outDegree: 5, inDegree: 0 }), '#ef4444')
    assert.equal(followColor({}), '#3b82f6')
    assert.ok(followRadius(10000, 0) > followRadius(1, 0))
    assert.ok(followRadius(1, 0, true) > followRadius(1, 0))
})
