<?php

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('AI costs')] class extends Component {
    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->authorize('costs.view');
    }

    /**
     * Get the usage totals of the AI requests.
     *
     * TODO: hardcoded until the AI feature provides its usage table.
     *
     * @return array{requests: int, promptTokens: int, completionTokens: int, cost: float}
     */
    #[Computed]
    public function totals(): array
    {
        return ['requests' => 0, 'promptTokens' => 0, 'completionTokens' => 0, 'cost' => 0.0];
    }

    /**
     * Get the usage and cost of each model, most expensive first.
     *
     * Rows expose: model, requests, prompt_tokens, completion_tokens, cost.
     *
     * TODO: hardcoded until the AI feature provides its usage table.
     *
     * @return Collection<int, object>
     */
    #[Computed]
    public function byModel(): Collection
    {
        return collect();
    }

    /**
     * Get the usage and cost of each user, most expensive first.
     *
     * Rows expose: user_id (null for deleted accounts), user_name, user_email,
     * requests, prompt_tokens, completion_tokens, cost.
     *
     * TODO: hardcoded until the AI feature provides its usage table.
     *
     * @return Collection<int, object>
     */
    #[Computed]
    public function byUser(): Collection
    {
        return collect();
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('AI costs') }}</flux:heading>
            <flux:subheading>{{ __('Estimated usage and cost of AI requests, in US dollars') }}</flux:subheading>
        </div>
    </div>

    <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('AI usage is not tracked yet')" :text="__('The figures below are placeholders until the AI feature is connected.')" data-test="costs-placeholder" />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-admin.stat :label="__('Estimated cost')" :value="'$'.number_format($this->totals['cost'], 4)" data-test="total-cost" />
        <x-admin.stat :label="__('Requests')" :value="number_format($this->totals['requests'])" data-test="total-requests" />
        <x-admin.stat :label="__('Prompt tokens')" :value="number_format($this->totals['promptTokens'])" />
        <x-admin.stat :label="__('Completion tokens')" :value="number_format($this->totals['completionTokens'])" />
    </div>

    <div class="space-y-3">
        <flux:heading>{{ __('By model') }}</flux:heading>

        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-start text-sm">
                <thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">
                <tr>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Model') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Requests') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Prompt tokens') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Completion tokens') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Estimated cost') }}</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                @forelse ($this->byModel as $row)
                    <tr wire:key="model-{{ $row->model }}" data-test="model-row">
                        <td class="px-4 py-3 font-medium text-zinc-900 dark:text-white">{{ $row->model }}</td>
                        <td class="px-4 py-3 text-end">{{ number_format($row->requests) }}</td>
                        <td class="px-4 py-3 text-end">{{ number_format($row->prompt_tokens) }}</td>
                        <td class="px-4 py-3 text-end">{{ number_format($row->completion_tokens) }}</td>
                        <td class="px-4 py-3 text-end">${{ number_format((float) $row->cost, 4) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-zinc-500">{{ __('No AI request yet.') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="space-y-3">
        <flux:heading>{{ __('By user') }}</flux:heading>
        <flux:text>{{ __('The most expensive users.') }}</flux:text>

        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-start text-sm">
                <thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">
                <tr>
                    <th class="px-4 py-3 text-start font-medium">{{ __('User') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Requests') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Prompt tokens') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Completion tokens') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Estimated cost') }}</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                @forelse ($this->byUser as $row)
                    <tr wire:key="cost-user-{{ $row->user_id ?? 'deleted' }}" data-test="user-cost-row">
                        <td class="px-4 py-3">
                            @if ($row->user_id === null)
                                <div class="font-medium text-zinc-900 dark:text-white">{{ __('Deleted accounts') }}</div>
                            @else
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $row->user_name }}</div>
                                <div class="text-zinc-500 dark:text-zinc-400">{{ $row->user_email }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-end">{{ number_format($row->requests) }}</td>
                        <td class="px-4 py-3 text-end">{{ number_format($row->prompt_tokens) }}</td>
                        <td class="px-4 py-3 text-end">{{ number_format($row->completion_tokens) }}</td>
                        <td class="px-4 py-3 text-end">${{ number_format((float) $row->cost, 4) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-zinc-500">{{ __('No AI request yet.') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
