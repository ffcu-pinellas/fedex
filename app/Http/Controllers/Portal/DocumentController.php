<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Shipment;
use App\Models\User;
use App\Services\NotifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function __construct(private NotifyService $notify) {}

    /** Customer vault. */
    public function index(Request $request)
    {
        $user = $request->user();
        return view('user.documents.index', [
            'documents' => $user->documents()->latest()->paginate(20),
            'shipments' => $user->shipments()->latest()->take(50)->get(['id', 'tracking_number']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'shipment_id' => ['nullable', 'exists:shipments,id'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,txt'],
        ]);
        $user = $request->user();
        if ($data['shipment_id'] ?? null) {
            $s = Shipment::find($data['shipment_id']);
            abort_unless($s && ($s->user_id === $user->id || $user->isStaff()), 403);
        }
        $path = $data['file']->store("documents/{$user->id}", 'local');
        $doc = Document::create([
            'user_id' => $user->id,
            'shipment_id' => $data['shipment_id'] ?? null,
            'uploaded_by' => $user->id,
            'category' => $data['category'] ?: 'general',
            'title' => $data['title'],
            'path' => $path,
            'status' => 'submitted',
            'visibility' => 'client',
        ]);
        AuditLog::record('document.uploaded', $doc, ['category' => $doc->category]);
        $this->notify->pushAdmins('document_submitted', 'Document submitted', $user->email . ': ' . $doc->title, true);
        return back()->with('success', 'Document uploaded. Our team will review it.');
    }

    public function destroy(Request $request, Document $document)
    {
        abort_unless($document->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        if ($document->path) Storage::disk('local')->delete($document->path);
        $document->delete();
        return back()->with('success', 'Document deleted.');
    }

    public function download(Request $request, Document $document)
    {
        $user = $request->user();
        $allowed = $document->user_id === $user->id || $user->isStaff();
        abort_unless($allowed && $document->isVisibleTo($user), 403);
        abort_unless($document->path && Storage::disk('local')->exists($document->path), 404);
        return Storage::disk('local')->download($document->path);
    }

    // ---------- Staff review queue ----------

    public function queue(Request $request)
    {
        abort_unless($request->user()->isStaff(), 403);
        return view('officer.documents', [
            'documents' => Document::with(['user', 'shipment'])->latest()->paginate(25),
            'customers' => User::whereIn('role', ['user', 'customer'])->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function requestDocument(Request $request)
    {
        abort_unless($request->user()->isStaff(), 403);
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'shipment_id' => ['nullable', 'exists:shipments,id'],
        ]);
        $doc = Document::create([
            'user_id' => $data['user_id'],
            'shipment_id' => $data['shipment_id'] ?? null,
            'uploaded_by' => $request->user()->id,
            'category' => $data['category'] ?: 'kyc',
            'title' => $data['title'],
            'path' => '',
            'status' => 'requested',
            'visibility' => 'client',
        ]);
        $owner = User::find($data['user_id']);
        if ($owner) {
            $this->notify->push($owner, 'document_requested', 'Document requested: ' . $doc->title, 'Please upload it from your document vault.', $doc->shipment_id, null, []);
        }
        AuditLog::record('document.requested', $doc, ['for_user_id' => $data['user_id']]);
        return back()->with('success', 'Document requested from ' . $owner?->email . '.');
    }

    public function review(Request $request, Document $document)
    {
        abort_unless($request->user()->isStaff(), 403);
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected,submitted'],
            'review_note' => ['nullable', 'string', 'max:1000'],
            'visibility' => ['nullable', 'in:client,internal'],
        ]);
        $document->forceFill([
            'status' => $data['status'],
            'review_note' => $data['review_note'] ?? $document->review_note,
            'visibility' => $data['visibility'] ?? $document->visibility,
            'reviewed_by' => $request->user()->id,
        ])->save();
        AuditLog::record('document.reviewed', $document, ['status' => $data['status']]);
        $owner = $document->user;
        if ($owner) {
            $this->notify->push($owner, 'document_reviewed', 'Document ' . $data['status'] . ': ' . $document->title, $data['review_note'] ?? null, $document->shipment_id, null, []);
        }
        return back()->with('success', 'Document marked ' . $data['status'] . '.');
    }
}
