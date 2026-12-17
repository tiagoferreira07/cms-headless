<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step verification for the panel: a 6-digit code from an authenticator app (TOTP, RFC 6238),
 * or one of the recovery codes when the phone is lost. Each code works once.
 *
 * Setting it up takes two steps: start() keeps a new secret on the user, still off, and shows it as a QR code;
 * confirm() turns it on once the user types a code from the app, and gives the recovery codes.
 */
final class TwoFactor
{
    /** How many recovery codes a user gets. */
    public const RECOVERY_CODES = 8;

    public function __construct(private Google2FA $google2fa) {}

    /**
     * Keeps a new secret on the user (off until confirmed) and returns what the app needs to scan or type.
     *
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function start(User $user, string $issuer): array
    {
        $secret = $this->google2fa->generateSecretKey(32);
        $this->locked($user, fn () => $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save());

        $url = $this->google2fa->getQRCodeUrl($issuer, $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);

        return [
            'secret' => $secret,
            'otpauth_url' => $url,
            // Without the XML declaration: the panel puts the <svg> straight into the page.
            'qr_svg' => trim(preg_replace('/^<\?xml[^>]*>/', '', $svg)),
        ];
    }

    /**
     * Turns two-step verification on when the code matches the secret kept by start().
     *
     * @return list<string>|null the recovery codes, or null when the code is wrong (or nothing was started)
     */
    public function confirm(User $user, #[\SensitiveParameter] string $code): ?array
    {
        if ($user->two_factor_secret === null || ! $this->verifyCode($user, $code)) {
            return null;
        }

        $codes = $this->newRecoveryCodes();
        $this->locked($user, fn () => $user->forceFill(['two_factor_recovery_codes' => $codes, 'two_factor_confirmed_at' => now()])->save());

        return $codes;
    }

    /** Whether the code from the app is right for this user, now. A code that was already used is refused. */
    public function verifyCode(User $user, #[\SensitiveParameter] string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if ($user->two_factor_secret === null || preg_match('/^\d{6}\z/', $code) !== 1) {
            return false;
        }

        if (! $this->google2fa->verifyKey($user->two_factor_secret, $code, 1)) {
            return false;
        }

        // A code stays valid for about 90 seconds (the window of one step on each side): only its first use counts.
        return Cache::add("two-factor-used:{$user->id}:{$code}", true, now()->addMinutes(3));
    }

    /**
     * Uses up one recovery code. Whether it was one of the user's codes (capitals, spaces and the hyphen do not
     * matter). Under the user's lock, reading the codes again: two requests at the same time with the same code
     * cannot both pass, and new codes made meanwhile are not overwritten with the old ones.
     */
    public function useRecoveryCode(User $user, #[\SensitiveParameter] string $code): bool
    {
        $code = self::normalise($code);

        return $this->locked($user, function () use ($user, $code): bool {
            $codes = collect($user->newQuery()->findOrFail($user->getKey())->two_factor_recovery_codes ?? []);
            $match = $codes->first(fn (string $known): bool => hash_equals(self::normalise($known), $code));
            if ($match === null) {
                return false;
            }

            $user->forceFill(['two_factor_recovery_codes' => $codes->reject(fn (string $known): bool => $known === $match)->values()->all()])->save();

            return true;
        });
    }

    /**
     * New recovery codes for a user who has two-step verification on; the old ones stop working.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->newRecoveryCodes();
        $this->locked($user, fn () => $user->forceFill(['two_factor_recovery_codes' => $codes])->save());

        return $codes;
    }

    /** Turns two-step verification off and forgets the secret and the codes. */
    public function disable(User $user): void
    {
        $this->locked($user, fn () => $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save());
    }

    /**
     * Every change to a user's secret or recovery codes runs under the same lock as useRecoveryCode().
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(User $user, callable $callback): mixed
    {
        return Cache::lock("two-factor-recovery:{$user->id}", 10)->block(5, $callback);
    }

    private static function normalise(#[\SensitiveParameter] string $code): string
    {
        return Str::lower(preg_replace('/[\s-]+/', '', $code));
    }

    /** @return list<string> */
    private function newRecoveryCodes(): array
    {
        return Collection::times(self::RECOVERY_CODES, fn (): string => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
    }
}
