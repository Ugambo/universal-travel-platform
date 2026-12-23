<?php

namespace Tests\Unit;

use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Visa\Support\VisaCatalog;
use App\Modules\Visa\Support\VisaStatus;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    /** Files whose customer-facing text goes through __(). */
    private const SOURCES = [
        'app/Modules/Bookings/Services/BookingNotifier.php',
        'app/Modules/Payments/Services/PaymentNotifier.php',
        'app/Modules/Visa/Services/VisaNotifier.php',
        'app/Modules/Identity/Notifications/VerifyCustomerEmail.php',
        'app/Modules/Identity/Notifications/ResetPassword.php',
    ];

    /** @return array<string, string> */
    private function hausa(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/lang/ha.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_customer_email_string_has_a_hausa_entry(): void
    {
        $ha = $this->hausa();
        $keys = [...array_values(BookingStatus::LABELS), ...array_values(VisaStatus::LABELS), VisaCatalog::DISCLAIMER];
        foreach (self::SOURCES as $file) {
            preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents(dirname(__DIR__, 2).'/'.$file), $m);
            $this->assertNotEmpty($m[1], "{$file} has no translatable strings");
            $keys = [...$keys, ...array_map('stripslashes', $m[1])];
        }
        $missing = array_values(array_diff(array_unique($keys), array_keys($ha)));
        $this->assertSame([], $missing, 'Strings without a Hausa entry in lang/ha.json');
    }

    public function test_translations_keep_every_placeholder(): void
    {
        foreach ($this->hausa() as $english => $hausa) {
            preg_match_all('/:([a-zA-Z_]+)/', $english, $want);
            preg_match_all('/:([a-zA-Z_]+)/', $hausa, $have);
            $this->assertEqualsCanonicalizing($want[1], $have[1], "Placeholders differ in: {$english}");
            $this->assertNotSame('', trim($hausa), "Empty translation for: {$english}");
        }
    }
}
