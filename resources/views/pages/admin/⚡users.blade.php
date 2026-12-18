<?php

use App\Actions\Documents\DeleteDocument;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Document;
use App\Models\Profile;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Users')] class extends Component {
    use PasswordValidationRules, ProfileValidationRules, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public ?int $userIdToDelete = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $isAdministrator = false;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->authorize('users.view');
    }

    /**
     * Go back to the first page when the search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Create a user from the creation modal, optionally as an administrator.
     *
     * The account is created with a verified email address because an
     * administrator vouches for it; the user can change the password later.
     */
    public function createUser(): void
    {
        $this->authorize('users.manage');

        if ($this->isAdministrator) {
            $this->authorize('profiles.manage');
        }

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $validated = $this->validate([
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ]);

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        if ($this->isAdministrator) {
            $user->profiles()->attach(Profile::query()->where('code', 'admin')->firstOrFail());
        }

        Log::info('Administrator created an account.', [
            'admin_id' => Auth::id(),
            'user_id' => $user->id,
            'administrator' => $this->isAdministrator,
        ]);

        $this->reset(['name', 'email', 'password', 'password_confirmation', 'isAdministrator']);
        $this->resetValidation();
        $this->resetPage();

        Flux::modal('create-user')->close();
        Flux::toast(variant: 'success', text: __('Account created.'));
    }

    /**
     * Give the administrator profile to the given user, or take it away.
     */
    public function toggleAdministrator(int $userId): void
    {
        $this->authorize('profiles.manage');

        $user = User::query()->findOrFail($userId);

        if ($user->is(Auth::user())) {
            Flux::toast(variant: 'danger', text: __('You cannot change your own administrator rights.'));

            return;
        }

        $adminProfile = Profile::query()->where('code', 'admin')->firstOrFail();

        if ($user->hasProfile($adminProfile->code)) {
            $user->profiles()->detach($adminProfile);
            $message = __('Administrator rights removed.');
        } else {
            $user->profiles()->attach($adminProfile);
            $message = __('Administrator rights granted.');
        }

        Log::info('Administrator changed the administrator rights of an account.', [
            'admin_id' => Auth::id(),
            'user_id' => $user->id,
        ]);

        Flux::toast(variant: 'success', text: $message);
    }

    /**
     * Disable the account of the given user, or enable it again if it is disabled.
     */
    public function toggleDisabled(int $userId): void
    {
        $this->authorize('users.manage');

        $user = User::query()->findOrFail($userId);

        if ($user->is(Auth::user())) {
            Flux::toast(variant: 'danger', text: __('You cannot disable your own account.'));

            return;
        }

        if ($user->isDisabled()) {
            $user->enable();
            $message = __('Account enabled.');
        } else {
            $user->disable();
            $message = __('Account disabled.');
        }

        Log::info('Administrator changed the status of an account.', [
            'admin_id' => Auth::id(),
            'user_id' => $user->id,
            'disabled' => $user->isDisabled(),
        ]);

        Flux::toast(variant: 'success', text: $message);
    }

    /**
     * Ask for confirmation before deleting the given user.
     */
    public function confirmDeletion(int $userId): void
    {
        $this->authorize('users.manage');

        $this->userIdToDelete = $userId;

        Flux::modal('confirm-admin-user-deletion')->show();
    }

    /**
     * Delete the user chosen in the confirmation modal, with their documents.
     */
    public function deleteUser(DeleteDocument $deleteDocument): void
    {
        $this->authorize('users.manage');

        $user = User::query()->findOrFail($this->userIdToDelete);

        if ($user->is(Auth::user())) {
            Flux::toast(variant: 'danger', text: __('You cannot delete your own account here.'));

            return;
        }

        // Delete through the action so the stored files go away with the documents.
        $user->documents()->with(['file', 'originalFile'])->get()
            ->each(fn (Document $document) => $deleteDocument->handle($document));

        $user->delete();

        Log::info('Administrator deleted an account.', [
            'admin_id' => Auth::id(),
            'user_id' => $user->id,
        ]);

        $this->userIdToDelete = null;

        Flux::modal('confirm-admin-user-deletion')->close();
        Flux::toast(variant: 'success', text: __('Account deleted.'));
    }

    /**
     * Get the page of users matching the search.
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->with('profiles')
            ->withCount('documents')
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('email', 'like', '%'.$this->search.'%');
                });
            })
            ->orderBy('name')
            ->paginate(15);
    }

    /**
     * Get the user waiting for deletion confirmation.
     */
    #[Computed]
    public function userToDelete(): ?User
    {
        return $this->userIdToDelete === null ? null : User::query()->find($this->userIdToDelete);
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Users') }}</flux:heading>
            <flux:subheading>{{ __('Create, consult, disable and delete user accounts') }}</flux:subheading>
        </div>

        @can('users.manage')
            <flux:modal.trigger name="create-user">
                <flux:button variant="primary" icon="plus" data-test="create-user-button">
                    {{ __('New user') }}
                </flux:button>
            </flux:modal.trigger>
        @endcan
    </div>

    <flux:input wire:model.live.debounce.300ms="search" :placeholder="__('Search by name or email')" icon="magnifying-glass" clearable />

    <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
        <table class="w-full text-start text-sm">
            <thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">
            <tr>
                <th class="px-4 py-3 text-start font-medium">{{ __('Name') }}</th>
                <th class="px-4 py-3 text-start font-medium">{{ __('Profiles') }}</th>
                <th class="px-4 py-3 text-start font-medium">{{ __('Documents') }}</th>
                <th class="px-4 py-3 text-start font-medium">{{ __('Registered') }}</th>
                <th class="px-4 py-3 text-start font-medium">{{ __('Status') }}</th>
                @can('users.manage')
                    <th class="px-4 py-3 text-end font-medium">{{ __('Actions') }}</th>
                @endcan
            </tr>
            </thead>
            <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
            @forelse ($this->users as $user)
                <tr wire:key="user-{{ $user->id }}" data-test="user-row">
                    <td class="px-4 py-3">
                        <div class="font-medium text-zinc-900 dark:text-white">
                            {{ $user->name }}
                            @if ($user->is(auth()->user()))
                                <flux:badge size="sm" class="ms-1">{{ __('You') }}</flux:badge>
                            @endif
                        </div>
                        <div class="text-zinc-500 dark:text-zinc-400">{{ $user->email }}</div>
                    </td>
                    <td class="px-4 py-3">{{ $user->profiles->pluck('code')->join(', ') ?: '—' }}</td>
                    <td class="px-4 py-3">{{ $user->documents_count }}</td>
                    <td class="px-4 py-3">{{ $user->created_at?->format('Y-m-d') }}</td>
                    <td class="px-4 py-3">
                        @if ($user->isDisabled())
                            <flux:badge color="red" size="sm">{{ __('Disabled') }}</flux:badge>
                        @else
                            <flux:badge color="green" size="sm">{{ __('Active') }}</flux:badge>
                        @endif
                    </td>
                    @can('users.manage')
                        <td class="px-4 py-3">
                            @unless ($user->is(auth()->user()))
                                <div class="flex justify-end gap-2">
                                    @can('profiles.manage')
                                        <flux:button size="sm" wire:click="toggleAdministrator({{ $user->id }})" data-test="toggle-administrator-button">
                                            {{ $user->profiles->contains('code', 'admin') ? __('Remove admin') : __('Make admin') }}
                                        </flux:button>
                                    @endcan
                                    <flux:button size="sm" wire:click="toggleDisabled({{ $user->id }})" data-test="toggle-disabled-button">
                                        {{ $user->isDisabled() ? __('Enable') : __('Disable') }}
                                    </flux:button>
                                    <flux:button size="sm" variant="danger" wire:click="confirmDeletion({{ $user->id }})" data-test="delete-user-button">
                                        {{ __('Delete') }}
                                    </flux:button>
                                </div>
                            @endunless
                        </td>
                    @endcan
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-zinc-500">{{ __('No user found.') }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <flux:pagination :paginator="$this->users" />

    <flux:modal name="create-user" class="max-w-lg">
        <form wire:submit="createUser" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('New user') }}</flux:heading>

                <flux:subheading>
                    {{ __('The email address is marked as verified. Share the password with the user, who can change it from their settings.') }}
                </flux:subheading>
            </div>

            <flux:input wire:model="name" :label="__('Name')" type="text" required autocomplete="off" />
            <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="off" />
            <flux:input wire:model="password" :label="__('Password')" type="password" required viewable autocomplete="new-password" />
            <flux:input wire:model="password_confirmation" :label="__('Confirm password')" type="password" required viewable autocomplete="new-password" />

            @can('profiles.manage')
                <flux:checkbox
                    wire:model="isAdministrator"
                    :label="__('Administrator')"
                    :description="__('Gives access to the whole administration area.')"
                />
            @endcan

            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="primary" type="submit" data-test="confirm-create-user-button">
                    {{ __('Create account') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="confirm-admin-user-deletion" class="max-w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete this account?') }}</flux:heading>

                <flux:subheading>
                    {{ __('The account :email and all of its documents and files will be permanently deleted. This cannot be undone.', ['email' => $this->userToDelete?->email ?? '']) }}
                </flux:subheading>
            </div>

            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" wire:click="deleteUser" data-test="confirm-delete-user-button">
                    {{ __('Delete account') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</section>
