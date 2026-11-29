<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

use App\Http\Request;

/** A human-readable name for the device and browser that registered a passkey. Purely cosmetic. */
final class DeviceName
{
    public static function fromRequest(Request $request): string
    {
        return self::fromUserAgent($request->header('user-agent'));
    }

    public static function fromUserAgent(?string $userAgent): string
    {
        $ua = (string) $userAgent;

        $device = match (true) {
            stripos($ua, 'iPhone') !== false => 'iPhone',
            stripos($ua, 'iPad') !== false => 'iPad',
            stripos($ua, 'Android') !== false && stripos($ua, 'Mobile') !== false => 'Android phone',
            stripos($ua, 'Android') !== false => 'Android tablet',
            stripos($ua, 'CrOS') !== false => 'Chromebook',
            stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS X') !== false => 'Mac',
            stripos($ua, 'Windows') !== false => 'Windows PC',
            stripos($ua, 'Linux') !== false => 'Linux PC',
            default => 'This device',
        };

        $browser = match (true) {
            stripos($ua, 'EdgiOS') !== false || stripos($ua, 'Edg') !== false => 'Edge',
            stripos($ua, 'CriOS') !== false || stripos($ua, 'Chrome') !== false => 'Chrome',
            stripos($ua, 'FxiOS') !== false || stripos($ua, 'Firefox') !== false => 'Firefox',
            stripos($ua, 'Safari') !== false => 'Safari',
            default => '',
        };

        return $browser === '' ? $device : $device . ' · ' . $browser;
    }
}
