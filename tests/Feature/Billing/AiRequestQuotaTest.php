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
