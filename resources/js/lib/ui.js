// DOM components shared by every explorer. They know nothing about graphs:
// explorers hand them plain objects. Styles are in resources/css.

const PAGE_SIZE = 48
const HIGHLIGHT_ROWS = 5

export function el(tag, className, text) {
    const node = document.createElement(tag)

    if (className) {
        node.className = className
    }

    if (text !== undefined && text !== null) {
        node.textContent = String(text)
    }

    return node
}

export function button(className, text, onClick) {
    const node = el('button', className, text)
    node.type = 'button'

    if (onClick) {
        node.addEventListener('click', onClick)
    }

    return node
}

export function swatch(color, line = false) {
    const node = el('span', `network-explorer__swatch${line ? ' network-explorer__swatch--line' : ''}`)
    node.style.background = color
    node.setAttribute('aria-hidden', 'true')

    return node
}

export function renderLegend(container, entries) {
    container.replaceChildren(
        ...entries.map((entry) => {
            const item = el('span', 'network-explorer__legend-item')
            item.append(swatch(entry.color, entry.line), document.createTextNode(entry.label))

            return item
        }),
    )
}

export function renderStats(container, stats) {
    container.replaceChildren(
        ...stats.map(({ value, label }) => {
            const item = el('span', 'network-explorer__stat')
            item.append(el('strong', null, value), document.createTextNode(` ${label}`))

            return item
        }),
    )
}

export function createTooltip(stage) {
    const node = el('div', 'network-explorer__tooltip')
    node.setAttribute('role', 'tooltip')
    node.hidden = true
    stage.append(node)

    return {
        show({ title, lines = [] }, clientX, clientY) {
            node.replaceChildren(el('strong', null, title), ...lines.map((line) => el('div', null, line)))
            node.hidden = false

            const box = stage.getBoundingClientRect()
            const x = clientX - box.left
            const y = clientY - box.top
            const left = x < box.width * 0.6 ? x + 14 : x - node.offsetWidth - 14

            node.style.left = `${Math.max(6, Math.min(box.width - node.offsetWidth - 6, left))}px`
            node.style.top = `${Math.max(6, Math.min(box.height - node.offsetHeight - 6, y + 14))}px`
        },
        hide() {
            node.hidden = true
        },
    }
}

export function createDetailPanel(stage, t) {
    const panel = el('aside', 'network-explorer__panel')
    const header = el('div', 'network-explorer__panel-header')
    const title = el('h3', 'network-explorer__panel-title')
    const close = button('network-explorer__close', '×', () => hide())
    const body = el('div', 'network-explorer__panel-body')

    panel.hidden = true
    close.setAttribute('aria-label', t('actions.close_details'))
    header.append(title, close)
    panel.append(header, body)
    stage.append(panel)

    function show(heading, ...children) {
        title.textContent = heading
        body.replaceChildren(...children)
        panel.hidden = false
    }

    function hide() {
        panel.hidden = true
    }

    return {
        close: hide,
        isOpen: () => !panel.hidden,
        loading: (heading) => show(heading, el('p', 'network-explorer__note', t('loading'))),
        failed: () => show(title.textContent, el('p', 'network-explorer__note', t('errors.detail'))),
        open({ heading, rows = [], listTitle, items = [] }) {
            const list = el('dl', 'network-explorer__rows')

            for (const [label, value] of rows) {
                list.append(el('dt', null, label), el('dd', null, value))
            }

            const children = [list]

            if (items.length > 0) {
                const chips = el('ul', 'network-explorer__chips')
                chips.append(...items.map((item) => el('li', 'network-explorer__chip', item)))
                children.push(el('p', 'network-explorer__list-title', listTitle), chips)
            }

            show(heading, ...children)
        },
    }
}

/**
 * A text box and a button, with an optional list of results.
 */
export function createLookup(container, { placeholder, submitLabel, onSubmit }) {
    const form = el('form', 'network-explorer__search')
    const input = el('input', 'network-explorer__search-input')
    const submit = el('button', 'network-explorer__button network-explorer__search-button', submitLabel)
    const results = el('div', 'network-explorer__search-results')

    input.type = 'search'
    input.placeholder = placeholder
    input.setAttribute('aria-label', placeholder)
    submit.type = 'submit'
    results.setAttribute('aria-live', 'polite')

    form.append(input, submit, results)
    container.append(form)

    form.addEventListener('submit', (event) => {
        event.preventDefault()

        if (input.value.trim() !== '') {
            onSubmit(input.value.trim())
        }
    })

    return {
        element: form,
        clear: () => results.replaceChildren(),
        message: (text) => results.replaceChildren(el('p', 'network-explorer__search-message', text)),
        results(entries, onPick) {
            results.replaceChildren(
                ...entries.map(({ label, hint, entry }) => {
                    const item = button('network-explorer__search-result', null, () => {
                        results.replaceChildren()
                        onPick(entry)
                    })
                    item.append(el('span', null, label), el('small', null, hint))

                    return item
                }),
            )
        },
    }
}

function chipList(chips, onOpen) {
    const list = el('span', 'network-explorer__chips')
    list.append(...chips.map((chip) => button('network-explorer__chip', chip.label, () => onOpen(chip.open))))

    return list
}

export function renderHighlights(container, highlights, onOpen) {
    const sections = highlights
        .filter((section) => section.rows.length > 0)
        .map((section) => {
            const box = el('section', 'network-explorer__insight')
            const list = el('ul', 'network-explorer__insight-list')

            for (const row of section.rows.slice(0, HIGHLIGHT_ROWS)) {
                const item = el('li', 'network-explorer__insight-row')

                if (row.chips) {
                    item.append(chipList(row.chips, onOpen))
                } else {
                    const label = row.open === undefined
                        ? el('span', 'network-explorer__insight-label', row.label)
                        : button('network-explorer__insight-link', row.label, () => onOpen(row.open))

                    label.title = row.label
                    item.append(label, el('span', 'network-explorer__insight-value', row.value))
                }

                list.append(item)
            }

            box.append(el('h3', 'network-explorer__insight-title', section.title), list)

            return box
        })

    container.replaceChildren(...sections)
    container.hidden = sections.length === 0
}

function card(data, onOpen) {
    const node = data.open === undefined
        ? el('div', 'network-explorer__card')
        : button('network-explorer__card network-explorer__card--action', null, () => onOpen(data.open))

    const heading = el('span', 'network-explorer__card-title')
    const title = el('span', null, data.title)
    title.title = data.title
    heading.append(title, el('span', null, data.value))

    const meta = el('span', 'network-explorer__card-meta')
    meta.append(...(data.meta ?? []).map((text) => el('span', null, text)))

    for (const flag of data.flags ?? []) {
        const item = el('span')
        item.append(swatch(flag.color), document.createTextNode(flag.label))
        meta.append(item)
    }

    node.append(heading, meta)

    if (data.members) {
        node.append(el('span', 'network-explorer__card-members', data.members))
    }

    if (data.chips?.length) {
        node.append(chipList(data.chips, onOpen))
    }

    return node
}

/**
 * Cards are added a page at a time, so thousands of networks stay cheap.
 */
export function renderCards(container, { cards, empty, heading, showMore }, onOpen) {
    if (cards.length === 0) {
        container.replaceChildren(el('p', 'network-explorer__empty', empty))

        return
    }

    const grid = el('div', 'network-explorer__cards')
    const more = button('network-explorer__button', showMore, () => append())
    let shown = 0

    function append() {
        grid.append(...cards.slice(shown, shown + PAGE_SIZE).map((data) => card(data, onOpen)))
        shown += PAGE_SIZE
        more.hidden = shown >= cards.length
    }

    container.replaceChildren(el('h3', 'network-explorer__heading', heading), grid, more)
    append()
}
