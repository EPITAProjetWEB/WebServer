<?php

namespace App\Enums;

/**
 * Every action recorded in the audit log.
 *
 * The value is stored in the database: never rename an existing value.
 */
enum AuditAction: string
{
    case DocumentUploaded = 'document.uploaded';
    case DocumentUpdated = 'document.updated';
    case DocumentDeleted = 'document.deleted';
    case DocumentDownloaded = 'document.downloaded';
    case DocumentCorrupted = 'document.corrupted';

    case UserLoggedIn = 'auth.login';
    case UserLoggedOut = 'auth.logout';
    case LoginFailed = 'auth.login_failed';
    case UserLockedOut = 'auth.lockout';
    case UserRegistered = 'auth.registered';
    case EmailVerified = 'auth.email_verified';
    case PasswordReset = 'auth.password_reset';
    case TwoFactorEnabled = 'auth.two_factor_enabled';
    case TwoFactorConfirmed = 'auth.two_factor_confirmed';
    case TwoFactorDisabled = 'auth.two_factor_disabled';
    case RecoveryCodesRegenerated = 'auth.recovery_codes_regenerated';
    case TwoFactorFailed = 'auth.two_factor_failed';
    case PasskeyRegistered = 'auth.passkey_registered';
    case PasskeyDeleted = 'auth.passkey_deleted';

    case PasswordUpdated = 'account.password_updated';
    case ProfileUpdated = 'account.profile_updated';
    case AccountDeleted = 'account.deleted';

    case AdministratorCreated = 'admin.administrator_created';
    case ProfileGranted = 'admin.profile_granted';

    case CreditsPurchased = 'billing.credits_purchased';
    case SubscriptionStarted = 'billing.subscription_started';
    case SubscriptionRenewed = 'billing.subscription_renewed';
    case SubscriptionCancelled = 'billing.subscription_cancelled';
    case SubscriptionResumed = 'billing.subscription_resumed';
    case InvoiceGenerated = 'billing.invoice_generated';
    case InvoiceDownloaded = 'billing.invoice_downloaded';
    case AiBalanceAdjusted = 'billing.balance_adjusted';
    case ComplimentarySubscriptionGranted = 'billing.complimentary_granted';
    case ComplimentarySubscriptionRevoked = 'billing.complimentary_revoked';

    /**
     * Get the human-readable name of the action.
     */
    public function label(): string
    {
        return match ($this) {
            self::DocumentUploaded => __('Document uploaded'),
            self::DocumentUpdated => __('Document updated'),
            self::DocumentDeleted => __('Document deleted'),
            self::DocumentDownloaded => __('Document downloaded'),
            self::DocumentCorrupted => __('Document corrupted'),
            self::UserLoggedIn => __('Logged in'),
            self::UserLoggedOut => __('Logged out'),
            self::LoginFailed => __('Failed login'),
            self::UserLockedOut => __('Locked out'),
            self::UserRegistered => __('Registered'),
            self::EmailVerified => __('Email verified'),
            self::PasswordReset => __('Password reset'),
            self::TwoFactorEnabled => __('Two-factor authentication enabled'),
            self::TwoFactorConfirmed => __('Two-factor authentication confirmed'),
            self::TwoFactorDisabled => __('Two-factor authentication disabled'),
            self::RecoveryCodesRegenerated => __('Recovery codes regenerated'),
            self::TwoFactorFailed => __('Failed two-factor challenge'),
            self::PasskeyRegistered => __('Passkey registered'),
            self::PasskeyDeleted => __('Passkey deleted'),
            self::PasswordUpdated => __('Password updated'),
            self::ProfileUpdated => __('Profile updated'),
            self::AccountDeleted => __('Account deleted'),
            self::AdministratorCreated => __('Administrator created'),
            self::ProfileGranted => __('Profile granted'),
            self::CreditsPurchased => __('AI credits purchased'),
            self::SubscriptionStarted => __('Subscription started'),
            self::SubscriptionRenewed => __('Subscription renewed'),
            self::SubscriptionCancelled => __('Subscription cancelled'),
            self::SubscriptionResumed => __('Subscription resumed'),
            self::InvoiceGenerated => __('Invoice generated'),
            self::InvoiceDownloaded => __('Invoice downloaded'),
            self::AiBalanceAdjusted => __('AI balance adjusted'),
            self::ComplimentarySubscriptionGranted => __('Complimentary subscription granted'),
            self::ComplimentarySubscriptionRevoked => __('Complimentary subscription revoked'),
        };
    }

    /**
     * Get the domain of the action (the part before the dot), used to group and color actions.
     */
    public function domain(): string
    {
        return strstr($this->value, '.', true) ?: $this->value;
    }

    /**
     * Get the badge color of the action's domain.
     */
    public function color(): string
    {
        return match ($this->domain()) {
            'document' => 'blue',
            'auth' => 'zinc',
            'account' => 'amber',
            'admin' => 'red',
            'billing' => 'green',
            default => 'zinc',
        };
    }
}
