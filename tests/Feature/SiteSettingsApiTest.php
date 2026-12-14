<?php

namespace Tests\Feature;

use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class SiteSettingsApiTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_an_owner_updates_some_settings_and_keeps_the_others(): void
    {
        $site = $this->makeSite();
        $site->update(['settings' => ['email' => 'ola@example.test']]);
        Sanctum::actingAs($this->member($site, Role::OWNER));
        $url = "/api/admin/sites/{$site->id}/settings";

        $this->patchJson($url, ['values' => ['color_primary' => '#1A2B3C', 'unknown' => 'x']])
            ->assertOk()
            ->assertJsonPath('values.color_primary', '#1a2b3c')
            ->assertJsonPath('values.email', 'ola@example.test');

        $this->assertArrayNotHasKey('unknown', $site->fresh()->settings);
        $this->getJson($url)->assertOk()->assertJsonPath('groups.0.handle', 'identity');
    }

    public function test_invalid_values_are_rejected_and_editors_cannot_change_settings(): void
    {
        $site = $this->makeSite();
        $url = "/api/admin/sites/{$site->id}/settings";

        Sanctum::actingAs($this->member($site, Role::OWNER));
        $this->patchJson($url, ['values' => ['color_primary' => 'red', 'instagram' => 'not a url']])
            ->assertJsonValidationErrors(['values.color_primary', 'values.instagram']);

        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $this->patchJson($url, ['values' => ['tagline' => 'Olá']])->assertForbidden();
    }

    public function test_each_group_says_which_screen_of_the_panel_shows_it(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::OWNER));

        $groups = $this->getJson("/api/admin/sites/{$site->id}/settings")->assertOk()->json('groups');

        $this->assertSame(
            ['identity' => 'settings', 'contacts' => 'settings', 'social' => 'settings', 'seo' => 'settings', 'header' => 'appearance', 'footer' => 'appearance'],
            array_column($groups, 'screen', 'handle'),
        );
        $headerLayout = collect($groups[4]['fields'])->firstWhere('handle', 'header_layout');
        $footerLayout = collect($groups[5]['fields'])->firstWhere('handle', 'footer_layout');
        $this->assertSame(['classico', 'centrado', 'flutuante', 'ecra-inteiro'], $headerLayout['options']['choices']);
        $this->assertSame(['simples', 'colunas', 'grande'], $footerLayout['options']['choices']);
    }

    public function test_the_header_and_footer_are_saved_and_checked_like_the_other_settings(): void
    {
        $site = $this->makeSite();
        Sanctum::actingAs($this->member($site, Role::OWNER));
        $url = "/api/admin/sites/{$site->id}/settings";

        $this->patchJson($url, ['values' => ['header_layout' => 'lateral', 'footer_cta_button_url' => 'javascript:alert(1)', 'footer_dark' => 'talvez']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['values.header_layout', 'values.footer_cta_button_url', 'values.footer_dark']);
        $this->assertSame([], $site->fresh()->settings);

        $this->patchJson($url, ['values' => ['header_layout' => 'flutuante', 'header_sticky' => '0', 'footer_layout' => 'grande', 'footer_cta_title' => 'Vamos falar?']])
            ->assertOk()
            ->assertJsonPath('values.header_layout', 'flutuante')
            ->assertJsonPath('values.header_sticky', false)
            ->assertJsonPath('values.footer_layout', 'grande')
            ->assertJsonPath('values.footer_cta_title', 'Vamos falar?')
            ->assertJsonPath('values.header_button', null);
        $stored = $site->fresh()->settings;
        ksort($stored); // PostgreSQL's jsonb keeps its own key order
        $this->assertSame(
            ['footer_cta_title' => 'Vamos falar?', 'footer_layout' => 'grande', 'header_layout' => 'flutuante', 'header_sticky' => false],
            $stored,
        );
    }

    public function test_only_who_manages_the_site_sees_its_settings(): void
    {
        $site = $this->makeSite();
        $site->update(['settings' => ['tagline' => 'Pão quente']]);
        $url = "/api/admin/sites/{$site->id}/settings";

        Sanctum::actingAs($this->member($site, Role::OWNER));
        $this->getJson($url)->assertOk()->assertJsonPath('values.tagline', 'Pão quente');

        foreach ([Role::EDITOR, Role::VIEWER] as $role) {
            Sanctum::actingAs($this->member($site, $role));
            $this->getJson($url)->assertForbidden();
            $this->getJson("/api/admin/sites/{$site->id}")->assertOk()->assertJsonMissingPath('settings');
            $this->getJson('/api/admin/sites')->assertOk()->assertJsonMissingPath('0.settings');
        }
    }
}
