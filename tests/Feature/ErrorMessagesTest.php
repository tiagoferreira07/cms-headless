<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** The 4xx answers of the panel's API and of the public API come in European Portuguese (lang/pt_PT). */
class ErrorMessagesTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_validation_errors_use_portuguese_and_the_panel_field_names(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::EDITOR));

        $this->postJson("/api/admin/sites/{$site->id}/pages", ['slug' => 'Com Espaços'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O campo título é obrigatório. (e mais 1 erro)')
            ->assertJsonPath('errors.title.0', 'O campo título é obrigatório.')
            ->assertJsonPath('errors.slug.0', 'O endereço só pode ter letras minúsculas, números e hífenes (ex.: sobre-nos).');
    }

    public function test_a_wrong_password_and_too_many_attempts_are_explained_in_portuguese(): void
    {
        User::factory()->create(['email' => 'ana@example.test']);

        foreach (range(1, 5) as $_) {
            $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'errada'])
                ->assertJsonPath('errors.email.0', 'O email ou a palavra-passe não estão certos.');
        }

        $this->postJson('/api/admin/login', ['email' => 'ana@example.test', 'password' => 'errada'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertExactJson(['message' => 'Demasiados pedidos seguidos. Tente outra vez daqui a um minuto.']);
    }

    public function test_401_403_and_404_carry_a_portuguese_message(): void
    {
        $site = $this->makeSite();
        $page = Page::factory()->for($site)->create();

        $this->getJson('/api/admin/sites')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'A sessão terminou. Entre outra vez.']);

        Sanctum::actingAs($this->member($site, Role::VIEWER));

        $this->deleteJson("/api/admin/sites/{$site->id}/pages/{$page->id}")
            ->assertForbidden()
            ->assertExactJson(['message' => 'O seu papel neste site não permite fazer isto.']);

        // A missing record does not show the model's class in the message.
        $this->getJson("/api/admin/sites/{$site->id}/pages/00000000-0000-0000-0000-000000000000")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Não encontrámos o que procura.']);

        $this->getJson('/api/v1/pages?path=/')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'É precisa uma chave de API válida.']);
    }

    public function test_a_request_bigger_than_the_server_accepts_gets_a_portuguese_413(): void
    {
        $this->call('POST', '/api/admin/login', server: ['CONTENT_LENGTH' => (string) PHP_INT_MAX, 'HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(413)
            ->assertExactJson(['message' => 'O pedido é demasiado grande para o servidor. Se está a carregar um ficheiro, escolha um mais pequeno.']);
    }
}
