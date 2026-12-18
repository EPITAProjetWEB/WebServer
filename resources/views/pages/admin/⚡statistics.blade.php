<?php

use App\Enums\AiCreditMovementType;
use App\Models\AiCreditMovement;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Statistics')] class extends Component {
    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->authorize('stats.view');
    }

    /**
     * Get the global counters, with the activity of the last 30 days.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function statistics(): array
    {
        $since = now()->subDays(30);

        return [
            'users' => User::query()->count(),
            'activeUsers' => User::query()->whereNull('disabled_at')->count(),
            'disabledUsers' => User::query()->whereNotNull('disabled_at')->count(),
            'verifiedUsers' => User::query()->whereNotNull('email_verified_at')->count(),
            'newUsers' => User::query()->where('created_at', '>=', $since)->count(),
            'documents' => Document::query()->count(),
            'newDocuments' => Document::query()->where('created_at', '>=', $since)->count(),
            'aiRequests' => AiCreditMovement::query()->where('type', AiCreditMovementType::Usage)->count(),
            'newAiRequests' => AiCreditMovement::query()->where('type', AiCreditMovementType::Usage)->where('created_at', '>=', $since)->count(),
        ];
    }

    /**
     * Get the users owning the most documents.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function topUsers(): Collection
    {
        return User::query()
            ->has('documents')
            ->withCount('documents')
            ->orderByDesc('documents_count')
            ->limit(5)
            ->get();
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Statistics') }}</flux:heading>
        <flux:subheading>{{ __('Global figures for the whole application') }}</flux:subheading>
    </div>

    <div class="space-y-3">
        <flux:heading>{{ __('Users') }}</flux:heading>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-admin.stat :label="__('Accounts')" :value="$this->statistics['users']" data-test="stat-users" />
            <x-admin.stat :label="__('Active accounts')" :value="$this->statistics['activeUsers']" data-test="stat-active-users" />
            <x-admin.stat :label="__('Disabled accounts')" :value="$this->statistics['disabledUsers']" data-test="stat-disabled-users" />
            <x-admin.stat :label="__('Verified emails')" :value="$this->statistics['verifiedUsers']" />
        </div>
    </div>

    <div class="space-y-3">
        <flux:heading>{{ __('Activity') }}</flux:heading>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-admin.stat :label="__('Documents')" :value="$this->statistics['documents']" data-test="stat-documents" />
            <x-admin.stat :label="__('AI requests')" :value="$this->statistics['aiRequests']" data-test="stat-ai-requests" />
            <x-admin.stat :label="__('New accounts')" :value="$this->statistics['newUsers']" :hint="__('Last 30 days')" />
            <x-admin.stat :label="__('New documents')" :value="$this->statistics['newDocuments']" :hint="__('Last 30 days')" />
            <x-admin.stat :label="__('AI requests')" :value="$this->statistics['newAiRequests']" :hint="__('Last 30 days')" />
        </div>
    </div>

    <div class="space-y-3">
        <flux:heading>{{ __('Users with the most documents') }}</flux:heading>

        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-start text-sm">
                <thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">
                <tr>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Name') }}</th>
                    <th class="px-4 py-3 text-end font-medium">{{ __('Documents') }}</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                @forelse ($this->topUsers as $user)
                    <tr wire:key="top-user-{{ $user->id }}">
                        <td class="px-4 py-3">
                            <div class="font-medium text-zinc-900 dark:text-white">{{ $user->name }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">{{ $user->email }}</div>
                        </td>
                        <td class="px-4 py-3 text-end">{{ $user->documents_count }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="2" class="px-4 py-6 text-center text-zinc-500">{{ __('No document yet.') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
