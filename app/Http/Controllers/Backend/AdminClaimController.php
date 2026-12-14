<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\ClaimMessage;
use App\Models\Setting;
use App\Support\EvidenceFile;
use App\Support\EvidenceUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class AdminClaimController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');
        if ($status !== '' && ! in_array($status, Claim::STATUSES, true)) {
            $status = '';
        }
        $claims = Claim::with(['user', 'shipment'])
            ->withCount(['attachments', 'messages'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest()->paginate(20)->withQueryString();
        $counts = [];
        foreach (Claim::STATUSES as $st) {
            $counts[$st] = Claim::where('status', $st)->count();
        }
        $counts['all'] = array_sum($counts);

        return view('admin.claims.index', [
            'claims' => $claims,
            'status' => $status,
            'counts' => $counts,
            'settings' => $this->settingsForForm(),
            'responseHours' => Claim::responseHours(),
            'paymentNote' => Claim::paymentNote(),
            'statusMessage' => Claim::statusMessage(),
        ]);
    }

    public function show(Claim $claim)
    {
        if (! $claim->exists) {
            abort(404);
        }
        $claim->loadMissing(['messages.sender', 'attachments.uploader', 'user', 'shipment.service']);

        return view('admin.claims.show', [
            'claim' => $claim,
            'settings' => $this->settingsForForm(),
            'responseHours' => Claim::responseHours(),
            'paymentNote' => Claim::paymentNote(),
            'statusMessage' => Claim::statusMessage(),
        ]);
    }

    public function update(Request $request, Claim $claim)
    {
        if (! $claim->exists) {
            abort(404);
        }
        $data = $request->validate(array_merge([
            'status' => ['required', 'in:' . implode(',', Claim::STATUSES)],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'admin_notes' => ['nullable', 'string', 'max:5000'],
            'resolution' => ['nullable', 'string', 'max:5000'],
            'paid_at' => ['nullable', 'date'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'appeal_resolved' => ['nullable', 'boolean'],
        ], EvidenceUpload::rules()));

        $newStatus = (string) $data['status'];
        $oldStatus = (string) $claim->status;
        $changed = $newStatus !== $oldStatus;

        $fill = ['status' => $newStatus];
        foreach (['amount', 'admin_notes', 'resolution', 'payment_reference'] as $key) {
            if (array_key_exists($key, $data)) {
                $fill[$key] = $data[$key];
            }
        }
        if (array_key_exists('paid_at', $data)) {
            $fill['paid_at'] = $data['paid_at'] ? Carbon::parse($data['paid_at']) : null;
        }
        if ($newStatus === 'paid' && empty($fill['paid_at'] ?? null) && ! $claim->paid_at) {
            $fill['paid_at'] = now();
        }

        // Decision timestamps: set when a decision is made; cleared when re-opened.
        if (in_array($newStatus, ['approved', 'rejected', 'paid', 'closed'], true)) {
            if ($changed || ! $claim->decided_at) {
                $fill['decided_by'] = $request->user()->id;
                $fill['decided_at'] = now();
            }
        }
        if (in_array($newStatus, ['open', 'in_review'], true) && $oldStatus !== 'appealed') {
            $fill['decided_by'] = null;
            $fill['decided_at'] = null;
        }
        if ($newStatus !== 'open' && ! $claim->review_started_at) {
            $fill['review_started_at'] = now();
        }

        // Moving into "appealed" manually (customer appeals normally set these in ClaimController::ask()).
        if ($newStatus === 'appealed' && $oldStatus !== 'appealed') {
            $fill['appealed_at'] = now();
            $fill['appealed_from_status'] = in_array($oldStatus, Claim::DECIDED_STATUSES, true)
                ? $oldStatus
                : $claim->appealed_from_status;
            $fill['appeal_resolved_at'] = null;
        }

        // "Mark appeal resolved" checkbox: records the review and reopens an appealed claim.
        if ($request->boolean('appeal_resolved') && ! $claim->appeal_resolved_at) {
            $fill['appeal_resolved_at'] = now();
            if ($newStatus === 'appealed') {
                $fill['status'] = 'in_review';
            }
        }
        // A fresh final decision on an appealed claim also resolves the appeal.
        if ($claim->appealed_at && in_array($newStatus, ['approved', 'rejected', 'paid'], true) && ! $claim->appeal_resolved_at) {
            $fill['appeal_resolved_at'] = now();
        }

        $claim->fill($fill);
        $claim->save();

        // Evidence attached from the admin decision form.
        $stored = $this->storeEvidence($request, $claim, $request->user()->id);

        AuditLog::record('claim.admin_update', $claim, [
            'reference' => 'CL-' . $claim->id,
            'status' => $claim->status,
            'evidence' => $stored,
        ], $request->user());
        $this->notifyCustomer($claim, 'Update on claim CL-' . $claim->id, $this->customerUpdateBody($claim));

        return back()->with('success', 'Claim CL-' . $claim->id . ' updated.');
    }

    public function reply(Request $request, Claim $claim)
    {
        if (! $claim->exists) {
            abort(404);
        }
        $data = $request->validate(array_merge(['body' => ['required', 'string', 'max:5000']], EvidenceUpload::rules()));
        ClaimMessage::create([
            'claim_id' => $claim->id,
            'sender_id' => $request->user()->id,
            'sender_role' => 'admin',
            'body' => $data['body'],
        ]);
        $stored = $this->storeEvidence($request, $claim, $request->user()->id);
        $claim->loadMissing('user');
        AuditLog::record('claim.admin_reply', $claim, ['reference' => 'CL-' . $claim->id, 'evidence' => $stored], $request->user());
        $this->notifyCustomer($claim, 'Reply on your claim CL-' . $claim->id, $data['body']);

        return back()->with('success', 'Reply sent on claim CL-' . $claim->id . '.');
    }

    /** Append an internal note to the claim (never shown to the customer). */
    public function storeNote(Request $request, Claim $claim)
    {
        if (! $claim->exists) {
            abort(404);
        }
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $stamp = now()->format('M j, Y g:i A');
        $note = '[' . $stamp . ' · ' . $request->user()->name . '] ' . trim($data['note']);
        $claim->admin_notes = trim(((string) $claim->admin_notes !== '' ? $claim->admin_notes . "\n\n" : '') . $note);
        $claim->save();
        AuditLog::record('claim.note', $claim, ['reference' => 'CL-' . $claim->id], $request->user());

        return back()->with('success', 'Internal note added to claim CL-' . $claim->id . '.');
    }

    public function storeAttachment(Request $request, Claim $claim)
    {
        if (! $claim->exists) {
            abort(404);
        }
        $request->validate(EvidenceUpload::rules());
        $stored = $this->storeEvidence($request, $claim, $request->user()->id);
        if ($stored === 0) {
            return back()->with('error', 'Choose at least one photo or document to upload.');
        }
        AuditLog::record('claim.evidence_added', $claim, ['reference' => 'CL-' . $claim->id, 'count' => $stored, 'by' => 'staff'], $request->user());

        return back()->with('success', $stored . ' file(s) added to claim CL-' . $claim->id . '.');
    }

    public function destroyAttachment(Request $request, Claim $claim, ClaimAttachment $attachment)
    {
        if (! $claim->exists || $attachment->claim_id !== $claim->id) {
            abort(404);
        }
        $path = $attachment->path;
        $attachment->delete();
        if ($path) {
            Storage::disk('local')->delete($path);
        }
        AuditLog::record('claim.evidence_removed', $claim, ['reference' => 'CL-' . $claim->id, 'attachment_id' => $attachment->id, 'by' => 'staff'], $request->user());

        return back()->with('success', 'Attachment removed from claim CL-' . $claim->id . '.');
    }

    /** Mark an appeal as reviewed and move the claim back to review. */
    public function resolveAppeal(Request $request, Claim $claim)
    {
        if (! $claim->exists) {
            abort(404);
        }
        if (! $claim->appealed_at) {
            return back()->with('error', 'This claim has no appeal waiting to be resolved.');
        }
        $fill = ['appeal_resolved_at' => now()];
        if ($claim->status === 'appealed') {
            $fill['status'] = 'in_review';
        }
        if (! $claim->review_started_at) {
            $fill['review_started_at'] = now();
        }
        $claim->fill($fill);
        $claim->save();
        AuditLog::record('claim.appeal_resolved', $claim, ['reference' => 'CL-' . $claim->id], $request->user());
        $this->notifyCustomer($claim, 'Update on claim CL-' . $claim->id, $this->customerUpdateBody($claim));

        return back()->with('success', 'Appeal on claim CL-' . $claim->id . ' marked as reviewed.');
    }

    /** Save the editable customer-facing claim copy (response hours, payment note, status note). */
    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'claims_response_hours' => ['required', 'integer', 'min:1', 'max:336'],
            'claims_payment_note' => ['nullable', 'string', 'max:1000'],
            'claims_status_message' => ['nullable', 'string', 'max:1000'],
        ]);
        Setting::setValue('claims_response_hours', (string) $data['claims_response_hours'], 'integer', 'claims');
        Setting::setValue('claims_payment_note', trim((string) ($data['claims_payment_note'] ?? '')), 'string', 'claims');
        Setting::setValue('claims_status_message', trim((string) ($data['claims_status_message'] ?? '')), 'string', 'claims');
        AuditLog::record('claim.settings_updated', null, ['status' => (string) $data['claims_response_hours']], $request->user());

        return back()->with('success', 'Claim settings saved. Customers will see the new wording right away.');
    }

    /** @return array{response_hours: int, payment_note: string, status_message: string} */
    private function settingsForForm(): array
    {
        return [
            'response_hours' => Claim::responseHours(),
            'payment_note' => (string) (Setting::getValue('claims_payment_note') ?? ''),
            'status_message' => (string) (Setting::getValue('claims_status_message') ?? ''),
        ];
    }

    /** @return int number of stored files */
    private function storeEvidence(Request $request, Claim $claim, ?int $userId): int
    {
        $stored = EvidenceUpload::store($request, 'claims/' . $claim->id);
        foreach ($stored as $attrs) {
            ClaimAttachment::create($attrs + [
                'claim_id' => $claim->id,
                'user_id' => $userId,
            ]);
        }

        return count($stored);
    }

    private function customerUpdateBody(Claim $claim): string
    {
        $lines = ['Status: ' . $claim->statusLabel()];
        if ($claim->resolution) {
            $lines[] = $claim->resolution;
        }
        if ($claim->paid_at) {
            $lines[] = 'Payment sent on ' . $claim->paid_at->format('M j, Y') . ($claim->payment_reference ? ' (reference: ' . $claim->payment_reference . ')' : '') . '.';
        }
        if (in_array($claim->status, ['approved', 'paid'], true)) {
            $lines[] = Claim::paymentNote();
        }
        if ($claim->status === 'appealed') {
            $lines[] = 'We received your appeal and will reply within ' . Claim::responseHours() . ' hours.';
        }

        return implode("\n", $lines);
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
