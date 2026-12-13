<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * The rules for a new password chosen by its owner ("A minha conta", reset by email): at least 12 characters,
 * with letters and numbers, typed twice ("password_confirmation"). Messages in Portuguese, for the panel.
 */
final class PasswordRules
{
    public const MIN_LENGTH = 12;

    /** @return list<mixed> Without required/sometimes: the caller adds the one it needs. */
    public static function rules(): array
    {
        return ['string', 'confirmed', Password::min(self::MIN_LENGTH)->letters()->numbers()];
    }

    /** @return array<string, string> */
    public static function messages(string $attribute = 'password'): array
    {
        return [
            "{$attribute}.required" => 'Escreva a palavra-passe nova.',
            "{$attribute}.string" => 'Escreva a palavra-passe nova.',
            "{$attribute}.confirmed" => 'As duas palavras-passe não são iguais.',
            "{$attribute}.min" => 'A palavra-passe tem de ter pelo menos '.self::MIN_LENGTH.' caracteres.',
            "{$attribute}.password.letters" => 'A palavra-passe tem de ter pelo menos uma letra.',
            "{$attribute}.password.numbers" => 'A palavra-passe tem de ter pelo menos um número.',
        ];
    }
}
