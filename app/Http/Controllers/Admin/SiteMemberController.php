<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Who can work on a site, and with which role. */
class SiteMemberController extends Controller
{
    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        return response()->json($site->users()->orderBy('name')->get()->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role,
        ]));
    }

    public function store(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $data = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'role' => ['required', Rule::in(Role::ALL)],
        ]);

        $user = User::where('email', $data['email'])->firstOrFail();
        if ($member = $site->users()->find($user->id)) {
            $this->guardLastOwner($site, $member, $data['role']);
        }
        $site->users()->syncWithoutDetaching([$user->id => ['role' => $data['role']]]);

        return response()->json(['id' => $user->id, 'email' => $user->email, 'role' => $data['role']], 201);
    }

    public function update(Request $request, Site $site, User $user): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $data = $request->validate(['role' => ['required', Rule::in(Role::ALL)]]);
        $this->guardLastOwner($site, $user, $data['role']);

        $site->users()->updateExistingPivot($user->id, ['role' => $data['role']]);

        return response()->json(['id' => $user->id, 'role' => $data['role']]);
    }

    public function destroy(Request $request, Site $site, User $user): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);
        $this->guardLastOwner($site, $user, null);

        $site->users()->detach($user->id);

        return response()->json(null, 204);
    }

    private function guardLastOwner(Site $site, User $user, ?string $newRole): void
    {
        $isOwner = $user->pivot?->role === Role::OWNER;
        $owners = $site->users()->wherePivot('role', Role::OWNER)->count();

        abort_if($isOwner && $newRole !== Role::OWNER && $owners <= 1, 422, 'A site needs at least one owner.');
    }
}
