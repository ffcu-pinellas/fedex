{{-- Vars: $ticket (with messages), $replyAction --}}
<div class="card">
    <p><b>From:</b> {{ $ticket->name }} &lt;{{ $ticket->email }}&gt;</p>
    <p><b>Subject:</b> {{ $ticket->subject }}</p>
</div>

<div class="card">
    <h2 style="margin-top:0">Conversation</h2>
    @forelse($ticket->messages as $m)
        <div style="margin:0 0 14px;padding:12px 14px;border:1px solid #dfe0e8;border-radius:6px;background:{{ $m->isStaff() ? '#f4eefb' : '#fff' }}">
            <div class="small">
                <b>{{ $m->sender?->name ?? ($m->isStaff() ? 'FedEx Support' : $ticket->name) }}</b>
                · {{ ucwords(str_replace('_', ' ', $m->sender_role)) }}
                · {{ $m->created_at->format('M j, Y g:i A') }}
            </div>
            <p style="white-space:pre-wrap;margin:6px 0 0">{{ $m->body }}</p>
        </div>
    @empty
        <p style="white-space:pre-wrap">{{ $ticket->message }}</p>
    @endforelse
</div>

<form method="POST" action="{{ $replyAction }}">
    @csrf
    <div class="card">
        <label class="f">Add a reply</label>
        <textarea name="body" rows="4" required></textarea>
        <button class="btn orange" style="margin-top:12px" type="submit">Post reply</button>
    </div>
</form>
