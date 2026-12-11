<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\SupportTicket;
use App\Models\TrackingNumber;
use App\Services\TrackingNumberService;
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
        return view('public.support');
    }

    public function chat(Request $request)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:1000']]);
        $message = trim($data['message']);
        $low = mb_strtolower($message);
        $reply = null;

        if (preg_match('/track|where is|status of|package|delivery|delivered/', $low)) {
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
            $reply = 'Hello! I can track a package, show rates, or find a location. Try: quick replies below, or paste a tracking number.';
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
        return $this->ticketResponse($request, 'Thank you. Your support request #' . $ticket->id . ' was received — we will reply to ' . $ticket->email . '.', $ticket);
    }

    private function ticketResponse(Request $request, string $message, ?SupportTicket $ticket = null)
    {
        if ($request->expectsJson() || str_contains((string) $request->header('Content-Type'), 'json')) {
            return response()->json(['ok' => true, 'message' => $message, 'id' => $ticket?->id]);
        }
        return back()->with('success', $message);
    }
}
