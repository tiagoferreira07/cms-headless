<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SiteResource;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SiteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = $user->is_super_admin ? Site::query() : $user->sites();

        return response()->json(SiteResource::collection($query->orderBy('name')->get()));
    }

    public function show(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(new SiteResource($site->loadCount(['collections', 'entries', 'media'])));
    }

    public function update(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $site->update($this->validated($request, $site));

        return response()->json(new SiteResource($site));
    }

    private function validated(Request $request, Site $site): array
    {
        return $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', Rule::unique('sites', 'slug')->ignore($site->id)],
            'domains' => ['sometimes', 'array', 'max:20'],
            // Host names, optionally with a port: oficina.pt, www.oficina.pt, localhost:8000.
            'domains.*' => ['string', 'max:255', 'distinct', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*(?::\d{1,5})?\z/'],
            // Settings change only through /settings, where SiteSettings checks each one by its type.
            // "missing" refuses the key even when it is empty or null.
            'settings' => ['missing'],
        ], [
            'settings.missing' => 'As definições do site mudam-se em Definições (/settings).',
        ]);
    }
}
