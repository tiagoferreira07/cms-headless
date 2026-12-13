<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendPasswordResetLink;
use App\Models\User;
use App\Support\Activity;
use App\Support\PasswordRules;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Esqueci-me da palavra-passe", without a session: ask for a link by email, then choose a new password
 * with the token from that link (panel screen /admin/redefinir-palavra-passe). Uses Laravel's password
 * broker (table password_reset_tokens; links valid for 60 minutes, one per account a minute).
 */
class PasswordResetController extends Controller
{
    /** Always the same answer, so nobody can find out which emails have an account. */
    public function forgot(Request $request): JsonResponse
    {
        $email = $request->validate(
            ['email' => ['required', 'string', 'email', 'max:255']],
            ['email.required' => 'Escreva o seu email.', 'email.string' => 'Escreva o seu email.', 'email.email' => 'Escreva um email válido.', 'email.max' => 'Escreva um email válido.'],
        )['email'];

        SendPasswordResetLink::dispatch($email);

        return response()->json(['message' => 'Se este email tiver uma conta, vai receber um link para escolher uma palavra-passe nova.']);
    }

    /** A new password signs the account out everywhere: other sessions and every API token. */
    public function reset(Request $request, Activity $activity): JsonResponse
    {
        $credentials = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', ...PasswordRules::rules()],
        ], [
            'token.required' => 'Este link para redefinir a palavra-passe não está completo. Abra outra vez o link do email.',
            'email.required' => 'Este link para redefinir a palavra-passe não está completo. Abra outra vez o link do email.',
            'email.email' => 'Escreva um email válido.',
            ...PasswordRules::messages(),
        ]);

        $status = Password::broker()->reset($credentials, function (User $user, string $password) use ($activity) {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();
            $user->endOtherSessions();

            event(new PasswordReset($user));
            $activity->recordForInstall($user, 'auth.password_reset', $user);
        });

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Este link para redefinir a palavra-passe já não é válido. Peça um novo.']);
        }

        return response()->json(['message' => 'A palavra-passe foi mudada. Já pode entrar com a nova.']);
    }
}
