<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\User;
use App\Support\Activity;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Who can work on a site, and with which role. Each change goes to the activity log. */
class SiteMemberController extends Controller
{
    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        return response()->json($site->users()->orderBy('name')->get()->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role,
        ]));
    }

    public function store(Request $request, Site $site, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $data = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'role' => ['required', Rule::in(Role::ALL)],
        ]);

        $user = User::where('email', $data['email'])->firstOrFail();
        $member = $site->users()->find($user->id);
        if ($member) {
            $this->guardLastOwner($site, $member, $data['role']);
        }
        $site->users()->syncWithoutDetaching([$user->id => ['role' => $data['role']]]);

        if (! $member) {
            $activity->record($site, $request->user(), 'member.added', $user, ['role' => $data['role']]);
        } elseif ($member->pivot->role !== $data['role']) {
            $activity->record($site, $request->user(), 'member.role_changed', $user, ['from' => $member->pivot->role, 'to' => $data['role']]);
        }

        return response()->json(['id' => $user->id, 'email' => $user->email, 'role' => $data['role']], 201);
    }

    public function update(Request $request, Site $site, User $user, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $data = $request->validate(['role' => ['required', Rule::in(Role::ALL)]]);
        $this->guardLastOwner($site, $user, $data['role']);

        $site->users()->updateExistingPivot($user->id, ['role' => $data['role']]);
        if ($user->pivot?->role !== $data['role']) {
            $activity->record($site, $request->user(), 'member.role_changed', $user, ['from' => $user->pivot?->role, 'to' => $data['role']]);
        }

        return response()->json(['id' => $user->id, 'role' => $data['role']]);
    }

    public function destroy(Request $request, Site $site, User $user, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);
        $this->guardLastOwner($site, $user, null);

        $site->users()->detach($user->id);
        $activity->record($site, $request->user(), 'member.removed', $user, ['role' => $user->pivot?->role]);

        return response()->json(null, 204);
    }

    private function guardLastOwner(Site $site, User $user, ?string $newRole): void
    {
        $isOwner = $user->pivot?->role === Role::OWNER;
        $owners = $site->users()->wherePivot('role', Role::OWNER)->count();

        abort_if($isOwner && $newRole !== Role::OWNER && $owners <= 1, 422, 'O site precisa de pelo menos um owner.');
    }
}
