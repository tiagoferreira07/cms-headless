<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** "A minha conta": PATCH /api/admin/me. */
class AccountTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private const NEW_PASSWORD = 'nova-palavra-passe-2026';

    private function user(): User
    {
        $this->makeSite();

        return User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.test']);
    }

    public function test_guests_cannot_change_an_account(): void
    {
        $this->patchJson('/api/admin/me', ['name' => 'X'])->assertUnauthorized();
    }

    public function test_the_name_changes_without_the_current_password(): void
    {
        $ana = $this->user();
        $ana->createToken('laptop');
        Sanctum::actingAs($ana);

        $this->patchJson('/api/admin/me', ['name' => 'Ana Maria'])->assertOk()
            ->assertJsonPath('user.name', 'Ana Maria')
            ->assertJsonPath('user.email', 'ana@example.test')
            ->assertJsonStructure(['user' => ['id', 'name', 'email', 'is_super_admin', 'sites']]);

        $this->assertSame('Ana Maria', $ana->fresh()->name);
        $this->assertSame(1, $ana->tokens()->count());
        $this->assertSame(['fields' => ['name']], ActivityLog::where('action', 'user.updated')->sole()->changes);
    }

    public function test_the_email_changes_only_with_the_current_password(): void
    {
        $ana = $this->user();
        User::factory()->create(['email' => 'rita@example.test']);
        Sanctum::actingAs($ana);

        $this->patchJson('/api/admin/me', ['email' => 'ana.silva@example.test'])
            ->assertJsonValidationErrors(['current_password' => 'Para mudar o email ou a palavra-passe, escreva a palavra-passe atual.']);
        $this->patchJson('/api/admin/me', ['email' => 'ana.silva@example.test', 'current_password' => 'errada'])
            ->assertJsonValidationErrors(['current_password' => 'A palavra-passe atual não está certa.']);
        $this->patchJson('/api/admin/me', ['email' => 'rita@example.test', 'current_password' => 'password'])
            ->assertJsonValidationErrors(['email' => 'Este email já é usado por outra conta.']);
        $this->assertSame('ana@example.test', $ana->fresh()->email);

        // Sending the same email is not a change.
        $this->patchJson('/api/admin/me', ['email' => 'ana@example.test', 'name' => 'Ana'])->assertOk();

        $this->patchJson('/api/admin/me', ['email' => 'ana.silva@example.test', 'current_password' => 'password'])
            ->assertOk()->assertJsonPath('user.email', 'ana.silva@example.test');
        $this->assertSame(['fields' => ['email']], ActivityLog::where('action', 'user.updated')->sole()->changes);
    }

    public function test_a_new_password_follows_the_rules(): void
    {
        Sanctum::actingAs($this->user());

        $this->patchJson('/api/admin/me', ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertJsonValidationErrors('current_password');
        $this->patchJson('/api/admin/me', ['current_password' => 'password', 'password' => 'curta1', 'password_confirmation' => 'curta1'])
            ->assertJsonValidationErrors(['password' => 'A palavra-passe tem de ter pelo menos 12 caracteres.']);
        $this->patchJson('/api/admin/me', ['current_password' => 'password', 'password' => 'sem-numeros-nenhuns', 'password_confirmation' => 'sem-numeros-nenhuns'])
            ->assertJsonValidationErrors(['password' => 'A palavra-passe tem de ter pelo menos um número.']);
        $this->patchJson('/api/admin/me', ['current_password' => 'password', 'password' => '123456789012', 'password_confirmation' => '123456789012'])
            ->assertJsonValidationErrors(['password' => 'A palavra-passe tem de ter pelo menos uma letra.']);
        $this->patchJson('/api/admin/me', ['current_password' => 'password', 'password' => self::NEW_PASSWORD, 'password_confirmation' => 'outra-coisa-123'])
            ->assertJsonValidationErrors(['password' => 'As duas palavras-passe não são iguais.']);

        $this->assertSame(0, ActivityLog::where('action', 'user.password_changed')->count());
    }

    public function test_a_new_password_ends_the_other_sessions_and_deletes_the_tokens(): void
    {
        config(['session.driver' => 'database']);
        $ana = $this->user();
        $rita = User::factory()->create();
        $ana->createToken('laptop');
        foreach ([['phone', $ana->id], ['tablet', $ana->id], ['rita', $rita->id]] as [$id, $userId]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => time()]);
        }
        Sanctum::actingAs($ana);

        $this->patchJson('/api/admin/me', ['current_password' => 'password', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertOk()->assertJsonPath('user.id', $ana->id);

        $this->assertSame(0, $ana->tokens()->count());
        $this->assertSame(['rita'], DB::table('sessions')->pluck('id')->all());

        $log = ActivityLog::where('action', 'user.password_changed')->sole();
        $this->assertSame([$ana->id, 'user', []], [$log->user_id, $log->subject_type, $log->changes]);
        $this->assertStringNotContainsString(self::NEW_PASSWORD, ActivityLog::all()->toJson());
        $this->assertSame(0, ActivityLog::where('action', 'user.updated')->count());

        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => self::NEW_PASSWORD])->assertOk();
    }

    public function test_a_client_with_a_token_keeps_its_own_token(): void
    {
        $ana = $this->user();
        $current = $ana->createToken('script')->plainTextToken;
        $ana->createToken('laptop');

        $this->withToken($current)
            ->patchJson('/api/admin/me', ['current_password' => 'password', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertOk();

        $this->assertSame(['script'], $ana->tokens()->pluck('name')->all());
    }

    public function test_the_panel_session_keeps_the_hash_of_the_new_password(): void
    {
        $ana = $this->user();
        $panel = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/admin/conta'];

        $this->withHeaders($panel)->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password'])
            ->assertOk()
            ->assertSessionHas('password_hash_web', Auth::guard('web')->hashPasswordForCookie($ana->password));

        $this->withHeaders($panel)
            ->patchJson('/api/admin/me', ['current_password' => 'password', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertOk()
            ->assertSessionHas('password_hash_web', Auth::guard('web')->hashPasswordForCookie($ana->fresh()->password));
        $this->assertAuthenticatedAs($ana, 'web');
    }

    public function test_password_changes_are_security_events_hidden_from_editors(): void
    {
        $ana = $this->user();
        $site = Site::sole();
        $site->users()->attach($ana->id, ['role' => Role::EDITOR]);
        Sanctum::actingAs($ana);
        $this->patchJson('/api/admin/me', ['current_password' => 'password', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])->assertOk();

        $this->getJson("/api/admin/sites/{$site->id}/activity")->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->member($site, Role::OWNER));
        $this->getJson("/api/admin/sites/{$site->id}/activity")->assertJsonPath('data.0.action', 'user.password_changed');
    }

    public function test_an_account_accepts_at_most_ten_changes_a_minute(): void
    {
        Sanctum::actingAs($this->user());

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->patchJson('/api/admin/me', ['name' => "Ana $attempt"])->assertOk();
        }

        $this->patchJson('/api/admin/me', ['name' => 'Ana 11'])->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->patchJson('/api/admin/me', ['name' => 'Ana 12'])->assertOk();
    }
}
