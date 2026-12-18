<?php

use App\Enums\AuditAction;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Billing\AiRequestQuota;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;
use App\Models\Subscription;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Stripe\Exception\ExceptionInterface as StripeException;

new #[Title('Billing')] class extends Component {
    use WithPagination;

    /**
     * Send the user to Stripe Checkout to buy the given credit pack.
     */
    public function buyPack(string $pack): void
    {
        $this->authorize('billing.manage');

        $definition = config('billing.packs.'.$pack);

        abort_unless(is_array($definition), 404);

        $this->redirectToStripe(fn (User $user): string => $user->checkoutCharge(
            $definition['price'],
            __(':name (:credits AI credits)', ['name' => $definition['name'], 'credits' => $definition['credits']]),
            sessionOptions: [
                ...$this->checkoutUrls(),
                'billing_address_collection' => 'required',
                'metadata' => ['pack' => $pack],
            ],
        )->url);
    }

    /**
     * Send the user to Stripe Checkout to start the unlimited subscription.
     */
    public function subscribe(): void
    {
        $this->authorize('billing.manage');

        $priceId = config('billing.subscription.price_id');

        if (blank($priceId)) {
            Flux::toast(variant: 'danger', text: __('Subscriptions are not configured yet. Please try again later.'));

            return;
        }

        if ($this->subscription?->valid()) {
            return;
        }

        $this->redirectToStripe(fn (User $user): string => $user->newSubscription(config('billing.subscription.type'), $priceId)
            ->checkout([
                ...$this->checkoutUrls(),
                'billing_address_collection' => 'required',
            ])->url);
    }

    /**
     * Cancel the subscription at the end of the current period.
     */
    public function cancelSubscription(AuditLogger $auditLogger): void
    {
        $this->authorize('billing.manage');

        $subscription = $this->subscription;

        if ($subscription === null || $subscription->is_complimentary || ! $subscription->active() || $subscription->onGracePeriod()) {
            return;
        }

        if (! $this->callStripe(fn () => $subscription->cancel())) {
            return;
        }

        $auditLogger->log(AuditAction::SubscriptionCancelled, Auth::user(), ['ends_at' => $subscription->ends_at?->toIso8601String()]);

        unset($this->subscription);
        Flux::modal('cancel-subscription')->close();
        Flux::toast(variant: 'success', text: __('Your subscription is cancelled. You keep unlimited requests until :date.', [
            'date' => $subscription->ends_at?->format('F j, Y'),
        ]));
    }

    /**
     * Resume a cancelled subscription that is still in its grace period.
     */
    public function resumeSubscription(AuditLogger $auditLogger): void
    {
        $this->authorize('billing.manage');

        $subscription = $this->subscription;

        if ($subscription === null || $subscription->is_complimentary || ! $subscription->onGracePeriod()) {
            return;
        }

        if (! $this->callStripe(fn () => $subscription->resume())) {
            return;
        }

        $auditLogger->log(AuditAction::SubscriptionResumed, Auth::user());

        unset($this->subscription);
        Flux::toast(variant: 'success', text: __('Your subscription is resumed.'));
    }

    /**
     * Send the user to the Stripe customer portal to manage payment methods.
     */
    public function manageBilling(): void
    {
        $this->authorize('billing.manage');

        $this->redirectToStripe(fn (User $user): string => $user->billingPortalUrl(route('billing.edit')));
    }

    /**
     * Get the user's subscription, if they ever subscribed.
     */
    #[Computed]
    public function subscription(): ?Subscription
    {
        return Auth::user()->subscription(config('billing.subscription.type'));
    }

    /**
     * Get the user's AI request balances.
     *
     * @return array{unlimited: bool, remaining: int|null, free: int, credits: int}
     */
    #[Computed]
    public function usage(): array
    {
        $user = Auth::user()->refresh();
        $quota = app(AiRequestQuota::class);

        return [
            'unlimited' => $quota->hasUnlimitedAccess($user),
            'remaining' => $quota->remaining($user),
            'free' => $user->free_ai_requests,
            'credits' => $user->ai_credits,
        ];
    }

    /**
     * Get the user's purchases with their invoices, newest first.
     *
     * @return LengthAwarePaginator<int, Purchase>
     */
    #[Computed]
    public function purchases(): LengthAwarePaginator
    {
        return Auth::user()->purchases()
            ->with('invoice')
            ->latest('paid_at')
            ->latest('id')
            ->paginate(10);
    }

    /**
     * Format an amount in cents.
     */
    public function money(int $cents, string $currency = 'eur'): string
    {
        return (string) Number::currency($cents / 100, in: strtoupper($currency), locale: 'en');
    }

    /**
     * Get the Checkout return URLs; Stripe fills in the session id.
     *
     * @return array{success_url: string, cancel_url: string}
     */
    protected function checkoutUrls(): array
    {
        return [
            'success_url' => route('billing.checkout.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('billing.edit'),
        ];
    }

    /**
     * Redirect to the Stripe URL built by the callback, or show an error when Stripe fails.
     *
     * @param  callable(User): string  $buildUrl
     */
    protected function redirectToStripe(callable $buildUrl): void
    {
        $url = null;

        if ($this->callStripe(function () use ($buildUrl, &$url): void {
            $url = $buildUrl(Auth::user());
        })) {
            $this->redirect($url);
        }
    }

    /**
     * Run a Stripe API call, reporting a failure to the user instead of crashing.
     */
    protected function callStripe(callable $callback): bool
    {
        try {
            $callback();

            return true;
        } catch (StripeException $exception) {
            report($exception);

            Flux::toast(variant: 'danger', text: __('The payment provider is unavailable. Please try again later.'));

            return false;
        }
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Billing settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Billing')" :subheading="__('Your AI requests, subscription and invoices')" width="max-w-3xl">
        <div class="space-y-10">
            @if (session('billing_status'))
                <flux:callout
                    :variant="session('billing_status')['variant']"
                    :icon="session('billing_status')['variant'] === 'success' ? 'check-circle' : 'clock'"
                    :heading="session('billing_status')['text']"
                />
            @endif

            {{-- Usage --}}
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:card class="sm:col-span-1" data-test="ai-requests-remaining">
                    <flux:text>{{ __('AI requests left') }}</flux:text>
                    <flux:heading size="xl" class="mt-1">
                        {{ $this->usage['unlimited'] ? __('Unlimited') : $this->usage['remaining'] }}
                    </flux:heading>
                </flux:card>
                <flux:card>
                    <flux:text>{{ __('Free requests') }}</flux:text>
                    <flux:heading size="xl" class="mt-1">{{ $this->usage['free'] }} / {{ config('billing.free_ai_requests') }}</flux:heading>
                </flux:card>
                <flux:card>
                    <flux:text>{{ __('Purchased credits') }}</flux:text>
                    <flux:heading size="xl" class="mt-1">{{ $this->usage['credits'] }}</flux:heading>
                </flux:card>
            </div>

            @if (! $this->usage['unlimited'] && $this->usage['remaining'] === 0)
                <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('You have no AI requests left. Buy a credit pack or subscribe to continue.')" />
            @endif

            {{-- Subscription --}}
            <div class="space-y-3">
                <flux:heading size="lg">{{ __('Subscription') }}</flux:heading>

                <flux:card class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <flux:heading>{{ config('billing.subscription.name') }}</flux:heading>
                            @if ($this->subscription === null || $this->subscription->ended())
                                <flux:badge size="sm">{{ __('Not subscribed') }}</flux:badge>
                            @elseif ($this->subscription->is_complimentary)
                                <flux:badge size="sm" color="purple">{{ __('Complimentary') }}</flux:badge>
                            @elseif ($this->subscription->onGracePeriod())
                                <flux:badge size="sm" color="amber">{{ __('Cancelled') }}</flux:badge>
                            @elseif ($this->subscription->pastDue() || $this->subscription->hasIncompletePayment())
                                <flux:badge size="sm" color="red">{{ __('Payment issue') }}</flux:badge>
                            @elseif ($this->subscription->active())
                                <flux:badge size="sm" color="green">{{ __('Active') }}</flux:badge>
                            @endif
                        </div>

                        <flux:text class="mt-1">
                            @if ($this->subscription?->valid() && $this->subscription->is_complimentary)
                                {{ $this->subscription->ends_at
                                    ? __('Unlimited AI requests offered to you until :date.', ['date' => $this->subscription->ends_at->format('F j, Y')])
                                    : __('Unlimited AI requests offered to you.') }}
                            @elseif ($this->subscription?->onGracePeriod())
                                {{ __('Unlimited AI requests until :date.', ['date' => $this->subscription->ends_at->format('F j, Y')]) }}
                            @elseif ($this->subscription?->active())
                                {{ __('Unlimited AI requests, renewed every month. Subscribed since :date.', ['date' => $this->subscription->created_at->format('F j, Y')]) }}
                            @elseif ($this->subscription?->pastDue() || $this->subscription?->hasIncompletePayment())
                                {{ __('Your last payment failed. Update your payment method to keep unlimited requests.') }}
                            @else
                                {{ __('Unlimited AI requests for :price per month.', ['price' => $this->money(config('billing.subscription.price'))]) }}
                            @endif
                        </flux:text>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @if ($this->subscription === null || $this->subscription->ended())
                            <flux:button variant="primary" icon="sparkles" wire:click="subscribe" data-test="subscribe-button">
                                {{ __('Subscribe') }}
                            </flux:button>
                        @elseif (! $this->subscription->is_complimentary)
                            <flux:button icon="credit-card" wire:click="manageBilling">{{ __('Payment methods') }}</flux:button>

                            @if ($this->subscription->onGracePeriod())
                                <flux:button variant="primary" wire:click="resumeSubscription" data-test="resume-subscription-button">
                                    {{ __('Resume') }}
                                </flux:button>
                            @elseif ($this->subscription->active())
                                <flux:modal.trigger name="cancel-subscription">
                                    <flux:button variant="danger" data-test="cancel-subscription-button">{{ __('Cancel') }}</flux:button>
                                </flux:modal.trigger>
                            @endif
                        @endif
                    </div>
                </flux:card>
            </div>

            {{-- Credit packs --}}
            <div class="space-y-3">
                <div>
                    <flux:heading size="lg">{{ __('Credit packs') }}</flux:heading>
                    <flux:text>{{ __('One credit pays for one AI request. Credits never expire and are used once your free requests run out.') }}</flux:text>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach (config('billing.packs') as $code => $pack)
                        <flux:card class="flex flex-col gap-3" wire:key="pack-{{ $code }}">
                            <div>
                                <flux:heading>{{ $pack['name'] }}</flux:heading>
                                <flux:text>{{ trans_choice(':count AI credit|:count AI credits', $pack['credits']) }}</flux:text>
                            </div>
                            <flux:heading size="xl">{{ $this->money($pack['price']) }}</flux:heading>
                            <flux:button class="mt-auto" wire:click="buyPack('{{ $code }}')" data-test="buy-pack-{{ $code }}">
                                {{ __('Buy') }}
                            </flux:button>
                        </flux:card>
                    @endforeach
                </div>
            </div>

            {{-- Purchase history --}}
            <div class="space-y-3">
                <flux:heading size="lg">{{ __('Purchase history') }}</flux:heading>

                @if ($this->purchases->isEmpty())
                    <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-10 text-center dark:border-zinc-700">
                        <flux:icon.receipt-percent class="mx-auto size-8 text-zinc-400" />
                        <flux:text class="mt-2">{{ __('Your purchases and invoices will appear here.') }}</flux:text>
                    </div>
                @else
                    <flux:table :paginate="$this->purchases">
                        <flux:table.columns>
                            <flux:table.column>{{ __('Date') }}</flux:table.column>
                            <flux:table.column>{{ __('Description') }}</flux:table.column>
                            <flux:table.column>{{ __('Amount') }}</flux:table.column>
                            <flux:table.column>{{ __('Invoice') }}</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->purchases as $purchase)
                                <flux:table.row :key="$purchase->id">
                                    <flux:table.cell>{{ $purchase->paid_at->format('M j, Y') }}</flux:table.cell>
                                    <flux:table.cell variant="strong" class="max-w-xs truncate">{{ $purchase->description }}</flux:table.cell>
                                    <flux:table.cell>{{ $this->money($purchase->amount, $purchase->currency) }}</flux:table.cell>
                                    <flux:table.cell>
                                        @if ($purchase->invoice !== null)
                                            <div class="flex items-center gap-1">
                                                <flux:text class="me-2">{{ $purchase->invoice->number }}</flux:text>
                                                <flux:button size="xs" icon="arrow-down-tray" :href="route('billing.invoices.download', [$purchase->invoice, 'pdf'])">PDF</flux:button>
                                                <flux:button size="xs" icon="code-bracket" :href="route('billing.invoices.download', [$purchase->invoice, 'xml'])">XML</flux:button>
                                            </div>
                                        @else
                                            <flux:text>—</flux:text>
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
            </div>
        </div>

        <flux:modal name="cancel-subscription" class="w-full max-w-md">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Cancel your subscription?') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('You keep unlimited AI requests until the end of the current billing period. You can resume before then.') }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Keep subscription') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="cancelSubscription" data-test="confirm-cancel-subscription-button">
                        {{ __('Cancel subscription') }}
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    </x-pages::settings.layout>
</section>
