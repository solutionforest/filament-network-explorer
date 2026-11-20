<x-filament-panels::page>
    <div class="grid gap-6">
        <div class="rounded-xl border border-gray-200 p-6 dark:border-white/10">
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">
                {{ $mode === 'client' ? 'Shared device report' : 'Device · Account relationship map' }}
            </h2>
            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                @if ($mode === 'client')
                    A scoped, read-only view. Account identifiers and device fingerprints are redacted.
                @else
                    Suspected multi-account clusters — shared-device analysis. The interactive
                    three.js renderer is wired up in a later milestone.
                @endif
            </p>
        </div>

        <div
            class="flex min-h-[24rem] items-center justify-center rounded-xl border border-dashed border-gray-300 bg-gray-50 text-sm text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400"
            data-network-explorer-canvas
            data-network-explorer-mode="{{ $mode }}"
        >
            Graph canvas placeholder
        </div>
    </div>
</x-filament-panels::page>
