import assert from 'node:assert/strict'
import { test } from 'node:test'

import { explorers } from '../../resources/js/lib/explorers/index.js'
import { pickLabels } from '../../resources/js/lib/shell.js'
import { createLabeller, createTranslator } from '../../resources/js/lib/text.js'

const context = (overrides = {}) => ({
    t: (key) => key,
    label: String,
    stat: (key, value) => ({ label: key, value }),
    thresholds: { critical: 100, warning: 40 },
    ...overrides,
})

test('every explorer has an id, a legend and either an overview or a start', () => {
    assert.deepEqual(explorers.map((explorer) => explorer.id), ['entity-map', 'referral-explorer', 'follow-explorer', 'shared-explorer'])

    for (const explorer of explorers) {
        assert.ok(explorer.legend(context()).length > 0)
        assert.ok(explorer.start || (explorer.overviewEndpoint && explorer.overview && explorer.open))
    }
})

test('overviews tolerate an empty payload', () => {
    for (const explorer of explorers.filter((candidate) => candidate.overview)) {
        const view = explorer.overview({}, context())

        assert.deepEqual(view.cards, [])
        assert.ok(view.empty)
    }
})

test('cards open by the id the server sent, not the label', () => {
    const referral = explorers.find((explorer) => explorer.id === 'referral-explorer')
    const view = referral.overview(
        { referral: { networks: [{ id: 'handle-abc', size: 3 }] } },
        context({ label: () => '#12345678' }),
    )

    assert.equal(view.cards[0].open, 'handle-abc')
    assert.equal(view.cards[0].title, '#12345678')
})

test('client follow explorer has no id box', () => {
    const follow = explorers.find((explorer) => explorer.id === 'follow-explorer')

    assert.equal(follow.opener(context({ client: true })), null)
    assert.ok(follow.opener(context({ client: false })))
})

test('there is one search box: names when registered, otherwise the id box', () => {
    for (const explorer of explorers.filter((candidate) => candidate.id !== 'entity-map')) {
        assert.equal(explorer.search(context({ nodeSearch: false })), null, explorer.id)
        assert.ok(explorer.search(context({ nodeSearch: true })), explorer.id)
        assert.equal(explorer.search(context({ nodeSearch: true, client: true })), null, explorer.id)
    }

    const follow = explorers.find((explorer) => explorer.id === 'follow-explorer')

    assert.equal(follow.opener(context({ nodeSearch: true })), null)
})

test('translator replaces placeholders and picks plurals', () => {
    const t = createTranslator({ stats: { users: ':count user|:count users' }, depth: 'Level :count' })

    assert.equal(t('stats.users', { count: 1 }), '1 user')
    assert.equal(t('stats.users', { count: 0 }), '0 users')
    assert.equal(t('depth', { count: 4 }), 'Level 4')
    assert.equal(t('missing.key'), 'missing.key')
})

test('labeller reads the same for a handle and a token of one person', () => {
    const labeller = createLabeller()
    labeller.learn({ labels: { 'handle-xyz': '#c04e5f92' } })

    assert.equal(labeller.label('handle-xyz'), '#c04e5f92')
    assert.equal(labeller.label('redacted-c04e5f9236bff268'), '#c04e5f92')
    assert.equal(labeller.label('creator-1'), 'creator-1')
})

test('labels go to roots first, then the largest dots', () => {
    const nodes = [{ id: 'a', radius: 9 }, { id: 'b', radius: 2, isRoot: true }, { id: 'c', radius: 5 }]

    assert.deepEqual(pickLabels(nodes, 2).map((node) => node.id), ['b', 'a'])
})
