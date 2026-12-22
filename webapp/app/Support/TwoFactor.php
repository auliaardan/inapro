<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class TwoFactor
{
    public static function newSecret(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    public static function qr(User $user, string $secret): string
    {
        $url = (new Google2FA)->getQRCodeUrl(config('app.name'), $user->email, $secret);

        return 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($url));
    }

    /** Turn two-factor on after the first valid code. Returns recovery codes, shown once. */
    public static function enable(User $user, string $secret, string $code): ?array
    {
        $step = (new Google2FA)->verifyKeyNewer($secret, preg_replace('/\D/', '', $code), 0);
        if ($step === false) {
            return null;
        }
        $codes = collect(range(1, 8))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery' => array_map(fn ($c) => hash('sha256', $c), $codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used' => $step,
        ])->save();

        return $codes;
    }

    public static function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_used' => null])->save();
    }

    /** Accepts a current app code (each usable once) or an unused recovery code. */
    public static function check(User $user, string $code): bool
    {
        $code = Str::lower(trim($code));
        $digits = preg_replace('/\s/', '', $code);

        if (preg_match('/^\d{6}$/', $digits)) {
            $step = (new Google2FA)->verifyKeyNewer($user->two_factor_secret, $digits, $user->two_factor_last_used ?? 0);
            if ($step === false) {
                return false;
            }
            $user->forceFill(['two_factor_last_used' => $step])->save();

            return true;
        }

        $left = $user->two_factor_recovery ?? [];
        $hash = hash('sha256', $code);
        if (! in_array($hash, $left, true)) {
            return false;
        }
        $user->forceFill(['two_factor_recovery' => array_values(array_diff($left, [$hash]))])->save();
        Audit::log('recovery code used', 'User #'.$user->id);

        return true;
    }
}
