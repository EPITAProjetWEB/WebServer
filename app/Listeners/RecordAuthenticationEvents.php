<?php

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;

/**
 * Records the authentication and security events in the audit log.
 *
 * Each `handle*` method is discovered by Laravel from its event type.
 */
class RecordAuthenticationEvents
{
    public function __construct(public AuditLogger $auditLogger) {}

    public function handleLogin(Login $event): void
    {
        $this->record(AuditAction::UserLoggedIn, $event->user, ['remember' => $event->remember]);
    }

    public function handleLogout(Logout $event): void
    {
        $this->record(AuditAction::UserLoggedOut, $event->user);
    }

    /**
     * Record a failed login with the attempted email only, never the password.
     */
    public function handleFailed(Failed $event): void
    {
        $this->record(AuditAction::LoginFailed, $event->user, ['email' => $event->credentials['email'] ?? null]);
    }

    public function handleLockout(Lockout $event): void
    {
        $this->auditLogger->log(AuditAction::UserLockedOut, properties: ['email' => $event->request->input('email')]);
    }

    public function handleRegistered(Registered $event): void
    {
        $this->record(AuditAction::UserRegistered, $event->user);
    }

    public function handleVerified(Verified $event): void
    {
        $this->record(AuditAction::EmailVerified, $event->user);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->record(AuditAction::PasswordReset, $event->user);
    }

    public function handleTwoFactorEnabled(TwoFactorAuthenticationEnabled $event): void
    {
        $this->record(AuditAction::TwoFactorEnabled, $event->user);
    }

    public function handleTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->record(AuditAction::TwoFactorConfirmed, $event->user);
    }

    public function handleTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->record(AuditAction::TwoFactorDisabled, $event->user);
    }

    public function handleRecoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        $this->record(AuditAction::RecoveryCodesRegenerated, $event->user);
    }

    public function handleTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->record(AuditAction::TwoFactorFailed, $event->user);
    }

    public function handlePasskeyRegistered(PasskeyRegistered $event): void
    {
        $this->record(AuditAction::PasskeyRegistered, $event->user, ['passkey' => $event->passkey->name]);
    }

    public function handlePasskeyDeleted(PasskeyDeleted $event): void
    {
        $this->record(AuditAction::PasskeyDeleted, $event->user, ['passkey' => $event->passkey->name]);
    }

    /**
     * Record the action as performed by the event's user, on their own account.
     *
     * @param  array<string, mixed>  $properties
     */
    protected function record(AuditAction $action, mixed $user, array $properties = []): void
    {
        $user = $user instanceof User ? $user : null;

        $this->auditLogger->log($action, $user, $properties, $user);
    }
}
