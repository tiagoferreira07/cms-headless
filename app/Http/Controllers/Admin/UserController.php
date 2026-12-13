<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Admin accounts. Only super admins manage them. Each change goes to the activity log, never a password. */
class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);

        return response()->json(User::orderBy('name')->paginate(50)->through(fn (User $user) => new UserResource($user)));
    }

    public function store(Request $request, Activity $activity): JsonResponse
    {
        $this->requireSuperAdmin($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(12)->letters()->numbers()],
            'is_super_admin' => ['sometimes', 'boolean'],
        ]);

        $user = User::create($data);
        $user->forceFill(['is_super_admin' => $data['is_super_admin'] ?? false])->save();
        $activity->recordForInstall($request->user(), 'user.created', $user, ['is_super_admin' => $user->is_super_admin]);

        return response()->json(new UserResource($user), 201);
    }

    public function update(Request $request, User $user, Activity $activity): JsonResponse
    {
        $this->requireSuperAdmin($request);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', Password::min(12)->letters()->numbers()],
            'is_super_admin' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['is_super_admin']) && ! $data['is_super_admin'] && $user->is($request->user())) {
            abort(422, 'Não pode retirar os seus próprios direitos de super admin.');
        }

        $user->fill($data);
        if (array_key_exists('is_super_admin', $data)) {
            $user->is_super_admin = $data['is_super_admin'];
        }
        $user->save();
        if ($changed = $activity->changedFields($user)) {
            $activity->recordForInstall($request->user(), 'user.updated', $user, $changed);
        }

        if (isset($data['password'])) {
            $user->tokens()->delete(); // sign out everywhere after a password change
        }

        return response()->json(new UserResource($user));
    }

    public function destroy(Request $request, User $user, Activity $activity): JsonResponse
    {
        $this->requireSuperAdmin($request);
        abort_if($user->is($request->user()), 422, 'Não pode apagar a sua própria conta.');

        $user->tokens()->delete();
        $user->delete();
        $activity->recordForInstall($request->user(), 'user.deleted', $user);

        return response()->json(null, 204);
    }
}
