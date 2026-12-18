<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/**
 * Users download their own invoices with `billing.manage`;
 * `billing.manage_all` reaches every user's invoices.
 */
class InvoicePolicy
{
    /**
     * Determine whether the user can download the invoice files.
     */
    public function view(User $user, Invoice $invoice): bool
    {
        if ($user->hasPermission('billing.manage_all')) {
            return true;
        }

        return $user->hasPermission('billing.manage') && $invoice->purchase->user_id === $user->id;
    }
}
