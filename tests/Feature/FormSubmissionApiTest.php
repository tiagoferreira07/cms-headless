<?php

namespace Tests\Feature;

use App\Models\FormSubmission;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** The admin's Mensagens: GET, PATCH and DELETE /api/admin/sites/{site}/submissions. */
class FormSubmissionApiTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_a_viewer_lists_the_messages_newest_first_with_the_unread_count(): void
    {
        $site = $this->makeSite();
        $first = FormSubmission::factory()->for($site)->read()->create();
        $second = FormSubmission::factory()->for($site)->create();
        $third = FormSubmission::factory()->for($site)->create(['data' => ['name' => 'Rui', 'email' => 'rui@example.test', 'message' => 'Olá']]);
        FormSubmission::factory()->create(); // another site
        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $url = "/api/admin/sites/{$site->id}/submissions";

        $response = $this->getJson($url)->assertOk()
            ->assertJsonPath('data.*.id', [$third->id, $second->id, $first->id])
            ->assertJsonPath('total', 3)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('data.0.form', 'contacto')
            ->assertJsonPath('data.0.data', ['name' => 'Rui', 'email' => 'rui@example.test', 'message' => 'Olá'])
            ->assertJsonPath('data.0.read_at', null);
        $this->assertSame(['id', 'form', 'data', 'read_at', 'created_at'], array_keys($response->json('data.0')));
        $this->assertNotNull($response->json('data.2.read_at'));

        $this->getJson("$url?status=unread")->assertJsonPath('data.*.id', [$third->id, $second->id])->assertJsonPath('unread_count', 2);
        $this->getJson("$url?status=all")->assertJsonPath('total', 3);
        $this->getJson("$url?status=lidas")->assertJsonValidationErrors('status');
    }

    public function test_the_list_is_paginated(): void
    {
        $site = $this->makeSite();
        FormSubmission::factory()->for($site)->count(26)->create();
        Sanctum::actingAs($this->member($site, Role::VIEWER));

        $this->getJson("/api/admin/sites/{$site->id}/submissions?page=2")
            ->assertJsonPath('current_page', 2)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('per_page', 25)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('unread_count', 26);
    }

    public function test_members_of_another_site_get_404(): void
    {
        $site = $this->makeSite();
        $submission = FormSubmission::factory()->for($site)->create();
        Sanctum::actingAs($this->member($this->makeSite('other'), Role::OWNER));
        $url = "/api/admin/sites/{$site->id}/submissions";

        $this->getJson($url)->assertNotFound();
        $this->patchJson("$url/{$submission->id}", ['read' => true])->assertNotFound();
        $this->deleteJson("$url/{$submission->id}")->assertNotFound();
    }

    public function test_an_editor_marks_a_message_read_and_unread(): void
    {
        $site = $this->makeSite();
        $submission = FormSubmission::factory()->for($site)->create();
        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $url = "/api/admin/sites/{$site->id}/submissions/{$submission->id}";
        $this->freezeSecond();

        $readAt = $this->patchJson($url, ['read' => true])->assertOk()
            ->assertJsonPath('id', $submission->id)
            ->json('read_at');
        $this->assertSame(now()->toJSON(), $readAt);

        $this->travel(5)->minutes();
        $this->patchJson($url, ['read' => true])->assertJsonPath('read_at', $readAt);

        $this->patchJson($url, ['read' => false])->assertOk()->assertJsonPath('read_at', null);
        $this->assertNull($submission->fresh()->read_at);

        $this->patchJson($url, [])->assertJsonValidationErrors('read');
    }

    public function test_an_editor_deletes_a_message(): void
    {
        $site = $this->makeSite();
        $submission = FormSubmission::factory()->for($site)->create();
        $other = FormSubmission::factory()->create();
        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $url = "/api/admin/sites/{$site->id}/submissions";

        $this->deleteJson("$url/{$other->id}")->assertNotFound();
        $this->deleteJson("$url/{$submission->id}")->assertNoContent();

        $this->assertModelMissing($submission);
        $this->assertModelExists($other);
    }

    public function test_a_viewer_cannot_change_or_delete_messages(): void
    {
        $site = $this->makeSite();
        $submission = FormSubmission::factory()->for($site)->create();
        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $url = "/api/admin/sites/{$site->id}/submissions/{$submission->id}";

        $this->patchJson($url, ['read' => true])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();

        $this->assertNull($submission->fresh()->read_at);
    }
}
