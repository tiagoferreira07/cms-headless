<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Activity;
use App\Support\TwoFactor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Turns two-step verification off for an account, from the server: for the only super admin who lost the phone
 * and the recovery codes. Anyone else can ask a super admin to do it in Utilizadores.
 */
#[Signature('cms:two-factor-off {email : O email da conta}')]
#[Description('Turn two-step verification off for an account (a lost phone)')]
class DisableTwoFactor extends Command
{
    public function handle(TwoFactor $twoFactor, Activity $activity): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if ($user === null) {
            $this->error('Não há nenhuma conta com esse email.');

            return self::FAILURE;
        }

        if (! $user->hasTwoFactor()) {
            $this->info("A verificação em dois passos de {$user->email} já está desligada.");

            return self::SUCCESS;
        }

        $twoFactor->disable($user);
        $activity->recordForInstall(null, 'user.two_factor_disabled', $user, ['via' => 'console']);
        $this->info("Verificação em dois passos desligada para {$user->email}. Pode voltar a ligá-la em A minha conta.");

        return self::SUCCESS;
    }
}
