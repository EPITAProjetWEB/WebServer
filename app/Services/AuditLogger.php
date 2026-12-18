<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Records actions in the audit log.
 */
class AuditLogger
{
    /**
     * Record an action performed by a user, on an optional subject.
     *
     * The user defaults to the authenticated one; without one the entry is a
     * system action. Never pass secrets (passwords, tokens) in the properties.
     *
     * @param  array<string, mixed>  $properties
     */
    public function log(AuditAction $action, ?Model $subject = null, array $properties = [], ?User $user = null): AuditLog
    {
        $user ??= Auth::user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return AuditLog::query()->create([
            'user_id' => $user?->id,
            'user_name' => $user?->name,
            'user_email' => $user?->email,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject === null ? null : $this->labelOf($subject),
            'properties' => $properties === [] ? null : $properties,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }

    /**
     * Get a readable name of the subject, kept in case it is deleted later.
     */
    protected function labelOf(Model $subject): string
    {
        foreach (['title', 'name', 'email'] as $attribute) {
            $value = $subject->getAttribute($attribute);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return class_basename($subject).' #'.$subject->getKey();
    }
}
