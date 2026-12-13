<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordResetLink;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** "Esqueci-me da palavra-passe": POST /api/admin/forgot-password and /api/admin/reset-password. */
class PasswordResetTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private const NEW_PASSWORD = 'nova-palavra-passe-2026';

    private const SENT = 'Se este email tiver uma conta, vai receber um link para escolher uma palavra-passe nova.';

    private function reset(array $input): TestResponse
    {
        return $this->postJson('/api/admin/reset-password', $input + ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD]);
    }

    public function test_the_answer_never_says_whether_the_email_has_an_account(): void
    {
        Notification::fake();
        $ana = User::factory()->create(['email' => 'ana@example.test']);

        $this->postJson('/api/admin/forgot-password', ['email' => 'ana@example.test'])->assertOk()->assertExactJson(['message' => self::SENT]);
        $this->postJson('/api/admin/forgot-password', ['email' => 'ninguem@example.test'])->assertOk()->assertExactJson(['message' => self::SENT]);

        Notification::assertSentTo($ana, ResetPassword::class);
        Notification::assertCount(1);
        $this->postJson('/api/admin/forgot-password', ['email' => 'nao-e-email'])->assertJsonValidationErrors(['email' => 'Escreva um email válido.']);
    }

    public function test_the_link_is_sent_from_the_queue(): void
    {
        Queue::fake([SendPasswordResetLink::class]);

        $this->postJson('/api/admin/forgot-password', ['email' => 'ana@example.test'])->assertOk();

        Queue::assertPushed(SendPasswordResetLink::class, fn (SendPasswordResetLink $job) => $job->email === 'ana@example.test');
    }

    public function test_the_link_opens_the_panel_at_app_url_whatever_host_the_request_used(): void
    {
        config(['app.url' => 'https://cms.exemplo.pt']);
        Notification::fake();
        $ana = User::factory()->create(['email' => 'ana+cms@example.test']);

        $this->postJson('http://atacante.example/api/admin/forgot-password', ['email' => 'ana+cms@example.test'])->assertOk();

        Notification::assertSentTo($ana, ResetPassword::class, function (ResetPassword $notification) use ($ana) {
            $mail = $notification->toMail($ana);
            $url = $mail->viewData['action']['url'];

            return $mail->subject === 'Redefinir a palavra-passe'
                && $url === 'https://cms.exemplo.pt/admin/redefinir-palavra-passe?token='.$notification->token.'&email=ana%2Bcms%40example.test'
                && Password::broker()->tokenExists($ana, $notification->token);
        });
    }

    public function test_a_valid_link_sets_the_new_password_once_and_signs_the_account_out_everywhere(): void
    {
        config(['session.driver' => 'database']);
        $this->makeSite();
        $ana = User::factory()->create(['email' => 'ana@example.test']);
        $ana->createToken('laptop');
        DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $ana->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::broker()->createToken($ana);

        $this->reset(['token' => $token, 'email' => 'ana@example.test'])
            ->assertOk()
            ->assertExactJson(['message' => 'A palavra-passe foi mudada. Já pode entrar com a nova.']);

        $this->assertSame(0, $ana->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->count());
        $log = ActivityLog::where('action', 'auth.password_reset')->sole();
        $this->assertSame([$ana->id, 'user', []], [$log->user_id, $log->subject_type, $log->changes]);
        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => self::NEW_PASSWORD])->assertOk();

        $this->reset(['token' => $token, 'email' => 'ana@example.test'])
            ->assertJsonValidationErrors(['email' => 'Este link para redefinir a palavra-passe já não é válido. Peça um novo.']);
    }

    public function test_a_wrong_or_expired_link_is_refused(): void
    {
        $ana = User::factory()->create(['email' => 'ana@example.test']);
        $rita = User::factory()->create(['email' => 'rita@example.test']);
        $token = Password::broker()->createToken($ana);

        $this->reset(['token' => 'outro', 'email' => 'ana@example.test'])->assertJsonValidationErrors('email');
        $this->reset(['token' => $token, 'email' => 'rita@example.test'])->assertJsonValidationErrors('email');
        $this->reset(['token' => $token, 'email' => 'ninguem@example.test'])->assertJsonValidationErrors('email');

        $this->travel(61)->minutes();
        $this->reset(['token' => $token, 'email' => 'ana@example.test'])->assertJsonValidationErrors('email');

        $this->assertTrue(password_verify('password', $ana->fresh()->password));
        $this->assertTrue(password_verify('password', $rita->fresh()->password));
        $this->assertSame(0, ActivityLog::where('action', 'auth.password_reset')->count());
    }

    public function test_the_new_password_follows_the_rules(): void
    {
        $ana = User::factory()->create(['email' => 'ana@example.test']);
        $token = Password::broker()->createToken($ana);

        $this->postJson('/api/admin/reset-password', ['token' => $token, 'email' => 'ana@example.test', 'password' => 'curta1', 'password_confirmation' => 'curta1'])
            ->assertJsonValidationErrors(['password' => 'A palavra-passe tem de ter pelo menos 12 caracteres.']);
        $this->postJson('/api/admin/reset-password', [])->assertJsonValidationErrors(['token', 'email', 'password' => 'Escreva a palavra-passe nova.']);

        $this->assertTrue(Password::broker()->tokenExists($ana, $token));
    }

    public function test_asking_for_links_is_limited_like_the_login(): void
    {
        Notification::fake();

        foreach (range(1, 5) as $_) {
            $this->postJson('/api/admin/forgot-password', ['email' => 'ana@example.test'])->assertOk();
        }
        $this->postJson('/api/admin/forgot-password', ['email' => 'ana@example.test'])->assertTooManyRequests();
        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'x'])->assertUnprocessable();
    }
}
