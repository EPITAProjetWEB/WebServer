<?php

use App\Actions\Users\DeleteUser;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Profile;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit user')] class extends Component {
    use PasswordValidationRules, ProfileValidationRules;

    #[Locked]
    public User $user;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * The ids of the profiles ticked in the form.
     *
     * @var list<string>
     */
    public array $profileIds = [];

    /**
     * Mount the component.
     */
    public function mount(User $user): void
    {
        $this->authorize('users.view');

        $this->user = $user;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->profileIds = $user->profiles()->pluck('profiles.id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Update the name and the email address of the user.
     *
     * The verification status is kept: an administrator vouches for the address.
     */
    public function updateInformation(): void
    {
        $this->authorize('users.manage');

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $validated = $this->validate($this->profileRules($this->user->id));

        $this->user->fill($validated)->save();

        $this->logChange('information');

        Flux::toast(variant: 'success', text: __('Information updated.'));
    }

    /**
     * Set a new password for the user.
     */
    public function updatePassword(): void
    {
        $this->authorize('users.manage');

        $validated = $this->validate(['password' => $this->passwordRules()]);

        $this->user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        $this->reset(['password', 'password_confirmation']);

        $this->logChange('password');

        Flux::toast(variant: 'success', text: __('Password updated.'));
    }

    /**
     * Replace the profiles of the user with the ticked ones.
     */
    public function updateProfiles(): void
    {
        $this->authorize('profiles.manage');

        $profileIds = Profile::query()
            ->whereIn('id', collect($this->profileIds)->map(fn ($id) => (int) $id))
            ->pluck('id');

        $adminProfileId = Profile::query()->where('code', 'admin')->value('id');

        if (
            $this->user->is(Auth::user())
            && $this->user->hasProfile('admin')
            && ! $profileIds->contains($adminProfileId)
        ) {
            $this->profileIds = $this->user->profiles()->pluck('profiles.id')->map(fn ($id) => (string) $id)->all();

            Flux::toast(variant: 'danger', text: __('You cannot remove your own administrator profile.'));

            return;
        }

        $this->user->profiles()->sync($profileIds->all());

        $this->logChange('profiles');

        Flux::toast(variant: 'success', text: __('Profiles updated.'));
    }

    /**
     * Disable the account, or enable it again if it is disabled.
     */
    public function toggleDisabled(): void
    {
        $this->authorize('users.manage');

        if ($this->user->is(Auth::user())) {
            Flux::toast(variant: 'danger', text: __('You cannot disable your own account.'));

            return;
        }

        $this->user->isDisabled() ? $this->user->enable() : $this->user->disable();

        $this->logChange('status');

        Flux::toast(variant: 'success', text: $this->user->isDisabled() ? __('Account disabled.') : __('Account enabled.'));
    }

    /**
     * Delete the account with its documents and go back to the list.
     */
    public function deleteUser(DeleteUser $deleteUser): void
    {
        $this->authorize('users.manage');

        if ($this->user->is(Auth::user())) {
            Flux::toast(variant: 'danger', text: __('You cannot delete your own account here.'));

            return;
        }

        $deleteUser->handle($this->user);

        Log::info('Administrator deleted an account.', [
            'admin_id' => Auth::id(),
            'user_id' => $this->user->id,
        ]);

        Flux::toast(variant: 'success', text: __('Account deleted.'));

        $this->redirectRoute('admin.users', navigate: true);
    }

    /**
     * Get every profile that can be given to the user.
     *
     * @return Collection<int, Profile>
     */
    #[Computed]
    public function profiles(): Collection
    {
        return Profile::query()->orderBy('code')->get();
    }

    /**
     * Record in the log that an administrator changed the account.
     */
    private function logChange(string $section): void
    {
        Log::info('Administrator edited an account.', [
            'admin_id' => Auth::id(),
            'user_id' => $this->user->id,
            'section' => $section,
        ]);
    }
}; ?>

<section class="w-full space-y-8">
    @php
        $canManage = auth()->user()->can('users.manage');
        $canManageProfiles = auth()->user()->can('profiles.manage');
        $isSelf = $user->is(auth()->user());
    @endphp

    <div class="space-y-4">
        <flux:button :href="route('admin.users')" icon="arrow-left" variant="ghost" size="sm" wire:navigate data-test="back-to-users">
            {{ __('Users') }}
        </flux:button>

        <div class="flex flex-wrap items-center gap-3">
            <flux:heading size="xl" level="1">{{ $user->name }}</flux:heading>

            @if ($isSelf)
                <flux:badge size="sm">{{ __('You') }}</flux:badge>
            @endif

            @if ($user->isDisabled())
                <flux:badge color="red" size="sm">{{ __('Disabled') }}</flux:badge>
            @else
                <flux:badge color="green" size="sm">{{ __('Active') }}</flux:badge>
            @endif
        </div>

        <flux:subheading>{{ $user->email }} · {{ __('Registered :date', ['date' => $user->created_at?->format('Y-m-d')]) }}</flux:subheading>

        @unless ($canManage)
            <flux:callout icon="information-circle" :heading="__('Read only')" :text="__('You can view this account but not change it.')" />
        @endunless
    </div>

    <form wire:submit="updateInformation" class="max-w-xl space-y-4">
        <flux:heading size="lg">{{ __('Personal information') }}</flux:heading>

        <flux:input wire:model="name" :label="__('Name')" type="text" required :disabled="! $canManage" />
        <flux:input wire:model="email" :label="__('Email')" type="email" required :disabled="! $canManage" />

        @if ($canManage)
            <flux:button variant="primary" type="submit" data-test="update-information-button">{{ __('Save') }}</flux:button>
        @endif
    </form>

    @if ($canManage)
        <form wire:submit="updatePassword" class="max-w-xl space-y-4">
            <flux:heading size="lg">{{ __('Password') }}</flux:heading>

            <flux:input wire:model="password" :label="__('New password')" type="password" required viewable autocomplete="new-password" />
            <flux:input wire:model="password_confirmation" :label="__('Confirm password')" type="password" required viewable autocomplete="new-password" />

            <flux:button variant="primary" type="submit" data-test="update-password-button">{{ __('Change password') }}</flux:button>
        </form>
    @endif

    <form wire:submit="updateProfiles" class="max-w-xl space-y-4">
        <flux:heading size="lg">{{ __('Profiles') }}</flux:heading>
        <flux:subheading>{{ __('The permissions of a user come from the profiles ticked here.') }}</flux:subheading>

        <flux:checkbox.group wire:model="profileIds" class="space-y-3">
            @foreach ($this->profiles as $profile)
                <flux:checkbox
                    wire:key="profile-{{ $profile->id }}"
                    :value="(string) $profile->id"
                    :label="$profile->code"
                    :description="$profile->description"
                    :disabled="! $canManageProfiles"
                />
            @endforeach
        </flux:checkbox.group>

        @if ($canManageProfiles)
            <flux:button variant="primary" type="submit" data-test="update-profiles-button">{{ __('Save profiles') }}</flux:button>
        @endif
    </form>

    @can('billing.view_all')
        <livewire:pages::admin.user-billing :user="$user" />
    @endcan

    @if ($canManage && ! $isSelf)
        <div class="max-w-xl space-y-4">
            <flux:heading size="lg">{{ __('Account') }}</flux:heading>

            <div class="flex flex-wrap gap-2">
                <flux:button wire:click="toggleDisabled" data-test="toggle-disabled-button">
                    {{ $user->isDisabled() ? __('Enable account') : __('Disable account') }}
                </flux:button>

                <flux:modal.trigger name="confirm-user-deletion">
                    <flux:button variant="danger" data-test="delete-user-button">{{ __('Delete account') }}</flux:button>
                </flux:modal.trigger>
            </div>
        </div>

        <flux:modal name="confirm-user-deletion" class="max-w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Delete this account?') }}</flux:heading>

                    <flux:subheading>
                        {{ __('The account :email and all of its documents and files will be permanently deleted. This cannot be undone.', ['email' => $user->email]) }}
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
    @endif
</section>
