<?php

namespace App\Notifications;

use App\Models\Site;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The "reset your password" email. The link opens the panel's screen /admin/redefinir-palavra-passe,
 * which posts the token to POST /api/admin/reset-password.
 *
 * The link is built from APP_URL, never from the request's host: a forged Host header must not be able
 * to send someone a link to another site with their token in it. Sent from the SendPasswordResetLink job.
 */
class ResetPassword extends Notification
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] public string $token) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(User $user): string
    {
        return rtrim((string) config('app.url'), '/').'/admin/redefinir-palavra-passe?'.http_build_query([
            'token' => $this->token,
            'email' => $user->getEmailForPasswordReset(),
        ]);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $siteName = Site::query()->oldest()->value('name') ?? config('app.name');
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Redefinir a palavra-passe')
            ->view(['html' => 'mail.notification', 'text' => 'mail.notification-text'], [
                'heading' => 'Redefinir a palavra-passe',
                'lines' => ["Recebemos um pedido para escolher uma palavra-passe nova para a sua conta no painel do site {$siteName}."],
                'action' => ['label' => 'Escolher uma palavra-passe nova', 'url' => $this->url($notifiable)],
                'footer' => [
                    "O link é válido durante {$minutes} minutos e só pode ser usado uma vez.",
                    'Se não foi você que pediu, ignore este email: a palavra-passe continua a mesma.',
                ],
            ]);
    }
}
