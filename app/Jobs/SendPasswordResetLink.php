<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Password;

/**
 * Sends the "reset your password" email for POST /api/admin/forgot-password.
 *
 * Queued, so the request takes the same time whether or not the email has an account (creating the token
 * and sending the email only happen for real accounts); unknown emails are silently ignored. The broker
 * also sends at most one link per account a minute (config/auth.php, passwords.users.throttle).
 */
class SendPasswordResetLink implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $email) {}

    public function handle(): void
    {
        Password::broker()->sendResetLink(['email' => $this->email]);
    }
}
