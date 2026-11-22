// WebGL renderer for both explorers.
//
// Nodes are one InstancedMesh (single draw call), edges are one merged
// LineSegments geometry (single draw call) and referral arrowheads are one
// InstancedMesh of cones. Nothing is created per node or per edge.

import {
    AmbientLight,
    BufferAttribute,
    BufferGeometry,
    Color,
    ConeGeometry,
    DirectionalLight,
    FogExp2,
    Group,
    InstancedMesh,
    LineBasicMaterial,
    LineSegments,
    Matrix4,
    MeshBasicMaterial,
    MeshLambertMaterial,
    PerspectiveCamera,
    Quaternion,
    Raycaster,
    Scene,
    SphereGeometry,
    Vector2,
    Vector3,
    WebGLRenderer,
} from 'three'

const DARK_BACKGROUND = '#0b1220'
const LIGHT_BACKGROUND = '#eef1f6'
const UP = new Vector3(0, 1, 0)

export function isWebGLAvailable() {
    try {
        const canvas = document.createElement('canvas')

        return Boolean(
            window.WebGLRenderingContext
            && (canvas.getContext('webgl2') || canvas.getContext('webgl')),
        )
    } catch (error) {
        return false
    }
}

export function createWebGLRenderer({ container, isDark = false, reducedMotion = false, onHover, onSelect, onDraw }) {
    const renderer = new WebGLRenderer({ antialias: true, powerPreference: 'high-performance' })
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2))
    renderer.domElement.className = 'network-explorer__canvas'

    const scene = new Scene()
    const camera = new PerspectiveCamera(52, 1, 0.5, 100000)
    const raycaster = new Raycaster()
    const graph = new Group()
    const pointer = new Vector2()
    const clock = { elapsed: 0, last: performance.now() }

    let nodesMesh = null
    let haloMesh = null
    let fogDensity = 0.00035
    const haloOpacity = 0.16
    let visible = true
    let edgesMesh = null
    let arrowsMesh = null
    let ringMesh = null
    let sceneData = { nodes: [], segments: [], arrows: [], rings: [], bounds: { center: [0, 0, 0], radius: 1 } }
    let baseColours = []
    let hoveredNode = null
    let hoveredInstance = -1
    let autoRotate = !reducedMotion
    let userInteracted = false
    let frame = 0
    let disposed = false
    let fittedDistance = 600
    const aim = new Vector3()
    let dirty = true
    const projected = new Vector3()

    const orbit = {
        theta: 0.7,
        phi: 1.15,
        distance: 600,
        lift: 0,
        target: new Vector3(0, 0, 0),
        minDistance: 20,
        maxDistance: 12000,
    }

    const ambient = new AmbientLight(0xffffff, 0.85)
    const key = new DirectionalLight(0xffffff, 0.9)
    key.position.set(1, 1.4, 0.8)
    const fill = new DirectionalLight(0x88aaff, 0.35)
    fill.position.set(-1, -0.6, -0.8)
    scene.add(ambient, key, fill, graph)

    container.append(renderer.domElement)

    function applyTheme(dark) {
        dirty = true
        const background = new Color(dark ? DARK_BACKGROUND : LIGHT_BACKGROUND)
        scene.background = background
        scene.fog = new FogExp2(background.getHex(), fogDensity)
        if (edgesMesh) {
            edgesMesh.material.opacity = edgeOpacity(dark)
        }
    }

    function edgeOpacity(dark) {
        const dense = (sceneData.segments ?? []).length > 150

        return dark ? (dense ? 0.4 : 0.75) : (dense ? 0.38 : 0.7)
    }

    function disposeObject(object) {
        if (!object) {
            return
        }

        graph.remove(object)

        if (object.isInstancedMesh) {
            object.dispose()
        }

        if (object.geometry) {
            object.geometry.dispose()
        }

        if (object.material) {
            const materials = Array.isArray(object.material) ? object.material : [object.material]
            for (const material of materials) {
                material.dispose()
            }
        }
    }

    function clearScene() {
        disposeObject(nodesMesh)
        disposeObject(haloMesh)
        disposeObject(edgesMesh)
        disposeObject(arrowsMesh)
        disposeObject(ringMesh)
        nodesMesh = null
        haloMesh = null
        edgesMesh = null
        arrowsMesh = null
        ringMesh = null
        baseColours = []

        if (hoveredNode) {
            onHover?.(null)
        }

        hoveredNode = null
        hoveredInstance = -1
    }

    function buildNodes(nodes) {
        if (nodes.length === 0) {
            return
        }

        const geometry = new SphereGeometry(1, 18, 14)
        const material = new MeshLambertMaterial({ color: 0xffffff })
        const mesh = new InstancedMesh(geometry, material, nodes.length)
        const matrix = new Matrix4()
        const position = new Vector3()
        const scale = new Vector3()
        const quaternion = new Quaternion()

        baseColours = nodes.map((node) => new Color(node.color))

        nodes.forEach((node, index) => {
            position.set(node.x, node.y, node.z)
            scale.setScalar(node.radius)
            matrix.compose(position, quaternion, scale)
            mesh.setMatrixAt(index, matrix)
            mesh.setColorAt(index, baseColours[index])
        })

        mesh.instanceMatrix.needsUpdate = true
        if (mesh.instanceColor) {
            mesh.instanceColor.needsUpdate = true
        }

        mesh.userData.nodeMap = nodes
        graph.add(mesh)
        nodesMesh = mesh

        const halos = nodes
            .map((node, index) => ({ node, index }))
            .filter((entry) => entry.node.halo === true)

        if (halos.length > 0) {
            const haloGeometry = new SphereGeometry(1, 16, 12)
            const haloMaterial = new MeshBasicMaterial({
                color: 0xef4444,
                transparent: true,
                opacity: haloOpacity,
                depthWrite: false,
            })
            const halo = new InstancedMesh(haloGeometry, haloMaterial, halos.length)

            halos.forEach((entry, haloIndex) => {
                position.set(entry.node.x, entry.node.y, entry.node.z)
                scale.setScalar(entry.node.radius * 1.6)
                matrix.compose(position, quaternion, scale)
                halo.setMatrixAt(haloIndex, matrix)
            })

            halo.instanceMatrix.needsUpdate = true
            halo.userData.haloCount = halos.length
            graph.add(halo)
            haloMesh = halo
        }
    }

    function buildEdges(segments) {
        if (segments.length === 0) {
            return
        }

        const positions = new Float32Array(segments.length * 6)
        const colours = new Float32Array(segments.length * 6)

        segments.forEach((segment, index) => {
            const offset = index * 6
            const colour = new Color(segment.color)

            positions[offset] = segment.ax
            positions[offset + 1] = segment.ay
            positions[offset + 2] = segment.az
            positions[offset + 3] = segment.bx
            positions[offset + 4] = segment.by
            positions[offset + 5] = segment.bz

            for (let vertex = 0; vertex < 2; vertex++) {
                colours[offset + vertex * 3] = colour.r
                colours[offset + vertex * 3 + 1] = colour.g
                colours[offset + vertex * 3 + 2] = colour.b
            }
        })

        const geometry = new BufferGeometry()
        geometry.setAttribute('position', new BufferAttribute(positions, 3))
        geometry.setAttribute('color', new BufferAttribute(colours, 3))

        const material = new LineBasicMaterial({
            vertexColors: true,
            transparent: true,
            opacity: edgeOpacity(isDark),
        })

        edgesMesh = new LineSegments(geometry, material)
        graph.add(edgesMesh)
    }

    function buildArrows(arrows) {
        if (arrows.length === 0) {
            return
        }

        const geometry = new ConeGeometry(1, 1, 6)
        const material = new MeshLambertMaterial({ color: 0xffffff })
        const mesh = new InstancedMesh(geometry, material, arrows.length)
        const matrix = new Matrix4()
        const position = new Vector3()
        const direction = new Vector3()
        const quaternion = new Quaternion()
        const scale = new Vector3()
        const from = new Vector3()
        const to = new Vector3()

        arrows.forEach((arrow, index) => {
            from.set(arrow.ax, arrow.ay, arrow.az)
            to.set(arrow.bx, arrow.by, arrow.bz)
            direction.subVectors(to, from)

            const length = direction.length() || 1
            direction.normalize()
            quaternion.setFromUnitVectors(UP, direction)

            // The tip touches the target's surface.
            const radius = arrow.toRadius ?? 0
            const headLength = Math.min(length * 0.2, Math.max(2, Math.min(radius * (arrows.length > 150 ? 0.4 : 0.65), sceneData.bounds.radius * 0.018)))
            position.copy(to).addScaledVector(direction, -(radius + headLength / 2))
            scale.set(headLength * 0.42, headLength, headLength * 0.42)
            matrix.compose(position, quaternion, scale)
            mesh.setMatrixAt(index, matrix)
            mesh.setColorAt(index, new Color(arrow.color))
        })

        mesh.instanceMatrix.needsUpdate = true
        if (mesh.instanceColor) {
            mesh.instanceColor.needsUpdate = true
        }

        graph.add(mesh)
        arrowsMesh = mesh
    }

    function buildRings(rings) {
        if (rings.length === 0) {
            return
        }

        const positions = []
        const segmentsPerRing = 48

        for (const ring of rings) {
            for (let step = 0; step < segmentsPerRing; step++) {
                const a = (step / segmentsPerRing) * Math.PI * 2
                const b = ((step + 1) / segmentsPerRing) * Math.PI * 2
                positions.push(
                    ring.x + Math.cos(a) * ring.radius,
                    ring.y,
                    ring.z + Math.sin(a) * ring.radius,
                    ring.x + Math.cos(b) * ring.radius,
                    ring.y,
                    ring.z + Math.sin(b) * ring.radius,
                )
            }
        }

        const geometry = new BufferGeometry()
        geometry.setAttribute('position', new BufferAttribute(new Float32Array(positions), 3))
        const material = new LineBasicMaterial({
            color: 0x64748b,
            transparent: true,
            opacity: 0.28,
        })

        ringMesh = new LineSegments(geometry, material)
        graph.add(ringMesh)
    }

    function applyEmphasis(ringIndex) {
        dirty = true
        if (!nodesMesh || baseColours.length === 0) {
            return
        }

        const nodes = nodesMesh.userData.nodeMap ?? []
        const dim = new Color('#334155')

        nodes.forEach((node, index) => {
            const colour = baseColours[index].clone()

            if (ringIndex !== null && node.ringIndex !== ringIndex) {
                colour.lerp(dim, 0.82)
            }

            nodesMesh.setColorAt(index, colour)
        })

        if (nodesMesh.instanceColor) {
            nodesMesh.instanceColor.needsUpdate = true
        }
    }

    function update(nextScene) {
        sceneData = nextScene ?? sceneData
        clearScene()
        buildRings(sceneData.rings ?? [])
        buildEdges(sceneData.segments ?? [])
        buildNodes(sceneData.nodes ?? [])
        buildArrows(sceneData.arrows ?? [])
        applyTheme(isDark)
        userInteracted = false
        autoRotate = !reducedMotion
        // The stage may only just have been shown.
        resize()
        fitCamera()
    }

    /**
     * The closest distance that shows the whole picture at any rotation, so
     * auto-rotate never pushes a node out of the frame.
     */
    function fitCamera() {
        const { center, radius } = sceneData.bounds ?? { center: [0, 0, 0], radius: 1 }
        orbit.target.set(center[0], center[1], center[2])
        orbit.phi = sceneData.tilt ?? 1

        const points = []

        for (const node of sceneData.nodes ?? []) {
            points.push([node.x - center[0], node.y - center[1], node.z - center[2], node.radius])
        }

        for (const ring of sceneData.rings ?? []) {
            for (let step = 0; step < 8; step++) {
                const angle = (step / 8) * Math.PI * 2

                points.push([
                    ring.x - center[0] + Math.cos(angle) * ring.radius,
                    -center[1],
                    ring.z - center[2] + Math.sin(angle) * ring.radius,
                    0,
                ])
            }
        }

        const vertical = Math.tan((camera.fov * Math.PI) / 360)
        const horizontal = vertical * camera.aspect
        const sin = Math.sin(orbit.phi)
        const cos = Math.cos(orbit.phi)
        // A rotating picture must fit at every angle; a still one only at this one.
        const turns = autoRotate && !reducedMotion ? 24 : 1
        let wide = 0
        let above = -Infinity
        let below = -Infinity

        // `above` and `below` are the distances needed for the top and bottom
        // edges. Moving the target up by half their difference balances them.
        for (let step = 0; step < turns; step++) {
            const theta = orbit.theta + (step / turns) * Math.PI * 2
            const sinTheta = Math.sin(theta)
            const cosTheta = Math.cos(theta)

            for (const [x, y, z, size] of points) {
                const forward = x * sinTheta + z * cosTheta
                const towardsCamera = y * cos + forward * sin
                const across = x * cosTheta - z * sinTheta
                const up = y * sin - forward * cos

                wide = Math.max(wide, towardsCamera + (Math.abs(across) + size) / horizontal)
                above = Math.max(above, towardsCamera + (up + size) / vertical)
                below = Math.max(below, towardsCamera + (size - up) / vertical)
            }
        }

        const empty = points.length === 0

        orbit.lift = empty ? 0 : ((above - below) / 2) * vertical
        const distance = empty ? 0 : Math.max(wide, (above + below) / 2)

        orbit.distance = Math.max(distance * 1.18, 60)
        fittedDistance = orbit.distance
        orbit.minDistance = Math.max(20, radius * 0.12)
        orbit.maxDistance = orbit.distance * 5

        // Very light depth cue: the far side must stay readable.
        fogDensity = 0.28 / orbit.distance
        dirty = true

        if (scene.fog) {
            scene.fog.density = fogDensity
        }
    }

    function updateCamera() {
        const sinPhi = Math.sin(orbit.phi)
        const cosPhi = Math.cos(orbit.phi)
        const sinTheta = Math.sin(orbit.theta)
        const cosTheta = Math.cos(orbit.theta)

        // `lift` slides the aim along the screen's up axis to centre the picture.
        aim.set(
            orbit.target.x - orbit.lift * cosPhi * sinTheta,
            orbit.target.y + orbit.lift * sinPhi,
            orbit.target.z - orbit.lift * cosPhi * cosTheta,
        )
        camera.position.set(
            aim.x + orbit.distance * sinPhi * sinTheta,
            aim.y + orbit.distance * cosPhi,
            aim.z + orbit.distance * sinPhi * cosTheta,
        )
        camera.lookAt(aim)
    }

    function resize() {
        const width = container.clientWidth || 0
        const height = container.clientHeight || 0

        if (width === 0 || height === 0) {
            return
        }

        renderer.setSize(width, height, false)
        camera.aspect = width / height
        camera.updateProjectionMatrix()
        dirty = true

        if (!userInteracted) {
            fitCamera()
        }
    }

    function zoomBy(factor) {
        autoRotate = false
        userInteracted = true
        dirty = true
        orbit.distance = Math.max(orbit.minDistance, Math.min(orbit.maxDistance, orbit.distance * factor))
    }

    function project(node) {
        projected.set(node.x, node.y, node.z)

        const distance = camera.position.distanceTo(projected)
        projected.project(camera)

        if (projected.z > 1 || projected.z < -1) {
            return null
        }

        const width = container.clientWidth
        const height = container.clientHeight

        return {
            x: ((projected.x + 1) / 2) * width,
            y: ((1 - projected.y) / 2) * height,
            radius: (node.radius / (distance * Math.tan((camera.fov * Math.PI) / 360))) * (height / 2),
        }
    }

    function pointerToNdc(event) {
        const rect = renderer.domElement.getBoundingClientRect()

        pointer.x = ((event.clientX - rect.left) / rect.width) * 2 - 1
        pointer.y = -((event.clientY - rect.top) / rect.height) * 2 + 1
    }

    function nodeAt(event) {
        if (!nodesMesh) {
            return null
        }

        pointerToNdc(event)
        raycaster.setFromCamera(pointer, camera)
        const hits = raycaster.intersectObject(nodesMesh, false)

        if (hits.length === 0 || hits[0].instanceId === undefined) {
            return null
        }

        return nodesMesh.userData.nodeMap[hits[0].instanceId] ?? null
    }

    function setHover(node, event) {
        if (node === hoveredNode) {
            return
        }

        // Restore colours from the previously hovered state before dimming.
        if (hoveredInstance >= 0 && nodesMesh) {
            applyEmphasis(null)
            hoveredInstance = -1
        }

        hoveredNode = node

        if (node) {
            hoveredInstance = sceneData.nodes.indexOf(node)
            const ringIndex = Number.isInteger(node.ringIndex) ? node.ringIndex : null
            applyEmphasis(ringIndex)
            renderer.domElement.style.cursor = 'pointer'
        } else {
            renderer.domElement.style.cursor = 'grab'
        }

        if (typeof onHover === 'function') {
            onHover(node, event)
        }
    }

    const activePointers = new Map()
    let dragState = null
    let pinchDistance = 0

    function onPointerDown(event) {
        activePointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
        renderer.domElement.setPointerCapture?.(event.pointerId)

        if (activePointers.size === 1) {
            dragState = { x: event.clientX, y: event.clientY, moved: 0 }
        }

        autoRotate = false
    }

    function onPointerMove(event) {
        if (activePointers.has(event.pointerId)) {
            activePointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
        }

        if (activePointers.size === 2) {
            const [a, b] = [...activePointers.values()]
            const distance = Math.hypot(a.x - b.x, a.y - b.y)

            if (pinchDistance > 0) {
                dirty = true
                orbit.distance *= pinchDistance / Math.max(1, distance)
                orbit.distance = Math.max(orbit.minDistance, Math.min(orbit.maxDistance, orbit.distance))
            }

            pinchDistance = distance
            userInteracted = true
            return
        }

        if (dragState && activePointers.size === 1) {
            const dx = event.clientX - dragState.x
            const dy = event.clientY - dragState.y
            dragState.moved += Math.abs(dx) + Math.abs(dy)
            dragState.x = event.clientX
            dragState.y = event.clientY

            dirty = true
            orbit.theta -= dx * 0.005
            orbit.phi = Math.max(0.25, Math.min(Math.PI - 0.25, orbit.phi - dy * 0.005))
            renderer.domElement.style.cursor = 'grabbing'
            userInteracted = true
            return
        }

        setHover(nodeAt(event), event)
    }

    function onPointerUp(event) {
        const wasDrag = dragState

        activePointers.delete(event.pointerId)
        pinchDistance = 0

        if (activePointers.size === 0) {
            dragState = null
            renderer.domElement.style.cursor = 'grab'
        }

        if (wasDrag && wasDrag.moved < 6 && event.type !== 'pointercancel') {
            const node = nodeAt(event)

            if (node && typeof onSelect === 'function') {
                onSelect(node)
            }
        }
    }

    function onWheel(event) {
        event.preventDefault()
        zoomBy(event.deltaY > 0 ? 1.08 : 0.92)
    }

    function onPointerLeave() {
        setHover(null)
    }

    renderer.domElement.style.cursor = 'grab'
    renderer.domElement.addEventListener('pointerdown', onPointerDown)
    renderer.domElement.addEventListener('pointermove', onPointerMove)
    renderer.domElement.addEventListener('pointerup', onPointerUp)
    renderer.domElement.addEventListener('pointercancel', onPointerUp)
    renderer.domElement.addEventListener('pointerleave', onPointerLeave)
    renderer.domElement.addEventListener('wheel', onWheel, { passive: false })

    function animate(now) {
        if (disposed) {
            return
        }

        const delta = Math.min(64, now - clock.last)
        clock.last = now
        clock.elapsed += delta

        if (autoRotate && !reducedMotion && !userInteracted) {
            orbit.theta += 0.00012 * delta
            dirty = true
        }

        frame = requestAnimationFrame(animate)

        const pulsing = Boolean(haloMesh) && !reducedMotion

        // A still picture costs nothing.
        if (!visible || (!dirty && !pulsing)) {
            return
        }

        dirty = false

        if (haloMesh && !reducedMotion) {
            haloMesh.material.opacity = haloOpacity * (0.75 + Math.sin(clock.elapsed / 620) * 0.25)
        }

        updateCamera()
        renderer.render(scene, camera)
        onDraw?.(project)
    }

    const intersectionObserver =
        typeof IntersectionObserver === 'function'
            ? new IntersectionObserver((entries) => {
                  visible = entries.some((entry) => entry.isIntersecting)
                  dirty = true
              })
            : null
    intersectionObserver?.observe(container)

    const resizeObserver = new ResizeObserver(() => resize())
    resizeObserver.observe(container)
    resize()
    updateCamera()
    frame = requestAnimationFrame(animate)

    return {
        update,
        resize,
        zoomBy,
        rotateBy(angle) {
            autoRotate = false
            userInteracted = true
            dirty = true
            orbit.theta += angle
        },
        setTheme(dark) {
            isDark = dark
            applyTheme(dark)
        },
        setAutoRotate(enabled) {
            autoRotate = enabled
        },
        setReducedMotion(enabled) {
            reducedMotion = enabled
            dirty = true
        },
        resetCamera() {
            userInteracted = false
            autoRotate = !reducedMotion
            fitCamera()
        },
        focusNode(id) {
            const node = (sceneData.nodes ?? []).find((candidate) => candidate.id === id)

            if (!node) {
                return null
            }

            dirty = true
            orbit.target.set(node.x, node.y, node.z)
            orbit.lift = 0
            orbit.distance = Math.max(orbit.minDistance, fittedDistance * 0.35)
            autoRotate = false
            userInteracted = true

            return node
        },
        dispose() {
            disposed = true
            cancelAnimationFrame(frame)
            resizeObserver.disconnect()
            intersectionObserver?.disconnect()
            renderer.domElement.removeEventListener('pointerdown', onPointerDown)
            renderer.domElement.removeEventListener('pointermove', onPointerMove)
            renderer.domElement.removeEventListener('pointerup', onPointerUp)
            renderer.domElement.removeEventListener('pointercancel', onPointerUp)
            renderer.domElement.removeEventListener('wheel', onWheel)
            renderer.domElement.removeEventListener('pointerleave', onPointerLeave)
            clearScene()
            renderer.dispose()
            renderer.forceContextLoss()
            renderer.domElement.remove()
        },
    }
}
