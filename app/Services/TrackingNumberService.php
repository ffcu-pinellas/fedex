<?php

namespace App\Services;

use App\Models\TrackingNumber;
use App\Models\User;

class TrackingNumberService
{
    public const FORMATS = [
        '12' => ['label' => '12-digit (Express)', 'length' => 12, 'prefix' => ''],
        '15' => ['label' => '15-digit', 'length' => 15, 'prefix' => ''],
        '20' => ['label' => '20-digit', 'length' => 20, 'prefix' => ''],
        '22' => ['label' => '22-digit (Ground)', 'length' => 22, 'prefix' => ''],
        '34' => ['label' => '34-digit (SmartPost)', 'length' => 34, 'prefix' => ''],
        'DT' => ['label' => 'Door Tag (DT + 12)', 'length' => 12, 'prefix' => 'DT'],
    ];

    public static function normalize(string $number): string
    {
        return strtoupper(preg_replace('/[\s-]/', '', trim($number)) ?? '');
    }

    public static function checkDigit(string $payload): int
    {
        $sum = 0;
        $len = strlen($payload);
        for ($i = $len - 1; $i >= 0; $i--) {
            $fromRight = $len - $i;
            $weight = ($fromRight % 2 === 1) ? 3 : 1;
            $sum += ((int) $payload[$i]) * $weight;
        }
        return (10 - ($sum % 10)) % 10;
    }

    public static function detectFormat(string $number): ?string
    {
        $n = self::normalize($number);
        if (preg_match('/^DT\d{12}$/', $n)) return 'DT';
        foreach (self::FORMATS as $format => $meta) {
            if ($format === 'DT') continue;
            if (preg_match('/^\d{' . $meta['length'] . '}$/', $n)) return (string) $format;
        }
        return null;
    }

    public static function validate(string $number): array
    {
        $n = self::normalize($number);
        $format = self::detectFormat($n);
        if ($format === null) {
            return ['valid' => false, 'format' => null, 'number' => $n, 'reason' => 'Unknown format. Expected 12/15/20/22/34 digits or DT + 12 digits.'];
        }
        $prefix = self::FORMATS[$format]['prefix'];
        $digits = $prefix ? substr($n, strlen($prefix)) : $n;
        $payload = substr($digits, 0, -1);
        $check = (int) substr($digits, -1);
        if (self::checkDigit($payload) !== $check) {
            return ['valid' => false, 'format' => $format, 'number' => $n, 'reason' => 'Check digit does not match (number mistyped or not genuine).'];
        }
        return ['valid' => true, 'format' => $format, 'number' => $n, 'reason' => 'Check digit OK.'];
    }

    public static function generateOne(string $format): string
    {
        $meta = self::FORMATS[$format] ?? self::FORMATS['12'];
        $payloadLen = $meta['length'] - 1;
        $payload = '';
        for ($i = 0; $i < $payloadLen; $i++) {
            $payload .= (string) random_int(0, 9);
        }
        return $meta['prefix'] . $payload . self::checkDigit($payload);
    }

    public static function generatePool(string $format, int $count, ?string $serviceCode, ?User $generatedBy): array
    {
        $created = [];
        $seen = [];
        $attempts = 0;
        while (count($created) < $count && $attempts < $count * 50 + 100) {
            $attempts++;
            $number = self::generateOne($format);
            if (isset($seen[$number])) continue;
            $seen[$number] = true;
            if (TrackingNumber::where('number', $number)->exists()) continue;
            $created[] = TrackingNumber::create([
                'number' => $number,
                'format' => $format,
                'service_code' => $serviceCode,
                'status' => 'available',
                'generated_by' => $generatedBy?->id,
            ]);
        }
        return $created;
    }

    public static function invalidate(TrackingNumber $tn, User $by, string $reason): void
    {
        $tn->update([
            'status' => 'invalid',
            'invalid_reason' => $reason,
            'invalidated_by' => $by->id,
            'invalidated_at' => now(),
        ]);
    }

    public static function reactivate(TrackingNumber $tn): void
    {
        $tn->update([
            'status' => $tn->shipment_id ? 'assigned' : 'available',
            'invalid_reason' => null,
            'invalidated_by' => null,
            'invalidated_at' => null,
        ]);
    }
}
