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
