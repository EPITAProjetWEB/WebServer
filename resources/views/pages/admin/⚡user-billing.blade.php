<?php

use App\Actions\Billing\AdjustAiBalance;
use App\Actions\Billing\GrantComplimentarySubscription;
use App\Actions\Billing\RevokeComplimentarySubscription;
use App\Enums\AiCreditMovementType;
use App\Exceptions\BillingActionException;
use App\Models\AiCreditMovement;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\AiRequestQuota;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Stripe\Exception\ExceptionInterface as StripeException;

new class extends Component {
    use WithPagination;

    #[Locked]
    public User $user;

    public string $freeRequestsDelta = '0';

    public string $creditsDelta = '0';

    public string $reason = '';

    public string $complimentaryUntil = '';

    /**
     * Mount the component.
     */
    public function mount(User $user): void
    {
        $this->authorize('billing.view_all');

        $this->user = $user;
    }

    /**
     * Add or remove free requests and credits.
     */
    public function adjustBalance(AdjustAiBalance $adjustAiBalance): void
    {
        $this->authorize('billing.adjust');

        $validated = $this->validate([
            'freeRequestsDelta' => ['required', 'integer', 'between:-100000,100000'],
            'creditsDelta' => ['required', 'integer', 'between:-100000,100000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $adjustAiBalance->handle(
                $this->user,
                (int) $validated['freeRequestsDelta'],
                (int) $validated['creditsDelta'],
                $validated['reason'],
                Auth::user(),
            );
        } catch (BillingActionException $exception) {
            $this->addError('creditsDelta', $exception->getMessage());

            return;
        }

        $this->reset('freeRequestsDelta', 'creditsDelta', 'reason');
        $this->resetPage('activity');
        unset($this->balances, $this->movements);

        Flux::modal('adjust-balance')->close();
        Flux::toast(variant: 'success', text: __('Balance updated.'));
    }

    /**
     * Give the user the unlimited subscription for free, until the chosen date or until revoked.
     */
    public function grantComplimentarySubscription(GrantComplimentarySubscription $grantComplimentarySubscription): void
    {
        $this->authorize('billing.adjust');

        $validated = $this->validate([
            'complimentaryUntil' => ['nullable', 'date', 'after:today'],
        ]);

        $until = blank($validated['complimentaryUntil']) ? null : Carbon::parse($validated['complimentaryUntil'])->endOfDay();

        if (! $this->callStripe(fn () => $grantComplimentarySubscription->handle($this->user, $until, Auth::user()))) {
            return;
        }

        $this->reset('complimentaryUntil');
        unset($this->subscription, $this->balances);

        Flux::modal('grant-complimentary')->close();
        Flux::toast(variant: 'success', text: __('Complimentary subscription granted.'));
    }

    /**
     * End the user's complimentary subscription now.
     */
    public function revokeComplimentarySubscription(RevokeComplimentarySubscription $revokeComplimentarySubscription): void
    {
        $this->authorize('billing.adjust');

        if (! $this->callStripe(fn () => $revokeComplimentarySubscription->handle($this->user, Auth::user()))) {
            return;
        }

        unset($this->subscription, $this->balances);

        Flux::modal('revoke-complimentary')->close();
        Flux::toast(variant: 'success', text: __('Complimentary subscription revoked.'));
    }

    /**
     * Get the user's latest subscription.
     */
    #[Computed]
    public function subscription(): ?Subscription
    {
        /** @var Subscription|null */
        return $this->user->subscriptions()->with('grantedBy')->first();
    }

    /**
     * Get the user's balances and totals.
     *
     * @return array{unlimited: bool, remaining: int|null, free: int, credits: int, requests: int, requestsLast30Days: int, spent: string}
     */
    #[Computed]
    public function balances(): array
    {
        $user = $this->user->refresh();
        $quota = app(AiRequestQuota::class);
        $usage = $user->aiCreditMovements()->where('type', AiCreditMovementType::Usage);

        return [
            'unlimited' => $quota->hasUnlimitedAccess($user),
            'remaining' => $quota->remaining($user),
            'free' => $user->free_ai_requests,
            'credits' => $user->ai_credits,
            'requests' => (clone $usage)->count(),
            'requestsLast30Days' => (clone $usage)->where('created_at', '>=', now()->subDays(30))->count(),
            'spent' => (string) Number::currency($user->purchases()->sum('amount') / 100, in: 'EUR', locale: 'en'),
        ];
    }

    /**
     * Get the user's payments with their invoices, newest first.
     *
     * @return LengthAwarePaginator<int, Purchase>
     */
    #[Computed]
    public function payments(): LengthAwarePaginator
    {
        return $this->user->purchases()
            ->with('invoice')
            ->latest('paid_at')
            ->latest('id')
            ->paginate(5, pageName: 'payments');
    }

    /**
     * Get the movements of the user's balances (AI requests included), newest first.
     *
     * @return LengthAwarePaginator<int, AiCreditMovement>
     */
    #[Computed]
    public function movements(): LengthAwarePaginator
    {
        return $this->user->aiCreditMovements()
            ->with(['actor', 'purchase'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(10, pageName: 'activity');
    }

    /**
     * Run a Stripe-backed action, showing its failure to the administrator instead of crashing.
     */
    protected function callStripe(callable $callback): bool
    {
        try {
            $callback();

            return true;
        } catch (BillingActionException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());
        } catch (StripeException|IncompletePayment $exception) {
            report($exception);

            Flux::toast(variant: 'danger', text: __('Stripe refused the request: :message', ['message' => $exception->getMessage()]));
        }

        return false;
    }
}; ?>

<div class="space-y-8" data-test="user-billing">
    @php($canAdjust = auth()->user()->can('billing.adjust'))

    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg">{{ __('Billing and AI usage') }}</flux:heading>

            @if ($canAdjust)
                <flux:modal.trigger name="adjust-balance">
                    <flux:button size="sm" icon="adjustments-horizontal" data-test="open-adjust-balance">{{ __('Adjust balance') }}</flux:button>
                </flux:modal.trigger>
            @endif
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-admin.stat
                :label="__('AI requests left')"
                :value="$this->balances['unlimited'] ? __('Unlimited') : $this->balances['remaining']"
                :hint="__(':free free + :credits credits', ['free' => $this->balances['free'], 'credits' => $this->balances['credits']])"
                data-test="balance-remaining"
            />
            <x-admin.stat :label="__('AI requests made')" :value="$this->balances['requests']" :hint="__(':count in the last 30 days', ['count' => $this->balances['requestsLast30Days']])" />
            <x-admin.stat :label="__('Total spent')" :value="$this->balances['spent']" />
            <x-admin.stat
                :label="__('Subscription')"
                :value="match (true) {
                    $this->subscription === null || $this->subscription->ended() => __('None'),
                    $this->subscription->is_complimentary => __('Complimentary'),
                    $this->subscription->onGracePeriod() => __('Cancelled'),
                    $this->subscription->valid() => __('Active'),
                    default => __('Payment issue'),
                }"
                :hint="$this->subscription?->valid() && $this->subscription->ends_at ? __('Until :date', ['date' => $this->subscription->ends_at->format('M j, Y')]) : null"
                data-test="subscription-status"
            />
        </div>
    </div>

    {{-- Subscription --}}
    <div class="space-y-3">
        <flux:heading>{{ __('Subscription') }}</flux:heading>

        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:text>
                @if ($this->subscription === null || $this->subscription->ended())
                    {{ __('No active subscription.') }}
                @elseif ($this->subscription->is_complimentary)
                    {{ __('Complimentary subscription granted by :name on :date.', [
                        'name' => $this->subscription->grantedBy?->name ?? __('a deleted administrator'),
                        'date' => $this->subscription->created_at->format('M j, Y'),
                    ]) }}
                    {{ $this->subscription->ends_at ? __('Ends on :date.', ['date' => $this->subscription->ends_at->format('M j, Y')]) : __('No end date.') }}
                @elseif ($this->subscription->onGracePeriod())
                    {{ __('Paid subscription cancelled by the user, active until :date.', ['date' => $this->subscription->ends_at->format('M j, Y')]) }}
                @else
                    {{ __('Paid subscription since :date (Stripe status: :status).', ['date' => $this->subscription->created_at->format('M j, Y'), 'status' => $this->subscription->stripe_status]) }}
                @endif
            </flux:text>

            @if ($canAdjust)
                @if ($this->subscription?->valid() && $this->subscription->is_complimentary)
                    <flux:modal.trigger name="revoke-complimentary">
                        <flux:button size="sm" variant="danger" data-test="open-revoke-complimentary">{{ __('Revoke') }}</flux:button>
                    </flux:modal.trigger>
                @elseif (! $this->subscription?->valid())
                    <flux:modal.trigger name="grant-complimentary">
                        <flux:button size="sm" variant="primary" icon="gift" data-test="open-grant-complimentary">{{ __('Give subscription') }}</flux:button>
                    </flux:modal.trigger>
                @endif
            @endif
        </div>
    </div>

    {{-- Payments --}}
    <div class="space-y-3">
        <flux:heading>{{ __('Payments and invoices') }}</flux:heading>

        @if ($this->payments->isEmpty())
            <flux:text>{{ __('No payment yet.') }}</flux:text>
        @else
            <flux:table :paginate="$this->payments">
                <flux:table.columns>
                    <flux:table.column>{{ __('Date') }}</flux:table.column>
                    <flux:table.column>{{ __('Description') }}</flux:table.column>
                    <flux:table.column>{{ __('Amount') }}</flux:table.column>
                    <flux:table.column>{{ __('Invoice') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->payments as $payment)
                        <flux:table.row :key="'payment-'.$payment->id">
                            <flux:table.cell>{{ $payment->paid_at->format('M j, Y H:i') }}</flux:table.cell>
                            <flux:table.cell class="max-w-xs truncate">{{ $payment->description }}</flux:table.cell>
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
    </div>

    {{-- Activity --}}
    <div class="space-y-3">
        <flux:heading>{{ __('AI usage and balance history') }}</flux:heading>

        @if ($this->movements->isEmpty())
            <flux:text>{{ __('No AI request or balance change yet.') }}</flux:text>
        @else
            <flux:table :paginate="$this->movements">
                <flux:table.columns>
                    <flux:table.column>{{ __('Date') }}</flux:table.column>
                    <flux:table.column>{{ __('Event') }}</flux:table.column>
                    <flux:table.column>{{ __('Details') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Free requests') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Credits') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->movements as $movement)
                        <flux:table.row :key="'movement-'.$movement->id">
                            <flux:table.cell>{{ $movement->created_at->format('M j, Y H:i') }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$movement->type->color()">{{ $movement->type->label() }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="max-w-xs truncate">
                                @switch($movement->type)
                                    @case(App\Enums\AiCreditMovementType::Usage)
                                        {{ __('Paid with: :source', ['source' => $movement->coveredByLabel()]) }}
                                        @break
                                    @case(App\Enums\AiCreditMovementType::Purchase)
                                        {{ $movement->purchase?->description }}
                                        @break
                                    @default
                                        {{ $movement->reason }} · {{ $movement->actor?->name ?? __('deleted administrator') }}
                                @endswitch
                            </flux:table.cell>
                            @foreach ([$movement->free_requests_delta, $movement->credits_delta] as $delta)
                                <flux:table.cell align="end" @class(['text-green-600 dark:text-green-400' => $delta > 0, 'text-red-600 dark:text-red-400' => $delta < 0])>
                                    {{ $delta === 0 ? '—' : sprintf('%+d', $delta) }}
                                </flux:table.cell>
                            @endforeach
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    @if ($canAdjust)
        <flux:modal name="adjust-balance" class="w-full max-w-md">
            <form wire:submit="adjustBalance" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Adjust AI balance') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Use a negative number to remove. The user currently has :free free requests and :credits credits.', ['free' => $this->balances['free'], 'credits' => $this->balances['credits']]) }}</flux:text>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <flux:input wire:model="freeRequestsDelta" type="number" step="1" :label="__('Free requests')" />
                    <flux:input wire:model="creditsDelta" type="number" step="1" :label="__('Credits')" />
                </div>
                <flux:input wire:model="reason" :label="__('Reason')" :placeholder="__('e.g. Compensation for an outage')" required />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="confirm-adjust-balance">{{ __('Apply') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="grant-complimentary" class="w-full max-w-md">
            <form wire:submit="grantComplimentarySubscription" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Give a subscription') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Creates a free :name subscription in Stripe (100% coupon). Leave the end date empty to keep it until you revoke it.', ['name' => config('billing.subscription.name')]) }}</flux:text>
                </div>

                <flux:input wire:model="complimentaryUntil" type="date" :label="__('End date (optional)')" :min="now()->addDay()->toDateString()" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="confirm-grant-complimentary">{{ __('Give subscription') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="revoke-complimentary" class="w-full max-w-md">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Revoke the complimentary subscription?') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('The subscription is cancelled in Stripe now, and the user goes back to their free requests and credits.') }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Keep it') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="revokeComplimentarySubscription" data-test="confirm-revoke-complimentary">{{ __('Revoke') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
