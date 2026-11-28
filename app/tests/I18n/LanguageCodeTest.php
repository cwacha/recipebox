<?php

declare(strict_types=1);

namespace Tests\I18n;

use App\I18n\LanguageCode;
use PHPUnit\Framework\TestCase;

final class LanguageCodeTest extends TestCase
{
    public function testVariantsAreCanonicalisedToLowercaseHyphenatedCodes(): void
    {
        self::assertSame('de-ch', LanguageCode::normalize('de_CH'));
        self::assertSame('de-ch', LanguageCode::normalize('de-CH'));
        self::assertSame('de-ch', LanguageCode::normalize('DE_ch'));
        self::assertSame('zh-hant-tw', LanguageCode::normalize('zh_Hant_TW'));
        self::assertSame('pirate-caribbean', LanguageCode::normalize('pirate_Caribbean'));
        self::assertSame('pirate', LanguageCode::normalize('Pirate'));
    }

    public function testInvalidCodesAreRejected(): void
    {
        foreach (['', '../etc/passwd', 'de/ch', 'de ch', 'de.ch', 'de_', str_repeat('a', 33)] as $code) {
            self::assertNull(LanguageCode::normalize($code), $code);
        }
    }

}
