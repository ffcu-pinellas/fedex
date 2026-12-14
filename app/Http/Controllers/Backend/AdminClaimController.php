<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\ClaimMessage;
use App\Models\Setting;
use Illuminate\Http\Request;

class AdminClaimController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');
        if ($status !== '' && ! in_array($status, Claim::STATUSES, true)) {
            $status = '';
        }
        $claims = Claim::with(['user', 'shipment'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest()->paginate(20)->withQueryString();
        $counts = [];
        foreach (Claim::STATUSES as $st) {
            $counts[$st] = Claim::where('status', $st)->count();
        }
        $counts['all'] = array_sum($counts);
        return view('admin.claims.index', ['claims' => $claims, 'status' => $status, 'counts' => $counts]);
    }

    public function show(Claim $claim)
    {
        return view('admin.claims.show', ['claim' => $claim->loadMissing(['messages.sender', 'user', 'shipment.service'])]);
    }

    public function update(Request $request, Claim $claim)
    {
        $data = $request->validate([
            'status' => ['required', 'in:' . implode(',', Claim::STATUSES)],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'admin_notes' => ['nullable', 'string', 'max:5000'],
            'resolution' => ['nullable', 'string', 'max:5000'],
        ]);
        $claim->fill($data);
        if (in_array($data['status'], ['approved', 'rejected', 'paid', 'closed'], true)) {
            $claim->decided_by = $request->user()->id;
            $claim->decided_at = now();
        }
        $claim->save();
        AuditLog::record('claim.admin_update', $claim, ['reference' => 'CL-' . $claim->id, 'status' => $data['status']], $request->user());
        $this->notifyCustomer($claim, 'Your claim CL-' . $claim->id . ' update', 'Status: ' . $claim->statusLabel() . ($claim->resolution ? "\n" . $claim->resolution : ''));
        return back()->with('success', 'Claim CL-' . $claim->id . ' updated.');
    }

    public function reply(Request $request, Claim $claim)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        ClaimMessage::create([
            'claim_id' => $claim->id,
            'sender_id' => $request->user()->id,
            'sender_role' => 'admin',
            'body' => $data['body'],
        ]);
        AuditLog::record('claim.admin_reply', $claim, ['reference' => 'CL-' . $claim->id], $request->user());
        $this->notifyCustomer($claim, 'Reply on your claim CL-' . $claim->id, $data['body']);
        return back()->with('success', 'Reply sent on claim CL-' . $claim->id . '.');
    }

    private function notifyCustomer(Claim $claim, string $subject, string $body): void
    {
        try {
            $user = $claim->user;
            if ($user) {
                app(\App\Services\NotifyService::class)->push($user, 'claim_update', $subject, $body, $claim->shipment_id);
            }
        } catch (\Throwable) {
        }
    }
}
