<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_admin_can_be_created_in_console_and_can_log_in(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Nombre', 'Administrador MX')
            ->expectsQuestion('Correo electrónico', 'admin@example.test')
            ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'A-valid-password-123')
            ->expectsQuestion('Repite la contraseña', 'A-valid-password-123')
            ->assertSuccessful();

        $user = User::sole();
        $this->assertTrue(Hash::check('A-valid-password-123', $user->password));
        $this->post('/login', ['email' => $user->email, 'password' => 'A-valid-password-123'])->assertRedirect(route('admin'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_console_does_not_create_another_admin_or_replace_the_existing_one(): void
    {
        $user = User::factory()->create();
        $this->artisan('admin:create')->assertFailed();
        $this->assertSame($user->id, User::sole()->id);
    }

    public function test_short_password_is_rejected(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Nombre', 'Administrador MX')
            ->expectsQuestion('Correo electrónico', 'admin@example.test')
            ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'short')
            ->expectsQuestion('Repite la contraseña', 'short')
            ->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_password_confirmation_is_required(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Nombre', 'Administrador MX')
            ->expectsQuestion('Correo electrónico', 'admin@example.test')
            ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'A-valid-password-123')
            ->expectsQuestion('Repite la contraseña', 'Another-password-123')
            ->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_production_does_not_offer_or_accept_public_admin_creation(): void
    {
        $this->app->instance('env', 'production');
        $this->get('/login')->assertOk()->assertSee('Administración pendiente de configurar.')->assertDontSee('name="password"', false);
        $this->withSession(['_token' => 'admin-setup-test-token'])->post('/login', [
            '_token' => 'admin-setup-test-token',
            'name' => 'Administrador MX', 'email' => 'admin@example.test',
            'password' => 'A-valid-password-123', 'password_confirmation' => 'A-valid-password-123',
        ])->assertForbidden();
        $this->assertDatabaseCount('users', 0);
    }
}
