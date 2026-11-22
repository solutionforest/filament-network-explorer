// Canvas 2D fallback used when WebGL is unavailable. It projects the same pure
// scene data to the plane (top-down, like the 3D view's
// starting angle) and supports hover, click, pan and zoom.

const DARK_BACKGROUND = '#0b1220'
const LIGHT_BACKGROUND = '#eef1f6'

export function createCanvas2DRenderer({ container, scene = null, isDark = false, onHover, onSelect, onDraw }) {
    const canvas = document.createElement('canvas')
    canvas.className = 'network-explorer__canvas network-explorer__canvas--2d'
    container.append(canvas)

    const context = canvas.getContext('2d')
    let sceneData = scene ?? { kind: 'entity-map', nodes: [], segments: [], arrows: [], rings: [], bounds: { radius: 1 } }
    let view = { scale: 1, offsetX: 0, offsetY: 0, fitted: false }
    let hovered = null
    let disposed = false
    let frame = 0
    let dragging = null
    let moved = 0
    let screenNodes = []

    function worldPoint(node) {
        if (sceneData.kind === 'referral') {
            // The radial tree reads from straight above.
            return { x: node.x, y: -node.z }
        }

        // Oblique top-down projection so the sphere has some visible depth.
        return { x: node.x + node.y * 0.35, y: node.z - node.y * 0.2 }
    }

    function project(point) {
        return {
            x: view.offsetX + point.x * view.scale,
            y: view.offsetY - point.y * view.scale,
        }
    }

    function fit() {
        const width = canvas.clientWidth || 0
        const height = canvas.clientHeight || 0
        const nodes = sceneData.nodes ?? []

        if (width === 0 || height === 0) {
            return
        }

        if (nodes.length === 0) {
            view = { scale: 1, offsetX: width / 2, offsetY: height / 2, fitted: true }
            return
        }

        let minX = Infinity
        let maxX = -Infinity
        let minY = Infinity
        let maxY = -Infinity

        for (const node of nodes) {
            const point = worldPoint(node)
            minX = Math.min(minX, point.x)
            maxX = Math.max(maxX, point.x)
            minY = Math.min(minY, point.y)
            maxY = Math.max(maxY, point.y)
        }

        const spanX = Math.max(1, maxX - minX)
        const spanY = Math.max(1, maxY - minY)
        const scale = Math.min(width / spanX, height / spanY) * 0.82

        view = {
            scale,
            offsetX: width / 2 - ((minX + maxX) / 2) * scale,
            offsetY: height / 2 + ((minY + maxY) / 2) * scale,
            fitted: true,
        }
    }

    function resize() {
        const width = container.clientWidth || 0
        const height = container.clientHeight || 0

        if (width === 0 || height === 0) {
            return
        }

        const ratio = Math.min(window.devicePixelRatio || 1, 2)
        canvas.width = Math.round(width * ratio)
        canvas.height = Math.round(height * ratio)
        canvas.style.width = '100%'
        canvas.style.height = '100%'
        context.setTransform(ratio, 0, 0, ratio, 0, 0)

        fit()

        draw()
    }

    function drawArrow(from, to) {
        const headLength = 9
        const angle = Math.atan2(to.y - from.y, to.x - from.x)
        const tip = {
            x: from.x + (to.x - from.x) * 0.82,
            y: from.y + (to.y - from.y) * 0.82,
        }

        context.beginPath()
        context.moveTo(tip.x, tip.y)
        context.lineTo(
            tip.x - headLength * Math.cos(angle - Math.PI / 7),
            tip.y - headLength * Math.sin(angle - Math.PI / 7),
        )
        context.lineTo(
            tip.x - headLength * Math.cos(angle + Math.PI / 7),
            tip.y - headLength * Math.sin(angle + Math.PI / 7),
        )
        context.closePath()
        context.fill()
    }

    function draw() {
        if (disposed || !context) {
            return
        }

        const width = canvas.clientWidth || 0
        const height = canvas.clientHeight || 0
        context.clearRect(0, 0, width, height)
        context.fillStyle = isDark ? DARK_BACKGROUND : LIGHT_BACKGROUND
        context.fillRect(0, 0, width, height)

        context.globalAlpha = 0.55
        context.lineWidth = 1

        for (const segment of sceneData.segments ?? []) {
            const a = project(worldPoint({ x: segment.ax, y: segment.ay, z: segment.az }))
            const b = project(worldPoint({ x: segment.bx, y: segment.by, z: segment.bz }))
            context.strokeStyle = segment.color
            context.beginPath()
            context.moveTo(a.x, a.y)
            context.lineTo(b.x, b.y)
            context.stroke()
        }

        for (const arrow of sceneData.arrows ?? []) {
            const a = project(worldPoint({ x: arrow.ax, y: arrow.ay, z: arrow.az }))
            const b = project(worldPoint({ x: arrow.bx, y: arrow.by, z: arrow.bz }))
            context.fillStyle = arrow.color
            context.globalAlpha = 0.8
            drawArrow(a, b)
        }

        context.globalAlpha = 0.35

        for (const ring of sceneData.rings ?? []) {
            const centre = project(worldPoint(ring))
            context.strokeStyle = '#64748b'
            context.beginPath()
            context.ellipse(
                centre.x,
                centre.y,
                Math.max(2, ring.radius * view.scale),
                Math.max(2, ring.radius * view.scale * 0.55),
                0,
                0,
                Math.PI * 2,
            )
            context.stroke()
        }

        context.globalAlpha = 1
        screenNodes = []

        for (const node of sceneData.nodes ?? []) {
            const centre = project(worldPoint(node))
            const radius = Math.max(2.5, node.radius * view.scale)
            screenNodes.push({ node, x: centre.x, y: centre.y, radius })

            if (node.halo) {
                context.beginPath()
                context.fillStyle = 'rgba(239, 68, 68, 0.18)'
                context.arc(centre.x, centre.y, radius * 2.1, 0, Math.PI * 2)
                context.fill()
            }

            context.beginPath()
            context.fillStyle = node.color
            context.arc(centre.x, centre.y, radius, 0, Math.PI * 2)
            context.fill()

            if (node === hovered) {
                context.lineWidth = 2
                context.strokeStyle = isDark ? '#ffffff' : '#0f172a'
                context.stroke()
            }
        }

        onDraw?.((node) => {
            const point = project(worldPoint(node))

            return { ...point, radius: Math.max(2.5, node.radius * view.scale) }
        })
    }

    function zoomBy(factor) {
        const x = (canvas.clientWidth || 0) / 2
        const y = (canvas.clientHeight || 0) / 2
        const scale = Math.max(0.05, Math.min(40, view.scale / factor))

        view.offsetX = x - ((x - view.offsetX) * scale) / view.scale
        view.offsetY = y - ((y - view.offsetY) * scale) / view.scale
        view.scale = scale
        schedule()
    }

    function nodeAt(event) {
        const rect = canvas.getBoundingClientRect()
        const x = event.clientX - rect.left
        const y = event.clientY - rect.top

        for (let index = screenNodes.length - 1; index >= 0; index--) {
            const entry = screenNodes[index]
            const hit = Math.hypot(entry.x - x, entry.y - y)

            if (hit <= Math.max(6, entry.radius + 4)) {
                return entry.node
            }
        }

        return null
    }

    function setHover(node, event) {
        if (node === hovered) {
            return
        }

        hovered = node
        canvas.style.cursor = node ? 'pointer' : 'grab'
        if (typeof onHover === 'function') {
            onHover(node, event)
        }
        schedule()
    }

    function schedule() {
        cancelAnimationFrame(frame)
        frame = requestAnimationFrame(draw)
    }

    function onPointerDown(event) {
        dragging = { x: event.clientX, y: event.clientY, offsetX: view.offsetX, offsetY: view.offsetY }
        moved = 0
        canvas.setPointerCapture?.(event.pointerId)
    }

    function onPointerMove(event) {
        if (dragging) {
            const dx = event.clientX - dragging.x
            const dy = event.clientY - dragging.y
            moved += Math.abs(dx) + Math.abs(dy)
            view.offsetX = dragging.offsetX + dx
            view.offsetY = dragging.offsetY + dy
            canvas.style.cursor = 'grabbing'
            schedule()
            return
        }

        setHover(nodeAt(event), event)
    }

    function onPointerUp(event) {
        const wasDragging = dragging
        dragging = null
        canvas.style.cursor = hovered ? 'pointer' : 'grab'

        if (wasDragging && moved < 6 && event.type !== 'pointercancel') {
            const node = nodeAt(event)

            if (node && typeof onSelect === 'function') {
                onSelect(node)
            }
        }
    }

    function onWheel(event) {
        event.preventDefault()
        const rect = canvas.getBoundingClientRect()
        const x = event.clientX - rect.left
        const y = event.clientY - rect.top
        const factor = event.deltaY > 0 ? 0.9 : 1.1
        const nextScale = Math.max(0.05, Math.min(40, view.scale * factor))

        view.offsetX = x - ((x - view.offsetX) * nextScale) / view.scale
        view.offsetY = y - ((y - view.offsetY) * nextScale) / view.scale
        view.scale = nextScale
        schedule()
    }

    canvas.addEventListener('pointerdown', onPointerDown)
    canvas.addEventListener('pointermove', onPointerMove)
    canvas.addEventListener('pointerup', onPointerUp)
    canvas.addEventListener('pointercancel', onPointerUp)
    canvas.addEventListener('pointerleave', () => setHover(null))
    canvas.addEventListener('wheel', onWheel, { passive: false })

    const resizeObserver = new ResizeObserver(() => resize())
    resizeObserver.observe(container)
    resize()

    return {
        update(nextScene) {
            sceneData = nextScene ?? sceneData
            view.fitted = false
            fit()
            draw()
        },
        resize,
        setTheme(dark) {
            isDark = dark
            draw()
        },
        setAutoRotate() {
            // Static projection; nothing to animate.
        },
        zoomBy,
        rotateBy() {
            // A flat projection has nothing to rotate.
        },
        setReducedMotion() {
            // Static projection; nothing to animate.
        },
        resetCamera() {
            view.fitted = false
            fit()
            draw()
        },
        focusNode(id) {
            const node = (sceneData.nodes ?? []).find((candidate) => candidate.id === id)

            if (!node) {
                return null
            }

            const point = worldPoint(node)
            view.offsetX = (canvas.clientWidth || 0) / 2 - point.x * view.scale
            view.offsetY = (canvas.clientHeight || 0) / 2 + point.y * view.scale
            schedule()

            return node
        },
        dispose() {
            disposed = true
            cancelAnimationFrame(frame)
            resizeObserver.disconnect()
            canvas.removeEventListener('pointerdown', onPointerDown)
            canvas.removeEventListener('pointermove', onPointerMove)
            canvas.removeEventListener('pointerup', onPointerUp)
            canvas.removeEventListener('pointercancel', onPointerUp)
            canvas.removeEventListener('wheel', onWheel)
            canvas.remove()
        },
    }
}
