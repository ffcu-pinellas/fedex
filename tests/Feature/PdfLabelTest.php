<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Services\Pdf417;
use App\Services\PdfLabelService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Feature coverage for the FedEx-exact shipping label PDF and the PDF417 encoder.
 *
 * No database is touched: Shipment/Service instances are built in memory and the
 * service relation is pre-set, so `loadMissing('service')` stays offline.
 */
class PdfLabelTest extends TestCase
{
    private function shipment(array $overrides = []): Shipment
    {
        $shipment = new Shipment(array_merge([
            'tracking_number' => '386429328406',
            'status' => 'label_created',
            'sender_name' => 'Hershey Foods Corp',
            'sender_address' => '19 East Chocolate Avenue',
            'sender_city' => 'Hershey',
            'sender_state' => 'PA',
            'sender_postal' => '17033',
            'sender_country' => 'US',
            'sender_phone' => '(202) 720-2981',
            'recipient_name' => 'Joseph Mounts',
            'recipient_address' => '131 Beaver Pond Rd',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'recipient_postal' => '19952',
            'recipient_country' => 'US',
            'recipient_phone' => '(999) 999-9999',
            'weight_kg' => 0.45359237, // 1.00 LB
            'packages' => 1,
            'billing_ref_po' => '',
            'billing_ref_invoice' => '',
            'billing_ref_dept' => '',
        ], $overrides));
        $shipment->created_at = Carbon::parse('2026-12-09 08:00:00');
        $shipment->estimated_delivery_at = Carbon::parse('2026-12-10 20:00:00');
        $shipment->setRelation('service', new Service([
            'code' => 'PO',
            'name' => 'FedEx Priority Overnight',
            'estimated_days' => 1,
        ]));

        return $shipment;
    }

    private function label(array $overrides = []): string
    {
        return app(PdfLabelService::class)->labelPdf($this->shipment($overrides));
    }

    /** Inflate the object 8 content stream (the page content). */
    private function content(string $pdf): string
    {
        if (! preg_match('/8 0 obj\n<< \/Length (\d+) \/Filter \/FlateDecode >>\nstream\n(.*?)\nendstream/s', $pdf, $m)) {
            $this->fail('page content stream (object 8) not found');
        }
        $decoded = gzuncompress($m[2]);
        $this->assertIsString($decoded, 'content stream should inflate');
        $this->assertSame((int) $m[1], strlen($m[2]), 'declared /Length must match compressed stream size');

        return $decoded;
    }

    public function test_label_pdf_is_well_formed(): void
    {
        $pdf = $this->label();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith('%%EOF', $pdf);
        $this->assertStringContainsString('/Type /Catalog', $pdf);
        $this->assertStringContainsString('/Type /Pages /Kids [3 0 R] /Count 1', $pdf);
        $this->assertStringContainsString('/MediaBox [0 0 612 792]', $pdf);
        $this->assertStringContainsString('/Contents 8 0 R', $pdf);
        $this->assertStringContainsString("trailer\n<< /Size ", $pdf);
    }

    public function test_label_uses_courier_bold_and_macroman_encoding(): void
    {
        $pdf = $this->label();

        $this->assertStringContainsString('/BaseFont /Courier-Bold /Encoding /MacRomanEncoding', $pdf);
        $this->assertStringContainsString('/BaseFont /Helvetica /Encoding /MacRomanEncoding', $pdf);
        $this->assertStringContainsString('/BaseFont /Helvetica-Bold /Encoding /MacRomanEncoding', $pdf);
        // 4th face kept for the receipt wordmark.
        $this->assertStringContainsString('/BaseFont /Helvetica-BoldOblique /Encoding /MacRomanEncoding', $pdf);
        $this->assertSame(4, substr_count($pdf, '/Encoding /MacRomanEncoding'));
        $this->assertStringNotContainsString('/BaseFont /Helvetica-BoldOblique /Encoding /WinAnsiEncoding', $pdf);
    }

    public function test_label_has_no_colour_operators(): void
    {
        $content = $this->content($this->label());

        $this->assertDoesNotMatchRegularExpression('/(?:^|\s)[\d.]+ (?:rg|RG)\b/', $content);
        $this->assertDoesNotMatchRegularExpression('/(?:^|\n)\s*(?:[\d.]+ )?[gG]\s*(?:\n|$)/', $content);
    }

    public function test_label_draws_sample_rules_badge_and_images(): void
    {
        $content = $this->content($this->label());

        // Three rules + divider + four 0201-badge edges = 8 stroked rectangles.
        $this->assertSame(8, substr_count($content, ' re B'));
        $this->assertStringContainsString('1.00 w 34.32 706.00 271.08 0.00 re B', $content);   // sample rule 1
        $this->assertStringContainsString('1.00 w 34.32 611.00 279.72 0.00 re B', $content);   // sample rule 2
        $this->assertStringContainsString('1.00 w 34.32 496.00 279.72 0.00 re B', $content);   // sample rule 3
        $this->assertStringContainsString('1.00 w 197.04 708.00 0.00 46.00 re B', $content);   // divider
        $this->assertStringContainsString('1.00 w 39.00 465.00 20.88 0.00 re B', $content);    // badge top
        $this->assertStringContainsString('1.00 w 59.88 456.00 0.00 9.00 re B', $content);     // badge right

        $this->assertStringContainsString('/FedExExpress Do', $content);
        $this->assertStringContainsString('/ExpressE Do', $content);
        $this->assertStringContainsString('/barcode0 Do', $content);
        $this->assertStringContainsString('q 53.1 0 0 22.05 256.8 566.5 cm', $content);
        $this->assertStringContainsString('q 35.1 0 0 35.1 267.6 528 cm', $content);
        $this->assertStringContainsString('q 205.8 0 0 64 37.56 532.04 cm', $content);

        // 294x64 PDF417 image object, DeviceGray 8bpc.
        $this->assertStringContainsString('/Width 294 /Height 64 /ColorSpace /DeviceGray /BitsPerComponent 8', $this->label());
    }

    public function test_label_has_the_sample_text_runs(): void
    {
        $content = $this->content($this->label());

        $expected = [
            'ORIGIN ID:MDTA ', '(202) 720-2981', 'SHIP DATE: 09DEC26', 'HERSHEY FOODS CORP',
            'ACTWGT: 1.00 LB', 'CAD: ', '19 EAST CHOCOLATE AVENUE',
            'HERSHEY, PA 17033', 'BILL SENDER', 'UNITED STATES US', 'TO', 'JOSEPH MOUNTS',
            '131 BEAVER POND RD', 'HARRINGTON DE 19952', '(999) 999-9999', 'REF: ',
            'INV: ', 'PO: ', 'DEPT: ', ' THU - 10 DEC 8:00P', ' PRIORITY OVERNIGHT',
            'TRK#', '3864 2932 8406', '0201', '             RES', 'GEDA 19952',
            'PHL', 'EE SDVRG', ' DE-US',
        ];
        foreach ($expected as $run) {
            // PDF string escaping doubles backslashes and escapes ( ).
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $run);
            $this->assertStringContainsString('(' . $escaped, $content, 'missing text run: ' . $run);
        }

        // CAD value: 9-digit FedEx document number + constant /FAPI2208 suffix.
        $this->assertMatchesRegularExpression('/\(CAD: \d{9}\/FAPI2208\)Tj/', $content);

        // 30 upright + 2 rotated non-empty Tj operators (the sample's 32 runs).
        $this->assertSame(32, substr_count($content, 'Tj'));
        $this->assertSame(2, preg_match_all('/0 1 -1 0 [\d.]+ [\d.]+ Tm \(/', $content));
        $this->assertStringContainsString('0 1 -1 0 314.76 642.00 Tm', $content);
        $this->assertStringContainsString('0 1 -1 0 310.80 529.00 Tm', $content);
    }

    public function test_macroman_encoding_preserves_accented_names(): void
    {
        $content = $this->content($this->label(['sender_name' => 'José Müller']));

        // MacRoman: é = 0x8E, ü = 0x9F.  PHP's byte-wise strtoupper() leaves the
        // accented letters lower-case; they must survive as single MacRoman bytes.
        $this->assertStringContainsString('JOS' . chr(0x8E) . ' M' . chr(0x9F) . 'LLER', $content);
        $this->assertStringNotContainsString('TRANSLIT', $content);
        $this->assertStringNotContainsString('JOSE MULLER', $content);
    }

    public function test_address_code128b_geometry_matches_sample(): void
    {
        $content = $this->content($this->label());
        preg_match_all('/([\d.]+) w ([\d.]+) ([\d.]+) m [\d.]+ [\d.]+ l S/', $content, $matches, PREG_SET_ORDER);
        $bars = [];
        foreach ($matches as $m) {
            if ($m[3] === '608.00') {
                $bars[] = ['lw' => (float) $m[1], 'x' => (float) $m[2]];
            }
        }
        $bars = array_reverse($bars); // preg order follows stream order: barcode drawn before text
        usort($bars, fn ($a, $b) => $a['x'] <=> $b['x']);
        $this->assertCount(67, $bars, 'Code128B address barcode must have 67 bars');
        $this->assertSame(0.72, min(array_column($bars, 'lw')));
        $this->assertSame(37.72, round($bars[0]['x'], 2));                                      // 2-module start bar
        $this->assertSame(212.68, round($bars[count($bars) - 1]['x'] + $bars[count($bars) - 1]['lw'] / 2, 2));
        // 244 modules: (last right edge - first left edge) / module.
        $modules = (int) round((($bars[count($bars) - 1]['x'] + $bars[count($bars) - 1]['lw'] / 2)
            - ($bars[0]['x'] - $bars[0]['lw'] / 2)) / 0.72);
        $this->assertSame(244, $modules);
    }

    public function test_bottom_code128c_geometry_matches_sample(): void
    {
        $content = $this->content($this->label());
        preg_match_all('/([\d.]+) w ([\d.]+) ([\d.]+) m [\d.]+ [\d.]+ l S/', $content, $matches, PREG_SET_ORDER);
        $bars = [];
        foreach ($matches as $m) {
            if ($m[3] === '401.00') {
                $bars[] = ['lw' => (float) $m[1], 'x' => (float) $m[2]];
            }
        }
        usort($bars, fn ($a, $b) => $a['x'] <=> $b['x']);
        $this->assertCount(61, $bars, 'Code128C routing barcode must have 61 bars');
        $this->assertSame(1.08, min(array_column($bars, 'lw')));
        $this->assertSame(58.08, round($bars[0]['x'], 2));
        $this->assertSame(57.0, round($bars[0]['x'] - $bars[0]['lw'] / 2, 2));
        $this->assertSame(296.76, round($bars[count($bars) - 1]['x'] + $bars[count($bars) - 1]['lw'] / 2, 2));
        $this->assertSame(222, (int) round((296.76 - 57.0) / 1.08));
    }

    public function test_pdf417_default_symbol_is_20x13_with_260_codewords(): void
    {
        $payload = 'documented-test-payload';
        $codewords = Pdf417::codewords($payload);

        // Sample geometry: 20 rows x 13 data columns = 260 codewords, ECC level 5.
        $this->assertSame(260, count($codewords));
        $this->assertSame(196, $codewords[0], 'symbol length descriptor');
        $this->assertSame(64, count($codewords) - $codewords[0], 'error-correction codewords');

        $matrix = Pdf417::matrix($payload);
        $this->assertCount(20, $matrix, '20 rows');
        $this->assertCount(13, $matrix[0], '13 data columns');
        $this->assertCount(13, $matrix[19]);
        foreach ($codewords as $word) {
            $this->assertGreaterThanOrEqual(0, $word);
            $this->assertLessThanOrEqual(928, $word);
        }
        $this->assertContains(900, $codewords, 'payload is padded with 900 pad codewords');
        $this->assertContains(901, $codewords, 'byte-compaction latch for a non multiple-of-6 payload');
    }

    public function test_pdf417_can_be_forced_to_12_columns_240_codewords(): void
    {
        $codewords = Pdf417::codewords('documented-test-payload', 12, 20);

        $this->assertSame(240, count($codewords));       // 12 data columns x 20 rows
        $this->assertSame(176, $codewords[0]);
        $this->assertSame(64, count($codewords) - $codewords[0]);
        $matrix = Pdf417::matrix('documented-test-payload', 12, 20);
        $this->assertCount(20, $matrix);
        $this->assertCount(12, $matrix[0]);
    }

    public function test_pdf417_raster_geometry_and_patterns(): void
    {
        $raster = Pdf417::render('documented-test-payload');
        $this->assertSame(294 * 64, strlen($raster));
        $samples = array_values(array_unique(array_map('ord', str_split($raster))));
        sort($samples);
        $this->assertSame([0, 255], $samples);

        $rowRuns = function (int $y) use ($raster): array {
            $row = substr($raster, $y * 294, 294);
            $out = [];
            $cur = $row[0];
            $n = 0;
            for ($i = 0; $i < 294; $i++) {
                if ($row[$i] === $cur) {
                    $n++;
                } else {
                    $out[] = [ord($cur) === 0 ? 1 : 0, $n];
                    $cur = $row[$i];
                    $n = 1;
                }
            }
            $out[] = [ord($cur) === 0 ? 1 : 0, $n];

            return $out;
        };

        // White quiet rows: 3 at the top, 1 at the bottom (sample raster layout).
        for ($y = 0; $y < 3; $y++) {
            $this->assertSame([[0, 294]], $rowRuns($y));
        }
        $this->assertSame([[0, 294]], $rowRuns(63));

        // 20 symbol rows of 3 px; each has 139 runs = quiet + start + LRI + 13 data
        // codewords + RRI + stop + quiet, and starts with the 81111113 pattern.
        $patterns = [];
        for ($row = 0; $row < 20; $row++) {
            for ($dy = 0; $dy < 3; $dy++) {
                $runs = $rowRuns(3 + $row * 3 + $dy);
                $this->assertCount(139, $runs);
                $this->assertSame([[0, 2], [1, 8], [0, 1], [1, 1], [0, 1], [1, 1], [0, 1], [1, 1], [0, 3]],
                    array_slice($runs, 0, 9), 'start pattern 81111113');
                // Stop pattern 711311121 then 2 quiet modules.
                $this->assertSame([[1, 7], [0, 1], [1, 1], [0, 3], [1, 1], [0, 1], [1, 1], [0, 2], [1, 1], [0, 2]],
                    array_slice($runs, -10), 'stop pattern 711311121');
                $patterns[$row] = true;
            }
        }
        $this->assertCount(20, $patterns);
    }

    public function test_receipt_keeps_its_bold_oblique_wordmark(): void
    {
        $receipt = app(PdfLabelService::class)->receiptPdf($this->shipment());

        $this->assertStringStartsWith('%PDF-1.4', $receipt);
        $this->assertStringEndsWith('%%EOF', $receipt);
        $this->assertStringContainsString('/BaseFont /Helvetica-BoldOblique /Encoding /MacRomanEncoding', $receipt);
        $content = $this->content($receipt);
        $this->assertStringContainsString('/F4 30.0 Tf', $content, 'FedEx wordmark must stay on Helvetica-BoldOblique');
        $this->assertStringContainsString('0.302 0.078 0.549 rg', $content, 'purple receipt band unchanged');
        $this->assertStringContainsString('Shipping Receipt', $content);
    }

    /** Shipment with a pre-set event timeline so the summary PDF renders offline. */
    private function summaryShipment(): Shipment
    {
        $shipment = $this->shipment();
        $shipment->setRelation('events', collect([
            new TrackingEvent([
                'type' => 'label_created', 'city' => 'Hershey', 'state' => 'PA', 'country' => 'US',
                'remark_visible' => 'Shipping label created.',
                'event_at' => Carbon::parse('2026-12-09 08:00:00'),
            ]),
            new TrackingEvent([
                'type' => 'picked_up', 'city' => 'Hershey', 'state' => 'PA', 'country' => 'US', 'facility_code' => 'MDTA',
                'remark_visible' => 'Picked up from the sender.',
                'event_at' => Carbon::parse('2026-12-09 17:30:00'),
            ]),
            new TrackingEvent([
                'type' => 'in_transit', 'city' => 'Newark', 'state' => 'NJ', 'country' => 'US', 'facility_code' => 'EWR',
                'remark_visible' => 'Departed the FedEx facility — in transit to the destination.',
                'event_at' => Carbon::parse('2026-12-10 02:15:00'),
            ]),
        ]));

        return $shipment;
    }

    public function test_tracking_summary_pdf_is_a_single_page_pdf_with_the_timeline(): void
    {
        $pdf = app(PdfLabelService::class)->trackingSummaryPdf($this->summaryShipment());

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith('%%EOF', $pdf);
        $this->assertStringContainsString('/Type /Catalog', $pdf);
        $this->assertStringContainsString('/Type /Pages /Kids [3 0 R] /Count 1', $pdf, 'tracking summary must stay one page');
        $this->assertSame(1, substr_count($pdf, '/Type /Page '), 'exactly one /Type /Page object');
        $this->assertStringContainsString('/MediaBox [0 0 612 792]', $pdf);
        $this->assertStringContainsString('/Contents 8 0 R', $pdf);
        $this->assertStringContainsString("trailer\n<< /Size ", $pdf);

        $content = $this->content($pdf);
        $this->assertStringContainsString('Tracking Summary', $content);
        $this->assertStringContainsString('Shipment history', $content);
        $this->assertStringContainsString('newest first', $content);
        $this->assertStringContainsString('TRACKING NUMBER', $content);
        $this->assertStringContainsString('386429328406', $content);
        $this->assertStringContainsString('FedEx Priority Overnight', $content);
        $this->assertStringContainsString('Label Created', $content);
        $this->assertStringContainsString('Picked Up', $content);
        $this->assertStringContainsString('Newark', $content);
        $this->assertStringContainsString('Departed the FedEx facility', $content);
        $this->assertStringContainsString('FedEx-Label-386429328406.pdf', $content);
        $this->assertStringContainsString('FedEx-Receipt-386429328406.pdf', $content);
        // Barcode-ish Code 128 runs are drawn for the tracking number.
        $this->assertMatchesRegularExpression('/[\d.]+ w [\d.]+ [\d.]+ m [\d.]+ [\d.]+ l S/', $content);
    }
}
