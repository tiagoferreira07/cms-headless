<?php

namespace Tests\Feature;

use App\Actions\SavePage;
use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Support\Appearance;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * The "Aparência" screen: the header and footer the layout gets from the settings (App\Support\Appearance),
 * and the live preview of the site's home page with the values being edited, before they are saved.
 */
class AppearanceTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite();
    }

    public function test_a_site_that_never_set_its_appearance_gets_the_default_header_and_footer(): void
    {
        $appearance = Appearance::from([]);

        $this->assertSame([
            'header' => [
                'layout' => 'classico', 'sticky' => true, 'transparent' => true, 'button' => null, 'announcement' => null, 'logo_light' => null,
            ],
            'footer' => [
                'layout' => 'colunas', 'dark' => false, 'show_menu' => true, 'show_contacts' => true, 'show_hours' => true,
                'show_social' => true, 'show_back_to_top' => true, 'cta' => null,
            ],
        ], $appearance);
    }

    public function test_the_layout_only_gets_known_shapes_and_complete_buttons_links_and_calls_to_action(): void
    {
        $appearance = Appearance::from([
            'header_layout' => 'lateral',
            'header_sticky' => false,
            'header_button' => true,
            'header_button_label' => 'Pedir orçamento',
            'header_button_url' => '   ',
            'announcement' => true,
            'announcement_text' => 'Fechado para férias em agosto.',
            'announcement_link_label' => 'Saber mais',
            'announcement_url' => null,
            'logo_light' => 'not-a-media-object',
            'footer_layout' => 'grande',
            'footer_dark' => '1',
            'footer_show_social' => false,
            'footer_cta_title' => 'Tem um projeto em mente?',
            'footer_cta_button_label' => 'Pedir orçamento',
            'footer_cta_button_url' => '/contactos',
        ]);

        $this->assertSame('classico', $appearance['header']['layout']);
        $this->assertFalse($appearance['header']['sticky']);
        $this->assertNull($appearance['header']['button']);
        $this->assertSame(['text' => 'Fechado para férias em agosto.', 'link' => null], $appearance['header']['announcement']);
        $this->assertNull($appearance['header']['logo_light']);
        $this->assertSame('grande', $appearance['footer']['layout']);
        $this->assertTrue($appearance['footer']['dark']);
        $this->assertFalse($appearance['footer']['show_social']);
        $this->assertSame(
            ['title' => 'Tem um projeto em mente?', 'text' => null, 'button' => ['label' => 'Pedir orçamento', 'url' => '/contactos']],
            $appearance['footer']['cta'],
        );
    }

    public function test_a_button_or_a_notice_that_is_switched_off_is_left_out_even_when_filled(): void
    {
        $appearance = Appearance::from([
            'header_button' => false,
            'header_button_label' => 'Pedir orçamento',
            'header_button_url' => '/contactos',
            'announcement' => false,
            'announcement_text' => 'Fechado para férias em agosto.',
        ]);

        $this->assertNull($appearance['header']['button']);
        $this->assertNull($appearance['header']['announcement']);
    }

    public function test_the_preview_draws_the_home_page_with_the_values_sent_and_saves_nothing(): void
    {
        $this->site->update(['settings' => ['tagline' => 'Pão quente todas as manhãs.', 'header_layout' => 'classico']]);
        $this->homePage('Bem-vindos à padaria');
        Sanctum::actingAs($this->member($this->site, Role::OWNER));
        $logged = ActivityLog::count();
        $saved = $this->site->fresh()->settings;

        $response = $this->postJson($this->url(), ['values' => [
            'header_layout' => 'centrado',
            'footer_layout' => 'grande',
            'footer_cta_title' => 'Vamos falar?',
        ]]);

        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $html = $response->json('html');
        $this->assertStringStartsWith('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('Bem-vindos à padaria', $html);
        $this->assertStringContainsString('data-cms-blocks', $html);
        $this->assertStringContainsString('data-header-layout="centrado"', $html);
        $this->assertStringContainsString('data-footer-layout="grande"', $html);
        $this->assertSame($saved, $this->site->fresh()->settings);
        $this->assertDatabaseCount('activity_log', $logged);
        $this->get('/')->assertOk()->assertSee('data-header-layout="classico"', false);
    }

    public function test_the_preview_refuses_values_the_settings_would_refuse(): void
    {
        $this->homePage('Início');
        $video = new Media(['alt' => null]);
        $video->forceFill([
            'site_id' => $this->site->id, 'disk' => 'public', 'path' => 'x/loop.mp4', 'filename' => 'loop.mp4', 'mime_type' => 'video/mp4', 'size' => 10,
        ])->save();
        Sanctum::actingAs($this->member($this->site, Role::OWNER));

        $this->postJson($this->url(), ['values' => [
            'header_layout' => 'lateral',
            'header_button_url' => 'javascript:alert(1)',
            'logo_light' => $video->id,
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['values.header_layout', 'values.header_button_url', 'values.logo_light' => 'Escolha uma imagem.'])
            ->assertJsonMissingPath('html');
    }

    public function test_the_preview_without_a_home_page_says_so(): void
    {
        app(SavePage::class)($this->site, null, ['title' => 'Sobre', 'status' => 'published'], null);
        Sanctum::actingAs($this->member($this->site, Role::OWNER));

        $this->postJson($this->url(), ['values' => ['header_layout' => 'centrado']])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'O site ainda não tem página inicial.']);
    }

    #[DataProvider('membersWhoDoNotManage')]
    public function test_only_who_manages_the_site_can_preview_its_appearance(string $role): void
    {
        $this->homePage('Início');
        Sanctum::actingAs($this->member($this->site, $role));

        $this->postJson($this->url(), ['values' => ['header_layout' => 'centrado']])
            ->assertForbidden()
            ->assertJsonMissingPath('html');
    }

    /** @return array<string, array{string}> */
    public static function membersWhoDoNotManage(): array
    {
        return ['editor' => [Role::EDITOR], 'viewer' => [Role::VIEWER]];
    }

    public function test_someone_who_is_not_a_member_cannot_tell_the_site_exists(): void
    {
        $this->homePage('Início');
        Sanctum::actingAs(User::factory()->create());

        $this->postJson($this->url(), ['values' => ['header_layout' => 'centrado']])->assertNotFound();
    }

    private function homePage(string $title): Page
    {
        return app(SavePage::class)($this->site, null, ['title' => 'Início', 'slug' => '', 'status' => 'published', 'blocks' => [
            ['id' => 'h1', 'type' => 'hero', 'data' => ['title' => $title]],
        ]], null);
    }

    private function url(): string
    {
        return "/api/admin/sites/{$this->site->id}/appearance/preview";
    }
}
