<?php

namespace Tests\Feature;

use App\Actions\SavePage;
use App\Models\FormSubmission;
use App\Models\Site;
use App\Models\User;
use App\Notifications\ContactFormSubmitted;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** The contact form of the public site: POST /formularios/contacto and the "contact-form" block. */
class ContactFormTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private const URL = '/formularios/contacto';

    private const MESSAGE = ['name' => 'Ana Silva', 'email' => 'ana@example.test', 'message' => "Olá!\nQueria um orçamento."];

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
        $this->site->update(['settings' => ['email' => 'ola@acme.test']]);
        app(SavePage::class)($this->site, null, ['title' => 'Contactos', 'status' => 'published', 'blocks' => [
            ['id' => 'form', 'type' => 'contact-form', 'data' => ['title' => 'Fale connosco', 'button_label' => 'Enviar', 'success_message' => 'Recebemos a sua mensagem.']],
        ]], null);
    }

    public function test_a_message_is_saved_and_the_visitor_goes_back_to_the_form(): void
    {
        Notification::fake();

        $this->from('/contactos')->post(self::URL, self::MESSAGE)
            ->assertRedirect(url('/contactos').'#contacto')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('contact_form_sent', true);

        $submission = FormSubmission::sole();
        $this->assertSame($this->site->id, $submission->site_id);
        $this->assertSame('contacto', $submission->form);
        $this->assertSame(self::MESSAGE, $submission->data);
        $this->assertSame(hash_hmac('sha256', '127.0.0.1', config('app.key')), $submission->ip_hash);
        $this->assertNull($submission->read_at);
    }

    public function test_the_page_then_shows_the_success_message_of_the_block_instead_of_the_form(): void
    {
        Notification::fake();

        $this->followingRedirects()->from('/contactos')->post(self::URL, self::MESSAGE)
            ->assertOk()
            ->assertSee('Recebemos a sua mensagem.')
            ->assertDontSee('name="message"', false);

        $this->get('/contactos')->assertDontSee('Recebemos a sua mensagem.')->assertSee('name="message"', false);
    }

    public function test_the_site_contact_email_is_told_by_a_queued_notification(): void
    {
        Queue::fake([SendQueuedNotifications::class]);

        $this->from('/contactos')->post(self::URL, self::MESSAGE);

        Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) {
            return $job->notification instanceof ContactFormSubmitted
                && $job->notifiables->first()->routes === ['mail' => 'ola@acme.test']
                && $job->notification->submission === self::MESSAGE
                && $job->notification->siteId === $this->site->id;
        });
    }

    public function test_without_a_contact_email_the_message_is_saved_and_nobody_is_emailed(): void
    {
        Notification::fake();
        $this->site->update(['settings' => ['email' => null]]);

        $this->from('/contactos')->post(self::URL, self::MESSAGE)->assertRedirect(url('/contactos').'#contacto');

        $this->assertSame(1, FormSubmission::count());
        Notification::assertNothingSent();
    }

    public function test_the_email_shows_the_message_escaped_and_replies_go_to_the_visitor(): void
    {
        $notification = new ContactFormSubmitted('Acme', ['name' => 'Ana <b>', 'email' => 'ana@example.test', 'message' => '<script>x</script> [clique](https://mau.example)']);
        $mail = $notification->toMail(new AnonymousNotifiable);

        $this->assertSame('Nova mensagem de Ana <b> no site Acme', $mail->subject);
        $this->assertSame([['ana@example.test', 'Ana <b>']], $mail->replyTo);

        $html = (string) $mail->render();
        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt; [clique](https://mau.example)', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('href="https://mau.example"', $html);
    }

    public function test_the_email_button_opens_the_messages_screen_of_the_site(): void
    {
        $notification = new ContactFormSubmitted('Acme', ['name' => 'Ana', 'email' => 'ana@example.test', 'message' => 'Olá'], 'site-7');

        $this->assertStringContainsString('href="'.url('/admin/s/site-7/messages').'"', (string) $notification->toMail(new AnonymousNotifiable)->render());
    }

    public function test_errors_come_back_to_the_form_with_what_the_visitor_wrote(): void
    {
        Notification::fake();
        $invalid = ['name' => 'Ana Silva', 'email' => 'nao-e-email', 'message' => ''];

        $this->from('/contactos')->post(self::URL, $invalid)
            ->assertRedirect(url('/contactos').'#contacto')
            ->assertSessionHasErrorsIn('contacto', ['email', 'message'])
            ->assertSessionDoesntHaveErrors(['name'], null, 'contacto');

        $this->followingRedirects()->from('/contactos')->post(self::URL, $invalid)
            ->assertSee('Este email não parece estar certo.')
            ->assertSee('Escreva a sua mensagem.')
            ->assertSee('value="Ana Silva"', false)
            ->assertSee('value="nao-e-email"', false)
            ->assertSee('aria-invalid="true"', false);

        $this->assertSame(0, FormSubmission::count());
        Notification::assertNothingSent();
    }

    public function test_json_requests_get_201_or_422(): void
    {
        Notification::fake();

        $this->postJson(self::URL, self::MESSAGE)->assertCreated()->assertExactJson(['message' => 'Obrigado! A sua mensagem foi enviada.']);

        $this->postJson(self::URL, ['name' => str_repeat('a', 201), 'email' => 'ana@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name' => 'O nome pode ter até 200 caracteres.',
                'message' => 'Escreva a sua mensagem.',
            ]);

        $this->assertSame(1, FormSubmission::count());
    }

    public function test_a_filled_honeypot_looks_like_a_success_but_nothing_is_saved_or_sent(): void
    {
        Notification::fake();

        $this->from('/contactos')->post(self::URL, self::MESSAGE + ['website' => 'https://spam.example'])
            ->assertRedirect(url('/contactos').'#contacto')
            ->assertSessionHas('contact_form_sent', true);
        $this->postJson(self::URL, ['website' => 'x'])->assertCreated();

        $this->assertSame(0, FormSubmission::count());
        Notification::assertNothingSent();
    }

    public function test_more_than_five_messages_a_minute_from_one_ip_are_refused(): void
    {
        Notification::fake();

        foreach (range(1, 5) as $_) {
            $this->postJson(self::URL, self::MESSAGE)->assertCreated();
        }
        $this->postJson(self::URL, self::MESSAGE)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->from('/contactos')->post(self::URL, self::MESSAGE)
            ->assertRedirect(url('/contactos').'#contacto')
            ->assertSessionHasErrorsIn('contacto', ['form' => 'Enviou várias mensagens seguidas. Tente outra vez daqui a um minuto.']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->postJson(self::URL, self::MESSAGE)->assertCreated();
        $this->assertSame(6, FormSubmission::count());

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->postJson(self::URL, self::MESSAGE)->assertCreated();
    }

    public function test_the_visitor_is_never_sent_to_another_site(): void
    {
        Notification::fake();

        $this->from(url('/').'//outro.example/pagina')->post(self::URL, self::MESSAGE)->assertRedirect(url('/outro.example/pagina').'#contacto');

        $this->from('https://outro.example/pagina')->post(self::URL, self::MESSAGE)->assertRedirect(url('/').'#contacto');
    }

    public function test_an_expired_page_goes_back_to_the_form_with_what_was_written(): void
    {
        // The CSRF check is off in tests, so a route under /formularios throws what it throws for an expired page.
        Route::post('/formularios/expirado', fn () => throw new TokenMismatchException)->middleware('web');

        $this->from('/contactos')->post('/formularios/expirado', self::MESSAGE)
            ->assertRedirect(url('/contactos').'#contacto')
            ->assertSessionHasErrorsIn('contacto', ['form' => 'A página esteve aberta muito tempo e o envio expirou. Envie outra vez.'])
            ->assertSessionHasInput('name', 'Ana Silva');

        $this->postJson('/formularios/expirado', self::MESSAGE)->assertStatus(419);
    }

    public function test_the_form_in_the_preview_cannot_be_sent(): void
    {
        $owner = User::factory()->create();
        $this->site->users()->attach($owner->id, ['role' => 'owner']);
        Sanctum::actingAs($owner);

        $this->postJson("/api/admin/sites/{$this->site->id}/preview/render", ['page' => ['blocks' => [
            ['id' => 'form', 'type' => 'contact-form', 'data' => ['button_label' => 'Enviar']],
        ]]])->assertOk()->assertSee('disabled', false);
    }

    public function test_a_message_sent_on_the_site_reaches_the_panel_and_is_marked_read(): void
    {
        Notification::fake();

        $this->get('/contactos')->assertOk()->assertSee('action="'.url(self::URL).'"', false);
        $this->followingRedirects()->from('/contactos')->post(self::URL, self::MESSAGE)
            ->assertOk()->assertSee('Recebemos a sua mensagem.');

        Sanctum::actingAs($this->member($this->site, Role::EDITOR));
        $url = "/api/admin/sites/{$this->site->id}/submissions";
        $submission = $this->getJson($url)->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.data', self::MESSAGE)
            ->assertJsonPath('data.0.read_at', null)
            ->json('data.0.id');

        $this->patchJson("$url/$submission", ['read' => true])->assertOk();

        $this->getJson($url)->assertJsonPath('unread_count', 0)->assertJsonPath('data.0.read_at', fn ($readAt) => $readAt !== null);
        $this->getJson("$url?status=unread")->assertJsonCount(0, 'data');
    }
}
