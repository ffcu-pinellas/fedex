<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\SearchLog;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\TrackingNumber;
use App\Models\TrackingSubscription;
use App\Services\MailerService;
use App\Services\MirrorLocalizer;
use App\Services\NotifyService;
use App\Services\TrackingNumberService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\Request;

class PublicController extends Controller
{
    public static function lookup(string $number): ?Shipment
    {
        if (! Setting::getValue('public_tracking_enabled', '1')) {
            return null;
        }
        $normalized = TrackingNumberService::normalize($number);
        $tn = TrackingNumber::where('number', $normalized)->first();
        if ($tn && in_array($tn->status, ['invalid', 'void'], true)) {
            return null;
        }
        return Shipment::with(['service', 'events' => fn ($q) => $q->orderBy('event_at')])
            ->where('tracking_number', $normalized)
            ->first();
    }

    /**
     * Batch equivalent of self::lookup() for multi-number tracking (up to 30).
     * Same rules: public tracking toggle, invalid/void tracking numbers hidden,
     * shipment with service + events ordered by event_at. A handful of batched
     * queries instead of 2-3 remote DB round-trips per number keeps a full
     * 30-number landing search inside PHP's execution limit.
     *
     * @param  list<string>  $numbers  normalized tracking numbers
     * @return array<string, Shipment|null>
     */
    private static function lookupMany(array $numbers): array
    {
        $out = array_fill_keys($numbers, null);
        if ($numbers === [] || ! Setting::getValue('public_tracking_enabled', '1')) {
            return $out;
        }

        $invalid = TrackingNumber::whereIn('number', $numbers)
            ->whereIn('status', ['invalid', 'void'])
            ->pluck('number')
            ->all();
        $wanted = array_values(array_diff($numbers, $invalid));
        if ($wanted === []) {
            return $out;
        }

        $shipments = Shipment::with(['service', 'events' => fn ($q) => $q->orderBy('event_at')])
            ->whereIn('tracking_number', $wanted)
            ->get()
            ->keyBy('tracking_number');

        foreach ($wanted as $number) {
            $out[$number] = $shipments[$number] ?? null;
        }

        return $out;
    }

    public function trackPage(Request $request)
    {
        // Accept every FedEx tracking query param (including the Track by
        // reference / Track by TCN tabs), split comma/newline/space-separated
        // values, dedupe, and cap at 30 numbers like the FedEx landing form.
        $numbers = [];
        foreach (['number', 'trknbr', 'tracknumbers', 'trackingNumber', 'reference', 'tcn'] as $key) {
            $value = $request->query($key);
            if (! is_string($value) || trim($value) === '') {
                continue;
            }
            foreach (preg_split('/[\s,;]+/', trim($value)) ?: [] as $part) {
                $normalized = TrackingNumberService::normalize($part);
                if ($normalized === '' || in_array($normalized, $numbers, true)) {
                    continue;
                }
                $numbers[] = $normalized;
                if (count($numbers) >= 30) {
                    break 2;
                }
            }
        }

        // No numbers supplied: render the FedEx tracking landing page (exact
        // mirrored AEM breadcrumb/H1/"Take control..." content, simplified
        // tracking chrome, and our rebuilt landing hero wired to /portal/track).
        if ($numbers === []) {
            return $this->trackingLandingResponse();
        }

        // Batch the lookups: up to 30 numbers must not mean 30 round-trips to
        // the remote database (a single per-number lookup is fine for one
        // number, but 30 sequential lookups can exceed PHP's 30s limit).
        $shipments = self::lookupMany($numbers);

        $results = [];
        foreach ($numbers as $normalized) {
            $results[] = [
                'number' => $normalized,
                'shipment' => $shipments[$normalized] ?? null,
                'validation' => TrackingNumberService::validate($normalized),
            ];
        }
        $first = $results[0] ?? null;
        // When one or more numbers were supplied but none resolved, the page
        // becomes the dedicated FedEx "tracking not found" state (exact alert
        // sentence, no landing hero/form, no search input).
        $allNotFound = $results !== []
            && collect($results)->every(fn (array $result) => $result['shipment'] === null);

        return view('public.track', [
            'number' => $first['number'] ?? '',
            'shipment' => $first['shipment'] ?? null,
            'searched' => $results !== [],
            'validation' => $first['validation'] ?? null,
            'results' => $results,
            'allNotFound' => $allNotFound,
        ]);
    }

    /**
     * Public proof-of-delivery file endpoint: GET /portal/track/pod/{tracking}/{kind}
     *
     * Serves the private POD photo/signature from the local disk ONLY when the
     * shipment is delivered and the file exists. Public per business
     * requirement (no auth); `?download=1` switches to an attachment response.
     */
    public function trackPod(Request $request, string $tracking, string $kind)
    {
        abort_unless(in_array($kind, ['photo', 'signature'], true), 404);

        $shipment = self::lookup($tracking);
        abort_unless($shipment && $shipment->status === 'delivered', 404);

        $path = $kind === 'photo'
            ? ($shipment->pod_photo_path ?? null)
            : ($shipment->pod_signature_path ?? null);
        abort_unless(
            is_string($path) && $path !== ''
                && ! str_contains($path, '..') && ! str_starts_with($path, '/')
                && Storage::disk('local')->exists($path),
            404
        );

        $disk = Storage::disk('local');
        $mime = $disk->mimeType($path) ?: ($kind === 'photo' ? 'image/jpeg' : 'image/png');
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'], true)) {
            $extension = $kind === 'photo' ? 'jpg' : 'png';
        }
        $number = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $shipment->tracking_number) ?: 'shipment';
        $filename = 'fedex-proof-of-delivery-' . $number . '-' . $kind . '.' . $extension;
        $download = $request->boolean('download');

        $headers = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, no-store',
            'Content-Disposition' => ($download ? 'attachment' : 'inline') . '; filename="' . $filename . '"',
        ];

        return $download
            ? $disk->download($path, $filename, $headers)
            : $disk->response($path, $filename, $headers);
    }

    /**
     * FedEx tracking landing page for /portal/track with no search params.
     *
     * Serves the localized mirror `en-us/tracking.html` (or `es-us` for the ES
     * locale) so the breadcrumb, H1, typography and "Take control of your
     * deliveries" section are byte-for-byte the captured FedEx page, then:
     *   - swaps the mirror marketing header/footer for the simplified tracking
     *     chrome (the same partials the results view uses),
     *   - rebuilds the JS-injected hero widget (4 tabs + search forms) that the
     *     mirror never captured, wired to our /portal/track endpoint,
     *   - injects the shared icon sprite, chrome/hero CSS and interaction JS.
     * Every asset and link in the result is local.
     */
    private function trackingLandingResponse()
    {
        $isEs = app()->getLocale() === 'es';
        $locale = $isEs ? 'es-us' : 'en-us';
        $file = base_path('fedex-mirror/www.fedex.com/' . $locale . '/tracking.html');

        if (! is_file($file)) {
            // Defensive fallback: the old Blade landing if the mirror is absent.
            return view('public.track', [
                'number' => '',
                'shipment' => null,
                'searched' => false,
                'validation' => null,
                'results' => [],
            ]);
        }

        // Localize first (rewrites FedEx/CDN URLs to local ones and neutralises
        // analytics/beacons), then swap in our own local fragments.
        $localizer = new MirrorLocalizer(base_path('fedex-mirror'));
        $html = $localizer->localizeHtml((string) file_get_contents($file));

        // Same simplified chrome partials as the results page.
        $html = $this->replaceDivBlock(
            $html,
            '<div class="experiencefragment HFexperiencefragment">',
            view('layouts.partials.tracking-header')->render()
        );

        // Landing extras: the tracking-updates ("Notify me") panel plus the
        // shared support-help panel (created by the claims/support feature)
        // sit just above the footer, after the mirrored content.
        $extras = view('public.tracking.landing-extras')->render();
        if (view()->exists('partials.support-help')) {
            $extras .= view('partials.support-help', ['context' => 'tracking', 'shipment' => null])->render();
        }
        $html = $this->replaceDivBlock(
            $html,
            '<div class="experiencefragment_1 HFexperiencefragment">',
            $extras . view('layouts.partials.tracking-footer')->render()
        );

        // The hero widget is client-rendered on the real page and was never
        // captured; inject our rebuilt tabs/forms at its original mount point.
        $html = $this->replaceDivBlock(
            $html,
            '<div class="trackingLandingContainer_v1">',
            view('public.tracking.landing')->render()
        );

        // Plain-text H1 marker for accessibility (the visual H1 keeps the ®).
        $h1Label = $isEs ? 'Rastrea tus envíos de FedEx' : 'Track your FedEx shipments';
        $html = preg_replace_callback('/<h1\b([^>]*)>/i', function (array $m) use ($h1Label): string {
            if (stripos($m[1], 'aria-label') !== false) {
                return $m[0];
            }
            return '<h1' . $m[1] . ' aria-label="' . e($h1Label) . '">';
        }, $html, 1) ?? $html;

        // Shared icon sprite (used by the simplified header, footer and results).
        $icons = trim(view('public.tracking.icons')->render());
        $html = preg_replace('/<body([^>]*)>/i', '<body$1>' . "\n" . $icons, $html, 1) ?? $html;
        $html = preg_replace('/<body([^>]*?)\bclass="([^"]*)"/i', '<body$1class="$2 trk-shf"', $html, 1) ?? $html;

        // Simplified chrome CSS after the AEM clientlibs so its rules win where
        // the two share selectors (.fxg-nav / .fxg-form / .fxg-footer). The
        // tracking component sheet carries the shared notify/help/not-found
        // rules; the landing sheet carries the chrome + hero rules.
        $headInject = '<link rel="stylesheet" href="/simplifiedhf/css/common-core_SHF.css">' . "\n"
            . '    <link rel="stylesheet" href="/portal-assets/tracking.css?v=20261215">' . "\n"
            . '    <link rel="stylesheet" href="/portal-assets/tracking-landing.css?v=20261215">' . "\n"
            . '    <link rel="manifest" href="/manifest.webmanifest">' . "\n"
            . '    <meta name="theme-color" content="#4D148C">' . "\n"
            . '    <link rel="apple-touch-icon" href="/portal-assets/icons/icon-192.png">' . "\n";
        $html = preg_replace('/<\/head>/i', $headInject . '</head>', $html, 1) ?? $html;

        // Landing interactions: tabs, mobile select, number normalisation, the
        // simplified header dropdowns/burger/search and the shared tracking
        // helpers (local clock, notify form); PWA registration.
        $scriptInject = '    <script src="/portal-assets/tracking.js?v=20261215" defer></script>' . "\n"
            . '    <script src="/portal-assets/tracking-landing.js?v=20261215" defer></script>' . "\n"
            . '    <script src="/portal-assets/pwa.js" defer></script>' . "\n";
        $html = preg_replace('/<\/body>/i', $scriptInject . '</body>', $html, 1) ?? $html;

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Tracking-Landing' => 'mirror-localized',
        ]);
    }

    /**
     * Replace the first balanced `<div ...>` block starting with $needle with
     * $replacement. Used to swap experience-fragment header/footer and the
     * landing module mount point inside the mirrored page without a DOM parser
     * that would re-serialize and alter FedEx's markup.
     */
    private function replaceDivBlock(string $html, string $needle, string $replacement): string
    {
        $start = strpos($html, $needle);
        if ($start === false) {
            return $html;
        }

        $depth = 0;
        $offset = $start;
        $length = strlen($html);
        while ($offset < $length && preg_match('/<div\b|<\/div>/i', $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $pos = (int) $m[0][1];
            if (strcasecmp($m[0][0], '<div') === 0) {
                $depth++;
            } else {
                $depth--;
                if ($depth === 0) {
                    return substr($html, 0, $start) . $replacement . substr($html, $pos + 6);
                }
            }
            $offset = $pos + strlen($m[0][0]);
        }

        return $html;
    }

    public function locationsPage(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $query = Location::query()->where('is_active', true)->orderBy('name');
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhere('city', 'like', $like)
                ->orWhere('state', 'like', $like)
                ->orWhere('postal_code', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhere('address', 'like', $like));
        }
        return view('public.locations', [
            'locations' => $query->paginate(12)->withQueryString(),
            'q' => $q,
            'totalActive' => Location::where('is_active', true)->count(),
            'types' => Location::query()->where('is_active', true)->distinct()->orderBy('type')->pluck('type'),
        ]);
    }

    public function supportPage()
    {
        return view('public.support');
    }

    /** "Check up on your support ticket" lookup: accepts C-<id>, a ticket id, or a tracking number. */
    public function supportLookup(Request $request)
    {
        $q = trim((string) ($request->query('t') ?: $request->query('number') ?: $request->query('q') ?: ''));
        $q = mb_substr($q, 0, 64);
        $wantsJson = $request->query('format') === 'json' || $request->expectsJson();

        try {
            $resolved = $this->resolveCase($q);
        } catch (\Throwable $e) {
            report($e);
            $resolved = [
                'found' => false,
                'kind' => 'error',
                'title' => '',
                'status' => '',
                'lines' => [],
                'ticket' => null,
                'shipment' => null,
                'tickets' => collect(),
                'message' => 'We could not load that ticket right now. Please try again, or contact support.',
            ];
        }

        if ($wantsJson) {
            return response()->json($resolved)->header('Cache-Control', 'no-store');
        }

        return view('public.support-lookup', ['q' => $q] + $resolved);
    }

    private function resolveCase(string $q): array
    {
        $out = ['found' => false, 'kind' => 'none', 'title' => '', 'status' => '', 'lines' => [], 'ticket' => null, 'shipment' => null, 'tickets' => collect(), 'message' => ''];
        if ($q === '') { $out['message'] = 'Enter a support ticket or tracking number.'; return $out; }

        $ticket = null;
        if (preg_match('/^C-(\d+)$/i', $q, $m)) {
            $ticket = SupportTicket::with('messages.sender')->find((int) $m[1]);
        } elseif (preg_match('/^C-?(\d{1,6})$/', $q, $m)) {
            $ticket = SupportTicket::with('messages.sender')->find((int) $m[1]);
        }
        if ($ticket) {
            $out['found'] = true;
            $out['kind'] = 'ticket';
            $out['title'] = 'Support ticket C-' . $ticket->id;
            $out['status'] = ucwords(str_replace('_', ' ', (string) $ticket->status));
            $out['ticket'] = $ticket;
            $out['tickets'] = collect([$ticket]);
            $out['lines'][] = $ticket->subject;
            foreach ($ticket->messages as $msg) $out['lines'][] = ($msg->sender_role ?? '') . ': ' . \Illuminate\Support\Str::limit($msg->body, 160);
            return $out;
        }

        $number = TrackingNumberService::normalize($q);
        $shipment = self::lookup($number) ?: Shipment::with(['service', 'events' => fn ($qq) => $qq->orderBy('event_at')])->where('tracking_number', $number)->first();
        $out['shipment'] = $shipment;
        $tickets = $shipment
            ? SupportTicket::where('subject', 'like', '%[Tracking: ' . $shipment->tracking_number . ' ]%')
                ->orWhere('subject', 'like', '%Tracking: ' . $shipment->tracking_number . '%')
                ->oldest()->get()
            : SupportTicket::where('subject', 'like', '%' . addcslashes($q, '%_\\\\') . '%')->oldest()->get();
        $out['tickets'] = $tickets;
        if ($shipment) {
            $out['found'] = true;
            $out['kind'] = 'tracking';
            $out['title'] = 'Tracking number ' . $shipment->tracking_number;
            $out['status'] = $shipment->statusLabel();
            $out['lines'][] = 'Route: ' . $shipment->routeSummary();
            $last = $shipment->events->last();
            $out['lines'][] = $last ? ('Latest scan: ' . $last->typeLabel() . ' — ' . $last->locationLabel()) : 'No scans yet.';
            foreach ($tickets as $t) $out['lines'][] = 'Support ticket C-' . $t->id . ' (' . ucwords(str_replace('_', ' ', (string) $t->status)) . '): ' . $t->subject;
            $out['message'] = 'We found this shipment.';
            return $out;
        }
        $out['message'] = 'We could not find a support ticket or tracking number matching "' . $q . '". Support tickets start with C- followed by digits; tracking numbers are shown on your receipt or label.';
        return $out;
    }

    public function advancedTrackPage(Request $request)
    {
        $raw = trim((string) ($request->query('numbers') ?: $request->query('number') ?: ''));
        $numbers = $raw === '' ? [] : array_slice(array_unique(array_filter(array_map(fn ($x) => trim($x), preg_split('/[\s,;]+/', $raw) ?: []))), 0, 30);
        $results = [];
        foreach ($numbers as $n) {
            $num = TrackingNumberService::normalize($n);
            $results[] = ['input' => $n, 'number' => $num, 'shipment' => self::lookup($num)];
        }
        return view('public.advanced-track', ['results' => $results, 'raw' => $raw, 'searched' => $raw !== '']);
    }

    public function dropOffPage(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $locations = \App\Models\Location::where('is_active', true)->orderBy('name')
            ->when($q !== '', fn ($qq) => $qq->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")->orWhere('state', 'like', "%{$q}%")->orWhere('postal_code', 'like', "%{$q}%")))
            ->get();
        return view('public.dropoff', ['locations' => $locations, 'q' => $q]);
    }

    public function officePrint()
    {
        return view('office.print-products');
    }

    public function officeServices()
    {
        return view('office.services');
    }

    public function officeHome()
    {
        return view('office.marketplace');
    }

    public function searchPage(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            try {
                SearchLog::create(['query' => mb_substr($q, 0, 200), 'user_id' => $request->user()?->id, 'ip' => $request->ip()]);
            } catch (\Throwable) {
            }
        }
        $pages = [];
        $indexPath = public_path('portal-assets/search-index.json');
        if ($q !== '' && is_file($indexPath)) {
            $index = json_decode((string) file_get_contents($indexPath), true) ?: [];
            $words = array_filter(preg_split('/\s+/', mb_strtolower($q)) ?: []);
            foreach ($index as $entry) {
                $hay = mb_strtolower(($entry['title'] ?? '') . ' ' . ($entry['url'] ?? ''));
                $score = 0;
                foreach ($words as $w) {
                    if ($w !== '' && str_contains($hay, $w)) {
                        $score++;
                    }
                }
                if ($score > 0) {
                    $entry['score'] = $score;
                    $pages[] = $entry;
                }
            }
            usort($pages, fn ($a, $b) => $b['score'] <=> $a['score']);
            $pages = array_slice($pages, 0, 25);
        }
        $locations = $q === '' ? collect() : Location::where('is_active', true)
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")->orWhere('state', 'like', "%{$q}%")->orWhere('postal_code', 'like', "%{$q}%"))
            ->orderBy('name')->take(6)->get();
        return view('public.search', ['q' => $q, 'pages' => $pages, 'locations' => $locations]);
    }

    public function chat(Request $request)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:1000']]);
        $message = trim($data['message']);
        $low = mb_strtolower($message);
        $reply = null;

        if (preg_match('/\bDT\d{12}\b|\b\d{12,34}\b/i', $message, $tm)) {
            $number = strtoupper(preg_replace('/\D/', '', $tm[0]) !== '' && stripos($tm[0], 'DT') !== 0 ? preg_replace('/\D/', '', $tm[0]) : $tm[0]);
            $shipment = self::lookup($number);
            if ($shipment) {
                $reply = '<b>' . e($shipment->tracking_number) . '</b> — ' . e($shipment->statusLabel()) . ' · ' . e($shipment->routeSummary()) . '<br><a href="/portal/track?number=' . urlencode($shipment->tracking_number) . '">See full tracking details</a>';
            } else {
                $reply = 'We couldn’t find tracking information for <b>' . e($number) . '</b>. Please check the number and try again on the <a href="/portal/track?number=' . urlencode($number) . '">tracking page</a>.';
            }
        } elseif (preg_match('/track|where is|status of|package|delivery|delivered/', $low)) {
            $reply = 'To track a package, enter your tracking number on the <a href="/portal/track">tracking page</a>, use the Track box at the top of any page, or paste the number here in chat and I will look it up.';
        } elseif (preg_match('/rate|price|cost|quote|ship a|create.*shipment/', $low)) {
            $reply = 'You can get rates and create a shipment at <a href="/portal/ship">Rates &amp; Ship</a>. Sign in or register first so your shipment is saved to your account.';
        } elseif (preg_match('/location|office|drop.?off|near me|where.*pick/', $low)) {
            $list = Location::where('is_active', true)->orderBy('name')->take(5)->get()
                ->map(fn ($l) => '<b>' . e($l->name) . '</b> — ' . e($l->city) . ', ' . e($l->state))->implode('<br>');
            $reply = ($list ? $list . '<br>' : '') . '<a href="/portal/locations">See all locations</a>';
        } elseif (preg_match('/human|agent|person|call|phone|contact|support/', $low)) {
            $phone = Setting::getValue('support_phone', '1-800-463-3339');
            $reply = 'You can reach our team at <b>' . e($phone) . '</b> or send a message from the <a href="/portal/support">Support page</a> and we will reply by email.';
        } elseif (preg_match('/refund|return|claim|damaged|lost/', $low)) {
            $reply = 'Please open a support request on the <a href="/portal/support">Support page</a> with your tracking number and details, and our team will handle your claim.';
        } elseif (preg_match('/^(hi|hello|hey)\b/', $low)) {
            $name = $request->user() ? ' ' . e(explode(' ', trim($request->user()->name))[0]) : '';
            $reply = 'Hello' . $name . '! I can track a package, show rates, or find a location. Tap a suggestion below, or paste a tracking number.';
        } else {
            $reply = 'I can help with tracking, rates, or locations. For anything else, leave your details on the <a href="/portal/support">Support page</a> and our team will reply.';
        }

        return response()->json(['reply' => $reply]);
    }

    public function ticket(Request $request)
    {
        if ($request->filled('website')) {
            return $this->ticketResponse($request, 'Message received. Thank you.');
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'tracking_number' => ['nullable', 'string', 'max:40'],
        ]);
        $ticket = SupportTicket::create([
            'user_id' => $request->user()?->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'subject' => $data['subject'] . (! empty($data['tracking_number']) ? ' [Tracking: ' . TrackingNumberService::normalize($data['tracking_number']) . ']' : ''),
            'message' => $data['message'],
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'open',
        ]);
        TicketMessage::create([
            'ticket_id' => $ticket->id,
            'sender_id' => $request->user()?->id,
            'sender_role' => $request->user()?->role ?? 'customer',
            'body' => $data['message'],
        ]);
        try {
            $notify = app(NotifyService::class);
            $notify->pushAdmins('ticket_new', 'New support ticket #' . $ticket->id, $ticket->subject, true);
            app(MailerService::class)->sendPlain($ticket->email, 'We received your request #' . $ticket->id,
                '<p>Hello ' . e($ticket->name) . ',</p><p>We received your support request <strong>#' . $ticket->id . '</strong>: ' . e($ticket->subject) . '</p><p>We will reply here by email. Track the conversation any time from your account.</p>', 'ticket_ack');
        } catch (\Throwable) {
        }
        return $this->ticketResponse($request, 'Thank you. Your support request #' . $ticket->id . ' was received — we will reply to ' . $ticket->email . '.', $ticket);
    }

    /** Email updates for a tracking number (public, token unsubscribe). */
    public function subscribeTrack(Request $request)
    {
        if (Setting::getValue('tracking_subscriptions_enabled', '1') !== '1') {
            return back()->withErrors(['email' => __('flash.subscriptions_disabled')]);
        }
        $data = $request->validate([
            'number' => ['required', 'string', 'max:40'],
            'email' => ['required', 'email', 'max:255'],
        ]);
        $number = TrackingNumberService::normalize($data['number']);
        TrackingSubscription::updateOrCreate(
            ['tracking_number' => $number, 'email' => mb_strtolower(trim($data['email']))],
            ['token' => Str::random(40)]
        );
        return back()->with('success', __('flash.subscribed', ['number' => $number, 'email' => $data['email']]));
    }

    public function unsubscribeTrack(string $token)
    {
        $sub = TrackingSubscription::where('token', $token)->first();
        if ($sub) $sub->delete();
        return redirect('/portal/track')->with('success', __('flash.unsubscribed'));
    }

    private function ticketResponse(Request $request, string $message, ?SupportTicket $ticket = null)
    {
        if ($request->expectsJson() || str_contains((string) $request->header('Content-Type'), 'json')) {
            return response()->json(['ok' => true, 'message' => $message, 'id' => $ticket?->id]);
        }
        $target = url('/portal/support?ticket=sent');
        return redirect($target)->with('success', $message);
    }
}
