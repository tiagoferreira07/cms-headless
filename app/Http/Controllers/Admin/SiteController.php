<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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

        return response()->json($query->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);

        $site = Site::create($this->validated($request));
        $site->users()->attach($request->user()->id, ['role' => Role::OWNER]);

        return response()->json($site, 201);
    }

    public function show(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json($site->loadCount(['collections', 'entries', 'media']));
    }

    public function update(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $site->update($this->validated($request, $site));

        return response()->json($site);
    }

    public function destroy(Request $request, Site $site): JsonResponse
    {
        $this->requireSuperAdmin($request);

        $site->apiKeys()->update(['revoked_at' => now()]);
        $site->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?Site $site = null): array
    {
        $sometimes = $site ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$sometimes, 'string', 'max:255'],
            'slug' => [$sometimes, 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('sites', 'slug')->ignore($site?->id)],
            'domains' => ['sometimes', 'array'],
            'domains.*' => ['string', 'max:255'],
            'settings' => ['sometimes', 'array'],
        ]);
    }
}
