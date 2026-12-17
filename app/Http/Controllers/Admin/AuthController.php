<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AccountResource;
use App\Models\User;
use App\Support\Activity;
use App\Support\PasswordRules;
use App\Support\TwoFactor;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /** Wrong two-step codes an account takes before it waits (from any address). */
    private const WRONG_CODES_ALLOWED = 5;

    private const WRONG_CODES_DECAY_SECONDS = 300;

    /**
     * Sign-ins and failed attempts go to the activity log: the email tried, never the password.
     *
     * With two-step verification on, the right password alone answers {"two_factor": true} and signs nobody in:
     * the panel asks for the code and sends the email and the password again with "code" (from the app) or
     * "recovery_code". Nothing is kept between the two requests, so they work the same for a session and a token.
     * Besides the limits per email and IP of the route, each account takes 5 wrong codes, from any address,
     * and then waits 5 minutes: someone who knows the password cannot guess codes from many addresses.
     */
    public function login(Request $request, Activity $activity, TwoFactor $twoFactor): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
            'code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'recovery_code' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $activity->recordForInstall(null, 'auth.failed', changes: ['email' => mb_substr($credentials['email'], 0, 255)]);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $signedInWith = [];
        if ($user->hasTwoFactor()) {
            $code = $credentials['code'] ?? null;
            $recoveryCode = $credentials['recovery_code'] ?? null;
            if (blank($code) && blank($recoveryCode)) {
                return response()->json(['two_factor' => true]);
            }

            $usesRecoveryCode = filled($recoveryCode);
            if (! $this->checkSecondStep($user, $twoFactor, $usesRecoveryCode ? $recoveryCode : $code, $usesRecoveryCode)) {
                $activity->recordForInstall(null, 'auth.failed', changes: ['email' => mb_substr($credentials['email'], 0, 255), 'reason' => 'two_factor']);

                throw ValidationException::withMessages($usesRecoveryCode
                    ? ['recovery_code' => 'O código de recuperação não está certo ou já foi usado.']
                    : ['code' => 'O código não está certo ou já foi usado. Confirme que a hora do telemóvel está certa.']);
            }
            $signedInWith = ['two_factor' => $usesRecoveryCode ? 'recovery' : 'code'];
        }

        // The admin panel on this domain gets an httpOnly session cookie, never a token in JavaScript.
        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            $this->rememberPasswordHash($request, $user);
            $activity->recordForInstall($user, 'auth.login', $user, ['via' => 'session', ...$signedInWith]);

            return response()->json(['user' => new AccountResource($user)]);
        }

        $token = $user->createToken($credentials['device_name'] ?? 'admin', ['admin']);
        $activity->recordForInstall($user, 'auth.login', $user, ['via' => 'token', ...$signedInWith]);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at,
            'user' => new AccountResource($user),
        ]);
    }

    /**
     * Whether the code from the app (or the recovery code) is right. Only wrong codes after the right password count,
     * so a stranger cannot lock anyone out: after WRONG_CODES_ALLOWED of them, 429 until the time is up.
     * One code at a time per account, under a lock, so requests sent together cannot all get past the limit.
     *
     * @throws ThrottleRequestsException
     */
    private function checkSecondStep(User $user, TwoFactor $twoFactor, #[\SensitiveParameter] string $code, bool $isRecoveryCode): bool
    {
        $limiterKey = "two-factor:{$user->id}";

        try {
            return Cache::lock("two-factor-login:{$user->id}", 10)->block(5, function () use ($limiterKey, $user, $twoFactor, $code, $isRecoveryCode): bool {
                if (RateLimiter::tooManyAttempts($limiterKey, self::WRONG_CODES_ALLOWED)) {
                    throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($limiterKey)]);
                }

                $isRight = $isRecoveryCode ? $twoFactor->useRecoveryCode($user, $code) : $twoFactor->verifyCode($user, $code);
                $isRight ? RateLimiter::clear($limiterKey) : RateLimiter::hit($limiterKey, self::WRONG_CODES_DECAY_SECONDS);

                return $isRight;
            });
        } catch (LockTimeoutException) {
            // Many requests for the same account at once: the others wait their turn, these try again later.
            throw new ThrottleRequestsException(headers: ['Retry-After' => 5]);
        }
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => new AccountResource($request->user())]);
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

        return response()->json(['user' => new AccountResource($user)]);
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

        return response()->json(['message' => 'Sessão terminada.']);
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
}
