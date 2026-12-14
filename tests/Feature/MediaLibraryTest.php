<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** The media library in the admin: upload limits, search, alt text and site isolation. */
class MediaLibraryTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function makeMedia(Site $site, string $filename, string $mime): Media
    {
        $media = new Media(['alt' => null]);
        $media->forceFill([
            'site_id' => $site->id, 'disk' => 'public', 'path' => "sites/{$site->id}/$filename",
            'filename' => $filename, 'mime_type' => $mime, 'size' => 10,
        ])->save();

        return $media;
    }

    public function test_an_editor_uploads_a_pdf_and_a_viewer_cannot_upload(): void
    {
        $site = $this->makeSite();
        $url = "/api/admin/sites/{$site->id}/media";

        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $this->postJson($url, ['file' => UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')])->assertForbidden();

        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $this->postJson($url, ['file' => UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')])
            ->assertCreated()
            ->assertJsonPath('filename', 'menu.pdf');

        $this->assertSame(1, $site->media()->count());
    }

    public function test_a_file_over_the_size_limit_or_of_an_unknown_type_is_refused(): void
    {
        config(['cms.media.max_kb' => 100]);
        $owner = User::factory()->create();
        $site = $this->makeSite('s', $owner);
        Sanctum::actingAs($owner);
        $url = "/api/admin/sites/{$site->id}/media";

        $this->postJson($url, ['file' => UploadedFile::fake()->create('big.pdf', 101, 'application/pdf')])->assertJsonValidationErrors('file');
        $this->postJson($url, ['file' => UploadedFile::fake()->create('run.exe', 1, 'application/x-msdownload')])->assertJsonValidationErrors('file');

        $this->assertSame(0, $site->media()->count());
    }

    public function test_the_library_filters_by_type_and_searches_by_file_name(): void
    {
        $site = $this->makeSite();
        $this->makeMedia($site, 'team.jpg', 'image/jpeg');
        $this->makeMedia($site, 'price-list.pdf', 'application/pdf');
        $this->makeMedia($site, 'studio.mp4', 'video/mp4');
        $this->makeMedia($site, 'loop.webm', 'video/webm');
        $this->makeMedia($site, 'old.mov', 'video/quicktime');
        Sanctum::actingAs($this->member($site, Role::VIEWER));
        $url = "/api/admin/sites/{$site->id}/media";

        $this->getJson("$url?type=image")->assertJsonCount(1, 'data')->assertJsonPath('data.0.filename', 'team.jpg');
        $this->assertEqualsCanonicalizing(
            ['studio.mp4', 'loop.webm'],
            $this->getJson("$url?type=video")->assertOk()->json('data.*.filename'),
        );
        $this->assertEqualsCanonicalizing(
            ['price-list.pdf', 'studio.mp4', 'loop.webm', 'old.mov'],
            $this->getJson("$url?type=other")->assertOk()->json('data.*.filename'),
        );
        $this->getJson("$url?q=price")->assertJsonCount(1, 'data');
        $this->getJson("$url?type=audio")->assertJsonValidationErrors('type');
    }

    public function test_the_library_never_lists_media_of_another_site(): void
    {
        $site = $this->makeSite('mine');
        $foreign = $this->makeMedia($this->makeSite('other'), 'secret.jpg', 'image/jpeg');
        Sanctum::actingAs($this->member($site, Role::OWNER));

        $this->getJson("/api/admin/sites/{$site->id}/media?ids={$foreign->id}")->assertJsonCount(0, 'data');
    }

    public function test_an_editor_changes_the_alt_text(): void
    {
        $site = $this->makeSite();
        $media = $this->makeMedia($site, 'team.jpg', 'image/jpeg');
        Sanctum::actingAs($this->member($site, Role::EDITOR));
        $url = "/api/admin/sites/{$site->id}/media/{$media->id}";

        $this->patchJson($url, [])->assertJsonValidationErrors('alt');
        $this->patchJson($url, ['alt' => 'A equipa no escritório'])->assertOk()->assertJsonPath('alt', 'A equipa no escritório');

        $this->assertSame('A equipa no escritório', $media->fresh()->alt);
    }

    public function test_media_of_another_site_cannot_be_changed_or_deleted_through_this_site(): void
    {
        $site = $this->makeSite('mine');
        $foreign = $this->makeMedia($this->makeSite('other'), 'secret.jpg', 'image/jpeg');
        Sanctum::actingAs($this->member($site, Role::OWNER));
        $url = "/api/admin/sites/{$site->id}/media/{$foreign->id}";

        $this->patchJson($url, ['alt' => 'x'])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();

        $this->assertNotSoftDeleted($foreign);
    }
}
