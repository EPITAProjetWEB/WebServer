<?php

use App\Models\AiRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('AI costs')] class extends Component {
    /**
     * The period to report on: a number of days, or "all".
     */
    #[Url]
    public string $period = '30';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->authorize('costs.view');
    }

    /**
     * Get the start of the selected period, or null to report on everything.
     */
    #[Computed]
    public function since(): ?CarbonImmutable
    {
        return in_array($this->period, ['7', '30', '90'], true)
            ? now()->subDays((int) $this->period)
            : null;
    }

    /**
     * Get the AI requests made during the selected period.
     *
     * @return Builder<AiRequest>
     */
    protected function requestsInPeriod(): Builder
    {
        return AiRequest::query()
            ->when($this->since, fn (Builder $query, CarbonImmutable $since) => $query->where('ai_requests.created_at', '>=', $since));
    }

    /**
     * Get the totals for the selected period.
     *
     * @return array{requests: int, promptTokens: int, completionTokens: int, cost: float}
     */
    #[Computed]
    public function totals(): array
    {
        $row = $this->requestsInPeriod()
            ->toBase()
            ->selectRaw('count(*) as requests, coalesce(sum(prompt_tokens), 0) as prompt_tokens, coalesce(sum(completion_tokens), 0) as completion_tokens, coalesce(sum(estimated_cost), 0) as cost')
            ->first();

        return [
            'requests' => (int) $row->requests,
            'promptTokens' => (int) $row->prompt_tokens,
            'completionTokens' => (int) $row->completion_tokens,
            'cost' => (float) $row->cost,
        ];
    }

    /**
     * Get the usage and cost of each model, most expensive first.
     *
     * @return Collection<int, object>
     */
    #[Computed]
    public function byModel(): Collection
    {
        return $this->requestsInPeriod()
            ->toBase()
            ->selectRaw('model, count(*) as requests, sum(prompt_tokens) as prompt_tokens, sum(completion_tokens) as completion_tokens, sum(estimated_cost) as cost')
            ->groupBy('model')
            ->orderByDesc('cost')
            ->get();
    }

    /**
     * Get the usage and cost of each user, most expensive first.
     *
     * Requests of deleted accounts are kept for accounting and have no user.
     *
     * @return Collection<int, object>
     */
    #[Computed]
    public function byUser(): Collection
    {
        return $this->requestsInPeriod()
            ->toBase()
            ->leftJoin('users', 'users.id', '=', 'ai_requests.user_id')
            ->selectRaw('ai_requests.user_id, users.name as user_name, users.email as user_email, count(*) as requests, sum(ai_requests.prompt_tokens) as prompt_tokens, sum(ai_requests.completion_tokens) as completion_tokens, sum(ai_requests.estimated_cost) as cost')
            ->groupBy('ai_requests.user_id', 'users.name', 'users.email')
            ->orderByDesc('cost')
            ->limit(20)
            ->get();
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('AI costs') }}</flux:heading>
            <flux:subheading>{{ __('Estimated usage and cost of AI requests, in US dollars') }}</flux:subheading>
        </div>

        <div class="w-48">
            <flux:select wire:model.live="period" :label="__('Period')" data-test="period-select">
                <flux:select.option value="7">{{ __('Last 7 days') }}</flux:select.option>
                <flux:select.option value="30">{{ __('Last 30 days') }}</flux:select.option>
                <flux:select.option value="90">{{ __('Last 90 days') }}</flux:select.option>
                <flux:select.option value="all">{{ __('All time') }}</flux:select.option>
            </flux:select>
        </div>
    </div>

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
                            <td colspan="5" class="px-4 py-6 text-center text-zinc-500">{{ __('No AI request in this period.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="space-y-3">
        <flux:heading>{{ __('By user') }}</flux:heading>
        <flux:text>{{ __('The 20 most expensive users of the period.') }}</flux:text>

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
                            <td colspan="5" class="px-4 py-6 text-center text-zinc-500">{{ __('No AI request in this period.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
