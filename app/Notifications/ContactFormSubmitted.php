<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/**
 * Tells the site's contact email (Definições → Contactos → Email) that a visitor wrote through the contact form.
 * Queued, so a slow mail server never delays the visitor. "Reply" in the email client answers the visitor.
 *
 * It carries the message itself rather than the model, so it is still sent if the message is deleted first.
 */
class ContactFormSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{name: string, email: string, message: string}  $submission
     * @param  string|null  $siteId  the email's button opens the Mensagens screen of this site
     */
    public function __construct(public string $siteName, public array $submission, public ?string $siteId = null) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        ['name' => $name, 'email' => $email, 'message' => $message] = $this->submission;

        $mail = (new MailMessage)
            ->subject("Nova mensagem de {$name} no site {$this->siteName}")
            ->view(['html' => 'mail.notification', 'text' => 'mail.notification-text'], [
                'heading' => 'Nova mensagem do site',
                'lines' => ["{$name} escreveu pelo formulário de contacto do site {$this->siteName}."],
                'details' => ['Nome' => $name, 'Email' => $email],
                'quote' => $message,
                'action' => ['label' => 'Ver as mensagens no painel', 'url' => url($this->siteId === null ? '/admin' : "/admin/s/{$this->siteId}/messages")],
                'footer' => ['Para responder, use "Responder" no seu email: a resposta vai para quem escreveu.'],
            ]);

        // The address passed validation, but the mailer is stricter; a bad Reply-To must not stop the email.
        try {
            new Address($email, $name);
            $mail->replyTo($email, $name);
        } catch (RfcComplianceException) {
            // without Reply-To, the visitor's address is still in the email
        }

        return $mail;
    }
}
