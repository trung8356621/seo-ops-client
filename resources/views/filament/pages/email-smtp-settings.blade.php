<x-filament-panels::page>
    @php
        $status = strtolower((string) ($this->status ?? 'not_configured'));
        $statusLabel = match ($status) {
            'configured' => __('smtp.status_configured'),
            'disabled' => __('smtp.status_disabled'),
            'test_failed' => __('smtp.status_test_failed'),
            'test_successful' => __('smtp.status_test_successful'),
            default => __('smtp.status_not_configured'),
        };
        $statusColor = match ($status) {
            'test_successful' => 'success',
            'test_failed' => 'danger',
            'disabled' => 'warning',
            'configured' => 'warning',
            default => 'gray',
        };
    @endphp

    <div class="space-y-6">
        <div class="flex flex-wrap items-center gap-3">
            <x-filament::badge :color="$statusColor">{{ $statusLabel }}</x-filament::badge>
            @if ($this->hasPassword)
                <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('smtp.password_stored') }}</span>
            @endif
            @if ($this->hasPassword && ! $this->passwordDecryptable)
                <span class="text-sm text-danger-600 dark:text-danger-400">{{ __('smtp.password_undecryptable_badge') }}</span>
            @endif
            @if (filled($this->lastTestAt))
                <span class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __('smtp.last_test_at', ['at' => $this->lastTestAt]) }}
                </span>
            @endif
        </div>

        @if (filled($this->readinessError) && in_array($status, ['not_configured', 'disabled'], true))
            <div class="rounded-lg border border-warning-300 bg-warning-50 p-3 text-sm text-warning-800 dark:border-warning-500/40 dark:bg-warning-500/10 dark:text-warning-200">
                {{ $this->readinessError }}
            </div>
        @endif

        @if (filled($this->lastTestError) && $status === 'test_failed')
            <div class="rounded-lg border border-danger-300 bg-danger-50 p-3 text-sm text-danger-700 dark:border-danger-500/40 dark:bg-danger-500/10 dark:text-danger-300">
                {{ $this->lastTestError }}
            </div>
        @endif

        <form wire:submit="save" class="space-y-6">
            {{ $this->form }}

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ __('smtp.save') }}</span>
                    <span wire:loading wire:target="save" class="inline-flex items-center gap-2">
                        <x-filament::loading-indicator class="h-4 w-4" />
                        {{ __('smtp.saving') }}
                    </span>
                </x-filament::button>

                <x-filament::button
                    color="gray"
                    type="button"
                    wire:click="sendTestEmail"
                    wire:loading.attr="disabled"
                    wire:target="sendTestEmail"
                >
                    <span wire:loading.remove wire:target="sendTestEmail">{{ __('smtp.send_test') }}</span>
                    <span wire:loading wire:target="sendTestEmail" class="inline-flex items-center gap-2">
                        <x-filament::loading-indicator class="h-4 w-4" />
                        {{ __('smtp.sending_test') }}
                    </span>
                </x-filament::button>
            </div>
        </form>

        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('smtp.help') }}</p>
    </div>
</x-filament-panels::page>
