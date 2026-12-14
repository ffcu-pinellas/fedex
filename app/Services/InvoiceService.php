<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\PaymentCapture;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * C4 — invoice generation and monthly statements.
 *
 * One invoice per shipment. Line items are derived from the shipment fields
 * that made up the rate the customer actually paid:
 *   - service base rate (residual after insurance + fuel)
 *   - fuel surcharge (settings.fuel_surcharge_pct, default 0 — only shown if > 0)
 *   - declared value / insurance premium (ShipmentService::insurancePremium)
 *   - COD (informational $0 line — the amount is collected from the recipient,
 *     it is not part of the shipment rate)
 * The sum of the lines always equals `shipments.rate_amount` (0 when null).
 */
class InvoiceService
{
    /** Capture statuses that mean the money was collected. */
    public const PAID_CAPTURE_STATUSES = ['charged', 'captured', 'approved'];

    public const DEFAULT_DUE_DAYS = 14;

    // ------------------------------------------------------------------ generation

    /**
     * Lazily create (or return) the invoice for a shipment.
     */
    public static function ensureForShipment(Shipment $shipment): Invoice
    {
        $existing = Invoice::where('shipment_id', $shipment->id)->first();
        if ($existing) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($shipment) {
                $existing = Invoice::where('shipment_id', $shipment->id)->lockForUpdate()->first();
                if ($existing) {
                    return $existing;
                }

                $lines = self::buildLineItems($shipment);
                $subtotal = round(array_sum(array_column($lines, 'amount')), 2);
                $subtotal = max(0.0, $subtotal);
                $capture = self::settlingCaptureForShipmentId($shipment->id);
                $created = $shipment->created_at ? $shipment->created_at->copy() : now();

                $invoice = Invoice::create([
                    'shipment_id' => $shipment->id,
                    'user_id' => $shipment->user_id,
                    'guest_email' => $shipment->user_id ? null : ($shipment->guest_email ?: $shipment->sender_email),
                    'number' => 'TMP-' . Str::uuid(),
                    'status' => $capture ? Invoice::STATUS_PAID : Invoice::STATUS_UNPAID,
                    'subtotal' => $subtotal,
                    'fees' => 0,
                    'total' => $subtotal,
                    'currency' => 'USD',
                    'due_date' => $created->copy()->addDays(self::DEFAULT_DUE_DAYS)->toDateString(),
                    'paid_at' => $capture ? ($capture->processed_at ?: $capture->created_at) : null,
                    'payment_capture_id' => $capture?->id,
                    'notes' => null,
                ]);

                foreach ($lines as $line) {
                    $invoice->items()->create($line);
                }

                $invoice->update(['number' => self::numberFor($invoice)]);

                return $invoice->fresh(['items', 'shipment', 'user', 'paymentCapture']);
            });
        } catch (QueryException $e) {
            // Concurrent request won the unique shipment_id race — return its invoice.
            $existing = Invoice::where('shipment_id', $shipment->id)->first();
            if ($existing) {
                return $existing;
            }
            throw $e;
        }
    }

    /**
     * Line items whose sum is exactly the shipment rate.
     *
     * @return array<int, array{description: string, qty: float|int, unit_amount: float, amount: float}>
     */
    public static function buildLineItems(Shipment $shipment): array
    {
        $rate = round((float) ($shipment->rate_amount ?? 0), 2);
        if ($rate < 0) {
            $rate = 0.0;
        }

        // Insurance premium already included in rate_amount by ShipmentService.
        $insurance = 0.0;
        $coverage = round((float) ($shipment->insurance_amount ?? 0), 2);
        if ($coverage > 0 && $rate > 0) {
            $insurance = round(ShipmentService::insurancePremium($coverage), 2);
            $insurance = max(0.0, min($insurance, $rate));
        }

        // Fuel surcharge (percentage) is carved out of the post-insurance net so
        // the invoice total stays identical to what the customer paid.
        $net = round($rate - $insurance, 2);
        $fuelPct = (float) (Setting::getValue('fuel_surcharge_pct', '0') ?: 0);
        $fuel = 0.0;
        if ($fuelPct > 0 && $net > 0) {
            $fuel = round($net - ($net / (1 + ($fuelPct / 100))), 2);
            if ($fuel < 0) {
                $fuel = 0.0;
            }
        }
        $base = round($net - $fuel, 2);
        if ($base < 0) {
            $base = 0.0;
        }

        $serviceName = $shipment->service?->name ?: 'Shipping service';
        $items = [[
            'description' => $serviceName . ' — base rate',
            'qty' => 1,
            'unit_amount' => $base,
            'amount' => $base,
        ]];

        if ($fuel > 0) {
            $pctLabel = rtrim(rtrim(number_format($fuelPct, 2, '.', ''), '0'), '.');
            $items[] = [
                'description' => 'Fuel surcharge (' . $pctLabel . '%)',
                'qty' => 1,
                'unit_amount' => $fuel,
                'amount' => $fuel,
            ];
        }

        if ($insurance > 0) {
            $items[] = [
                'description' => 'Declared value protection / insurance (coverage $' . number_format($coverage, 2) . ')',
                'qty' => 1,
                'unit_amount' => $insurance,
                'amount' => $insurance,
            ];
        }

        $cod = round((float) ($shipment->cod_amount ?? 0), 2);
        if ($cod > 0) {
            // COD is collected from the recipient on delivery; it is shown for
            // transparency but is NOT added to the invoice total.
            $items[] = [
                'description' => 'Cash on Delivery (COD) $' . number_format($cod, 2) . ' — collected from recipient, not included in total',
                'qty' => 1,
                'unit_amount' => 0,
                'amount' => 0,
            ];
        }

        return $items;
    }

    private static function numberFor(Invoice $invoice): string
    {
        $year = ($invoice->created_at ?: now())->format('Y');

        return 'INV-' . $year . '-' . str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT);
    }

    // ------------------------------------------------------------------ capture sync

    /** @return string[] */
    public static function paidCaptureStatuses(): array
    {
        return self::PAID_CAPTURE_STATUSES;
    }

    public static function settlingCaptureForShipmentId(?int $shipmentId): ?PaymentCapture
    {
        if (! $shipmentId) {
            return null;
        }

        return PaymentCapture::where('shipment_id', $shipmentId)
            ->whereIn('status', self::PAID_CAPTURE_STATUSES)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * If a charged/approved capture exists for the invoice's shipment and the
     * invoice is still unpaid, settle it (e.g. ops marked the capture charged
     * in Admin → Payments after the invoice was generated).
     */
    public static function syncInvoice(Invoice $invoice): Invoice
    {
        if (! $invoice->isUnpaid()) {
            return $invoice;
        }

        $capture = self::settlingCaptureForShipmentId($invoice->shipment_id);
        if ($capture) {
            $invoice->markPaid($capture, null, 'capture_sync');
            $invoice->setRelation('paymentCapture', $capture);
        }

        return $invoice;
    }

    public static function syncForUser(User $user): void
    {
        Invoice::where('user_id', $user->id)->unpaid()->whereNotNull('shipment_id')
            ->orderBy('id')->get()->each(fn (Invoice $i) => self::syncInvoice($i));
    }

    public static function syncForGuestEmail(string $email): void
    {
        Invoice::whereNull('user_id')->where('guest_email', $email)->unpaid()->whereNotNull('shipment_id')
            ->orderBy('id')->get()->each(fn (Invoice $i) => self::syncInvoice($i));
    }

    public static function syncAllUnpaid(int $limit = 500): void
    {
        Invoice::unpaid()->whereNotNull('shipment_id')->orderBy('id')->limit($limit)->get()
            ->each(fn (Invoice $i) => self::syncInvoice($i));
    }

    /**
     * Lazily generate invoices for all of a customer's shipments that do not
     * have one yet (called when the customer opens /portal/billing).
     *
     * @return int number of invoices created
     */
    public static function ensureForUser(User $user): int
    {
        $created = 0;

        Shipment::where('user_id', $user->id)
            ->whereNotIn('id', Invoice::whereNotNull('shipment_id')->select('shipment_id'))
            ->orderBy('id')
            ->chunkById(100, function (Collection $shipments) use (&$created) {
                foreach ($shipments as $shipment) {
                    self::ensureForShipment($shipment);
                    $created++;
                }
            });

        return $created;
    }

    // ------------------------------------------------------------------ bulk generate

    public static function missingShipmentsQuery()
    {
        return Shipment::whereNotIn('id', Invoice::whereNotNull('shipment_id')->select('shipment_id'));
    }

    public static function missingCount(): int
    {
        return self::missingShipmentsQuery()->count();
    }

    /**
     * Create invoices for every shipment that does not have one yet.
     *
     * @return int number of invoices created
     */
    public static function generateMissing(): int
    {
        $created = 0;

        self::missingShipmentsQuery()->orderBy('id')->chunkById(100, function (Collection $shipments) use (&$created) {
            foreach ($shipments as $shipment) {
                $before = Invoice::where('shipment_id', $shipment->id)->exists();
                if (! $before) {
                    self::ensureForShipment($shipment);
                    $created++;
                }
            }
        });

        return $created;
    }

    // ------------------------------------------------------------------ months & statements

    /**
     * @return array{0: Carbon, 1: Carbon}|null [start, end] or null for a bad month
     */
    public static function monthRange(string $month): ?array
    {
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m)) {
            return null;
        }

        try {
            $start = Carbon::create((int) $m[1], (int) $m[2], 1)->startOfMonth();
        } catch (\Throwable) {
            return null;
        }

        return [$start, $start->copy()->endOfMonth()];
    }

    public static function monthLabel(string $month): string
    {
        $range = self::monthRange($month);

        return $range ? $range[0]->format('F Y') : $month;
    }

    /**
     * Select options for month pickers: current month first, then up to $months-1 prior.
     *
     * @return array<string, string> YYYY-MM => "December 2026"
     */
    public static function monthOptions(int $months = 12): array
    {
        $out = [];
        $cursor = now()->startOfMonth();
        for ($i = 0; $i < max(1, $months); $i++) {
            $out[$cursor->format('Y-m')] = $cursor->format('F Y');
            $cursor = $cursor->copy()->subMonth();
        }

        $current = now()->format('Y-m');
        if (($out[$current] ?? null) !== null) {
            $out = [$current => $out[$current]] + $out;
        }

        return $out;
    }

    private static function ensureForOwnerMonth(?int $userId, string $month): void
    {
        $range = self::monthRange($month);
        if (! $range) {
            return;
        }
        [$start, $end] = $range;

        $query = Shipment::whereBetween('created_at', [$start, $end]);
        if ($userId !== null) {
            $query->where('user_id', $userId);
        } else {
            $query->whereNull('user_id');
        }

        $query->orderBy('id')->chunkById(100, function (Collection $shipments) {
            foreach ($shipments as $shipment) {
                self::ensureForShipment($shipment);
            }
        });
    }

    public static function ensureForUserMonth(User $user, string $month): void
    {
        self::ensureForOwnerMonth($user->id, $month);
    }

    public static function ensureForGuestMonth(string $email, string $month): void
    {
        $range = self::monthRange($month);
        if (! $range) {
            return;
        }
        [$start, $end] = $range;

        Shipment::whereNull('user_id')
            ->whereBetween('created_at', [$start, $end])
            ->where(function ($q) use ($email) {
                $q->where('guest_email', $email)
                    ->orWhere(fn ($q2) => $q2->whereNull('guest_email')->where('sender_email', $email));
            })
            ->orderBy('id')
            ->chunkById(100, function (Collection $shipments) {
                foreach ($shipments as $shipment) {
                    self::ensureForShipment($shipment);
                }
            });
    }

    /**
     * Invoices belonging to a statement month. The month is derived from the
     * shipment date (what the statement covers); invoice-only rows fall back to
     * the invoice creation date.
     */
    private static function statementInvoices(string $month, ?int $userId, ?string $guestEmail): Collection
    {
        $range = self::monthRange($month);
        if (! $range) {
            return collect();
        }
        [$start, $end] = $range;

        return Invoice::with(['shipment', 'paymentCapture', 'items'])
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->when($guestEmail !== null, fn ($q) => $q->whereNull('user_id')->where('guest_email', $guestEmail))
            ->where(function ($q) use ($start, $end) {
                $q->whereHas('shipment', fn ($s) => $s->whereBetween('created_at', [$start, $end]))
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->whereNull('shipment_id')->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    private static function statementPayload(Collection $invoices, string $month): array
    {
        $sync = function (Collection $rows) {
            foreach ($rows as $invoice) {
                self::syncInvoice($invoice);
            }
        };
        $sync($invoices);

        $paid = $invoices->filter(fn (Invoice $i) => $i->isPaid())->values();
        $unpaid = $invoices->filter(fn (Invoice $i) => $i->isUnpaid())->values();
        $void = $invoices->filter(fn (Invoice $i) => $i->isVoid())->values();

        $sum = fn (Collection $rows) => round($rows->sum(fn (Invoice $i) => (float) $i->total), 2);

        return [
            'month' => $month,
            'label' => self::monthLabel($month),
            'invoices' => $invoices,
            'paidInvoices' => $paid,
            'unpaidInvoices' => $unpaid,
            'voidInvoices' => $void,
            'totals' => [
                'total' => $sum($invoices),
                'paid' => $sum($paid),
                'unpaid' => $sum($unpaid),
                'void' => $sum($void),
                'count' => $invoices->count(),
                'paid_count' => $paid->count(),
                'unpaid_count' => $unpaid->count(),
                'void_count' => $void->count(),
            ],
        ];
    }

    public static function statementForUser(User $user, string $month): array
    {
        self::ensureForUserMonth($user, $month);
        $invoices = self::statementInvoices($month, $user->id, null);

        return self::statementPayload($invoices, $month) + [
            'user' => $user,
            'guest_email' => null,
            'customer_key' => 'user:' . $user->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
        ];
    }

    public static function statementForGuestEmail(string $email, string $month): array
    {
        self::ensureForGuestMonth($email, $month);
        $invoices = self::statementInvoices($month, null, $email);

        return self::statementPayload($invoices, $month) + [
            'user' => null,
            'guest_email' => $email,
            'customer_key' => 'guest:' . $email,
            'customer_name' => 'Guest customer',
            'customer_email' => $email,
        ];
    }

    /**
     * Resolve an admin statement selection key (`user:{id}` or `guest:{email}`).
     */
    public static function statementForCustomerKey(string $key, string $month): ?array
    {
        if (str_starts_with($key, 'user:')) {
            $user = User::find((int) substr($key, 5));

            return $user ? self::statementForUser($user, $month) : null;
        }
        if (str_starts_with($key, 'guest:')) {
            $email = trim(substr($key, 6));

            return $email !== '' ? self::statementForGuestEmail($email, $month) : null;
        }

        return null;
    }

    /**
     * Customer choices for the admin statement picker.
     *
     * @return array<string, string> key => label
     */
    public static function statementCustomerOptions(): array
    {
        $options = [];

        $userIds = Invoice::whereNotNull('user_id')->distinct()->pluck('user_id')
            ->merge(Shipment::whereNotNull('user_id')->distinct()->pluck('user_id'))
            ->filter()
            ->unique()
            ->values();

        foreach (User::whereIn('id', $userIds)->orderBy('name')->get() as $user) {
            $options['user:' . $user->id] = $user->name . ' — ' . $user->email;
        }

        $guestEmails = Invoice::whereNull('user_id')->whereNotNull('guest_email')->distinct()->pluck('guest_email')
            ->merge(Shipment::whereNull('user_id')->whereNotNull('guest_email')->distinct()->pluck('guest_email'))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        foreach ($guestEmails as $email) {
            $options['guest:' . $email] = 'Guest — ' . $email;
        }

        return $options;
    }
}
