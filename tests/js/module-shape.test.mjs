import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'
import path from 'node:path'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

test('source entry default-exports the mount function', async () => {
    const module = await import('../../resources/js/network-explorer.js')

    assert.equal(typeof module.default, 'function')
})

test('built module is a valid ES module with a default mount function', async () => {
    const module = await import('../../resources/dist/network-explorer.js')

    assert.equal(typeof module.default, 'function')
})

test('built module ships the required rendering capabilities', async () => {
    const contents = await readFile(path.join(root, 'resources/dist/network-explorer.js'), 'utf8')

    assert.ok(contents.length > 100_000, 'expected the bundled three.js module, not the placeholder')
    assert.match(contents, /as default/)
    assert.match(contents, /InstancedMesh/)
    assert.match(contents, /LineSegments/)
    assert.match(contents, /ResizeObserver/)
    assert.match(contents, /prefers-reduced-motion/)
    assert.doesNotMatch(contents, /milestone 3 placeholder/)
})

test('renderer sources use instancing, merged lines and container sizing', async () => {
    const webgl = await readFile(path.join(root, 'resources/js/lib/webgl-renderer.js'), 'utf8')
    const fallback = await readFile(path.join(root, 'resources/js/lib/fallback-2d.js'), 'utf8')

    assert.match(webgl, /new InstancedMesh\(/)
    assert.match(webgl, /new LineSegments\(/)
    assert.match(webgl, /new ResizeObserver\(/)
    assert.doesNotMatch(webgl, /innerWidth|innerHeight/)
    assert.match(fallback, /new ResizeObserver\(/)
    assert.doesNotMatch(fallback, /innerWidth|innerHeight/)
})
