# Audit log

Every important action is recorded in the `audit_logs` table, so administrators can see who did what, on what and when. Entries are append-only (the model refuses updates and deletes) and keep a snapshot of the user (`user_name`, `user_email`) and of the subject (`subject_label`), so they stay readable after either is deleted. They are read in the **Logs** menu, protected by the `logs.view` permission.

## Every important action of a new feature must be logged

When you add a feature that creates, updates, deletes, downloads, exports, shares, grants or otherwise changes something:

1. Add a case to `App\Enums\AuditAction`, with a `domain.action` value (e.g. `invoice.created`) and a label in `label()`. Never rename an existing value, because it is stored in the database. Add the domain's color to `color()` when it is new.
2. Call the generic method once the action has succeeded: `app(AuditLogger::class)->log(AuditAction::InvoiceCreated, $invoice, ['amount' => $invoice->amount])`, or inject `App\Services\AuditLogger` into the action/component. The user defaults to the authenticated one; pass `user:` explicitly when there is none (registration, events). For a deletion, log before deleting so the subject label is captured.
3. For an update, log only the changed fields, as `['field' => ['old' => ..., 'new' => ...]]`, and log nothing when nothing changed.
4. Never put secrets in the properties: passwords, tokens, 2FA secrets, recovery codes, file contents.
5. Authentication events are recorded by `App\Listeners\RecordAuthenticationEvents` (auto-discovered `handle*` methods). Listen to a framework or package event there rather than logging in a controller when such an event exists.
6. Test that the action writes the expected entry (see `tests/Feature/AuditLog`).
