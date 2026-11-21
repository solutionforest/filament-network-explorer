// WebGL renderer for both explorers.
//
// Nodes are one InstancedMesh (single draw call), edges are one merged
// LineSegments geometry (single draw call) and referral arrowheads are one
// InstancedMesh of cones. Nothing is created per node or per edge.

import {
    AdditiveBlending,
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

export function createWebGLRenderer({ container, isDark = false, reducedMotion = false, onHover, onSelect }) {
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

    const orbit = {
        theta: 0.7,
        phi: 1.15,
        distance: 600,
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
        const background = new Color(dark ? DARK_BACKGROUND : LIGHT_BACKGROUND)
        scene.background = background
        scene.fog = new FogExp2(background.getHex(), fogDensity)
        if (edgesMesh) {
            edgesMesh.material.opacity = dark ? 0.7 : 0.55
        }
    }

    function disposeObject(object) {
        if (!object) {
            return
        }

        graph.remove(object)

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
                blending: AdditiveBlending,
            })
            const halo = new InstancedMesh(haloGeometry, haloMaterial, halos.length)

            halos.forEach((entry, haloIndex) => {
                position.set(entry.node.x, entry.node.y, entry.node.z)
                scale.setScalar(entry.node.radius * 2.1)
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
            opacity: isDark ? 0.7 : 0.55,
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

            // Sit the arrowhead just before the invitee so it reads as a pointer.
            position.copy(from).addScaledVector(direction, length * 0.82)
            const headLength = Math.max(3, Math.min(10, length * 0.12))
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
        fitCamera()
    }

    function fitCamera() {
        const { center, radius } = sceneData.bounds ?? { center: [0, 0, 0], radius: 1 }
        orbit.target.set(center[0], center[1], center[2])

        const halfFov = (camera.fov * Math.PI) / 360
        const fit = radius / Math.max(0.2, Math.sin(halfFov))
        orbit.distance = Math.max(fit * 1.15, 120)
        orbit.minDistance = Math.max(20, radius * 0.15)
        orbit.maxDistance = Math.max(orbit.distance * 4, radius * 10)

        // Keep the far side of large graphs readable: exp2 fog fades to ~45%
        // at one "fog length", so scale density to the camera distance.
        fogDensity = Math.min(0.00035, 0.9 / (orbit.distance + radius))

        if (scene.fog) {
            scene.fog.density = fogDensity
        }
    }

    function updateCamera() {
        const sinPhi = Math.sin(orbit.phi)
        camera.position.set(
            orbit.target.x + orbit.distance * sinPhi * Math.sin(orbit.theta),
            orbit.target.y + orbit.distance * Math.cos(orbit.phi),
            orbit.target.z + orbit.distance * sinPhi * Math.cos(orbit.theta),
        )
        camera.lookAt(orbit.target)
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

        if (wasDrag && wasDrag.moved < 6) {
            const node = nodeAt(event)

            if (node && typeof onSelect === 'function') {
                onSelect(node)
            }
        }
    }

    function onWheel(event) {
        event.preventDefault()
        autoRotate = false
        userInteracted = true
        orbit.distance *= event.deltaY > 0 ? 1.08 : 0.92
        orbit.distance = Math.max(orbit.minDistance, Math.min(orbit.maxDistance, orbit.distance))
    }

    renderer.domElement.style.cursor = 'grab'
    renderer.domElement.addEventListener('pointerdown', onPointerDown)
    renderer.domElement.addEventListener('pointermove', onPointerMove)
    renderer.domElement.addEventListener('pointerup', onPointerUp)
    renderer.domElement.addEventListener('pointercancel', onPointerUp)
    renderer.domElement.addEventListener('pointerleave', () => setHover(null))
    renderer.domElement.addEventListener('wheel', onWheel, { passive: false })

    function animate(now) {
        if (disposed) {
            return
        }

        const delta = Math.min(64, now - clock.last)
        clock.last = now
        clock.elapsed += delta

        if (autoRotate && !reducedMotion && !userInteracted) {
            orbit.theta += 0.00035 * delta
        }

        frame = requestAnimationFrame(animate)

        if (!visible) {
            return
        }

        if (haloMesh && !reducedMotion) {
            haloMesh.material.opacity = haloOpacity * (0.75 + Math.sin(clock.elapsed / 620) * 0.25)
        }

        updateCamera()
        renderer.render(scene, camera)
    }

    const intersectionObserver =
        typeof IntersectionObserver === 'function'
            ? new IntersectionObserver((entries) => {
                  visible = entries.some((entry) => entry.isIntersecting)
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
        setTheme(dark) {
            isDark = dark
            applyTheme(dark)
        },
        setAutoRotate(enabled) {
            autoRotate = enabled
        },
        setReducedMotion(enabled) {
            reducedMotion = enabled
        },
        resetCamera() {
            fitCamera()
            userInteracted = false
            autoRotate = !reducedMotion
        },
        focusNode(id) {
            const node = (sceneData.nodes ?? []).find((candidate) => candidate.id === id)

            if (!node) {
                return false
            }

            orbit.target.set(node.x, node.y, node.z)
            orbit.distance = Math.max(orbit.minDistance, node.radius * 9)
            autoRotate = false
            userInteracted = true

            return true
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
            clearScene()
            renderer.dispose()
            renderer.forceContextLoss()
            renderer.domElement.remove()
        },
    }
}
