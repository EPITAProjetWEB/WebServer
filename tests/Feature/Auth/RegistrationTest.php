<?php

namespace Tests\Feature\Auth;

use App\Actions\GrantAdministratorProfile;
use App\Models\User;
use App\Services\AdministratorSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Features;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());

        Storage::fake('local');
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register(): void
    {
        $this->createAdministrator();

        $response = $this->post(route('register.store'), $this->registrationInput('test@example.com'));

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_registration_screen_asks_for_a_logged_setup_token_while_no_administrator_exists(): void
    {
        Log::spy();

        $this->get(route('register'))->assertOk()->assertSee('setup_token');

        $token = Storage::disk('local')->get(AdministratorSetup::TokenPath);
        $this->assertSame(40, strlen($token));
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, $token));
    }

    public function test_registration_screen_does_not_ask_for_a_setup_token_once_an_administrator_exists(): void
    {
        $this->createAdministrator();

        $this->get(route('register'))->assertOk()->assertDontSee('setup_token');

        Storage::disk('local')->assertMissing(AdministratorSetup::TokenPath);
    }

    public function test_the_first_user_registering_with_the_setup_token_becomes_administrator(): void
    {
        $token = app(AdministratorSetup::class)->token();

        $this->post(route('register.store'), [...$this->registrationInput('first@example.com'), 'setup_token' => $token])
            ->assertSessionHasNoErrors();

        $this->assertTrue(User::query()->where('email', 'first@example.com')->firstOrFail()->hasProfile('admin'));
        Storage::disk('local')->assertMissing(AdministratorSetup::TokenPath);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function invalidSetupTokens(): array
    {
        return [
            'missing token' => [[]],
            'wrong token' => [['setup_token' => 'not-the-token']],
        ];
    }

    #[DataProvider('invalidSetupTokens')]
    public function test_registration_is_rejected_without_the_setup_token_while_no_administrator_exists(array $setupTokenInput): void
    {
        app(AdministratorSetup::class)->token();

        $this->post(route('register.store'), [...$this->registrationInput('intruder@example.com'), ...$setupTokenInput])
            ->assertSessionHasErrors('setup_token');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'intruder@example.com']);
    }

    public function test_users_registering_once_an_administrator_exists_get_the_standard_user_profile(): void
    {
        $this->createAdministrator();

        $this->post(route('register.store'), $this->registrationInput('second@example.com'))
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'second@example.com')->firstOrFail();
        $this->assertTrue($user->hasProfile('user'));
        $this->assertTrue($user->can('documents.manage'));
        $this->assertFalse($user->hasProfile('admin'));
        $this->assertFalse($user->can('users.manage'));
    }

    /**
     * Create a user with the administrator profile.
     */
    private function createAdministrator(): User
    {
        $administrator = User::factory()->create();
        app(GrantAdministratorProfile::class)->handle($administrator);

        return $administrator;
    }

    /**
     * Build valid registration input for the given email address.
     *
     * @return array{name: string, email: string, password: string, password_confirmation: string}
     */
    private function registrationInput(string $email): array
    {
        return [
            'name' => 'John Doe',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ];
    }
}
