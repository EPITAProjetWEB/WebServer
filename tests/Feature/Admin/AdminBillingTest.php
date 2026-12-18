<?php

use App\Enums\AiCreditMovementType;
use App\Enums\AuditAction;
use App\Models\AiCreditMovement;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fakes\FakeStripeHttpClient;

uses(RefreshDatabase::class);

afterEach(fn () => FakeStripeHttpClient::uninstall());

describe('payments overview', function () {
    test('a guest is sent to the login page', function () {
        $this->get(route('admin.billing'))->assertRedirect(route('login'));
    });

    test('a user without billing.view_all cannot open it', function () {
        $this->actingAs(userWithPermissions(['users.view']))
            ->get(route('admin.billing'))
            ->assertForbidden();
    });

    test('it lists the payments of every user with their invoices', function () {
        $alice = User::factory()->create(['name' => 'Alice Martin']);
        $bob = User::factory()->create(['name' => 'Bob Durand']);
        $aliceInvoice = Invoice::factory()->for(Purchase::factory()->for($alice))->create();
        Invoice::factory()->for(Purchase::factory()->subscription()->for($bob))->create();

        $this->actingAs(userWithPermissions(['billing.view_all']))
            ->get(route('admin.billing'))
            ->assertOk()
            ->assertSee('Alice Martin')
            ->assertSee('Bob Durand')
            ->assertSee($aliceInvoice->number)
            ->assertSee(route('billing.invoices.download', [$aliceInvoice, 'pdf']));
    });

    test('it filters payments by user, invoice number and type', function () {
        $alice = User::factory()->create(['name' => 'Alice Martin']);
        $bob = User::factory()->create(['name' => 'Bob Durand']);
        $aliceInvoice = Invoice::factory()->for(Purchase::factory()->for($alice))->create();
        Invoice::factory()->for(Purchase::factory()->subscription()->for($bob))->create();

        $this->actingAs(userWithPermissions(['billing.view_all']));

        Livewire::test('pages::admin.billing')
            ->set('search', $bob->email)
            ->assertSee('Bob Durand')
            ->assertDontSee('Alice Martin')
            ->set('search', $aliceInvoice->number)
            ->assertSee('Alice Martin')
            ->assertDontSee('Bob Durand')
            ->set('search', '')
            ->set('type', 'subscription')
            ->assertSee('Bob Durand')
            ->assertDontSee('Alice Martin');
    });

    test('it counts revenue and splits paid and complimentary subscribers', function () {
        Purchase::factory()->create(['amount' => 800, 'paid_at' => now()]);
        Purchase::factory()->create(['amount' => 200, 'paid_at' => now()->subMonths(2)]);
        subscribedUser();
        subscribedUser(['is_complimentary' => true]);
        subscribedUser(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);

        $this->actingAs(userWithPermissions(['billing.view_all']));

        expect(Livewire::test('pages::admin.billing')->instance()->statistics)->toMatchArray([
            'revenueThisMonth' => '€8.00',
            'revenueTotal' => '€10.00',
            'paidSubscribers' => 1,
            'complimentarySubscribers' => 1,
        ]);
    });
});

describe('user billing panel', function () {
    test('it appears on the user page only with billing.view_all', function () {
        $target = User::factory()->create();

        $this->actingAs(userWithPermissions(['users.view']))
            ->get(route('admin.users.edit', $target))
            ->assertOk()
            ->assertDontSee('data-test="user-billing"', false);

        $this->actingAs(userWithPermissions(['users.view', 'billing.view_all']))
            ->get(route('admin.users.edit', $target))
            ->assertOk()
            ->assertSee('data-test="user-billing"', false);
    });

    test('it shows the balances, the payments and the AI usage of the user', function () {
        $target = User::factory()->create();
        $target->forceFill(['free_ai_requests' => 2, 'ai_credits' => 40])->save();
        $invoice = Invoice::factory()->for(Purchase::factory()->for($target)->state(['description' => 'Standard pack (50 AI credits)']))->create();
        AiCreditMovement::factory()->for($target)->create(['covered_by' => AiCreditMovement::COVERED_BY_CREDIT, 'free_requests_delta' => 0, 'credits_delta' => -1]);

        $this->actingAs(userWithPermissions(['billing.view_all']));

        Livewire::test('pages::admin.user-billing', ['user' => $target])
            ->assertSee('42')
            ->assertSee('Standard pack (50 AI credits)')
            ->assertSee($invoice->number)
            ->assertSee(__('Paid with: :source', ['source' => __('a purchased credit')]))
            ->assertDontSee('data-test="open-adjust-balance"', false);
    });

    test('it cannot be mounted without billing.view_all', function () {
        $this->actingAs(userWithPermissions(['users.view']));

        Livewire::test('pages::admin.user-billing', ['user' => User::factory()->create()])->assertForbidden();
    });
});

describe('balance adjustments', function () {
    test('an administrator adds credits and removes free requests, with a reason', function () {
        $admin = userWithPermissions(['billing.view_all', 'billing.adjust']);
        $target = User::factory()->create();
        $target->forceFill(['free_ai_requests' => 5, 'ai_credits' => 0])->save();

        Livewire::actingAs($admin)
            ->test('pages::admin.user-billing', ['user' => $target])
            ->set('freeRequestsDelta', '-2')
            ->set('creditsDelta', '25')
            ->set('reason', 'Compensation for an outage')
            ->call('adjustBalance')
            ->assertHasNoErrors();

        expect($target->refresh()->only('free_ai_requests', 'ai_credits'))->toBe(['free_ai_requests' => 3, 'ai_credits' => 25]);

        expect($target->aiCreditMovements()->sole())
            ->type->toBe(AiCreditMovementType::Adjustment)
            ->free_requests_delta->toBe(-2)
            ->credits_delta->toBe(25)
            ->actor_id->toBe($admin->id)
            ->reason->toBe('Compensation for an outage');

        expect(AuditLog::query()->sole())
            ->action->toBe(AuditAction::AiBalanceAdjusted)
            ->user_id->toBe($admin->id)
            ->subject_id->toBe($target->id)
            ->properties->toBe([
                'free_ai_requests' => ['old' => 5, 'new' => 3],
                'ai_credits' => ['old' => 0, 'new' => 25],
                'reason' => 'Compensation for an outage',
            ]);
    });

    test('a balance cannot become negative', function () {
        $target = User::factory()->create();
        $target->forceFill(['ai_credits' => 3])->save();

        Livewire::actingAs(userWithPermissions(['billing.view_all', 'billing.adjust']))
            ->test('pages::admin.user-billing', ['user' => $target])
            ->set('creditsDelta', '-4')
            ->set('reason', 'Mistake')
            ->call('adjustBalance')
            ->assertHasErrors('creditsDelta');

        expect($target->refresh()->ai_credits)->toBe(3)
            ->and(AiCreditMovement::query()->exists())->toBeFalse();
    });

    test('an adjustment needs a reason and a non-zero change', function () {
        $component = Livewire::actingAs(userWithPermissions(['billing.view_all', 'billing.adjust']))
            ->test('pages::admin.user-billing', ['user' => User::factory()->create()]);

        $component->set('creditsDelta', '5')->call('adjustBalance')->assertHasErrors(['reason' => 'required']);
        $component->set('creditsDelta', '0')->set('reason', 'Nothing')->call('adjustBalance')->assertHasErrors('creditsDelta');

        expect(AiCreditMovement::query()->exists())->toBeFalse();
    });

    test('viewing billing does not allow adjusting it', function () {
        Livewire::actingAs(userWithPermissions(['billing.view_all']))
            ->test('pages::admin.user-billing', ['user' => User::factory()->create()])
            ->set('creditsDelta', '5')
            ->set('reason', 'Gift')
            ->call('adjustBalance')
            ->assertForbidden();
    });
});

describe('complimentary subscriptions', function () {
    test('an administrator gives a free Stripe subscription until a date', function () {
        $stripe = FakeStripeHttpClient::install();
        $admin = userWithPermissions(['billing.view_all', 'billing.adjust']);
        $target = billingCustomer();
        $until = now()->addMonths(3)->toDateString();

        Livewire::actingAs($admin)
            ->test('pages::admin.user-billing', ['user' => $target])
            ->set('complimentaryUntil', $until)
            ->call('grantComplimentarySubscription')
            ->assertHasNoErrors();

        $request = $stripe->requestsTo('post', '/v1/subscriptions')[0]['params'];

        expect($request)
            ->customer->toBe($target->stripe_id)
            ->discounts->toBe([['coupon' => 'ai_unlimited_complimentary']])
            ->cancel_at->toBe(now()->parse($until)->endOfDay()->getTimestamp())
            ->metadata->toMatchArray(['complimentary' => 'true', 'granted_by' => (string) $admin->id]);

        $subscription = $target->refresh()->subscription('default');

        expect($subscription)
            ->is_complimentary->toBeTrue()
            ->granted_by_id->toBe($admin->id)
            ->and($subscription->ends_at->toDateString())->toBe($until)
            ->and($target->subscribed('default'))->toBeTrue();

        expect(AuditLog::query()->sole())
            ->action->toBe(AuditAction::ComplimentarySubscriptionGranted)
            ->properties->toMatchArray(['until' => $until]);
    });

    test('without an end date the subscription lasts until revoked', function () {
        $stripe = FakeStripeHttpClient::install();
        $target = billingCustomer();

        Livewire::actingAs(userWithPermissions(['billing.view_all', 'billing.adjust']))
            ->test('pages::admin.user-billing', ['user' => $target])
            ->call('grantComplimentarySubscription')
            ->assertHasNoErrors();

        expect($stripe->requestsTo('post', '/v1/subscriptions')[0]['params'])->not->toHaveKey('cancel_at')
            ->and($target->refresh()->subscription('default')->ends_at)->toBeNull();
    });

    test('a user who already subscribes cannot be given another subscription', function () {
        $stripe = FakeStripeHttpClient::install();
        $target = subscribedUser();

        Livewire::actingAs(userWithPermissions(['billing.view_all', 'billing.adjust']))
            ->test('pages::admin.user-billing', ['user' => $target])
            ->call('grantComplimentarySubscription');

        expect($stripe->requests)->toBe([])
            ->and($target->subscriptions()->count())->toBe(1);
    });

    test('the end date must be in the future', function () {
        Livewire::actingAs(userWithPermissions(['billing.view_all', 'billing.adjust']))
            ->test('pages::admin.user-billing', ['user' => billingCustomer()])
            ->set('complimentaryUntil', now()->subDay()->toDateString())
            ->call('grantComplimentarySubscription')
            ->assertHasErrors(['complimentaryUntil' => 'after']);
    });

    test('an administrator revokes a complimentary subscription in Stripe', function () {
        $stripe = FakeStripeHttpClient::install();
        $target = subscribedUser(['is_complimentary' => true]);
        $subscription = $target->subscription('default');

        Livewire::actingAs(userWithPermissions(['billing.view_all', 'billing.adjust']))
            ->test('pages::admin.user-billing', ['user' => $target])
            ->call('revokeComplimentarySubscription');

        expect($stripe->requestsTo('delete', '/v1/subscriptions/'.$subscription->stripe_id))->toHaveCount(1)
            ->and($target->refresh()->subscribed('default'))->toBeFalse()
            ->and(AuditLog::query()->sole()->action)->toBe(AuditAction::ComplimentarySubscriptionRevoked);
    });

    test('a paid subscription is never revoked by an administrator', function () {
        $stripe = FakeStripeHttpClient::install();
        $target = subscribedUser();

        Livewire::actingAs(userWithPermissions(['billing.view_all', 'billing.adjust']))
            ->test('pages::admin.user-billing', ['user' => $target])
            ->call('revokeComplimentarySubscription');

        expect($stripe->requests)->toBe([])
            ->and($target->refresh()->subscribed('default'))->toBeTrue();
    });

    test('giving a subscription requires billing.adjust', function () {
        $stripe = FakeStripeHttpClient::install();

        Livewire::actingAs(userWithPermissions(['billing.view_all']))
            ->test('pages::admin.user-billing', ['user' => billingCustomer()])
            ->call('grantComplimentarySubscription')
            ->assertForbidden();

        expect($stripe->requests)->toBe([]);
    });

    test('the user sees a complimentary subscription without cancel or payment buttons', function () {
        $this->actingAs(subscribedUser(['is_complimentary' => true]))
            ->get(route('billing.edit'))
            ->assertOk()
            ->assertSee(__('Complimentary'))
            ->assertSee(__('Unlimited AI requests offered to you.'))
            ->assertDontSee('data-test="cancel-subscription-button"', false)
            ->assertDontSee('data-test="subscribe-button"', false);
    });
});
