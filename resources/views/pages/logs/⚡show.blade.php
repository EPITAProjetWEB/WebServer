<?php

use App\Models\AuditLog;
use App\Models\Document;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public AuditLog $auditLog;

    /**
     * Load the log entry with the user and the subject, when they still exist.
     */
    public function mount(AuditLog $auditLog): void
    {
        $this->authorize('logs.view');

        $this->auditLog = $auditLog->load(['user', 'subject']);
    }

    /**
     * Get the URL of the subject's page, when it still exists and the user may open it.
     */
    #[Computed]
    public function subjectUrl(): ?string
    {
        $subject = $this->auditLog->subject;

        if ($subject instanceof Document && auth()->user()->can('view', $subject)) {
            return route('documents.show', $subject);
        }

        return null;
    }

    /**
     * Format a property value for display: changes as "old → new", lists as JSON.
     */
    public function formatProperty(mixed $value): string
    {
        if (is_array($value) && array_key_exists('old', $value) && array_key_exists('new', $value)) {
            return $this->formatProperty($value['old']).' → '.$this->formatProperty($value['new']);
        }

        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? __('Yes') : __('No'),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }

    /**
     * Set the page title to the action.
     */
    public function render(): mixed
    {
        return $this->view()->title(__('Log #:id', ['id' => $this->auditLog->id]));
    }
}; ?>

<section class="w-full space-y-6">
    <flux:breadcrumbs>
        <flux:breadcrumbs.item :href="route('logs.index')" wire:navigate>{{ __('Logs') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>#{{ $auditLog->id }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-2">
            <flux:heading size="xl" level="1">{{ $auditLog->action->label() }}</flux:heading>
            <flux:badge size="sm" :color="$auditLog->action->color()">{{ $auditLog->action->value }}</flux:badge>
        </div>

        <flux:button icon="arrow-left" size="sm" :href="route('logs.index')" wire:navigate>{{ __('Back to logs') }}</flux:button>
    </div>

    <dl class="grid grid-cols-1 gap-4 rounded-xl border border-zinc-200 p-4 text-sm sm:grid-cols-2 dark:border-zinc-700">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Date') }}</dt>
            <dd class="font-medium text-zinc-800 dark:text-white">{{ $auditLog->created_at->translatedFormat('j M Y, H:i:s') }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('User') }}</dt>
            <dd class="font-medium text-zinc-800 dark:text-white" data-test="log-user">
                @if ($auditLog->user_email === null)
                    <span class="italic">{{ __('System') }}</span>
                @else
                    {{ $auditLog->user_name }} &lt;{{ $auditLog->user_email }}&gt;
                    @if ($auditLog->hasDeletedUser())
                        <flux:badge size="sm" color="red" class="ms-1">{{ __('Deleted user') }}</flux:badge>
                    @endif
                @endif
            </dd>
        </div>
        <div class="min-w-0">
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Subject') }}</dt>
            <dd class="truncate font-medium text-zinc-800 dark:text-white">
                @if ($auditLog->subject_label === null)
                    —
                @elseif ($this->subjectUrl !== null)
                    <flux:link :href="$this->subjectUrl" wire:navigate>{{ $auditLog->subject_label }}</flux:link>
                @else
                    {{ $auditLog->subject_label }}
                    @if ($auditLog->subject_type !== null && $auditLog->subject === null)
                        <flux:badge size="sm" class="ms-1">{{ __('Deleted') }}</flux:badge>
                    @endif
                @endif
                @if ($auditLog->subject_type !== null)
                    <flux:text size="sm">{{ class_basename($auditLog->subject_type) }} #{{ $auditLog->subject_id }}</flux:text>
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('IP address') }}</dt>
            <dd class="font-medium text-zinc-800 dark:text-white">{{ $auditLog->ip_address ?? '—' }}</dd>
        </div>
        <div class="min-w-0 sm:col-span-2">
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('User agent') }}</dt>
            <dd class="break-words font-medium text-zinc-800 dark:text-white">{{ $auditLog->user_agent ?? '—' }}</dd>
        </div>
    </dl>

    <div class="space-y-3">
        <flux:heading size="lg">{{ __('Details') }}</flux:heading>

        @if (empty($auditLog->properties))
            <flux:text>{{ __('No additional details.') }}</flux:text>
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Field') }}</flux:table.column>
                    <flux:table.column>{{ __('Value') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($auditLog->properties as $key => $value)
                        <flux:table.row :key="$key">
                            <flux:table.cell variant="strong">{{ Str::headline($key) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-normal break-words">{{ $this->formatProperty($value) }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>
</section>
