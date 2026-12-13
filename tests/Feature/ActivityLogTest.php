<?php

namespace Tests\Feature;

use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_page_changes_are_logged_with_who_did_them_and_listed_newest_first(): void
    {
        $site = $this->makeSite();
        $editor = $this->member($site, Role::EDITOR);
        Sanctum::actingAs($editor);
        $pages = "/api/admin/sites/{$site->id}/pages";

        $id = $this->postJson($pages, ['title' => 'Sobre'])->json('id');
        $this->patchJson("$pages/$id", ['title' => 'Sobre nós'])->assertOk();
        $this->patchJson("$pages/$id", ['status' => 'published'])->assertOk();
        $this->deleteJson("$pages/$id")->assertNoContent();

        $this->getJson("/api/admin/sites/{$site->id}/activity")->assertOk()
            ->assertJsonPath('data.*.action', ['page.deleted', 'page.published', 'page.updated', 'page.created'])
            ->assertJsonPath('data.2.changes.fields', ['title'])
            ->assertJsonPath('data.0.subject_label', 'Sobre nós')
            ->assertJsonPath('data.0.user.name', $editor->name);
    }

    public function test_the_log_is_filtered_by_subject_and_hidden_from_other_sites(): void
    {
        $site = $this->makeSite();
        $collection = $this->makeCollection($site);
        $entry = $this->makeEntry($collection, ['title' => 'Projeto A']);
        $this->makeEntry($collection, ['title' => 'Projeto B']);

        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $this->getJson("/api/admin/sites/{$site->id}/activity?subject_type=entry&subject_id={$entry->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.subject_label', 'Projeto A');

        Sanctum::actingAs($this->member($this->makeSite('other'), Role::OWNER));
        $this->getJson("/api/admin/sites/{$site->id}/activity")->assertNotFound();
    }
}
