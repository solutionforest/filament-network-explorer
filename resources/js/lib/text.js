// Pure text helpers. The wording comes from the Laravel translations that the
// widget passes in, so there is no English in the JavaScript.

/**
 * `t('stats.users', { count: 2 })`. A `one|many` line picks by `count`.
 */
export function createTranslator(lines = {}) {
    return function t(key, replace = {}) {
        const line = key.split('.').reduce((value, part) => value?.[part], lines)

        if (typeof line !== 'string') {
            return key
        }

        const forms = line.split('|')
        const chosen = forms.length === 2 && Number(replace.count) !== 1 ? forms[1] : forms[0]

        return chosen.replace(/:([a-z_]+)/g, (match, name) => (name in replace ? String(replace[name]) : match))
    }
}

/**
 * How an id is shown. The server sends a short label for every encrypted
 * handle, and a keyed token is shortened the same way, so one person reads the
 * same on every screen of a client panel.
 */
export function createLabeller() {
    const labels = new Map()

    return {
        learn(payload) {
            for (const [id, label] of Object.entries(payload?.labels ?? {})) {
                labels.set(id, label)
            }
        },
        label(id) {
            const value = String(id ?? '')

            if (labels.has(value)) {
                return labels.get(value)
            }

            return value.replace(/^redacted-([0-9a-f]{8})[0-9a-f]*$/, '#$1')
        },
    }
}

export function percent(value, digits = 0) {
    return `${((Number(value) || 0) * 100).toFixed(digits)}%`
}
