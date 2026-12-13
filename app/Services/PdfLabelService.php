<?php

namespace App\Services;

use App\Models\Shipment;

/**
 * Hand-built PDFs matching the FedEx Express shipping label layout
 * (4x6 label printed on Letter, sender block top-left, TO block,
 * TRK# barcode section, service box) and a FedEx-style receipt.
 */
class PdfLabelService
{
    private array $ops = [];

    private function esc(string $s): string
    {
        $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    private function text(string $font, float $size, float $x, float $y, string $str, float $tz = 100): void
    {
        if ($str === '') return;
        $this->ops[] = sprintf('BT /%s %.1f Tf %.0f Tz 1 0 0 1 %.2f %.2f Tm (%s)Tj ET', $font, $size, $tz, $x, $y, $this->esc($str));
    }

    private function rect(float $x, float $y, float $w, float $h, string $fill = '0 0 0 rg'): void
    {
        $this->ops[] = $fill;
        $this->ops[] = sprintf('%.2f %.2f %.2f %.2f re f', $x, $y, $w, $h);
        $this->ops[] = '0 0 0 rg';
    }

    private function rule(float $x, float $y, float $w): void
    {
        $this->rect($x, $y, $w, 1.15);
    }

    /** Code-128 (subset B) bar widths in modules, spaces included. */
    private static function code128Widths(string $data): array
    {
        $table = ['212222','222122','222221','121223','121322','131222','122213','122312','132212','221213','221312','231212','112232','122132','122231','113222','123122','123221','223211','221132','221231','213212','223112','312131','311222','321122','321221','312212','322112','322211','212123','212321','232121','111323','131123','131321','112313','132113','132311','211313','231113','231311','112133','112331','132131','113123','113321','133121','313121','211331','231131','213113','213311','213131','311123','311321','331121','312113','312311','332111','314111','221411','431111','111224','111422','121124','121421','141122','141221','112214','112412','122114','122411','142112','142211','241211','221114','413111','241112','134111','111242','121142','121241','114212','124112','124211','411212','421112','421211','212141','214121','412121','111143','111341','131141','114113','114311','411113','411311','113141','114131','311141','411131','211412','211214','211232','2331112'];
        $vals = [104]; // Start B
        $sum = 104;
        $clean = preg_replace('/[^\x20-\x7E]/', '', $data) ?? '';
        if ($clean === '') $clean = '0';
        foreach (str_split($clean) as $i => $ch) {
            $v = ord($ch) - 32;
            $vals[] = $v;
            $sum += $v * ($i + 1);
        }
        $vals[] = $sum % 103;
        $vals[] = 106; // Stop
        $widths = [];
        foreach ($vals as $v) {
            foreach (str_split($table[$v]) as $d) $widths[] = (int) $d;
        }
        return $widths;
    }

    /** Real Code-128 barcode fitted into the given box. */
    private function barcode(float $x, float $y, float $w, float $h, string $seed): void
    {
        $data = preg_replace('/small$|big$/', '', $seed) ?: $seed;
        $widths = self::code128Widths(strtoupper($data));
        $total = array_sum($widths);
        $unit = $w / max(1, $total);
        $cx = $x;
        foreach ($widths as $i => $mw) {
            if ($i % 2 === 0) $this->rect($cx, $y, max(0.5, $mw * $unit), $h);
            $cx += $mw * $unit;
        }
    }

    private function wrap(string $s, int $max): array
    {
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');
        if ($s === '') return [''];
        $lines = [];
        while (strlen($s) > $max) {
            $cut = strrpos(substr($s, 0, $max), ' ');
            if ($cut === false) $cut = $max;
            $lines[] = substr($s, 0, $cut);
            $s = trim(substr($s, $cut));
        }
        $lines[] = $s;
        return $lines;
    }

    private function serviceLabelName(?string $name): string
    {
        $n = strtoupper((string) preg_replace('/^FedEx\s+/i', '', $name ?? ''));
        return trim($n) !== '' ? $n : 'PRIORITY OVERNIGHT';
    }

    private function originCode(Shipment $s): string
    {
        $map = ['PA'=>'PHL','OH'=>'CMH','IN'=>'IND','TN'=>'MEM','TX'=>'DFW','IL'=>'ORD','NY'=>'JFK','CA'=>'LAX','FL'=>'MIA','WA'=>'SEA','CO'=>'DEN','GA'=>'ATL','NJ'=>'EWR','MD'=>'BWI'];
        return $map[strtoupper((string) $s->sender_state)] ?? strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $s->sender_city) ?: 'MEM', 0, 3));
    }

    private function handlingCode(Shipment $s): string
    {
        return match (strtoupper((string) ($s->service->code ?? ''))) {
            'FO', 'PO' => 'EE SDVRG',
            'SO', 'ES' => 'SDVRG',
            '2D' => '2DAY',
            'GD' => 'GND',
            'HD' => 'HOME',
            'GE' => 'GE',
            'IP', 'IE' => 'INTL',
            default => 'EE SDVRG',
        };
    }

    public function labelPdf(Shipment $s): string
    {
        $s->loadMissing('service');
        $this->ops = [];
        $this->ops[] = 'q 0 0 612 792 re W n 1.833333 0 0 1.833333 -60.317 -600.6 cm';

        $up = fn ($v) => strtoupper((string) $v);
        $shipDate = $s->created_at ? strtoupper($s->created_at->format('dMy')) : strtoupper(now()->format('dMy'));
        $weightLb = number_format(((float) $s->weight_kg) * 2.20462, 2);
        $est = $s->estimated_delivery_at ?? now()->addDays((int) ($s->service->estimated_days ?? 1));
        $phone = $s->sender_phone ?: '(999) 999-9999';

        // Rules / dividers (sample coordinates)
        $this->rule(34.32, 706, 279.72);
        $this->rule(34.32, 611, 279.72);
        $this->rule(34.32, 496, 279.72);
        $this->rect(197.04, 708, 1.15, 46);

        // Sender block (left top, Helvetica 8, Tz 75)
        $sx = 41.52;
        $this->text('F1', 8, $sx, 751, 'ORIGIN ID:' . $this->originCode($s) . ' ', 75);
        $this->text('F1', 8, 110.64, 751, $phone, 75);
        $this->text('F1', 8, $sx, 744, $up($s->sender_name), 75);
        $addrLines = $this->wrap($up($s->sender_address), 30);
        $y = 736;
        foreach (array_slice($addrLines, 0, 2) as $l) { $this->text('F1', 8, $sx, $y, $l, 75); $y -= 7; }
        $this->text('F1', 8, $sx, 715, $up(trim(($s->sender_city ?? '') . ($s->sender_state ? ', ' . $s->sender_state : '') . ' ' . ($s->sender_postal ?? ''))), 75);
        $this->text('F1', 8, $sx, 708, $up(trim(($s->sender_country ?? 'US') === 'US' ? 'UNITED STATES US' : ($s->sender_country . ' ' . $s->sender_country))), 75);

        // Right top block
        $rx = 202.08;
        $this->text('F1', 8, $rx, 751, 'SHIP DATE: ' . $shipDate, 75);
        $this->text('F1', 8, $rx, 744, 'ACTWGT: ' . $weightLb . ' LB', 75);
        $this->text('F1', 8, $rx, 736, 'CAD: ' . $s->tracking_number . '/FAPI2208', 75);
        $this->text('F1', 8, $rx, 715, 'BILL SENDER', 75);

        // TO block (Helvetica-Bold 13)
        $this->text('F1', 8, 35.4, 697, 'TO', 75);
        $tx = 51.6;
        $this->text('F2', 13, $tx, 694, $up($s->recipient_name), 75);
        $rLines = $this->wrap($up($s->recipient_address), 26);
        $this->text('F2', 13, $tx, 665, $rLines[0] ?? '', 75);
        if (isset($rLines[1])) $this->text('F2', 13, $tx, 650, $rLines[1], 75);
        $this->text('F2', 13, $tx, 634, $up(trim(($s->recipient_city ?? '') . ($s->recipient_state ? ' ' . $s->recipient_state : '') . ' ' . ($s->recipient_postal ?? ''))), 75);
        $this->text('F1', 8, 42.6, 626, $s->recipient_phone ?: '(999) 999-9999', 75);

        // REF / INV / PO / DEPT (7pt)
        $this->text('F1', 7, 148.08, 626, 'REF: ' . $up($s->billing_ref_dept ?? ''), 75);
        $this->text('F1', 7, 43.68, 619, 'INV: ' . $up($s->billing_ref_invoice ?? ''), 75);
        $this->text('F1', 7, 43.68, 612, 'PO: ' . $up($s->billing_ref_po ?? ''), 75);
        $this->text('F1', 7, 184.08, 612, 'DEPT: ', 75);

        // Small barcode above TRK section
        $this->barcode(37.72, 598, 120, 10, $s->tracking_number . 'small');

        // FedEx Express wordmark + E mark: exact bitmaps extracted from the sample label
        $this->ops[] = 'q 53.1 0 0 22.05 256.8 566.5 cm /FedExExpress Do Q';
        $this->ops[] = 'q 35.1 0 0 35.1 267.6 528 cm /ExpressE Do Q';

        // Machine barcode image area (middle section)
        $this->barcode(37.56, 532.04, 205.8, 64, $s->tracking_number);
        // Rotated serial (right edge, reading bottom-to-top in sample)
        $this->ops[] = sprintf('BT /F1 7 Tf %.0f Tz 0 1 -1 0 310.8 529 Tm (%s)Tj ET', 75, $this->esc(strtoupper(substr(md5($s->tracking_number), 0, 4)) . $s->tracking_number));

        // Service box (Helvetica-BoldOblique)
        $svc = $this->serviceLabelName($s->service->name ?? null);
        $this->text('F6', 14, 159.6, 483, ' ' . strtoupper($est->format('D')) . ' - ' . strtoupper($est->format('d M')) . ' ' . $est->format('g:iA'), 100);
        $this->text('F6', 14, 159.6, 468, ' ' . $svc, 100);
        $this->text('F6', 14, 184.8, 453, '             RES', 100);
        $this->text('F6', 16, 222.6, 438, 'GEDA ' . ($s->recipient_postal ?? ''), 100);
        $this->text('F6', 12, 222.24, 414, ' ' . strtoupper(trim(($s->recipient_state ?: 'US') . '-' . ($s->recipient_country ?: 'US'))), 100);
        $this->text('F6', 17, 274.8, 418, $this->originCode($s), 100);

        // TRK# row
        $this->text('F2', 8, 40.08, 467, 'TRK#', 75);
        $this->rect(39, 456, 20.88, 9);
        $this->ops[] = '1 1 1 rg';
        $this->text('F1', 8, 42.24, 457, '0201', 75);
        $this->ops[] = '0 0 0 rg';
        $grouped = trim(implode(' ', str_split(preg_replace('/\D/', '', $s->tracking_number) ?: $s->tracking_number, 4)));
        $this->text('F2', 15, 67.44, 459, $grouped, 75);

        // Handling code + big barcode (bottom section)
        $this->text('F2', 34, 40.08, 416, $this->handlingCode($s), 75);
        $this->barcode(58.08, 329, 237.6, 72, $s->tracking_number . 'big');
        $this->ops[] = sprintf('BT /F1 7 Tf %.0f Tz 0 1 -1 0 314.76 642 Tm (%s)Tj ET', 75, $this->esc(strtoupper(substr(md5($s->tracking_number . 'x'), 0, 4)) . '/' . strtoupper(substr(md5($s->tracking_number), 4, 4)) . '/' . strtoupper(substr(md5($s->tracking_number), 8, 4))));

        $this->ops[] = 'Q';
        return $this->buildPdf(implode("\n", $this->ops), $this->labelImages());
    }

    public function receiptPdf(Shipment $s, ?\App\Models\PaymentCapture $payment = null): string
    {
        $s->loadMissing('service');
        $this->ops = [];
        $up = fn ($v) => strtoupper((string) $v);
        // Purple top band
        $this->rect(0, 736, 612, 56, '0.302 0.078 0.549 rg');
        $this->ops[] = '1 1 1 rg';
        $this->text('F6', 30, 36, 754, 'FedEx', 100);
        $this->text('F2', 11, 150, 752, 'Express', 100);
        $this->ops[] = '0 0 0 rg';
        $this->text('F2', 20, 36, 700, 'Shipping Receipt', 100);
        $this->text('F1', 11, 36, 682, 'Thank you for shipping with FedEx. Keep this receipt with your tracking number.', 100);

        $rows = [
            ['Tracking number', $s->tracking_number],
            ['Ship date', $s->created_at?->format('M j, Y g:i A') ?? '—'],
            ['Service', $s->service->name ?? '—'],
            ['Status', $s->statusLabel()],
            ['From', trim("{$s->sender_name}\n{$s->sender_address}\n{$s->sender_city}, {$s->sender_state} {$s->sender_postal}")],
            ['To', trim("{$s->recipient_name}\n{$s->recipient_address}\n{$s->recipient_city}, {$s->recipient_state} {$s->recipient_postal}")],
            ['Weight', ($s->weight_kg ? $s->weight_kg . ' kg (' . number_format(((float) $s->weight_kg) * 2.20462, 2) . ' lb)' : '—') . ' · ' . ($s->packages ?: 1) . ' package(s)'],
            ['Declared value', $s->declared_value ? '$' . number_format((float) $s->declared_value, 2) : '—'],
            ['Insurance', $s->insurance_amount ? '$' . number_format((float) $s->insurance_amount, 2) . ' coverage' : '—'],
            ['Rate', '$' . number_format((float) $s->rate_amount, 2)],
            ['Estimated delivery', $s->estimated_delivery_at?->format('l, M j, Y') ?? '—'],
        ];
        if ($payment) {
            $rows[] = ['Payment', $payment->brand . ' ending in ' . $payment->last4 . ' — ' . ucwords(str_replace('_', ' ', $payment->status))];
        }
        if ($s->cod_amount) $rows[] = ['COD due on delivery', '$' . number_format((float) $s->cod_amount, 2)];

        $y = 648;
        foreach ($rows as [$k, $v]) {
            $this->text('F2', 11, 36, $y, $k . ':', 100);
            $lines = $this->wrap((string) $v, 62);
            $vy = $y;
            foreach ($lines as $l) { $this->text('F1', 11, 180, $vy, $l, 100); $vy -= 15; }
            $y = min($y - 22, $vy - 4);
        }
        $this->rule(36, $y - 2, 540);
        $this->text('F1', 10, 36, $y - 24, 'Track your shipment any time in your FedEx account.', 100);
        $this->text('F1', 10, 36, $y - 40, 'Questions? Contact Customer Support and quote tracking number ' . $s->tracking_number . '.', 100);
        $this->barcode(36, $y - 110, 340, 46, $s->tracking_number);
        $this->text('F2', 12, 36, $y - 126, $s->tracking_number, 100);

        return $this->buildPdf(implode("\n", $this->ops));
    }

    /** Exact FedEx Express logo bitmaps (DeviceGray, from the supplied sample label PDF). */
    private function labelImages(): array
    {
        $base = resource_path('fedex-label-assets');
        $images = [];
        foreach (['FedExExpress' => ['fedex-express.bin', 118, 49], 'ExpressE' => ['express-e.bin', 54, 54]] as $name => [$file, $w, $h]) {
            $path = $base . '/' . $file;
            if (is_file($path)) $images[$name] = ['data' => (string) file_get_contents($path), 'width' => $w, 'height' => $h];
        }
        return $images;
    }

    private function buildPdf(string $content, array $images = []): string
    {
        $stream = gzcompress($content, 9);
        $objects = [];
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $xobj = '';
        $nextId = 8;
        $imgIds = [];
        foreach ($images as $name => $img) {
            $imgIds[$name] = $nextId;
            $xobj .= " /{$name} {$nextId} 0 R";
            $nextId++;
        }
        $objects[3] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R /F2 5 0 R /F6 6 0 R >> /XObject <<{$xobj} >> /ProcSet [/PDF /Text /ImageC] >> /Contents 7 0 R >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[6] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-BoldOblique /Encoding /WinAnsiEncoding >>";
        $objects[7] = "<< /Length " . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream";
        foreach ($images as $name => $img) {
            $data = gzcompress($img['data'], 9);
            $objects[$imgIds[$name]] = "<< /Type /XObject /Subtype /Image /Width {$img['width']} /Height {$img['height']} /ColorSpace /DeviceGray /BitsPerComponent 8 /Length " . strlen($data) . " /Filter /FlateDecode >>\nstream\n" . $data . "\nendstream";
        }
        $count = $nextId;
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        for ($i = 1; $i < $count; $i++) {
            $offsets[$i] = strlen($pdf);
            $pdf .= $i . " 0 obj\n" . $objects[$i] . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
        return $pdf;
    }
}
