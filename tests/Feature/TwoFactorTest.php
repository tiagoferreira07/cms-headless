<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** Two-step verification: A minha conta (/api/admin/me/two-factor), the sign-in and the ways to turn it off. */
class TwoFactorTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private const PANEL = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/admin/login'];

    private function ana(): User
    {
        $this->makeSite();

        return User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.test']);
    }

    /** Turns it on straight in the database, without using up the code of this moment. */
    private function withTwoFactor(User $user): string
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => ['aaaaa-11111', 'bbbbb-22222'],
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $secret;
    }

    private function codeFor(string $secret): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    private function login(array $extra = [], array $headers = []): TestResponse
    {
        return $this->withHeaders($headers)->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'password', ...$extra]);
    }

    public function test_turning_it_on_takes_the_password_and_then_a_code_from_the_app(): void
    {
        $ana = $this->ana();
        Sanctum::actingAs($ana);

        $this->postJson('/api/admin/me/two-factor/confirm', ['code' => '123456'])
            ->assertJsonValidationErrors(['code' => 'Comece por carregar em «Ligar», em A minha conta.']);
        $this->postJson('/api/admin/me/two-factor')->assertJsonValidationErrors(['current_password' => 'Escreva a sua palavra-passe atual.']);
        $this->postJson('/api/admin/me/two-factor', ['current_password' => 'errada'])
            ->assertJsonValidationErrors(['current_password' => 'A palavra-passe atual não está certa.']);

        $started = $this->postJson('/api/admin/me/two-factor', ['current_password' => 'password'])->assertOk();
        $secret = $started->json('secret');
        $this->assertSame(32, strlen($secret));
        $this->assertStringStartsWith('<svg', $started->json('qr_svg'));
        $this->assertStringStartsWith('otpauth://totp/', $started->json('otpauth_url'));

        // Not on until a code from the app confirms it: the password alone still signs in.
        $this->getJson('/api/admin/me')->assertJsonPath('user.two_factor', false);
        $this->postJson('/api/admin/me/two-factor/confirm', ['code' => '000000'])->assertJsonValidationErrors('code');

        $confirmed = $this->postJson('/api/admin/me/two-factor/confirm', ['code' => $this->codeFor($secret)])->assertOk()
            ->assertJsonPath('user.two_factor', true)
            ->assertJsonPath('user.recovery_codes_left', 8);
        $this->assertCount(8, $confirmed->json('recovery_codes'));
        $this->assertSame(1, ActivityLog::where('action', 'user.two_factor_enabled')->where('user_id', $ana->id)->count());

        $this->postJson('/api/admin/me/two-factor', ['current_password' => 'password'])
            ->assertJsonValidationErrors(['two_factor' => 'A verificação em dois passos já está ligada.']);

        // Kept encrypted, and never in an answer or in the log.
        $row = DB::table('users')->where('id', $ana->id)->first();
        $this->assertStringNotContainsString($secret, $row->two_factor_secret);
        $this->assertStringNotContainsString($confirmed->json('recovery_codes.0'), $row->two_factor_recovery_codes);
        $me = $this->getJson('/api/admin/me')->assertOk()->getContent();
        $this->assertStringNotContainsString($secret, $me);
        $this->assertStringNotContainsString($secret, ActivityLog::all()->toJson());
    }

    public function test_with_it_on_the_password_alone_signs_nobody_in(): void
    {
        $ana = $this->ana();
        $secret = $this->withTwoFactor($ana);

        $this->login(headers: self::PANEL)->assertOk()->assertExactJson(['two_factor' => true]);
        $this->assertGuest('web');
        $this->assertSame(0, $ana->tokens()->count());

        $this->login(['code' => '000000'], self::PANEL)
            ->assertJsonValidationErrors(['code' => 'O código não está certo ou já foi usado. Confirme que a hora do telemóvel está certa.']);
        $this->assertGuest('web');

        $this->login(['code' => $this->codeFor($secret)], self::PANEL)->assertOk()->assertJsonPath('user.two_factor', true);
        $this->assertAuthenticatedAs($ana, 'web');

        $this->assertSame([
            ['action' => 'auth.failed', 'user_id' => null, 'changes' => ['email' => 'ana@example.test', 'reason' => 'two_factor']],
            ['action' => 'auth.login', 'user_id' => $ana->id, 'changes' => ['via' => 'session', 'two_factor' => 'code']],
        ], ActivityLog::orderBy('id')->get()->map->only('action', 'user_id', 'changes')->all());
    }

    public function test_each_code_signs_in_only_once_and_only_with_the_right_password(): void
    {
        $ana = $this->ana();
        $secret = $this->withTwoFactor($ana);
        $code = $this->codeFor($secret);

        $this->login(['password' => 'errada', 'code' => $code])->assertJsonValidationErrors('email');
        $this->login(['code' => $code])->assertOk()->assertJsonStructure(['token', 'user']);
        $this->login(['code' => $code])->assertJsonValidationErrors('code');
        $this->assertSame(1, $ana->tokens()->count());
    }

    public function test_each_account_takes_five_wrong_codes_from_any_address_and_then_waits(): void
    {
        $ana = $this->ana();
        $secret = $this->withTwoFactor($ana);

        // Each try from another address: the route's limit per email and IP never stops them.
        foreach (range(1, 5) as $try) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$try}"])->login(['code' => '000000'])->assertUnprocessable();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.6'])->login(['code' => $this->codeFor($secret)])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');

        // A wrong password does not count: a stranger cannot lock the account.
        $this->travel(301)->seconds();
        foreach (range(1, 5) as $try) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$try}"])->login(['password' => 'errada'])->assertJsonValidationErrors('email');
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->login(['code' => $this->codeFor($secret)])->assertOk();
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $ana = $this->ana();
        $this->withTwoFactor($ana);

        // Capitals, spaces and the hyphen do not matter.
        $this->login(['recovery_code' => ' AAAAA11111 '])->assertOk()->assertJsonPath('user.recovery_codes_left', 1);
        $this->login(['recovery_code' => 'aaaaa-11111'])
            ->assertJsonValidationErrors(['recovery_code' => 'O código de recuperação não está certo ou já foi usado.']);

        $this->assertSame(['bbbbb-22222'], $ana->fresh()->two_factor_recovery_codes);
        $this->assertSame(['via' => 'token', 'two_factor' => 'recovery'], ActivityLog::where('action', 'auth.login')->sole()->changes);
    }

    public function test_new_recovery_codes_replace_the_old_ones(): void
    {
        $ana = $this->ana();
        Sanctum::actingAs($ana);

        $this->postJson('/api/admin/me/two-factor/recovery-codes', ['current_password' => 'password'])
            ->assertJsonValidationErrors(['two_factor' => 'A verificação em dois passos está desligada.']);

        $this->withTwoFactor($ana);
        $this->postJson('/api/admin/me/two-factor/recovery-codes', ['current_password' => 'errada'])->assertJsonValidationErrors('current_password');
        $codes = $this->postJson('/api/admin/me/two-factor/recovery-codes', ['current_password' => 'password'])->assertOk()
            ->assertJsonPath('user.recovery_codes_left', 8)
            ->json('recovery_codes');

        $this->assertSame($codes, $ana->fresh()->two_factor_recovery_codes);
        $this->assertNotContains('aaaaa-11111', $codes);
        $this->assertSame(1, ActivityLog::where('action', 'user.recovery_codes_regenerated')->count());
    }

    public function test_turning_it_off_takes_the_password(): void
    {
        $ana = $this->ana();
        $this->withTwoFactor($ana);
        Sanctum::actingAs($ana);

        $this->deleteJson('/api/admin/me/two-factor', ['current_password' => 'errada'])->assertJsonValidationErrors('current_password');
        $this->assertTrue($ana->fresh()->hasTwoFactor());

        $this->deleteJson('/api/admin/me/two-factor', ['current_password' => 'password'])->assertOk()
            ->assertJsonPath('user.two_factor', false)
            ->assertJsonPath('user.recovery_codes_left', 0);

        $this->assertNull($ana->fresh()->two_factor_secret);
        $this->assertSame(1, ActivityLog::where('action', 'user.two_factor_disabled')->where('user_id', $ana->id)->count());
        $this->login()->assertOk()->assertJsonStructure(['token']);
    }

    public function test_only_a_super_admin_turns_it_off_for_someone_else(): void
    {
        $ana = $this->ana();
        $this->withTwoFactor($ana);
        $site = $this->makeSite('outro');
        $owner = $this->member($site, Role::OWNER);

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/admin/users/{$ana->id}/two-factor")->assertForbidden();
        $this->assertTrue($ana->fresh()->hasTwoFactor());

        $admin = $this->superAdmin();
        $this->withTwoFactor($admin);
        Sanctum::actingAs($admin);
        // Their own goes off in A minha conta, with the password.
        $this->deleteJson("/api/admin/users/{$admin->id}/two-factor")->assertUnprocessable();
        $this->assertTrue($admin->fresh()->hasTwoFactor());

        $listed = collect($this->getJson('/api/admin/users')->assertOk()->json('data'))->firstWhere('id', $ana->id);
        $this->assertTrue($listed['two_factor']);
        $this->deleteJson("/api/admin/users/{$ana->id}/two-factor")->assertOk()->assertJsonPath('two_factor', false);

        $this->assertFalse($ana->fresh()->hasTwoFactor());
        $log = ActivityLog::where('action', 'user.two_factor_disabled')->sole();
        $this->assertSame([$admin->id, (string) $ana->id], [$log->user_id, $log->subject_id]);
    }

    public function test_the_console_turns_it_off_for_a_lost_phone_even_after_the_app_key_changed(): void
    {
        $ana = $this->ana();
        $this->withTwoFactor($ana);
        // The secret was encrypted with another key: it can no longer be read.
        DB::table('users')->where('id', $ana->id)->update(['two_factor_secret' => 'eyJpdiI6ImNoYXZlLWFudGlnYSJ9']);

        $this->artisan('cms:two-factor-off', ['email' => 'ninguem@example.test'])->assertFailed();
        $this->artisan('cms:two-factor-off', ['email' => 'ana@example.test'])
            ->expectsOutput('Verificação em dois passos desligada para ana@example.test. Pode voltar a ligá-la em A minha conta.')
            ->assertSuccessful();

        $this->assertFalse($ana->fresh()->hasTwoFactor());
        $this->assertSame(['via' => 'console'], ActivityLog::where('action', 'user.two_factor_disabled')->sole()->changes);
    }
}
