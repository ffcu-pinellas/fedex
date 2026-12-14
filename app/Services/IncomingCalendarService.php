<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Server-rendered month calendar for the user's incoming packages + vacation
 * hold (C13). Pure read model: it never writes, and the same data powers the
 * hold reminder banner and the pickup-location/hours panel.
 */
class IncomingCalendarService
{
    public function __construct(private DeliveryChangeService $delivery) {}

    /**
     * @param  Collection<int,Shipment>  $shipments  all incoming shipments for the user (with holdLocation)
     * @param  string|null  $month  YYYY-MM (defaults to the current month)
     * @return array<string,mixed>
     */
    public function build(User $user, Collection $shipments, ?string $month = null): array
    {
        $today = Carbon::today();
        $monthStart = $this->monthStart($month);
        $holdDays = $this->delivery->holdDays();

        $vacStart = $user->vacation_start?->copy()->startOfDay();
        $vacEnd = $user->vacation_end?->copy()->startOfDay();
        if ($vacStart && $vacEnd && $vacEnd->lt($vacStart)) {
            [$vacStart, $vacEnd] = [$vacEnd, $vacStart];
        }
        $hasHold = (bool) ($vacStart && $vacEnd);
        $collectBy = $vacEnd?->copy()->addDays($holdDays);

        // Expected-delivery events keyed by Y-m-d.
        $events = [];
        $unscheduled = collect();
        $holdLocations = collect();
        foreach ($shipments as $s) {
            $date = $s->status === 'delivered'
                ? ($s->delivered_at ?: $s->estimated_delivery_at)?->copy()->startOfDay()
                : $s->estimated_delivery_at?->copy()->startOfDay();

            if ($s->holdLocation) {
                $holdLocations->push($s->holdLocation);
            }
            if (! $date) {
                $unscheduled->push($s);
                continue;
            }
            $onHold = $s->status === 'on_hold' || (bool) $s->hold_location_id;
            $events[$date->toDateString()][] = [
                'id' => $s->id,
                'tracking' => $s->tracking_number,
                'short' => substr((string) $s->tracking_number, -4),
                'status' => $s->status,
                'status_label' => $s->statusLabel(),
                'status_color' => $s->statusColor(),
                'on_hold' => $onHold,
                'hold_location' => $s->holdLocation?->name,
                'hold_hours' => $s->holdLocation?->hours,
                'is_delivered' => $s->status === 'delivered',
                'date' => $date,
            ];
        }
        $holdLocations = $holdLocations->unique('id')->values();

        // Month grid, Sunday-first, only the weeks that overlap the month.
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $monthStart->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
        $weeks = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $d = $cursor->copy();
                $key = $d->toDateString();
                $inHold = $hasHold && $d->gte($vacStart) && $d->lte($vacEnd);
                $week[] = [
                    'date' => $d,
                    'key' => $key,
                    'in_month' => $d->month === $monthStart->month && $d->year === $monthStart->year,
                    'is_today' => $d->isSameDay($today),
                    'is_past' => $d->lt($today),
                    'in_hold' => $inHold,
                    'hold_starts' => $hasHold && $d->isSameDay($vacStart),
                    'hold_ends' => $hasHold && $d->isSameDay($vacEnd),
                    'deliveries' => $events[$key] ?? [],
                ];
                $cursor->addDay();
            }
            $weeks[] = $week;
        }

        $banner = $this->banner($today, $vacStart, $vacEnd, $collectBy, $holdDays, $hasHold);

        return [
            'month' => $monthStart,
            'prev' => $monthStart->copy()->subMonth()->format('Y-m'),
            'next' => $monthStart->copy()->addMonth()->format('Y-m'),
            'is_current' => $monthStart->isSameMonth($today),
            'weeks' => $weeks,
            'weekdays' => __('delivery.calendar.weekdays'),
            'has_hold' => $hasHold,
            'hold_start' => $vacStart,
            'hold_end' => $vacEnd,
            'collect_by' => $collectBy,
            'hold_days' => $holdDays,
            'banner' => $banner,
            'shipments' => $shipments,
            'unscheduled' => $unscheduled,
            'hold_locations' => $holdLocations,
            'hold_instructions' => $this->delivery->holdInstructions(),
            'delivery_count' => array_sum(array_map('count', $events)),
        ];
    }

    /**
     * Reminder banner: hold starts in N days / ends in Y days / collect by date.
     *
     * @return array{state:string,title:string,lines:string[],starts_in_days:?int,ends_in_days:?int}
     */
    private function banner(Carbon $today, ?Carbon $start, ?Carbon $end, ?Carbon $collectBy, int $holdDays, bool $hasHold): array
    {
        if (! $hasHold || ! $start || ! $end) {
            return [
                'state' => 'none',
                'title' => __('delivery.calendar.banner.none_title'),
                'lines' => [__('delivery.calendar.banner.none_line')],
                'starts_in_days' => null,
                'ends_in_days' => null,
            ];
        }

        $collectText = $collectBy?->format('M j, Y');

        if ($today->lt($start)) {
            $startsIn = max(0, (int) $today->diffInDays($start, false));
            $endsIn = max(0, (int) $today->diffInDays($end, false));

            return [
                'state' => 'upcoming',
                'title' => __('delivery.calendar.banner.upcoming_title', ['days' => $startsIn]),
                'lines' => [
                    __('delivery.calendar.banner.upcoming_line', [
                        'days' => $startsIn,
                        'start' => $start->format('M j, Y'),
                        'end' => $end->format('M j, Y'),
                    ]),
                    __('delivery.calendar.banner.collect_line', ['date' => $collectText, 'days' => $holdDays]),
                ],
                'starts_in_days' => $startsIn,
                'ends_in_days' => $endsIn,
            ];
        }

        if ($today->lte($end)) {
            $endsIn = max(0, (int) $today->diffInDays($end, false));

            return [
                'state' => 'active',
                'title' => __('delivery.calendar.banner.active_title', ['days' => $endsIn]),
                'lines' => [
                    __('delivery.calendar.banner.active_line', ['days' => $endsIn, 'end' => $end->format('M j, Y')]),
                    __('delivery.calendar.banner.collect_line', ['date' => $collectText, 'days' => $holdDays]),
                ],
                'starts_in_days' => 0,
                'ends_in_days' => $endsIn,
            ];
        }

        $endedAgo = max(0, (int) $end->diffInDays($today, false));
        $collectPassed = $collectBy && $today->gt($collectBy);

        return [
            'state' => 'ended',
            'title' => __('delivery.calendar.banner.ended_title'),
            'lines' => [
                __('delivery.calendar.banner.ended_line', ['date' => $end->format('M j, Y'), 'days' => $endedAgo]),
                $collectPassed
                    ? __('delivery.calendar.banner.collect_expired_line', ['date' => $collectText])
                    : __('delivery.calendar.banner.collect_line', ['date' => $collectText, 'days' => $holdDays]),
            ],
            'starts_in_days' => null,
            'ends_in_days' => -$endedAgo,
        ];
    }

    private function monthStart(?string $month): Carbon
    {
        if (is_string($month) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m)) {
            return Carbon::create((int) $m[1], (int) $m[2], 1)->startOfDay();
        }

        return Carbon::today()->startOfMonth();
    }
}
