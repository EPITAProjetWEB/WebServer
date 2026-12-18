<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Logs')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $action = '';

    #[Url(except: '')]
    public string $user = '';

    #[Url(except: '')]
    public string $subject = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $until = '';

    /**
     * Make sure the user may read the audit log.
     */
    public function mount(): void
    {
        $this->authorize('logs.view');
    }

    /**
     * Go back to the first page whenever a filter changes.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['action', 'user', 'subject', 'from', 'until'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Clear every filter.
     */
    public function resetFilters(): void
    {
        $this->reset('action', 'user', 'subject', 'from', 'until');
        $this->resetPage();
    }

    /**
     * Determine whether any filter is set.
     */
    #[Computed]
    public function hasFilters(): bool
    {
        return $this->action !== '' || $this->user !== '' || $this->subject !== '' || $this->from !== '' || $this->until !== '';
    }

    /**
     * Get the filtered log entries, newest first.
     *
     * @return LengthAwarePaginator<int, AuditLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        return AuditLog::query()
            ->filter(
                action: AuditAction::tryFrom($this->action),
                user: trim($this->user),
                subject: trim($this->subject),
                from: $this->validDate($this->from),
                until: $this->validDate($this->until),
            )
            ->latest()
            ->latest('id')
            ->paginate(25);
    }

    /**
     * Keep a date filter only when it is a valid Y-m-d date, since it comes from the URL.
     */
    protected function validDate(string $date): ?string
    {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date ? $date : null;
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Logs') }}</flux:heading>
        <flux:subheading>{{ __('Every important action performed in the application, and who performed it.') }}</flux:subheading>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <flux:select wire:model.live="action" :label="__('Action')">
            <flux:select.option value="">{{ __('All actions') }}</flux:select.option>
            @foreach (AuditAction::cases() as $auditAction)
                <flux:select.option :value="$auditAction->value">{{ $auditAction->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model.live.debounce.300ms="user" :label="__('User')" :placeholder="__('Name or email')" icon="user" clearable />

        <flux:input wire:model.live.debounce.300ms="subject" :label="__('Subject')" :placeholder="__('Document title…')" icon="magnifying-glass" clearable />

        <flux:input type="date" wire:model.live="from" :label="__('From')" />

        <flux:input type="date" wire:model.live="until" :label="__('Until')" />
    </div>

    @if ($this->hasFilters)
        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="resetFilters" data-test="reset-filters-button">
            {{ __('Reset filters') }}
        </flux:button>
    @endif

    @if ($this->logs->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-16 text-center dark:border-zinc-700">
            <flux:icon.clipboard-document-list class="mx-auto size-10 text-zinc-400" />
            <flux:heading class="mt-4">
                {{ $this->hasFilters ? __('No log entry matches your filters') : __('No log entries yet') }}
            </flux:heading>
        </div>
    @else
        <flux:table :paginate="$this->logs">
            <flux:table.columns>
                <flux:table.column>{{ __('Date') }}</flux:table.column>
                <flux:table.column>{{ __('User') }}</flux:table.column>
                <flux:table.column>{{ __('Action') }}</flux:table.column>
                <flux:table.column>{{ __('Subject') }}</flux:table.column>
                <flux:table.column>{{ __('IP address') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->logs as $log)
                    <flux:table.row :key="$log->id">
                        <flux:table.cell class="whitespace-nowrap">{{ $log->created_at->translatedFormat('j M Y, H:i:s') }}</flux:table.cell>
                        <flux:table.cell class="max-w-xs truncate">
                            @if ($log->user_email === null)
                                <flux:text class="italic">{{ __('System') }}</flux:text>
                            @else
                                <span class="font-medium text-zinc-800 dark:text-white">{{ $log->user_name }}</span>
                                <flux:text size="sm">{{ $log->user_email }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$log->action->color()">{{ $log->action->label() }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="max-w-xs truncate">{{ $log->subject_label ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $log->ip_address ?? '—' }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" icon="eye" :href="route('logs.show', $log)" wire:navigate>
                                {{ __('Details') }}
                            </flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
