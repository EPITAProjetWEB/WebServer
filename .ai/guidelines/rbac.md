# Access control (RBAC)

The application uses its own role-based access control: users have one or more profiles, and each profile grants permissions. Tables: `permissions` and `profiles` (each with a unique `code` and a human-readable `description`), `permission_profile` and `profile_user`. A user's permissions are the union of their profiles' permissions.

## Every new feature must be protected by a permission

When you add a feature, page, Livewire component, route or action that not every user should reach:

1. Add a permission code to `database/seeders/RbacSeeder.php` (`$permissions`), with a short human-readable description. Codes are lowercase `domain.action`, e.g. `invoices.view`, `invoices.manage`. Reuse an existing code when it already fits; never rename an existing code, because the code is the stable identifier.
2. Assign the code to the right profiles in the same seeder (`$profiles`). `admin` uses `'*'` and gets every permission automatically; add the code explicitly to any other profile that should have it. If no profile fits, ask the user before creating one.
3. Check the permission with Laravel's authorization by its code, never with profile codes: `->middleware('can:invoices.view')` on routes, `$this->authorize('invoices.manage')` in Livewire actions, `@can('invoices.manage')` in Blade, `$user->can(...)` elsewhere. A `Gate::before` hook in `AppServiceProvider` resolves codes against the database, and an unknown code simply denies access, so double-check the spelling.
4. Test both sides: a user whose profile has the permission is allowed, and a user without it gets 403 (see `tests/Feature/RbacTest.php` for the `profileWithPermissions()` helper pattern).
5. Run `php artisan db:seed --class=RbacSeeder` to sync locally. The seeder is idempotent.

Ask the user which profiles should get a new permission when it is not obvious.
