<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Sign-ins and failed attempts go to the activity log: the email tried, never the password. */
    public function login(Request $request, Activity $activity): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $activity->recordForInstall(null, 'auth.failed', changes: ['email' => mb_substr($credentials['email'], 0, 255)]);

            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        // The admin panel on this domain gets an httpOnly session cookie, never a token in JavaScript.
        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            $activity->recordForInstall($user, 'auth.login', $user, ['via' => 'session']);

            return response()->json(['user' => $this->userPayload($user)]);
        }

        $token = $user->createToken($credentials['device_name'] ?? 'admin', ['admin']);
        $activity->recordForInstall($user, 'auth.login', $user, ['via' => 'token']);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            $request->user()->currentAccessToken()->delete();
        }

        return response()->json(['message' => 'Signed out.']);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_super_admin' => $user->is_super_admin,
            'sites' => $user->sites->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'role' => $s->pivot->role]),
        ];
    }
}
