@extends('layouts.portal')
@section('title', 'Set up authenticator app')

@section('content')
@if($errors->any())
    <div class="flash-err"><ul style="margin:0;padding-left:18px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="card">
    <h2>Authenticator app setup</h2>
    <ol>
        <li>Install an authenticator app (Google Authenticator, Microsoft Authenticator, Authy, or a password manager).</li>
        <li>Scan the QR code with the app, or enter the setup key manually.</li>
        <li>Enter the 6-digit code from the app to finish. You will get one-time recovery codes.</li>
    </ol>

    <div style="display:flex;gap:28px;flex-wrap:wrap;align-items:flex-start;margin:18px 0">
        <div>
            <p style="margin:0 0 8px;font-weight:600">Scan this QR code</p>
            @if($qr)
            <div class="totp-qr" style="background:#fff;display:inline-block;padding:14px;border:1px solid #dfe0e8;border-radius:4px;">{!! $qr !!}</div>
            @else
            <p class="small">QR code unavailable — use the manual setup key.</p>
            @endif
        </div>
        <div>
            <p style="margin:0 0 8px;font-weight:600">Or enter this setup key manually</p>
            <code id="totp-secret" style="font-size:18px;letter-spacing:1px;background:#f7f7fa;border:1px solid #dfe0e8;padding:10px 14px;display:inline-block;border-radius:4px;">{{ $secret }}</code>
            <div style="margin-top:10px">
                <button type="button" class="btn" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('totp-secret').textContent.trim());this.textContent='Copied';">Copy key</button>
            </div>
            <p class="small" style="margin-top:10px;max-width:320px">In your authenticator app choose “Enter a setup key”, paste the key above, and name the account with your FedEx email.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.security.totp.enable') }}">
        @csrf
        <label>6-digit code from your app
            <input type="text" name="code" inputmode="numeric" maxlength="6" required>
        </label>
        <button class="btn">Verify &amp; enable</button>
        <a href="{{ route('portal.security') }}">Cancel</a>
    </form>
</div>
<style>.totp-qr svg{width:220px;height:220px}</style>
@endsection
