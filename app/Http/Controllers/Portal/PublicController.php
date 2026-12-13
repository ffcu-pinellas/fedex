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
use App\Services\NotifyService;
use App\Services\TrackingNumberService;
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

    public function trackPage(Request $request)
    {
        $number = (string) ($request->query('number') ?: $request->query('trknbr') ?: $request->query('tracknumbers') ?: $request->query('trackingNumber') ?: '');
        $shipment = $number !== '' ? self::lookup($number) : null;
        return view('public.track', [
            'number' => $number,
            'shipment' => $shipment,
            'searched' => $number !== '',
            'validation' => $number !== '' ? TrackingNumberService::validate($number) : null,
        ]);
    }

    public function locationsPage(Request $request)
    {
        $mirror = base_path('fedex-mirror/www.fedex.com/en-us/shipping/hold-at-location.html');
        if (! is_file($mirror)) {
            return $this->locationsFallback($request);
        }
        $html = file_get_contents($mirror);
        if ($request->filled('q')) {
            $q = trim((string) $request->string('q'));
            $results = Location::where('is_active', true)
                ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                    ->orWhere('city', 'like', "%{$q}%")
                    ->orWhere('state', 'like', "%{$q}%")
                    ->orWhere('postal_code', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%"))
                ->orderBy('name')->get();
            $cards = '';
            foreach ($results as $l) {
                $cards .= '<div style="border:1px solid #dfe0e8;border-radius:4px;background:#fff;padding:16px 20px;margin:0 0 10px"><b style="color:#4d148c">' . e($l->name) . '</b><div>' . e($l->address_line1) . ', ' . e($l->city) . ', ' . e($l->state) . ' ' . e($l->postal_code) . '</div><div style="color:#58595b">' . e($l->phone) . '</div></div>';
            }
            if ($cards === '') {
                $cards = '<p>No FedEx locations matched “' . e($q) . '”. Try a city, state or ZIP code.</p>';
            }
            $section = '<section id="portal-locations-results" style="max-width:980px;margin:24px auto;padding:0 16px;font-family:FedExSans,Arial,sans-serif">'
                . '<h2 style="color:#232323;font-weight:500">Locations matching “' . e($q) . '”</h2>' . $cards . '</section>';
            $html = str_replace('</body>', $section . '</body>', $html);
        }
        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function locationsFallback(Request $request)
    {
        $query = Location::where('is_active', true)->orderBy('name');
        if ($request->filled('q')) {
            $q = trim($request->string('q'));
            $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                ->orWhere('city', 'like', "%{$q}%")
                ->orWhere('state', 'like', "%{$q}%")
                ->orWhere('postal_code', 'like', "%{$q}%")
                ->orWhere('code', 'like', "%{$q}%"));
        }
        return view('public.locations', [
            'locations' => $query->paginate(12)->withQueryString(),
            'q' => $request->query('q', ''),
        ]);
    }

    public function supportPage()
    {
        $mirror = base_path('fedex-mirror/www.fedex.com/en-us/customer-support.html');
        if (! is_file($mirror)) {
            return view('public.support');
        }
        $html = file_get_contents($mirror);
        $token = csrf_token();
        $section = '<section id="portal-support-ticket" style="max-width:820px;margin:28px auto;padding:24px 16px;font-family:FedExSans,Arial,sans-serif">'
            . '<div id="portal-ticket-success" style="display:none;background:#e6f4ea;border:1px solid #1e7e34;color:#14532d;padding:12px 16px;border-radius:2px;margin-bottom:16px">Thank you — your support request was received. We will reply by email.</div>'
            . '<h2 style="color:#232323;font-weight:500">Email us</h2>'
            . '<p style="color:#58595b">Send a support request and our team will reply by email.</p>'
            . '<form method="POST" action="/portal/support/ticket" style="display:grid;gap:12px">'
            . '<input type="hidden" name="_token" value="' . e($token) . '">'
            . '<input type="text" name="website" tabindex="-1" autocomplete="off" style="display:none" aria-hidden="true">'
            . '<label>Your name *<input type="text" name="name" required style="display:block;width:100%;height:52px;border:1px solid #767676;border-radius:2px;padding:0 14px;margin-top:6px;font-size:16px"></label>'
            . '<label>Email *<input type="email" name="email" required style="display:block;width:100%;height:52px;border:1px solid #767676;border-radius:2px;padding:0 14px;margin-top:6px;font-size:16px"></label>'
            . '<label>Tracking number (if applicable)<input type="text" name="tracking_number" style="display:block;width:100%;height:52px;border:1px solid #767676;border-radius:2px;padding:0 14px;margin-top:6px;font-size:16px"></label>'
            . '<label>Subject *<input type="text" name="subject" required style="display:block;width:100%;height:52px;border:1px solid #767676;border-radius:2px;padding:0 14px;margin-top:6px;font-size:16px"></label>'
            . '<label>Message *<textarea name="message" rows="5" required style="display:block;width:100%;border:1px solid #767676;border-radius:2px;padding:12px 14px;margin-top:6px;font-size:16px;font-family:inherit"></textarea></label>'
            . '<button type="submit" style="background:#ff6200;color:#fff;border:0;border-radius:999px;height:52px;padding:0 34px;font-weight:700;font-size:15px;letter-spacing:.06em;text-transform:uppercase;cursor:pointer;justify-self:start">Send email</button>'
            . '</form>'
            . '<script>if(/[?&]ticket=sent/.test(location.search)){document.getElementById("portal-ticket-success").style.display="block";}</script>'
            . '<script>(function(){function hook(){var input=document.querySelector(".js-fxg-casestatus-input-field");var btn=document.querySelector(".js-fxg-casestatus-button-fetch");if(!input||!btn||btn.dataset.portalHooked)return;btn.dataset.portalHooked="1";function show(html){var host=document.createElement("div");host.id="portal-case-result";host.innerHTML=html;var old=document.getElementById("portal-case-result");if(old)old.replaceWith(host);else{var w=document.querySelector(".js-fxg-casestatus-result-wrapper");if(w)w.appendChild(host);else input.closest("section").appendChild(host);}}function run(){var q=(input.value||"").trim();if(!q)return;show("<p style=\\"padding:16px;color:#58595b\\">Looking up <b>"+q.replace(/</g,"&lt;")+"</b>…</p>");fetch("/portal/support/lookup?format=json&t="+encodeURIComponent(q)).then(function(r){return r.json();}).then(function(j){var html="<div style=\\"background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:18px 20px;margin-top:16px\\">";if(j.found){html+="<h4 style=\\"margin:0 0 6px;color:#4d148c\\">"+j.title+" — "+j.status+"</h4>";(j.lines||[]).forEach(function(l){html+="<p style=\\"margin:4px 0\\">"+String(l).replace(/</g,"&lt;")+"</p>";});if(j.kind==="tracking"){html+="<p style=\\"margin-top:10px\\"><a href=\\"/portal/track?number="+encodeURIComponent(j.shipment?j.shipment.tracking_number:q)+"\\">See full tracking details</a></p>";}}else{html+="<h4 style=\\"margin:0 0 6px\\">Not found</h4><p style=\\"margin:0\\">"+String(j.message||"").replace(/</g,"&lt;")+"</p>";}html+="</div>";show(html);}).catch(function(){show("<p style=\\"padding:16px\\">Something went wrong while loading your support ticket. Please try again.</p>");});}btn.addEventListener("click",function(e){e.preventDefault();e.stopImmediatePropagation();run();},true);input.addEventListener("keydown",function(e){if(e.key==="Enter"){e.preventDefault();run();}});}setTimeout(hook,300);setTimeout(hook,1500);})();</script>'
            . '</section>';
        $html = str_replace('</body>', $section . '</body>', $html);
        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** "Check up on your support ticket" lookup: accepts C-<id>, a ticket id, or a tracking number. */
    public function supportLookup(Request $request)
    {
        $q = trim((string) ($request->query('t') ?: $request->query('number') ?: ''));
        $resolved = $this->resolveCase($q);
        if ($request->query('format') === 'json' || $request->expectsJson()) {
            return response()->json($resolved);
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
            $out += ['found' => true, 'kind' => 'ticket', 'title' => 'Support ticket C-' . $ticket->id, 'status' => ucwords(str_replace('_', ' ', (string) $ticket->status)), 'ticket' => $ticket, 'tickets' => collect([$ticket])];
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
            : SupportTicket::where('subject', 'like', '%' . $q . '%')->oldest()->get();
        $out['tickets'] = $tickets;
        if ($shipment) {
            $out += ['found' => true, 'kind' => 'tracking', 'title' => 'Tracking number ' . $shipment->tracking_number, 'status' => $shipment->statusLabel()];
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
            return back()->withErrors(['email' => 'Tracking subscriptions are currently disabled.']);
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
        return back()->with('success', 'Subscribed — status updates for ' . $number . ' will be emailed to ' . $data['email'] . '.');
    }

    public function unsubscribeTrack(string $token)
    {
        $sub = TrackingSubscription::where('token', $token)->first();
        if ($sub) $sub->delete();
        return redirect('/portal/track')->with('success', 'You have been unsubscribed from tracking updates.');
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
