<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Profile;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    /**
     * The permissions to create, keyed by code.
     *
     * @var array<string, string>
     */
    protected array $permissions = [
        'users.view' => 'View the list of users',
        'users.manage' => 'Create, update, disable and delete users',
        'documents.view' => 'View the documents of all users',
        'stats.view' => 'View the global statistics',
        'costs.view' => 'View the AI costs',
        'profiles.manage' => 'Manage profiles and their permissions, and assign profiles to users',
        'documents.manage' => 'Upload and manage own documents',
        'documents.manage_all' => 'View and manage every user\'s documents',
        'logs.view' => 'View the audit logs',
        'billing.manage' => 'Buy AI credits, subscribe and download own invoices',
        'billing.view_all' => 'View every user\'s payments, invoices, AI balances and AI usage',
        'billing.adjust' => 'Adjust users\' AI balances and grant complimentary subscriptions',
    ];

    /**
     * The profiles to create, keyed by code.
     *
     * @var array<string, array{description: string, permissions: list<string>|'*'}>
     */
    protected array $profiles = [
        'admin' => [
            'description' => 'Administrator with every permission',
            'permissions' => '*',
        ],
        'user' => [
            'description' => 'Standard user',
            'permissions' => ['documents.manage', 'billing.manage'],
        ],
    ];

    /**
     * Seed the permissions, the profiles and the links between them.
     *
     * Safe to run again: rows are matched by code and links are synced.
     */
    public function run(): void
    {
        foreach ($this->permissions as $code => $description) {
            Permission::query()->updateOrCreate(['code' => $code], ['description' => $description]);
        }

        foreach ($this->profiles as $code => $definition) {
            $profile = Profile::query()->updateOrCreate(['code' => $code], ['description' => $definition['description']]);

            $permissions = $definition['permissions'] === '*'
                ? Permission::query()
                : Permission::query()->whereIn('code', $definition['permissions']);

            $profile->permissions()->sync($permissions->pluck('id'));
        }
    }
}
