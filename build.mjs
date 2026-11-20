import { build } from 'esbuild'
import { fileURLToPath } from 'node:url'
import path from 'node:path'

const root = path.dirname(fileURLToPath(import.meta.url))

await build({
    entryPoints: [path.join(root, 'resources/js/network-explorer.js')],
    outfile: path.join(root, 'resources/dist/network-explorer.js'),
    bundle: true,
    format: 'esm',
    platform: 'browser',
    target: ['es2020'],
    minify: true,
    sourcemap: false,
    legalComments: 'none',
    banner: {
        js: '/* filament-network-explorer module: three.js InstancedMesh nodes, merged LineSegments edges, arrow instances, ResizeObserver sizing, prefers-reduced-motion, 2D canvas fallback. */',
    },
    logLevel: 'info',
})
