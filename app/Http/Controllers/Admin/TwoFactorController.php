<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AccountResource;
use App\Http\Resources\UserResource;
use App\Models\Site;
use App\Models\User;
use App\Support\Activity;
use App\Support\TwoFactor;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Two-step verification ("Verificação em dois passos") in A minha conta: turn it on with an authenticator app,
 * get new recovery codes, turn it off. Each change asks for the current password (the code, to turn it on) and
 * goes to the activity log. A super admin can turn it off for someone who lost their phone (disableFor).
 */
class TwoFactorController extends Controller
{
    /**
     * First step: a new secret, still off, shown as a QR code and as text. It is turned on by confirm().
     * Calling it again replaces a secret that was not confirmed.
     */
    public function store(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate($this->currentPasswordRules($user), $this->messages());
        $this->failIf($user->hasTwoFactor(), 'two_factor', 'A verificação em dois passos já está ligada.');

        $issuer = Site::query()->oldest()->value('name') ?: config('app.name');

        return response()->json($twoFactor->start($user, $issuer));
    }

    /** Second step: the code from the app turns it on and gives the recovery codes, shown once. */
    public function confirm(Request $request, TwoFactor $twoFactor, Activity $activity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], [
            'code.required' => 'Escreva o código de 6 algarismos que a aplicação mostra.',
        ]);
        $this->failIf($user->hasTwoFactor(), 'code', 'A verificação em dois passos já está ligada.');
        $this->failIf($user->two_factor_secret === null, 'code', 'Comece por carregar em «Ligar», em A minha conta.');

        $codes = $twoFactor->confirm($user, $data['code']);
        $this->failIf($codes === null, 'code', 'O código não está certo. Confirme que a hora do telemóvel está certa e escreva o código que está a ver agora.');
        $activity->recordForInstall($user, 'user.two_factor_enabled', $user);

        return response()->json(['recovery_codes' => $codes, 'user' => new AccountResource($user)]);
    }

    /** New recovery codes: the old ones stop working. */
    public function recoveryCodes(Request $request, TwoFactor $twoFactor, Activity $activity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate($this->currentPasswordRules($user), $this->messages());
        $this->failIf(! $user->hasTwoFactor(), 'two_factor', 'A verificação em dois passos está desligada.');

        $codes = $twoFactor->regenerateRecoveryCodes($user);
        $activity->recordForInstall($user, 'user.recovery_codes_regenerated', $user);

        return response()->json(['recovery_codes' => $codes, 'user' => new AccountResource($user)]);
    }

    /** Turns it off for the signed-in user (also a setup that was started and not confirmed). */
    public function destroy(Request $request, TwoFactor $twoFactor, Activity $activity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate($this->currentPasswordRules($user), $this->messages());

        $wasOn = $user->hasTwoFactor();
        $twoFactor->disable($user);
        if ($wasOn) {
            $activity->recordForInstall($user, 'user.two_factor_disabled', $user);
        }

        return response()->json(['user' => new AccountResource($user)]);
    }

    /** A super admin turns it off for another account (a lost phone without recovery codes). */
    public function disableFor(Request $request, User $user, TwoFactor $twoFactor, Activity $activity): JsonResponse
    {
        $this->requireSuperAdmin($request);
        abort_if($user->is($request->user()), 422, 'A sua desliga-se em A minha conta, com a palavra-passe.');

        if ($user->hasTwoFactor()) {
            $twoFactor->disable($user);
            $activity->recordForInstall($request->user(), 'user.two_factor_disabled', $user);
        }

        return response()->json(new UserResource($user));
    }

    /** @return array<string, list<mixed>> */
    private function currentPasswordRules(User $user): array
    {
        return ['current_password' => [
            'required',
            'string',
            function (string $attribute, mixed $value, Closure $fail) use ($user) {
                if (! is_string($value) || ! Hash::check($value, $user->password)) {
                    $fail('A palavra-passe atual não está certa.');
                }
            },
        ]];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['current_password.required' => 'Escreva a sua palavra-passe atual.'];
    }

    private function failIf(bool $condition, string $field, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
