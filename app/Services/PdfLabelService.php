<?php

namespace App\Services;

use App\Models\Shipment;

/**
 * Hand-built PDFs matching the FedEx Express shipping label layout.
 *
 * The label is a 4x6in (288 x 432pt) design printed on US Letter: a clip + a single
 * CTM (1.833333 with translate -60.317,-600.6) maps label/form space onto the page
 * exactly like the supplied sample `2026_12_12_Labels-101380.PDF`, so every field
 * below uses the sample's form-space coordinates.
 *
 * Form space: x 32.9..320.9, y 327.6..759.6 (device x 0..528, y 0..792, 84pt white
 * strip on the right).  All glyphs are base-14 Type 1 fonts, MacRoman encoded, no
 * embedding and no colour operators (DeviceGray only) on the label.
 */
class PdfLabelService
{
    private array $ops = [];

    /** Character budgets (75 Tz) taken from the sample label's width analysis. */
    private const SENDER_WRAP = 48;
    private const TO_WRAP = 48;
    private const RIGHT_WRAP = 38;
    private const REF_WRAP = 45;

    /** Right edge the Courier-Bold (Tz=100) service block aligns to. */
    private const SERVICE_RIGHT_X = 319.20;

    /** Courier-Bold advance width in em (monospace, 0.6 em). */
    private const COURIER_ADVANCE = 0.6;

    /** ISO/IEC 15438 Annex A Code 128 patterns (values 0..105 + stop at 106). */
    private const CODE128_PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /**
     * Convert UTF-8 to MacRoman bytes and escape the only three PDF string
     * metacharacters.  CP10000 is not available in every PHP iconv build, so the
     * libiconv spellings of the same code page are tried in order.
     */
    private function enc(string $s): string
    {
        $mac = @iconv('UTF-8', 'MACINTOSH', $s);
        if ($mac === false) {
            $mac = @iconv('UTF-8', 'MAC', $s);
        }
        if ($mac === false) {
            $mac = @iconv('UTF-8', 'MACROMAN', $s);
        }
        if ($mac === false) {
            $mac = (string) preg_replace('/[^\x20-\x7E\n\r\t]/', '?', $s);
        }

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $mac);
    }

    private function text(string $font, float $size, float $x, float $y, string $str, float $tz = 75): void
    {
        if ($str === '') {
            return;
        }
        $this->ops[] = sprintf(
            'BT /%s %.1f Tf %.0f Tz 1 0 0 1 %.2f %.2f Tm (%s)Tj ET',
            $font, $size, $tz, $x, $y, $this->enc($str)
        );
    }

    /** Rotated (bottom-to-top) text, exactly the sample's `0 1 -1 0 x y` matrix. */
    private function rotatedText(string $font, float $size, float $x, float $y, string $str, float $tz = 75): void
    {
        if ($str === '') {
            return;
        }
        $this->ops[] = sprintf(
            'BT /%s %.1f Tf %.0f Tz 0 1 -1 0 %.2f %.2f Tm (%s)Tj ET',
            $font, $size, $tz, $x, $y, $this->enc($str)
        );
    }

    /**
     * 1pt stroked zero-area rectangle, exactly the sample's `re B` construction.
     * A single rule is `h = 0`; the divider is `w = 0` (stroke centred on x).
     */
    private function strokeRect(float $x, float $y, float $w, float $h, float $lw = 1.0): void
    {
        $this->ops[] = sprintf('%.2f w %.2f %.2f %.2f %.2f re B', $lw, $x, $y, $w, $h);
    }

    private function rule(float $x, float $y, float $w): void
    {
        $this->strokeRect($x, $y, $w, 0.0);
    }

    /** Filled rectangle with an explicit colour (receipt only; the label never sets colour). */
    private function fillRect(float $x, float $y, float $w, float $h, string $rgb): void
    {
        $this->ops[] = $rgb;
        $this->ops[] = sprintf('%.2f %.2f %.2f %.2f re f', $x, $y, $w, $h);
        $this->ops[] = '0 0 0 rg';
    }

    /**
     * Code 128 run lengths in modules (bar, space, bar, ...) including the checksum
     * and stop pattern.
     *
     * @return array<int, int>
     */
    private static function code128Widths(string $data, string $subset): array
    {
        $values = [];
        if ($subset === 'C') {
            $digits = (string) preg_replace('/\D/', '', $data);
            if ($digits === '') {
                $digits = '00';
            }
            if (strlen($digits) % 2 !== 0) {
                $digits = '0' . $digits;
            }
            $values[] = 105; // Start C
            foreach (str_split($digits, 2) as $pair) {
                $values[] = (int) $pair;
            }
        } else {
            $values[] = 104; // Start B
            foreach (str_split($data) as $char) {
                $code = ord($char);
                $values[] = ($code >= 32 && $code <= 126) ? $code - 32 : 0;
            }
        }

        $sum = $values[0];
        for ($i = 1, $n = count($values); $i < $n; $i++) {
            $sum += $values[$i] * $i;
        }
        $values[] = $sum % 103;
        $values[] = 106; // stop

        $widths = [];
        foreach ($values as $value) {
            foreach (str_split(self::CODE128_PATTERNS[$value]) as $module) {
                $widths[] = (int) $module;
            }
        }

        return $widths;
    }

    /**
     * Render Code 128 as stroked bars snapped to an integer module grid
     * (module width = $module pt per module) instead of fitting the box.
     */
    private function code128(string $data, string $subset, float $x0, float $topY, float $module, float $height): void
    {
        $widths = self::code128Widths($data, $subset);
        $offset = 0;
        foreach ($widths as $i => $modules) {
            if ($i % 2 === 0) { // even runs are bars (the symbol starts with a bar)
                $barWidth = $modules * $module;
                $centre = $x0 + ($offset + $modules / 2) * $module;
                $this->ops[] = sprintf(
                    '%.2f w %.2f %.2f m %.2f %.2f l S',
                    $barWidth, $centre, $topY, $centre, $topY - $height
                );
            }
            $offset += $modules;
        }
    }

    /** Code 128 B fitted into an arbitrary width (receipt only). */
    private function code128Fit(string $data, float $x0, float $topY, float $width, float $height): void
    {
        $widths = self::code128Widths($data, 'B');
        $total = max(1, array_sum($widths));
        $this->code128($data, 'B', $x0, $topY, $width / $total, $height);
    }

    private function wrap(string $s, int $max): array
    {
        $s = trim((string) preg_replace('/\s+/', ' ', $s));
        if ($s === '') {
            return [];
        }
        $lines = [];
        while (strlen($s) > $max) {
            $cut = strrpos(substr($s, 0, $max), ' ');
            if ($cut === false) {
                $cut = $max;
            }
            $lines[] = substr($s, 0, $cut);
            $s = trim(substr($s, $cut));
        }
        $lines[] = $s;

        return $lines;
    }

    /** Single-line field clipped to its width budget (no wrap slot available). */
    private function clip(string $s, int $max): string
    {
        $s = trim((string) preg_replace('/\s+/', ' ', $s));

        return strlen($s) > $max ? rtrim(substr($s, 0, $max)) : $s;
    }

    private function serviceLabelName(?string $name): string
    {
        $n = strtoupper((string) preg_replace('/^FedEx\s+/i', '', $name ?? ''));
        $n = trim($n);

        return $n !== '' ? $n : 'PRIORITY OVERNIGHT';
    }

    /**
     * 3-char origin airport / sort code (the sample's `PHL` at 274.8,418).
     */
    private function sortCode(Shipment $s): string
    {
        $map = ['PA' => 'PHL', 'OH' => 'CMH', 'IN' => 'IND', 'TN' => 'MEM', 'TX' => 'DFW', 'IL' => 'ORD',
            'NY' => 'JFK', 'CA' => 'LAX', 'FL' => 'MIA', 'WA' => 'SEA', 'CO' => 'DEN', 'GA' => 'ATL',
            'NJ' => 'EWR', 'MD' => 'BWI'];
        $state = strtoupper((string) $s->sender_state);
        if (isset($map[$state])) {
            return $map[$state];
        }
        $city = strtoupper((string) preg_replace('/[^A-Za-z]/', '', (string) $s->sender_city));

        return $city !== '' ? substr($city, 0, 3) : 'MEM';
    }

    /**
     * 4-char facility / origin station code (the sample's `MDTA` in `ORIGIN ID:`).
     * Separate field from the 3-char sort code; PA => MDTA matches the sample.
     */
    private function facilityCode(Shipment $s): string
    {
        $map = ['PA' => 'MDTA', 'TN' => 'MEMH', 'OH' => 'CMHA', 'IN' => 'INDH', 'TX' => 'DFWH',
            'IL' => 'ORDH', 'NY' => 'JFKA', 'CA' => 'LAXA', 'FL' => 'MIAH', 'WA' => 'SEAH',
            'CO' => 'DENH', 'GA' => 'ATLH', 'NJ' => 'EWRH', 'MD' => 'BWIH'];
        $state = strtoupper((string) $s->sender_state);
        if (isset($map[$state])) {
            return $map[$state];
        }

        return $this->sortCode($s) . 'A';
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

    /** Destination SCA / handling code in the `0201` badge (sample value for PO). */
    private function scaCode(Shipment $s): string
    {
        return match (strtoupper((string) ($s->service->code ?? ''))) {
            'PO' => '0201',
            'FO' => '0202',
            'SO' => '0203',
            'ES' => '0300',
            '2D' => '0100',
            'GD' => '0010',
            'HD' => '0020',
            'GE' => '0050',
            'IP', 'IE' => '0400',
            default => '0201',
        };
    }

    /**
     * CAD value: 9-digit FedEx document/account number.
     * FedEx does not expose this field; derive a deterministic 9-digit value from the
     * shipment so labels are stable for a given shipment.
     */
    private function cadNumber(Shipment $s): string
    {
        $hash = crc32((string) $s->tracking_number . '|' . (string) $s->recipient_postal);

        return sprintf('%09d', $hash % 1000000000);
    }

    /** Tracking number as exactly 12 digits (FedEx Express 12-digit format). */
    private function tracking12(Shipment $s): string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $s->tracking_number);
        if ($digits === '') {
            $digits = '000000000000';
        }
        $digits = str_pad($digits, 12, '0', STR_PAD_LEFT);

        return substr($digits, -12);
    }

    /** 5-digit destination ZIP, zero padded. */
    private function postal5(Shipment $s): string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $s->recipient_postal);
        $digits = str_pad($digits, 5, '0');

        return substr($digits, 0, 5);
    }

    /**
     * 34-digit routing string for the bottom Code 128 C barcode:
     * `'11' . s8 . s6 . s2 . s4 . tracking12` (2+8+6+2+4+12 = 34).
     *
     * The sample's `11 95263471360001 995200 386429328406` shows the destination ZIP
     * (19952) straddling the s6/s2/s4 boundaries, so this builder keeps that layout:
     * s6 ends with zip[0], s2 = zip[1..2], s4 = zip[3..4] . '00'.  The remaining
     * FedEx-internal routing digits are not derivable from shipment data; they are
     * derived deterministically here and isolated in this one method for swapping.
     */
    private function fedexRoute34(Shipment $s): string
    {
        $tracking = $this->tracking12($s);
        $zip = $this->postal5($s);

        $hash = sha1('fedex-route34:' . $tracking . '|' . $zip);
        $s8 = str_pad((string) (hexdec(substr($hash, 0, 8)) % 100000000), 8, '0', STR_PAD_LEFT);
        $s8 = substr($s8, -8);
        $s6 = substr(str_pad((string) (hexdec(substr($hash, 8, 6)) % 100000), 5, '0', STR_PAD_LEFT), -5) . $zip[0];
        $s2 = substr($zip, 1, 2);
        $s4 = substr($zip, 3, 2) . '00';

        $route = '11' . $s8 . $s6 . $s2 . $s4 . $tracking;
        if (strlen($route) !== 34 || ! ctype_digit($route)) {
            throw new \RuntimeException('fedexRoute34() must return exactly 34 digits, got "' . $route . '"');
        }

        return $route;
    }

    /** Rotated routing/sort string: 5 + 4 + 4 uppercase alphanumerics (`58KJ6/C6E4/484B`). */
    private function routeString(Shipment $s): string
    {
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $raw = sha1('fedex-route:' . $this->tracking12($s) . '|' . $this->postal5($s), true);
        $out = '';
        for ($i = 0; $i < 13; $i++) {
            $out .= $alphabet[ord($raw[$i]) % 36];
        }

        return substr($out, 0, 5) . '/' . substr($out, 5, 4) . '/' . substr($out, 9, 4);
    }

    /**
     * Rotated 15-char shipment serial: `J` + 12 digits + 2 lowercase letters
     * (sample: `J262026101501uv`).
     */
    private function shipmentSerial(Shipment $s): string
    {
        $raw = sha1('fedex-serial:' . $this->tracking12($s) . '|' . (string) $s->created_at, true);
        $digits = '';
        for ($i = 0; $i < 12; $i++) {
            $digits .= (string) (ord($raw[$i]) % 10);
        }
        $letters = '';
        for ($i = 12; $i < 14; $i++) {
            $letters .= chr(97 + (ord($raw[$i]) % 26));
        }

        return 'J' . $digits . $letters;
    }

    /**
     * PDF417 payload: routing string + tracking + destination ZIP + the printed refs.
     * The real FedEx byte layout of the 2-D symbol is not derivable from the sample
     * label; geometry and symbology match while the payload is documented data.
     */
    private function labelPayload(Shipment $s): string
    {
        return $this->fedexRoute34($s)
            . $this->tracking12($s)
            . $this->postal5($s)
            . strtoupper((string) ($s->billing_ref_po ?? ''))
            . strtoupper((string) ($s->billing_ref_invoice ?? ''))
            . strtoupper((string) ($s->billing_ref_dept ?? ''));
    }

    public function labelPdf(Shipment $s, ?int $pieceIndex = null, ?int $pieceCount = null, ?array $pieceDims = null): string
    {
        $s->loadMissing('service');
        $content = $this->buildLabelContent($s, $pieceIndex, $pieceCount, $pieceDims);

        return $this->buildPdf($content, $this->labelImages($s));
    }

    /** Multi-page PDF with one label page per piece (same tracking number, PKG i/N on each). */
    public function labelPdfMulti(Shipment $s): string
    {
        $s->loadMissing('service');
        $count = $s->pieceCount();
        $pages = [];
        for ($i = 1; $i <= $count; $i++) {
            $pages[] = $this->buildLabelContent($s, $i, $count, $s->piece($i));
        }

        return $this->buildPdfPages($pages, $this->labelImages($s));
    }

    private function buildLabelContent(Shipment $s, ?int $pieceIndex = null, ?int $pieceCount = null, ?array $pieceDims = null): string
    {
        $this->ops = [];

        // Sample page content: clip to Letter then a single CTM for the 4x6 label.
        $this->ops[] = 'q 0 0 612 792 re W n 1.833333 0 0 1.833333 -60.317 -600.6 cm';

        $up = fn ($v): string => strtoupper((string) $v);
        $shipDate = $s->created_at ? strtoupper($s->created_at->format('dMy')) : strtoupper(now()->format('dMy'));
        // Use the raw stored value: the model's decimal:2 cast would round e.g. 0.45359237
        // kg (1.00 lb) down to 0.45 before conversion.
        $weightKg = $s->getAttributes()['weight_kg'] ?? $s->weight_kg;
        if ($pieceDims !== null && isset($pieceDims['weight']) && $pieceDims['weight'] !== null) {
            $weightKg = $pieceDims['weight'];
        }
        $weightLb = number_format(((float) $weightKg) * 2.20462, 2);
        $est = $s->estimated_delivery_at ?? now()->addDays((int) ($s->service->estimated_days ?? 1));

        // --- rules / divider (1pt stroked, sample widths) -------------------------
        $this->rule(34.32, 706.00, 271.08);   // top rule, ends at x=305.40
        $this->rule(34.32, 611.00, 279.72);
        $this->strokeRect(197.04, 708.00, 0.0, 46.0); // vertical divider centred on 197.04
        $this->rule(34.32, 496.00, 279.72);

        // --- 0201 badge outline (white box, black text) --------------------------
        $this->strokeRect(39.00, 465.00, 20.88, 0.0);
        $this->strokeRect(39.00, 456.00, 0.0, 9.0);
        $this->strokeRect(59.88, 456.00, 0.0, 9.0);
        $this->strokeRect(39.00, 456.00, 20.88, 0.0);

        // --- address / routing barcodes ------------------------------------------
        // Code 128 B: '7' + first 18 chars of the uppercased alphanumeric street.
        $street = $up(preg_replace('/[^A-Z0-9 ]/i', '', (string) $s->recipient_address) ?? '');
        $street = trim($street);
        $addressBarcode = '7' . substr($street !== '' ? $street : '7131 BEAVER POND RD', 0, 18);
        $this->code128($addressBarcode, 'B', 37.00, 608.00, 0.72, 10.0);

        // Code 128 C: the 34-digit FedEx routing string.
        $this->code128($this->fedexRoute34($s), 'C', 57.00, 401.00, 1.08, 72.0);

        // --- logos + PDF417 raster (exact sample placements) ---------------------
        $this->ops[] = 'q 53.1 0 0 22.05 256.8 566.5 cm /FedExExpress Do Q';
        $this->ops[] = 'q 35.1 0 0 35.1 267.6 528 cm /ExpressE Do Q';
        $this->ops[] = 'q 205.8 0 0 64 37.56 532.04 cm /barcode0 Do Q';

        // --- rotated right-edge identifiers --------------------------------------
        $this->rotatedText('F1', 7, 314.76, 642.00, $this->routeString($s), 75);
        $this->rotatedText('F2', 5, 310.80, 529.00, $this->shipmentSerial($s), 75);

        // --- sender block (Helvetica 8, Tz 75) -----------------------------------
        $sx = 41.52;
        $this->text('F1', 8, $sx, 751.00, 'ORIGIN ID:' . $this->facilityCode($s) . ' ', 75);
        $this->text('F1', 8, 110.64, 751.00, (string) ($s->sender_phone ?: '(999) 999-9999'), 75);
        $this->text('F1', 8, $sx, 744.00, $this->clip($up($s->sender_name), self::SENDER_WRAP), 75);

        $company = (string) (($s->getAttribute('sender_company') ?? null) ?: $s->sender_name);
        $this->text('F1', 8, $sx, 736.00, $this->clip($up($company), self::SENDER_WRAP), 75);

        $senderLines = $this->wrap($up($s->sender_address), self::SENDER_WRAP);
        $this->text('F1', 8, $sx, 729.00, $senderLines[0] ?? '', 75);
        $this->text('F1', 8, $sx, 722.00, $senderLines[1] ?? '', 75);

        $senderCity = trim($up($s->sender_city) . ($s->sender_state ? ', ' . $up($s->sender_state) : '') . ' ' . $up($s->sender_postal));
        $this->text('F1', 8, $sx, 715.00, $this->clip($senderCity, self::SENDER_WRAP), 75);
        $senderCountry = $up($s->sender_country ?: 'US');
        $this->text('F1', 8, $sx, 708.00, $senderCountry === 'US' ? 'UNITED STATES US' : $this->clip($senderCountry . ' ' . $senderCountry, self::SENDER_WRAP), 75);

        // --- right-top block (Helvetica 8, budget 38 chars) ----------------------
        $rx = 202.08;
        $this->text('F1', 8, $rx, 751.00, $this->clip('SHIP DATE: ' . $shipDate, self::RIGHT_WRAP), 75);
        $this->text('F1', 8, $rx, 744.00, $this->clip('ACTWGT: ' . $weightLb . ' LB', self::RIGHT_WRAP), 75);
        $this->text('F1', 8, $rx, 736.00, $this->clip('CAD: ' . $this->cadNumber($s) . '/FAPI2208', self::RIGHT_WRAP), 75);
        $this->text('F1', 8, $rx, 715.00, 'BILL SENDER', 75);

        // --- TO block (Helvetica-Bold 13, budget 48 chars) -----------------------
        $this->text('F1', 8, 35.40, 697.00, 'TO', 75);
        $tx = 51.60;
        $nameLines = $this->wrap($up($s->recipient_name), self::TO_WRAP);
        $this->text('F2', 13, $tx, 694.00, $nameLines[0] ?? '', 75);
        // Attention slot (y=680) - no dedicated field on Shipment; empty like the sample.
        $this->text('F2', 13, $tx, 680.00, $nameLines[1] ?? '', 75);
        $toLines = $this->wrap($up($s->recipient_address), self::TO_WRAP);
        $this->text('F2', 13, $tx, 665.00, $toLines[0] ?? '', 75);
        $this->text('F2', 13, $tx, 650.00, $toLines[1] ?? '', 75);
        $toCity = trim($up($s->recipient_city) . ($s->recipient_state ? ' ' . $up($s->recipient_state) : '') . ' ' . $up($s->recipient_postal));
        $this->text('F2', 13, $tx, 634.00, $this->clip($toCity, self::TO_WRAP), 75);
        $this->text('F1', 8, 42.60, 626.00, (string) ($s->recipient_phone ?: '(999) 999-9999'), 75);

        // --- refs (Helvetica 7, fixed sample positions) --------------------------
        $this->text('F1', 7, 148.08, 626.00, 'REF: ' . substr($up($s->billing_ref_dept), 0, self::REF_WRAP), 75);
        $this->text('F1', 7, 43.68, 619.00, 'INV: ' . substr($up($s->billing_ref_invoice), 0, self::REF_WRAP), 75);
        $this->text('F1', 7, 43.68, 612.00, 'PO: ' . substr($up($s->billing_ref_po), 0, self::REF_WRAP), 75);
        $this->text('F1', 7, 184.08, 612.00, 'DEPT: ', 75);

        // --- Courier-Bold (Tz 100) service block, right aligned to x=319.20 ------
        $dateLine = ' ' . strtoupper($est->format('D')) . ' - ' . strtoupper($est->format('d M')) . ' '
            . $est->format('g:i') . strtoupper(substr($est->format('A'), 0, 1));
        $serviceLine = ' ' . $this->serviceLabelName($s->service->name ?? null);
        $resLine = str_repeat(' ', 13) . 'RES';

        $this->text('F6', 14, $this->serviceX(14, $dateLine), 483.00, $dateLine, 100);
        $this->text('F6', 14, $this->serviceX(14, $serviceLine), 468.00, $serviceLine, 100);
        $this->text('F6', 14, $this->serviceX(14, $resLine), 453.00, $resLine, 100);
        $this->text('F6', 16, 222.60, 438.00, 'GEDA ' . (string) $s->recipient_postal, 100);
        $this->text('F6', 12, 222.24, 414.00, ' ' . $up($s->recipient_state ?: 'US') . '-' . $up($s->recipient_country ?: 'US'), 100);
        $this->text('F6', 17, 274.80, 418.00, $this->sortCode($s), 100);

        // --- TRK# row ------------------------------------------------------------
        $this->text('F2', 8, 40.08, 467.00, 'TRK#', 75);
        $this->text('F2', 15, 67.44, 459.00, trim(implode(' ', str_split($this->tracking12($s), 4))), 75);
        $this->text('F1', 8, 42.24, 457.00, $this->scaCode($s), 75);

        // --- handling code + bottom barcode -------------------------------------
        $this->text('F2', 34, 40.08, 416.00, $this->handlingCode($s), 75);

        // --- multi-piece marker (only when this shipment has >1 piece) ----------
        $count = $pieceCount ?? $s->pieceCount();
        if ($count > 1 && $pieceIndex !== null) {
            $this->text('F2', 11, 43.68, 605.00, 'PKG ' . $pieceIndex . '/' . $count . '  Piece ' . $pieceIndex . ' of ' . $count, 75);
        }

        $this->ops[] = 'Q';

        return implode("\n", $this->ops);
    }

    /** x for a right-aligned Courier-Bold (Tz 100) service line. */
    private function serviceX(float $size, string $line): float
    {
        return self::SERVICE_RIGHT_X - self::COURIER_ADVANCE * $size * strlen($line);
    }

    public function receiptPdf(Shipment $s, ?\App\Models\PaymentCapture $payment = null): string
    {
        $s->loadMissing('service');
        $this->ops = [];
        // Purple top band + FedEx wordmark (kept on its own bold-oblique face).
        $this->fillRect(0, 736, 612, 56, '0.302 0.078 0.549 rg');
        $this->ops[] = '1 1 1 rg';
        $this->text('F4', 30, 36, 754, 'FedEx', 100);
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
        if ($s->cod_amount) {
            $rows[] = ['COD due on delivery', '$' . number_format((float) $s->cod_amount, 2)];
        }

        $y = 648;
        foreach ($rows as [$k, $v]) {
            $this->text('F2', 11, 36, $y, $k . ':', 100);
            $lines = $this->wrap((string) $v, 62);
            $vy = $y;
            foreach ($lines as $l) {
                $this->text('F1', 11, 180, $vy, $l, 100);
                $vy -= 15;
            }
            $y = min($y - 22, $vy - 4);
        }
        $this->rule(36, $y - 2, 540);
        $this->text('F1', 10, 36, $y - 24, 'Track your shipment any time in your FedEx account.', 100);
        $this->text('F1', 10, 36, $y - 40, 'Questions? Contact Customer Support and quote tracking number ' . $s->tracking_number . '.', 100);
        $this->code128Fit((string) $s->tracking_number, 36, $y - 64, 340, 46);
        $this->text('F2', 12, 36, $y - 126, $s->tracking_number, 100);

        return $this->buildPdf(implode("\n", $this->ops));
    }

    /**
     * One-page "Tracking Summary" sheet: header, tracking number + Code 128
     * text, service/status/route/recipient, the full event timeline and the
     * printable label/receipt references.
     *
     * The page is US Letter like the label/receipt and is intentionally kept to
     * a single page: when a shipment has more events than fit, the newest events
     * are printed and the remainder is summarised as a count.
     */
    public function trackingSummaryPdf(Shipment $s): string
    {
        $s->loadMissing(['service', 'events']);
        $this->ops = [];

        // --- purple header band (same wordmark treatment as the receipt) ------
        $this->fillRect(0, 736, 612, 56, '0.302 0.078 0.549 rg');
        $this->ops[] = '1 1 1 rg';
        $this->text('F4', 30, 36, 754, 'FedEx', 100);
        $this->text('F2', 11, 150, 752, 'Express', 100);
        $this->text('F1', 12, 430, 752, 'Tracking Summary', 100);
        $this->ops[] = '0 0 0 rg';
        $this->text('F1', 8, 36, 730, 'Generated ' . now()->format('M j, Y g:i A') . ' · one-page shipment history', 100);

        // --- tracking number + barcode ---------------------------------------
        $tracking = (string) $s->tracking_number;
        $this->text('F1', 9, 36, 706, 'TRACKING NUMBER', 100);
        $this->text('F2', 18, 36, 684, $tracking !== '' ? $tracking : '—', 100);
        $this->code128Fit($tracking !== '' ? $tracking : '0', 36, 668, 400, 44);
        $this->text('F6', 12, 36, 612, $tracking, 100);

        // --- key facts (full width, one row per fact) ------------------------
        $recipient = trim(
            (string) $s->recipient_name
            . ' — ' . trim((string) $s->recipient_address . ', ' . (string) $s->recipient_city . ' ' . (string) $s->recipient_state . ' ' . (string) $s->recipient_postal)
            . ' ' . strtoupper((string) ($s->recipient_country ?: 'US'))
        );
        $sender = trim(
            (string) $s->sender_name
            . ' — ' . trim((string) $s->sender_city . ' ' . (string) $s->sender_state . ' ' . (string) $s->sender_postal)
            . ' ' . strtoupper((string) ($s->sender_country ?: 'US'))
        );
        $dims = array_filter([$s->length_cm, $s->width_cm, $s->height_cm], fn ($v) => $v !== null && $v !== '');
        $package = ($s->weight_kg !== null ? $s->weight_kg . ' kg (' . number_format(((float) $s->weight_kg) * 2.20462, 2) . ' lb)' : '—')
            . ' · ' . ($s->packages ?: 1) . ' package(s)'
            . ($dims !== [] ? ' · ' . implode(' × ', $dims) . ' cm' : '');
        $customer = $s->isGuest()
            ? 'Guest' . (($s->guest_email ?: $s->sender_email) ? ' (' . ($s->guest_email ?: $s->sender_email) . ')' : '')
            : trim((string) ($s->user?->name ?? 'Account') . ' (' . (string) ($s->user?->email ?? '—') . ')');

        $rows = [
            ['Service', (string) (($s->service->name ?? '—') . ' · ' . ($s->statusLabel() ?? ''))],
            ['Route', $s->routeSummary() . ' · est. delivery ' . ($s->estimated_delivery_at?->format('M j, Y') ?? '—')],
            ['Recipient', $recipient !== '' ? $recipient : '—'],
            ['Sender', $sender !== '' ? $sender : '—'],
            ['Package', $package],
            ['Declared value', ($s->declared_value !== null ? '$' . number_format((float) $s->declared_value, 2) : '—')
                . ' · contents: ' . trim((string) ($s->contents_detail ?: $s->contents_type ?: 'not specified'))],
            ['Customer', $customer . ' · ship date ' . ($s->created_at?->format('M j, Y g:i A') ?? '—')],
        ];

        $y = 592;
        foreach ($rows as [$label, $value]) {
            $this->text('F2', 9, 36, $y, $label . ':', 100);
            $this->text('F1', 9, 120, $y, $this->clip($value, 96), 100);
            $y -= 15;
        }

        // --- event timeline ---------------------------------------------------
        $y -= 8;
        $this->rule(36, $y, 540);
        $y -= 16;
        $this->text('F2', 12, 36, $y, 'Shipment history (newest first)', 100);
        $y -= 18;

        // Column x positions + widths (points).
        $cols = [
            ['x' => 36, 'w' => 92],   // type
            ['x' => 132, 'w' => 84],  // date
            ['x' => 220, 'w' => 118], // location
            ['x' => 342, 'w' => 234], // remark
        ];
        $this->text('F2', 8, $cols[0]['x'], $y, 'TYPE', 100);
        $this->text('F2', 8, $cols[1]['x'], $y, 'DATE', 100);
        $this->text('F2', 8, $cols[2]['x'], $y, 'LOCATION', 100);
        $this->text('F2', 8, $cols[3]['x'], $y, 'REMARK', 100);
        $y -= 4;
        $this->rule(36, $y, 540);
        $y -= 12;

        $events = $s->events;
        $omitted = 0;
        if ($events->isEmpty()) {
            $this->text('F1', 9, 36, $y, 'No tracking events recorded yet.', 100);
        } else {
            $ordered = array_reverse($events->all());
            foreach ($ordered as $i => $event) {
                $remark = trim((string) $event->remark_visible);
                $location = trim($event->locationLabel());
                $typeLines = $this->wrap($event->typeLabel(), 20);
                $locLines = $this->wrap($location, 25);
                $remarkLines = $this->wrap($remark, 44);
                $height = 4 + 10 * max(1, count($typeLines), count($locLines), count($remarkLines));
                if ($y - $height < 78) {
                    $omitted = count($ordered) - $i;
                    break;
                }
                $this->text('F1', 8, $cols[0]['x'], $y, $typeLines[0] ?? '', 100);
                $this->text('F1', 8, $cols[1]['x'], $y, $event->event_at?->format('Y-m-d H:i') ?? '—', 100);
                $this->text('F1', 8, $cols[2]['x'], $y, $locLines[0] ?? '', 100);
                $this->text('F1', 8, $cols[3]['x'], $y, $remarkLines[0] ?? '', 100);
                $line = 1;
                // Continuation lines for wrapped type/location/remark.
                for ($line = 1; $line < max(1, count($typeLines), count($locLines), count($remarkLines)); $line++) {
                    if (isset($typeLines[$line])) {
                        $this->text('F1', 8, $cols[0]['x'], $y - 10 * $line, $typeLines[$line], 100);
                    }
                    if (isset($locLines[$line])) {
                        $this->text('F1', 8, $cols[2]['x'], $y - 10 * $line, $locLines[$line], 100);
                    }
                    if (isset($remarkLines[$line])) {
                        $this->text('F1', 8, $cols[3]['x'], $y - 10 * $line, $remarkLines[$line], 100);
                    }
                }
                $y -= $height;
            }
            if ($omitted > 0) {
                $this->text('F1', 8, 36, $y, '… ' . $omitted . ' earlier event(s) not shown — see the portal tracking page.', 100);
            }
        }

        // --- printable label / receipt reference (fixed footer) --------------
        $this->rule(36, 70, 540);
        $this->text('F2', 8, 36, 58, 'Printable documents for this shipment:', 100);
        $this->text('F1', 8, 36, 46, 'Label: FedEx-Label-' . $tracking . '.pdf  ·  Receipt: FedEx-Receipt-' . $tracking . '.pdf  ·  Summary: FedEx-Tracking-Summary-' . $tracking . '.pdf', 100);
        $downloads = $s->getKey()
            ? 'Download: ' . url('/portal/shipments/' . $s->getKey() . '/label.pdf') . '  ·  ' . url('/portal/shipments/' . $s->getKey() . '/receipt.pdf')
            : 'Download: available from the admin shipment page (label + receipt).';
        $this->text('F1', 7, 36, 32, $downloads, 100);

        return $this->buildPdf(implode("\n", $this->ops));
    }

    /**
     * Exact FedEx Express logo bitmaps (DeviceGray, extracted from the sample label PDF)
     * plus the generated PDF417 2-D raster.
     */
    private function labelImages(Shipment $s): array
    {
        $base = resource_path('fedex-label-assets');
        $images = [];
        foreach (['FedExExpress' => ['fedex-express.bin', 118, 49], 'ExpressE' => ['express-e.bin', 54, 54]] as $name => [$file, $w, $h]) {
            $path = $base . '/' . $file;
            if (is_file($path)) {
                $images[$name] = ['data' => (string) file_get_contents($path), 'width' => $w, 'height' => $h];
            }
        }
        $images['barcode0'] = [
            'data' => Pdf417::render($this->labelPayload($s)),
            'width' => Pdf417::IMAGE_WIDTH,
            'height' => Pdf417::IMAGE_HEIGHT,
        ];

        return $images;
    }

    /** Multi-page variant of buildPdf(): one page per content string, shared fonts/images. */
    private function buildPdfPages(array $contentsList, array $images = []): string
    {
        $n = max(1, count($contentsList));
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $pageIds = [];
        for ($i = 0; $i < $n; $i++) {
            $pageIds[] = (3 + $i) . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageIds) . '] /Count ' . $n . ' >>';

        $fontBase = 3 + $n; // F1..F4
        $contentBase = $fontBase + 4;
        $nextId = $contentBase + $n;
        $xobj = '';
        $imgIds = [];
        foreach ($images as $name => $img) {
            $imgIds[$name] = $nextId;
            $xobj .= " /{$name} {$nextId} 0 R";
            $nextId++;
        }
        $resources = '<< /Font << /F1 ' . $fontBase . ' 0 R /F2 ' . ($fontBase + 1) . ' 0 R /F6 ' . ($fontBase + 2) . ' 0 R /F4 ' . ($fontBase + 3) . ' 0 R >> '
            . "/XObject <<{$xobj} >> /ProcSet [/PDF /Text /ImageC] >>";
        for ($i = 0; $i < $n; $i++) {
            $objects[3 + $i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources ' . $resources . ' /Contents ' . ($contentBase + $i) . ' 0 R >>';
        }
        $objects[$fontBase] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /MacRomanEncoding >>';
        $objects[$fontBase + 1] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /MacRomanEncoding >>';
        $objects[$fontBase + 2] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /MacRomanEncoding >>';
        $objects[$fontBase + 3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-BoldOblique /Encoding /MacRomanEncoding >>';
        foreach ($contentsList as $i => $content) {
            $stream = gzcompress($content, 9);
            $objects[$contentBase + $i] = '<< /Length ' . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream";
        }
        foreach ($images as $name => $img) {
            $data = gzcompress($img['data'], 9);
            $objects[$imgIds[$name]] = '<< /Type /XObject /Subtype /Image /Width ' . $img['width']
                . ' /Height ' . $img['height'] . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Length '
                . strlen($data) . " /Filter /FlateDecode >>\nstream\n" . $data . "\nendstream";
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
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }

    private function buildPdf(string $content, array $images = []): string
    {
        $stream = gzcompress($content, 9);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $xobj = '';
        $nextId = 9; // 4..7 fonts, 8 content stream
        $imgIds = [];
        foreach ($images as $name => $img) {
            $imgIds[$name] = $nextId;
            $xobj .= " /{$name} {$nextId} 0 R";
            $nextId++;
        }
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] '
            . '/Resources << /Font << /F1 4 0 R /F2 5 0 R /F6 6 0 R /F4 7 0 R >> '
            . "/XObject <<{$xobj} >> /ProcSet [/PDF /Text /ImageC] >> /Contents 8 0 R >>";
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /MacRomanEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /MacRomanEncoding >>';
        $objects[6] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /MacRomanEncoding >>';
        $objects[7] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-BoldOblique /Encoding /MacRomanEncoding >>';
        $objects[8] = '<< /Length ' . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream";
        foreach ($images as $name => $img) {
            $data = gzcompress($img['data'], 9);
            $objects[$imgIds[$name]] = '<< /Type /XObject /Subtype /Image /Width ' . $img['width']
                . ' /Height ' . $img['height'] . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Length '
                . strlen($data) . " /Filter /FlateDecode >>\nstream\n" . $data . "\nendstream";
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
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }
}
