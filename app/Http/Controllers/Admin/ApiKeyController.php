<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiKeyResource;
use App\Models\ApiKey;
use App\Models\Site;
use App\Support\Activity;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ApiKeyController extends Controller
{
    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        return response()->json(ApiKeyResource::collection($site->apiKeys()->latest()->get()));
    }

    /** The plain key is in this response only. */
    public function store(Request $request, Site $site, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // Every key reads: the public API refuses a key without "read" (AuthenticateApiKey).
            'abilities' => ['sometimes', 'array', 'contains:read'],
            'abilities.*' => [Rule::in(ApiKey::ABILITIES)],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ], [
            'abilities.contains' => 'Uma chave precisa da permissão de leitura.',
        ]);

        [$key, $plain] = ApiKey::generate(
            $site,
            $data['name'],
            array_unique($data['abilities'] ?? ['read']),
            isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : null,
        );
        $activity->record($site, $request->user(), 'api_key.created', $key, ['abilities' => $key->abilities]);

        return response()->json([
            'api_key' => new ApiKeyResource($key),
            'key' => $plain,
            'message' => 'Copie esta chave agora. Não volta a ser mostrada.',
        ], 201);
    }

    public function destroy(Request $request, Site $site, ApiKey $apiKey, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $apiKey->forceFill(['revoked_at' => now()])->save();
        $activity->record($site, $request->user(), 'api_key.revoked', $apiKey);

        return response()->json(null, 204);
    }
}
