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
        <li>Scan the QR code or enter the setup key manually.</li>
        <li>Enter the 6-digit code from the app to finish. You will get one-time recovery codes.</li>
    </ol>

    @if($qr)
    <div style="background:#fff;display:inline-block;padding:12px;border:1px solid #ddd;">{!! $qr !!}</div>
    @endif

    <p>Setup key (manual entry):<br><code style="font-size:16px;letter-spacing:1px;">{{ $secret }}</code></p>

    <form method="POST" action="{{ route('portal.security.totp.enable') }}">
        @csrf
        <label>6-digit code from your app
            <input type="text" name="code" inputmode="numeric" maxlength="6" required>
        </label>
        <button class="btn">Verify &amp; enable</button>
        <a href="{{ route('portal.security') }}">Cancel</a>
    </form>
</div>
@endsection
