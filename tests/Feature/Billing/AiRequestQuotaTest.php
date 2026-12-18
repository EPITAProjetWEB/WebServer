<?php

use App\Exceptions\InsufficientAiCreditsException;
use App\Models\User;
use App\Services\Billing\AiRequestQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a new account gets the configured free requests and no credits', function () {
    $user = User::factory()->create()->refresh();

    expect($user->free_ai_requests)->toBe(10)
        ->and($user->ai_credits)->toBe(0)
        ->and(app(AiRequestQuota::class)->remaining($user))->toBe(10);
});

test('free requests are spent before purchased credits', function () {
    $user = User::factory()->create();
    $user->forceFill(['free_ai_requests' => 1, 'ai_credits' => 2])->save();
    $quota = app(AiRequestQuota::class);

    $quota->consume($user);

    expect($user->only('free_ai_requests', 'ai_credits'))->toBe(['free_ai_requests' => 0, 'ai_credits' => 2]);

    $quota->consume($user);

    expect($user->only('free_ai_requests', 'ai_credits'))->toBe(['free_ai_requests' => 0, 'ai_credits' => 1])
        ->and($quota->remaining($user))->toBe(1);
});

test('a request is refused once free requests and credits are both used up', function () {
    $user = User::factory()->create();
    $user->forceFill(['free_ai_requests' => 0, 'ai_credits' => 0])->save();
    $quota = app(AiRequestQuota::class);

    expect($quota->canMakeRequest($user))->toBeFalse()
        ->and(fn () => $quota->consume($user))->toThrow(InsufficientAiCreditsException::class);

    expect($user->refresh()->only('free_ai_requests', 'ai_credits'))->toBe(['free_ai_requests' => 0, 'ai_credits' => 0]);
});

test('a subscriber has unlimited requests and spends nothing', function () {
    $user = subscribedUser();
    $user->forceFill(['free_ai_requests' => 0, 'ai_credits' => 3])->save();
    $quota = app(AiRequestQuota::class);

    $quota->consume($user);

    expect($quota->remaining($user))->toBeNull()
        ->and($quota->canMakeRequest($user))->toBeTrue()
        ->and($user->refresh()->ai_credits)->toBe(3);
});

test('a cancelled subscription that has ended no longer gives unlimited requests', function () {
    $user = subscribedUser(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);
    $user->forceFill(['free_ai_requests' => 0, 'ai_credits' => 1])->save();

    expect(app(AiRequestQuota::class)->remaining($user))->toBe(1);
});

test('every AI request is recorded with what paid for it', function () {
    $user = User::factory()->create();
    $user->forceFill(['free_ai_requests' => 1, 'ai_credits' => 1])->save();
    $quota = app(AiRequestQuota::class);

    $quota->consume($user);
    $quota->consume($user);

    expect($user->aiCreditMovements()->orderBy('id')->get(['type', 'covered_by', 'free_requests_delta', 'credits_delta'])->toArray())->toBe([
        ['type' => 'usage', 'covered_by' => 'free_request', 'free_requests_delta' => -1, 'credits_delta' => 0],
        ['type' => 'usage', 'covered_by' => 'credit', 'free_requests_delta' => 0, 'credits_delta' => -1],
    ]);
});

test('a request covered by the subscription is recorded without changing any balance', function () {
    $user = subscribedUser();

    $movement = app(AiRequestQuota::class)->consume($user);

    expect($movement)
        ->covered_by->toBe('subscription')
        ->free_requests_delta->toBe(0)
        ->credits_delta->toBe(0);
});

test('a refused request is not recorded', function () {
    $user = User::factory()->create();
    $user->forceFill(['free_ai_requests' => 0, 'ai_credits' => 0])->save();

    rescue(fn () => app(AiRequestQuota::class)->consume($user), report: false);

    expect($user->aiCreditMovements()->exists())->toBeFalse();
});
