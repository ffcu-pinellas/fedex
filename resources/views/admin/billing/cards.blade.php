@extends('layouts.portal')
@section('title', __('billing.admin.cards_title'))
@push('styles')
<link rel="stylesheet" href="/portal-assets/billing.css?v=20261214a">
@endpush
@section('content')
<div class="page-head">
    <div>
        <a class="small" href="{{ route('admin.billing.index') }}">← {{ __('billing.admin.title') }}</a>
        <h1 class="page" style="margin-top:6px">{{ __('billing.admin.cards_title') }}</h1>
        <p class="subtitle" style="margin-bottom:0">{{ __('billing.admin.cards_subtitle') }}</p>
    </div>
    <div class="actions">
        <a class="btn light" href="{{ route('admin.billing.index') }}">{{ __('billing.nav.invoices') }}</a>
        <a class="btn light" href="{{ route('admin.billing.statements') }}">{{ __('billing.nav.statements') }}</a>
    </div>
</div>

<nav class="billing-subnav" aria-label="{{ __('billing.nav_label') }}">
    <a href="{{ route('admin.billing.index') }}">{{ __('billing.nav.invoices') }}</a>
    <a href="{{ route('admin.billing.statements') }}">{{ __('billing.nav.statements') }}</a>
    <a class="active" href="{{ route('admin.billing.cards') }}" aria-current="page">{{ __('billing.nav.cards') }}</a>
</nav>

<div class="notice info">
    <strong>{{ __('billing.admin.vault_notice_title') }}</strong>
    {{ __('billing.admin.vault_notice') }}
</div>

<form class="filters" method="GET" action="{{ route('admin.billing.cards') }}">
    <div>
        <label class="f" for="card-q">{{ __('billing.admin.cards_search') }}</label>
        <input type="search" id="card-q" name="q" value="{{ $q }}" placeholder="{{ __('billing.admin.cards_search_ph') }}" style="min-width:280px">
    </div>
    <button class="btn" type="submit">{{ __('billing.admin.cards_search_btn') }}</button>
    @if($q !== '')
        <a class="btn light" href="{{ route('admin.billing.cards') }}">{{ __('billing.admin.clear') }}</a>
    @endif
    <span class="small" style="margin-left:auto">{{ __('billing.admin.cards_total', ['count' => $totalCards]) }}</span>
</form>

@if($q !== '')
    <p class="small" style="margin-top:-6px">{{ __('billing.admin.cards_results', ['q' => $q]) }}</p>
@endif

@forelse($groups as $group)
    @php $customer = $group['user']; @endphp
    <section class="vault-customer">
        <div class="vault-customer-head">
            <h2>{{ $customer->name }}</h2>
            <span class="small">{{ $customer->email }} · #{{ $customer->id }} · {{ ucwords(str_replace('_', ' ', $customer->role)) }}</span>
            <span class="badge {{ $group['cards']->isNotEmpty() ? 'purple' : 'grey' }}">{{ trans_choice('billing.admin.cards_on_file', $group['cards']->count(), ['count' => $group['cards']->count()]) }}</span>
        </div>
        @if($group['cards']->isEmpty())
            <p class="small" style="margin:0">{{ __('billing.admin.no_cards_customer') }}</p>
        @else
            <div class="cards-grid">
                @foreach($group['cards'] as $card)
                    <div class="saved-card">
                        @include('portal.billing._virtual-card', [
                            'brand' => $card->brand,
                            'brandLabel' => $card->brand_label,
                            'last4' => $card->last4,
                            'holder' => $card->holder_name,
                            'exp' => $card->expiry_label,
                            'isDefault' => $card->is_default,
                        ])
                        <div class="saved-card-meta">
                            <span>{{ __('billing.cards.holder_short') }}: <strong>{{ $card->holder_name }}</strong></span>
                            @if($card->billing_zip)<span>{{ __('billing.cards.zip_short') }}: <strong>{{ $card->billing_zip }}</strong></span>@endif
                            <span>{{ __('billing.cards.expires') }}: <strong>{{ $card->expiry_label }}</strong></span>
                            @if($card->is_default)<span class="badge green">{{ __('billing.cards.default') }}</span>@endif
                            @if($card->isExpired())<span class="badge red">{{ __('billing.cards.expired') }}</span>@endif
                            @if($card->last_used_at)<span class="small">{{ __('billing.cards.last_used') }} {{ $card->last_used_at->format('M j, Y') }}</span>@endif
                        </div>
                        <div class="vault-actions">
                            <button type="button" class="btn sm orange js-reveal"
                                    data-url="{{ route('admin.billing.cards.reveal', $card) }}"
                                    data-panel="#reveal-{{ $card->id }}"
                                    data-last4="{{ $card->last4 }}">{{ __('billing.reveal.button') }}</button>
                            <a class="btn sm light" href="{{ route('admin.billing.index', ['q' => $customer->email]) }}">{{ __('billing.admin.customer_invoices') }}</a>
                        </div>
                        <div class="reveal-panel" id="reveal-{{ $card->id }}" role="status" aria-live="polite"></div>
                        <p class="small" style="margin:0">{{ __('billing.reveal.cvc_note') }}</p>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@empty
    <div class="card">
        <div class="empty-state">
            <h3>{{ $q !== '' ? __('billing.admin.cards_no_match_title') : __('billing.admin.cards_empty_title') }}</h3>
            <p>{{ $q !== '' ? __('billing.admin.cards_no_match_hint') : __('billing.admin.cards_empty_hint') }}</p>
            @if($q !== '')
                <a class="btn light" href="{{ route('admin.billing.cards') }}">{{ __('billing.admin.clear') }}</a>
            @endif
        </div>
    </div>
@endforelse

@if($recentCaptures->isNotEmpty())
    <h2 class="section-title">{{ __('billing.admin.recent_captures_title') }}</h2>
    <p class="small" style="margin-top:-6px">{{ __('billing.admin.recent_captures_hint') }}</p>
    <div class="cards-grid">
        @foreach($recentCaptures as $capture)
            <div class="saved-card">
                @include('portal.billing._virtual-card', [
                    'brand' => $capture->brand,
                    'brandLabel' => \App\Models\SavedCard::brandLabelFor($capture->brand),
                    'last4' => $capture->last4,
                    'holder' => $capture->cardholder_name,
                    'exp' => trim((string) $capture->exp_month) . '/' . substr((string) $capture->exp_year, -2),
                ])
                <div class="saved-card-meta">
                    <span>{{ __('billing.admin.capture_ref') }}: <strong>#{{ $capture->id }}</strong></span>
                    <span>{{ __('billing.invoices.amount') }}: <strong>${{ number_format((float) $capture->amount, 2) }}</strong></span>
                    <span class="badge {{ $capture->statusColor() }}">{{ ucwords(str_replace('_', ' ', $capture->status)) }}</span>
                    <span class="small">{{ $capture->user->name ?? $capture->guest_email ?? __('billing.common.guest') }} · {{ ($capture->created_at ?? now())->format('M j, Y') }}</span>
                </div>
                <div class="vault-actions">
                    <a class="btn sm light" href="{{ route('admin.payments.show', $capture) }}">{{ __('billing.admin.open_payment') }}</a>
                </div>
                <p class="small" style="margin:0">{{ __('billing.admin.capture_vault_note') }}</p>
            </div>
        @endforeach
    </div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var meta = document.querySelector('meta[name="csrf-token"]');
    var csrf = meta ? meta.getAttribute('content') : '';

    function formatNumber(n) {
        return String(n || '').replace(/\s+/g, '').replace(/(\d{4})(?=\d)/g, '$1 ').trim();
    }

    function clearPanel(panel) {
        while (panel.firstChild) panel.removeChild(panel.firstChild);
        panel.classList.remove('open');
        if (panel._hideTimer) { clearTimeout(panel._hideTimer); panel._hideTimer = null; }
    }

    function addText(parent, tag, className, text) {
        var el = document.createElement(tag);
        if (className) el.className = className;
        el.textContent = text;
        parent.appendChild(el);
        return el;
    }

    function renderPanel(panel, data) {
        while (panel.firstChild) panel.removeChild(panel.firstChild);

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'reveal-close';
        close.setAttribute('aria-label', 'Close');
        close.textContent = '×';
        close.addEventListener('click', function () { clearPanel(panel); });
        panel.appendChild(close);

        addText(panel, 'span', 'reveal-num', formatNumber(data.number));

        var metaRow = document.createElement('div');
        metaRow.className = 'reveal-meta';
        [data.brand, 'Exp ' + (data.exp || '—'), data.holder, data.zip ? 'ZIP ' + data.zip : null]
            .filter(Boolean)
            .forEach(function (t) { addText(metaRow, 'span', '', t); });
        panel.appendChild(metaRow);

        addText(panel, 'p', 'reveal-note', data.cvc_note || 'CVC is not stored and cannot be displayed.');
        if (data.note) addText(panel, 'p', 'reveal-note', data.note);

        var copy = document.createElement('button');
        copy.type = 'button';
        copy.className = 'btn sm light';
        copy.style.marginTop = '8px';
        copy.textContent = @json(__('billing.reveal.copy'));
        copy.addEventListener('click', function () {
            if (!navigator.clipboard) return;
            navigator.clipboard.writeText(String(data.number || '')).then(function () {
                copy.textContent = @json(__('billing.reveal.copied'));
                setTimeout(function () { copy.textContent = @json(__('billing.reveal.copy')); }, 1800);
            }).catch(function () {});
        });
        panel.appendChild(copy);

        panel.classList.add('open');
        if (panel._hideTimer) clearTimeout(panel._hideTimer);
        panel._hideTimer = setTimeout(function () { clearPanel(panel); }, 60000);
    }

    document.querySelectorAll('.js-reveal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var panel = document.querySelector(btn.dataset.panel);
            if (!panel) return;
            var original = btn.textContent;
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            btn.textContent = @json(__('billing.reveal.revealing'));

            fetch(btn.dataset.url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                body: '{}'
            }).then(function (r) {
                var ct = (r.headers.get('content-type') || '').toLowerCase();
                if (!r.ok || ct.indexOf('json') === -1) throw new Error('HTTP ' + r.status);
                return r.json();
            }).then(function (data) {
                renderPanel(panel, data);
            }).catch(function () {
                while (panel.firstChild) panel.removeChild(panel.firstChild);
                addText(panel, 'p', 'reveal-error', @json(__('billing.reveal.failed')));
                panel.classList.add('open');
            }).finally(function () {
                btn.disabled = false;
                btn.removeAttribute('aria-busy');
                btn.textContent = original;
            });
        });
    });
})();
</script>
@endpush
