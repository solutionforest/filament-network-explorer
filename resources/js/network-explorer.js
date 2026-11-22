// Entry point for the renderer mounted by Filament's `HasJsRenderer`. Filament
// imports this module and calls the default export with `{ host, props }`.
//
// A custom explorer widget can reuse the whole shell:
//
//   import { createExplorer } from '.../network-explorer.js'
//   export default createExplorer({ id: 'payment-explorer', overviewEndpoint, overview, open, ... })
//
// See lib/explorers for the shape of a definition.

import { explorers } from './lib/explorers/index.js'
import { mountExplorer } from './lib/shell.js'

export function createExplorer(...definitions) {
    return function mount({ host, props }) {
        let current = null
        let destroy = () => {}

        function render(configuration = {}) {
            const serialised = JSON.stringify(configuration)

            if (serialised === current) {
                return
            }

            current = serialised
            destroy()

            const definition = definitions.find((candidate) => candidate.id === configuration.kind)
                ?? (definitions.length === 1 ? definitions[0] : null)

            destroy = definition ? mountExplorer(definition, host, configuration) : () => {}
        }

        render(props?.configuration)

        return {
            update: (next) => render(next?.configuration),
            destroy: () => destroy(),
        }
    }
}

export default createExplorer(...explorers)
