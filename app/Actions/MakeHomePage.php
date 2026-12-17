<?php

namespace App\Actions;

use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Tornar página inicial": the home page is the top-level page with the empty address ("/"). This gives the
 * current home page an address made from its title (the first free one, "-2" and on) and then moves the chosen
 * page to "/", at the top level. Both saves go through SavePage, so its checks, revisions, webhooks and
 * activity apply; if the second one fails, the first is undone.
 */
final class MakeHomePage
{
    public function __construct(private SavePage $save) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(Site $site, Page $page, ?User $user): Page
    {
        if ($page->isHome()) {
            return $page;
        }
        if ($page->children()->exists()) {
            throw ValidationException::withMessages(['page' => 'Uma página com subpáginas não pode ser a página inicial. Mude primeiro as subpáginas de sítio.']);
        }

        return DB::transaction(function () use ($site, $page, $user) {
            $home = $site->pages()->where('path', '/')->first();
            if ($home) {
                ($this->save)($site, $home, ['slug' => $this->freeSlugFor($site, $home)], $user);
            }

            // A sub-page that becomes the home page goes to the top of the first level, before the others.
            $input = ['slug' => '', 'parent_id' => null];
            if ($page->parent_id !== null) {
                $site->pages()->whereNull('parent_id')->toBase()->increment('sort_order');
                $input['sort_order'] = 0;
            }

            return ($this->save)($site, $page, $input, $user);
        });
    }

    /** The old home page's new address: its title as an address, or "pagina", with "-2", "-3"… when taken or reserved. */
    private function freeSlugFor(Site $site, Page $home): string
    {
        $base = rtrim(Str::limit(Str::slug($home->title), 190, ''), '-') ?: 'pagina';
        $slug = $base;
        for ($i = 2; in_array($slug, SavePage::RESERVED_SLUGS, true) || $site->pages()->where('path', '/'.$slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
