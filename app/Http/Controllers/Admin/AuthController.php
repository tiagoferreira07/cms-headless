<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use App\Support\PasswordRules;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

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
            $this->rememberPasswordHash($request, $user);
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

    /**
     * "A minha conta": the signed-in user changes their own name, email or password.
     * The current password is needed to change the email or the password. A new password signs the user
     * out of every other session and deletes their tokens (except the token of this request, if any).
     */
    public function update(Request $request, Activity $activity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $changesEmail = $request->has('email') && $request->input('email') !== $user->email;

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', ...PasswordRules::rules()],
            'current_password' => [
                Rule::requiredIf($changesEmail || $request->has('password')),
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($user) {
                    if (! is_string($value) || ! Hash::check($value, $user->password)) {
                        $fail('A palavra-passe atual não está certa.');
                    }
                },
            ],
        ], [
            'name.string' => 'Escreva o seu nome.',
            'name.max' => 'O nome pode ter até 255 caracteres.',
            'email.string' => 'Escreva um email válido.',
            'email.email' => 'Escreva um email válido.',
            'email.max' => 'O email pode ter até 255 caracteres.',
            'email.unique' => 'Este email já é usado por outra conta.',
            'current_password.required' => 'Para mudar o email ou a palavra-passe, escreva a palavra-passe atual.',
            ...PasswordRules::messages(),
        ]);

        $user->fill(Arr::only($data, ['name', 'email']));
        $passwordChanged = array_key_exists('password', $data);
        if ($passwordChanged) {
            $user->password = $data['password'];
            $user->setRememberToken(Str::random(60));
        }
        $user->save();

        $profileFields = array_values(array_intersect(['name', 'email'], array_keys($user->getChanges())));
        if ($profileFields) {
            $activity->recordForInstall($user, 'user.updated', $user, ['fields' => $profileFields]);
        }

        if ($passwordChanged) {
            $token = $user->currentAccessToken();
            $user->endOtherSessions(
                keepSessionId: $request->hasSession() ? $request->session()->getId() : null,
                keepTokenId: $token instanceof PersonalAccessToken && $token->exists ? $token->getKey() : null,
            );
            $this->rememberPasswordHash($request, $user);
            $activity->recordForInstall($user, 'user.password_changed', $user);
        }

        return response()->json(['user' => $this->userPayload($user)]);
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

    /**
     * Keeps the hash of the user's password in the session, as Sanctum's AuthenticateSession does after
     * each request. Stored right at sign-in, a session that never made another request still ends when the
     * password changes; stored after a change, the session that changed it stays signed in.
     */
    private function rememberPasswordHash(Request $request, User $user): void
    {
        $guard = Auth::guard('web');

        if ($request->hasSession() && $guard instanceof SessionGuard) {
            $request->session()->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));
        }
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
