<?php

namespace Tests\Feature;

use App\Actions\SaveMenu;
use App\Actions\SavePage;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/**
 * The public site's layout (resources/views/site): the header and the footer in the shapes chosen in "Aparência",
 * with the parts each switch turns on and off.
 */
class SiteLayoutTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    private const CONTACTS = [
        'email' => 'ola@oficinanorte.example',
        'phone' => '+351 222 000 000',
        'address' => 'Rua do Almada, 120',
        'opening_hours' => 'Segunda a sexta, das 9h30 às 18h',
        'instagram' => 'https://www.instagram.com/oficinanorte',
        'tagline' => 'Estúdio de design no Porto.',
    ];

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->makeSite('oficina');
        $home = $this->page(['title' => 'Início', 'slug' => '', 'status' => 'published',
            'blocks' => [['id' => 's1', 'type' => 'slideshow', 'data' => ['slides' => [['title' => 'Marcas e sites para negócios']]]]]]);
        $about = $this->page(['title' => 'Sobre', 'status' => 'published']);
        foreach (['topo', 'rodape'] as $handle) {
            app(SaveMenu::class)($this->site, null, ['handle' => $handle, 'name' => ucfirst($handle), 'items' => [
                ['id' => 'a', 'parent_id' => null, 'label' => 'Início', 'type' => 'page', 'page_id' => $home->id],
                ['id' => 'b', 'parent_id' => null, 'label' => 'Sobre o estúdio', 'type' => 'page', 'page_id' => $about->id],
            ]]);
        }
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function headerLayouts(): array
    {
        return [
            'clássico' => ['classico', 'bar'],
            'centrado' => ['centrado', 'bar'],
            'flutuante' => ['flutuante', 'bar'],
            'ecrã inteiro' => ['ecra-inteiro', 'overlay'],
        ];
    }

    #[DataProvider('headerLayouts')]
    public function test_the_header_draws_the_chosen_layout_with_the_main_menu_and_its_button(string $layout, string $navMode): void
    {
        $response = $this->home(['header_layout' => $layout]);

        $response->assertOk()
            ->assertSee('data-header-layout="'.$layout.'" data-nav-mode="'.$navMode.'"', false)
            ->assertSee('<div id="menu-principal" class="site-menu', false)
            ->assertSee('aria-controls="menu-principal" data-nav-toggle', false)
            ->assertSee('Sobre o estúdio');
    }

    public function test_the_centred_header_shows_the_phone_at_the_left_and_the_email_at_the_right_until_a_button_takes_its_place(): void
    {
        $bar = $this->barOf($this->home(['header_layout' => 'centrado'] + self::CONTACTS));

        $this->assertMatchesRegularExpression('#href="tel:\+351222000000".*>Oficina<.*href="mailto:ola@oficinanorte\.example"#s', $bar);

        $bar = $this->barOf($this->home(['header_layout' => 'centrado', 'header_button' => true, 'header_button_label' => 'Pedir orçamento', 'header_button_url' => '/contactos'] + self::CONTACTS));

        $this->assertMatchesRegularExpression('#href="tel:\+351222000000".*>Oficina<.*href="/contactos"[^>]*>Pedir orçamento<#s', $bar);
        $this->assertStringNotContainsString('mailto:', $bar);
    }

    public function test_the_full_screen_header_opens_a_numbered_menu_with_the_contacts_and_the_social_links(): void
    {
        $this->home(['header_layout' => 'ecra-inteiro'] + self::CONTACTS)
            ->assertOk()
            ->assertSee('<span data-nav-toggle-label>Menu</span>', false)
            ->assertSeeInOrder(['aria-hidden="true">01</span>', 'Início', 'aria-hidden="true">02</span>', 'Sobre o estúdio'], false)
            ->assertSeeInOrder(['Contactos', 'ola@oficinanorte.example', '+351 222 000 000', 'Morada', 'Rua do Almada, 120', 'Instagram']);
    }

    public function test_the_header_button_is_shown_only_when_switched_on(): void
    {
        $button = ['header_button_label' => 'Pedir orçamento', 'header_button_url' => '/contactos'];

        $this->home($button)->assertOk()->assertDontSee('Pedir orçamento');
        $this->home(['header_button' => true] + $button)->assertOk()->assertSee('Pedir orçamento');
    }

    public function test_the_announcement_bar_shows_its_text_and_link_above_the_header_only_when_switched_on(): void
    {
        $announcement = ['announcement_text' => 'Inscrições abertas para o workshop de janeiro.', 'announcement_link_label' => 'Saber mais', 'announcement_url' => '/formacao'];

        $this->home($announcement)->assertOk()->assertDontSee('data-site-announcement', false);
        $this->home(['announcement' => true] + $announcement)
            ->assertOk()
            ->assertSeeInOrder(['data-site-announcement', 'Inscrições abertas para o workshop de janeiro.', 'href="/formacao"', 'Saber mais', '<header'], false);
    }

    public function test_a_transparent_header_sits_over_the_slideshow_with_the_light_logo_and_a_solid_one_does_not(): void
    {
        $logo = $this->media('logotipo.png');
        $light = $this->media('logotipo-branco.png');

        $this->home(['header_layout' => 'classico', 'header_transparent' => true, 'header_sticky' => true, 'logo' => $logo->id, 'logo_light' => $light->id])
            ->assertOk()
            ->assertSee('data-sticky', false)
            ->assertSee('data-overlay', false)
            ->assertSee('data-transparent', false)
            ->assertSee('src="'.e($light->url()).'"', false)
            ->assertSeeInOrder(['<main id="conteudo"', 'data-block-type="slideshow"'], false);

        $this->home(['header_layout' => 'classico', 'header_transparent' => false, 'header_sticky' => false, 'logo' => $logo->id, 'logo_light' => $light->id])
            ->assertOk()
            ->assertDontSee('data-sticky', false)
            ->assertDontSee('data-overlay', false)
            ->assertDontSee('data-transparent', false);
    }

    public function test_the_floating_header_always_sits_over_a_slideshow_but_keeps_its_white_bar(): void
    {
        $this->home(['header_layout' => 'flutuante', 'header_transparent' => true])
            ->assertOk()
            ->assertSee('data-overlay', false)
            ->assertDontSee('data-transparent', false);
    }

    /** @return array<string, array{0: string}> */
    public static function footerLayouts(): array
    {
        return ['simples' => ['simples'], 'colunas' => ['colunas'], 'grande' => ['grande']];
    }

    #[DataProvider('footerLayouts')]
    public function test_the_footer_draws_the_chosen_layout_light_or_dark_with_its_menu_and_back_to_top(string $layout): void
    {
        $dark = $this->footerOf($this->home(['footer_layout' => $layout, 'footer_dark' => true]));
        $light = $this->footerOf($this->home(['footer_layout' => $layout, 'footer_dark' => false]));

        $this->assertMatchesRegularExpression('#^<footer [^>]*data-footer-layout="'.$layout.'"\s+data-dark\s*>#', $dark);
        $this->assertMatchesRegularExpression('#^<footer [^>]*data-footer-layout="'.$layout.'"\s*>#', $light);
        $this->assertMatchesRegularExpression('#aria-label="Rodapé".*Sobre o estúdio.*Voltar ao topo#s', $light);
    }

    public function test_the_footer_call_to_action_shows_only_in_the_large_layout_and_only_with_a_title(): void
    {
        $cta = ['footer_cta_title' => 'Tem um projeto em mente?', 'footer_cta_text' => 'Respondemos em dois dias úteis.', 'footer_cta_button_label' => 'Pedir orçamento', 'footer_cta_button_url' => '/contactos'];

        $this->home(['footer_layout' => 'grande'] + $cta + self::CONTACTS)
            ->assertOk()
            ->assertSeeInOrder(['<footer', 'Tem um projeto em mente?', 'Respondemos em dois dias úteis.', 'href="/contactos"', 'Pedir orçamento', 'ola@oficinanorte.example'], false);
        $this->home(['footer_layout' => 'colunas'] + $cta)->assertOk()->assertDontSee('Tem um projeto em mente?');
        $this->home(['footer_layout' => 'grande', 'footer_cta_text' => 'Respondemos em dois dias úteis.'])->assertOk()->assertDontSee('Respondemos em dois dias úteis.');
    }

    public function test_the_footer_switches_leave_out_the_menu_contacts_hours_social_links_and_back_to_top(): void
    {
        $this->home(['footer_layout' => 'colunas'] + self::CONTACTS)
            ->assertOk()
            ->assertSeeInOrder(['<footer', 'Estúdio de design no Porto.', 'aria-label="Instagram"', 'Páginas', 'Contactos', 'ola@oficinanorte.example', 'Horário', 'Segunda a sexta, das 9h30 às 18h', 'Voltar ao topo'], false);

        $footer = $this->footerOf($this->home(['footer_layout' => 'colunas', 'footer_show_menu' => false, 'footer_show_contacts' => false,
            'footer_show_hours' => false, 'footer_show_social' => false, 'footer_show_back_to_top' => false] + self::CONTACTS));

        $this->assertStringContainsString('Estúdio de design no Porto.', $footer);
        foreach (['aria-label="Rodapé"', 'ola@oficinanorte.example', '+351 222 000 000', 'Segunda a sexta', 'Instagram', 'Voltar ao topo'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $footer);
        }
    }

    /** GET / with these site settings. */
    private function home(array $settings): TestResponse
    {
        $this->site->update(['settings' => $settings]);

        return $this->get('/');
    }

    /** The header bar, up to the main menu. */
    private function barOf(TestResponse $response): string
    {
        $html = $response->assertOk()->getContent();
        $start = strpos($html, '<header');

        return substr($html, $start, strpos($html, 'id="menu-principal"', $start) - $start);
    }

    private function footerOf(TestResponse $response): string
    {
        $html = $response->assertOk()->getContent();

        return substr($html, strpos($html, '<footer'));
    }

    private function page(array $input): Page
    {
        return app(SavePage::class)($this->site, null, $input, null);
    }

    private function media(string $filename): Media
    {
        $media = new Media(['alt' => null]);
        $media->forceFill([
            'site_id' => $this->site->id, 'disk' => 'public', 'path' => "sites/{$this->site->id}/$filename",
            'filename' => $filename, 'mime_type' => 'image/png', 'size' => 10, 'width' => 240, 'height' => 60,
        ])->save();

        return $media;
    }
}
