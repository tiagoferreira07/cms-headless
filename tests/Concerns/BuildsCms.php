<?php

namespace Tests\Concerns;

use App\Actions\SaveEntry;
use App\Models\ApiKey;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Site;
use App\Models\User;
use App\Support\Role;

trait BuildsCms
{
    protected function makeSite(string $slug = 'acme', ?User $owner = null): Site
    {
        $site = Site::create(['name' => ucfirst($slug), 'slug' => $slug]);
        if ($owner) {
            $site->users()->attach($owner->id, ['role' => Role::OWNER]);
        }

        return $site;
    }

    protected function member(Site $site, string $role): User
    {
        $user = User::factory()->create();
        $site->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    protected function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();

        return $user;
    }

    protected function makeCollection(Site $site, string $handle = 'projects', array $fields = [], string $kind = 'collection'): ContentCollection
    {
        $collection = $site->collections()->create([
            'name' => ucfirst($handle), 'handle' => $handle, 'kind' => $kind, 'settings' => ['slug_from' => 'title'],
        ]);

        $fields = $fields ?: [
            ['handle' => 'title', 'label' => 'Title', 'type' => 'text', 'is_required' => true],
            ['handle' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => ['choices' => ['web', 'app']]],
            ['handle' => 'year', 'label' => 'Year', 'type' => 'number', 'options' => ['integer' => true]],
        ];
        foreach ($fields as $i => $field) {
            $collection->fields()->create($field + ['sort_order' => $i]);
        }

        return $collection->load('fields');
    }

    protected function makeEntry(ContentCollection $collection, array $data, string $status = 'published', array $extra = []): Entry
    {
        return app(SaveEntry::class)($collection->load('fields'), null, ['status' => $status, 'data' => $data] + $extra, null);
    }

    /** @return array{0: ApiKey, 1: string} */
    protected function makeKey(Site $site, array $abilities = ['read']): array
    {
        return ApiKey::generate($site, 'Test', $abilities);
    }
}
