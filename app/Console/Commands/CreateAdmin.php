<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Models\User;
use App\Support\Role;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('cms:admin {email} {--name=Admin} {--password= : Leave empty to be asked}')]
#[Description('Create a super admin, or make an existing user one (creates the site on a fresh install)')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->first();
        $password = $this->option('password') ?: ($user ? null : $this->secret('Password (12+ characters, letters and numbers)'));

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => ['required', 'email'], 'password' => [$user ? 'nullable' : 'required', Password::min(12)->letters()->numbers()]],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user ??= new User(['email' => $email, 'name' => $this->option('name')]);
        if ($password) {
            $user->password = $password;
        }
        $user->is_super_admin = true;
        $user->save();

        Site::current()->users()->syncWithoutDetaching([$user->id => ['role' => Role::OWNER]]);

        $this->info("Super admin ready: {$user->email}");

        return self::SUCCESS;
    }
}
