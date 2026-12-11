<?php

namespace Tests\Unit;

use App\Services\TrackingNumberService;
use PHPUnit\Framework\TestCase;

class TrackingNumberServiceTest extends TestCase
{
    public function test_generated_numbers_pass_validation_for_all_formats(): void
    {
        foreach (array_keys(TrackingNumberService::FORMATS) as $format) {
            $number = TrackingNumberService::generateOne($format);
            $result = TrackingNumberService::validate($number);
            $this->assertTrue($result['valid'], "format {$format}: {$number} -> {$result['reason']}");
            $this->assertSame((string) $format, $result['format']);
        }
    }

    public function test_tampered_check_digit_fails(): void
    {
        $number = TrackingNumberService::generateOne('12');
        $last = (int) substr($number, -1);
        $tampered = substr($number, 0, -1) . ((string) (($last + 1) % 10));
        $this->assertFalse(TrackingNumberService::validate($tampered)['valid']);
    }

    public function test_unknown_format_fails(): void
    {
        $this->assertFalse(TrackingNumberService::validate('12345')['valid']);
        $this->assertFalse(TrackingNumberService::validate('ABCDEFGH1234')['valid']);
    }

    public function test_normalize_strips_spaces_and_hyphens(): void
    {
        $this->assertSame('123456789012', TrackingNumberService::normalize('1234 5678-9012'));
    }
}
