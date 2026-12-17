<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * A whole page, for the page editor: the fields of the list, plus blocks, SEO, authors and dates, a signed
 * preview link (valid for 30 minutes, for this page only) and the public address while the page is live.
 * "draft": what "Gravar" kept on a live page and the site does not show yet ({title, template, blocks, seo,
 * saved_at, saved_by}), or null; the editor opens it in place of the published fields. "edit_version": goes up on
 * every change; the editor sends it back with "Gravar" and gets a 409 if someone else saved in the meantime.
 */
#[PreserveKeys]
class PageResource extends JsonResource
{
    /**
     * @return array{id: string, site_id: string, parent_id: ?string, title: string, slug: string, path: string, template: string, status: string, blocks: list<array<string, mixed>>, seo: array<string, mixed>, draft: ?array{title: string, template: string, blocks: list<array<string, mixed>>, seo: array<string, mixed>, saved_at: string, saved_by: ?int}, sort_order: int, edit_version: int, published_at: ?Carbon, created_by: ?int, updated_by: ?int, created_at: ?Carbon, updated_at: ?Carbon, deleted_at: ?Carbon, preview_url: string, url: ?string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'parent_id' => $this->parent_id,
            'title' => $this->title,
            'slug' => $this->slug,
            'path' => $this->path,
            'template' => $this->template,
            'status' => $this->status,
            'blocks' => $this->blocks,
            'seo' => $this->seo,
            'draft' => $this->draft,
            'sort_order' => $this->sort_order,
            'edit_version' => (int) $this->edit_version,
            'published_at' => $this->published_at,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'preview_url' => URL::temporarySignedRoute('preview.page', now()->addMinutes(30), ['page' => $this->id]),
            'url' => $this->isLive() ? url($this->path) : null,
        ];
    }
}
