<?php

use App\Enums\AiCreditMovementType;
use App\Enums\PurchaseType;
use App\Models\AiCreditMovement;
use App\Models\Purchase;
use App\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Billing')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->authorize('billing.view_all');
    }

    /**
     * Go back to the first page when a filter changes.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Get the revenue, subscription and usage figures.
     *
     * Amounts are VAT included and assume a single currency (EUR).
     *
     * @return array<string, int|string>
     */
    #[Computed]
    public function statistics(): array
    {
        $activeSubscriptions = Subscription::query()
            ->where('type', config('billing.subscription.type'))
            ->whereIn('stripe_status', ['active', 'trialing'])
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));

        $money = fn (int|string $cents): string => (string) Number::currency(((int) $cents) / 100, in: 'EUR', locale: 'en');

        return [
            'revenueThisMonth' => $money(Purchase::query()->where('paid_at', '>=', now()->startOfMonth())->sum('amount')),
            'revenueTotal' => $money(Purchase::query()->sum('amount')),
            'paidSubscribers' => (clone $activeSubscriptions)->where('is_complimentary', false)->count(),
            'complimentarySubscribers' => (clone $activeSubscriptions)->where('is_complimentary', true)->count(),
            'creditsSold' => (int) Purchase::query()->where('type', PurchaseType::CreditPack)->sum('credits'),
            'aiRequestsLast30Days' => AiCreditMovement::query()
                ->where('type', AiCreditMovementType::Usage)
                ->where('created_at', '>=', now()->subDays(30))
                ->count(),
        ];
    }

    /**
     * Get the latest payments of every user, filtered by user, invoice number and type.
     *
     * @return LengthAwarePaginator<int, Purchase>
     */
    #[Computed]
    public function payments(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return Purchase::query()
            ->with(['user', 'invoice'])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereHas('user', fn (Builder $query) => $query
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%'))
                ->orWhereHas('invoice', fn (Builder $query) => $query
                    ->where('number', 'like', '%'.$search.'%')
                    ->orWhere('buyer->email', 'like', '%'.$search.'%'))))
            ->when(PurchaseType::tryFrom($this->type), fn (Builder $query, PurchaseType $type) => $query->where('type', $type))
            ->latest('paid_at')
            ->latest('id')
            ->paginate(20);
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Billing') }}</flux:heading>
        <flux:subheading>{{ __('Payments, invoices and subscriptions of every user') }}</flux:subheading>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-admin.stat :label="__('Revenue this month')" :value="$this->statistics['revenueThisMonth']" :hint="__('VAT included')" data-test="stat-revenue-month" />
        <x-admin.stat :label="__('Total revenue')" :value="$this->statistics['revenueTotal']" :hint="__('VAT included')" data-test="stat-revenue-total" />
        <x-admin.stat :label="__('Credits sold')" :value="$this->statistics['creditsSold']" />
        <x-admin.stat :label="__('Paid subscribers')" :value="$this->statistics['paidSubscribers']" data-test="stat-paid-subscribers" />
        <x-admin.stat :label="__('Complimentary subscribers')" :value="$this->statistics['complimentarySubscribers']" data-test="stat-complimentary-subscribers" />
        <x-admin.stat :label="__('AI requests')" :value="$this->statistics['aiRequestsLast30Days']" :hint="__('Last 30 days')" />
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search by user or invoice number')"
            clearable
            class="max-w-sm"
        />

        <flux:select wire:model.live="type" class="max-w-48">
            <flux:select.option value="">{{ __('All payments') }}</flux:select.option>
            @foreach (App\Enums\PurchaseType::cases() as $purchaseType)
                <flux:select.option :value="$purchaseType->value">{{ $purchaseType->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->payments->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-16 text-center dark:border-zinc-700">
            <flux:icon.receipt-percent class="mx-auto size-10 text-zinc-400" />
            <flux:heading class="mt-4">{{ __('No payment found') }}</flux:heading>
        </div>
    @else
        <flux:table :paginate="$this->payments">
            <flux:table.columns>
                <flux:table.column>{{ __('Date') }}</flux:table.column>
                <flux:table.column>{{ __('User') }}</flux:table.column>
                <flux:table.column>{{ __('Description') }}</flux:table.column>
                <flux:table.column>{{ __('Type') }}</flux:table.column>
                <flux:table.column>{{ __('Amount') }}</flux:table.column>
                <flux:table.column>{{ __('Invoice') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->payments as $payment)
                    <flux:table.row :key="$payment->id">
                        <flux:table.cell>{{ $payment->paid_at->format('M j, Y H:i') }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($payment->user)
                                @can('users.view')
                                    <flux:link :href="route('admin.users.edit', $payment->user)" wire:navigate>{{ $payment->user->name }}</flux:link>
                                @else
                                    {{ $payment->user->name }}
                                @endcan
                                <div class="text-xs text-zinc-500">{{ $payment->user->email }}</div>
                            @else
                                <span class="text-zinc-500">{{ $payment->invoice?->buyer['name'] ?? __('Deleted account') }}</span>
                                <div class="text-xs text-zinc-500">{{ __('Deleted account') }}</div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="max-w-xs truncate">{{ $payment->description }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$payment->type === App\Enums\PurchaseType::Subscription ? 'purple' : 'green'">{{ $payment->type->label() }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell variant="strong">{{ $payment->formattedAmount() }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($payment->invoice)
                                <div class="flex items-center gap-1">
                                    <flux:text class="me-2">{{ $payment->invoice->number }}</flux:text>
                                    <flux:button size="xs" icon="arrow-down-tray" :href="route('billing.invoices.download', [$payment->invoice, 'pdf'])">PDF</flux:button>
                                    <flux:button size="xs" icon="code-bracket" :href="route('billing.invoices.download', [$payment->invoice, 'xml'])">XML</flux:button>
                                </div>
                            @else
                                —
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
