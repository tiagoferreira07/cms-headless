<?php

namespace App\Support;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The "message" of the JSON error responses (4xx) of the panel's API, the public API and the site, in Portuguese.
 *
 * Messages written in this app (abort(403, '…'), the 409 of a file in use…) are kept as they are.
 * Laravel's own English messages are translated (lang/pt_PT.json), and the ones that name a class or a
 * route ("No query results for model [App\Models\Page]…") are replaced by the message of their status.
 */
final class ErrorMessages
{
    /** For an error without a message of its own. */
    public const BY_STATUS = [
        400 => 'O pedido não é válido.',
        401 => 'A sessão terminou. Entre outra vez.',
        403 => 'Não tem permissão para fazer isto.',
        404 => 'Não encontrámos o que procura.',
        405 => 'Este endereço não aceita este tipo de pedido.',
        409 => 'Este pedido choca com uma alteração que já foi feita.',
        413 => 'O pedido é demasiado grande.',
        419 => 'A sessão expirou. Atualize a página e tente outra vez.',
        429 => 'Demasiados pedidos seguidos. Espere um pouco e tente outra vez.',
        503 => 'O site está em manutenção. Tente outra vez daqui a pouco.',
    ];

    /** Laravel and Symfony messages that carry a class, a path or a method: never shown as they are. */
    private const FRAMEWORK_MESSAGES = '/^(No query results for model|The route .* could not be found|The \w+ method is not supported)/';

    public static function forHttpException(HttpExceptionInterface $exception): string
    {
        $status = $exception->getStatusCode();
        $message = $exception->getMessage();

        if ($status === 429 && is_numeric($retryAfter = $exception->getHeaders()['Retry-After'] ?? null)) {
            return self::tooManyRequests((int) $retryAfter);
        }

        if ($message === ''
            || $exception->getPrevious() instanceof ModelNotFoundException
            || preg_match(self::FRAMEWORK_MESSAGES, $message) === 1) {
            return self::BY_STATUS[$status] ?? 'Não foi possível fazer este pedido.';
        }

        return __($message);
    }

    public static function tooManyRequests(int $seconds): string
    {
        return $seconds <= 60
            ? 'Demasiados pedidos seguidos. Tente outra vez daqui a um minuto.'
            : 'Demasiados pedidos seguidos. Tente outra vez daqui a '.(int) ceil($seconds / 60).' minutos.';
    }
}
