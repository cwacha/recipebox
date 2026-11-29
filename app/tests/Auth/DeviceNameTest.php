<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Auth\Passkey\DeviceName;
use PHPUnit\Framework\TestCase;

final class DeviceNameTest extends TestCase
{
    public function testKnownDevicesAndBrowsersGetAReadableName(): void
    {
        $cases = [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36' => 'Mac · Chrome',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15' => 'Mac · Safari',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1' => 'iPhone · Safari',
            'Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/140.0.0.0 Mobile/15E148 Safari/604.1' => 'iPad · Chrome',
            'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36' => 'Android phone · Chrome',
            'Mozilla/5.0 (Linux; Android 15; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36' => 'Android tablet · Chrome',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36 Edg/140.0.0.0' => 'Windows PC · Edge',
            'Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0' => 'Linux PC · Firefox',
            'Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36' => 'Chromebook · Chrome',
        ];

        foreach ($cases as $userAgent => $expected) {
            self::assertSame($expected, DeviceName::fromUserAgent($userAgent), $userAgent);
        }
    }

    public function testUnknownClientsGetAFallback(): void
    {
        self::assertSame('This device', DeviceName::fromUserAgent(null));
        self::assertSame('This device', DeviceName::fromUserAgent('curl/8.0'));
    }
}
