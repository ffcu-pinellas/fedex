@php
    $logo = '/portal-assets/fedex-logo.png';
    $pwaI18n = [
        'install' => __('ship.pwa.install'),
        'install_title' => __('ship.pwa.install_title'),
        'install_copy' => __('ship.pwa.install_copy'),
        'install_cta' => __('ship.pwa.install_cta'),
        'not_now' => __('ship.pwa.not_now'),
        'installed' => __('ship.pwa.installed'),
        'online' => __('ship.pwa.online'),
        'offline_banner' => __('ship.pwa.offline_banner'),
        'offline_last_known' => __('ship.pwa.offline_last_known'),
        'offline_last_number' => __('ship.pwa.offline_last_number'),
        'offline_no_status' => __('ship.pwa.offline_no_status'),
        'offline_updated' => __('ship.pwa.offline_updated'),
        'offline_retry' => __('ship.pwa.offline_retry'),
        'install_note' => __('ship.pwa.install_note'),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'es' ? 'es-US' : 'en-US' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#4d148c">
<meta name="robots" content="noindex, follow">
<title>{{ __('ship.pwa.offline_title') }} | FedEx</title>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/portal-assets/icons/icon-192.png" type="image/png">
<link rel="apple-touch-icon" href="/portal-assets/icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="FedEx">
<style>
  :root { --fedex-purple: #4d148c; --fedex-purple-dark: #2f0b57; --fedex-orange: #ff6200; --fedex-ink: #2f2f2f; --fedex-muted: #5c5d66; --fedex-line: #dfe0e8; --fedex-bg: #f4f4f7; }
  * { box-sizing: border-box; }
  html { -webkit-text-size-adjust: 100%; }
  body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; background: var(--fedex-bg); color: var(--fedex-ink); font-family: system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; line-height: 1.5; }
  a { color: var(--fedex-purple); }
  .offline-header { background: var(--fedex-purple); color: #fff; padding: 14px 18px calc(14px + env(safe-area-inset-top, 0px)); }
  .offline-header__inner { max-width: 760px; margin: 0 auto; display: flex; align-items: center; gap: 12px; }
  .offline-header__logo { display: inline-flex; align-items: center; gap: 10px; text-decoration: none; color: #fff; }
  .offline-header__logo img { height: 26px; width: auto; display: block; }
  .offline-header__title { font-size: 15px; font-weight: 600; letter-spacing: .01em; }
  .offline-main { flex: 1 0 auto; width: 100%; max-width: 760px; margin: 0 auto; padding: 28px 16px calc(40px + env(safe-area-inset-bottom, 0px)); }
  .offline-card { background: #fff; border: 1px solid var(--fedex-line); border-top: 5px solid var(--fedex-orange); border-radius: 8px; padding: 26px 22px; box-shadow: 0 6px 24px rgba(25, 12, 48, .07); }
  .offline-badge { display: inline-flex; align-items: center; justify-content: center; width: 56px; height: 56px; border-radius: 50%; background: #f1ecf8; color: var(--fedex-purple); margin-bottom: 14px; }
  .offline-badge svg { width: 28px; height: 28px; }
  h1 { margin: 0 0 8px; font-size: 32px; line-height: 1.15; font-weight: 500; color: var(--fedex-ink); }
  .offline-copy { margin: 0 0 18px; font-size: 16px; color: var(--fedex-muted); }
  .offline-actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
  .offline-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; padding: 0 22px; border-radius: 5px; border: 1px solid transparent; font: inherit; font-size: 15px; font-weight: 700; text-decoration: none; cursor: pointer; }
  .offline-btn--primary { background: var(--fedex-orange); border-color: var(--fedex-orange); color: #fff; }
  .offline-btn--primary:hover { background: #e45528; border-color: #e45528; }
  .offline-btn--ghost { background: #fff; border-color: var(--fedex-purple); color: var(--fedex-purple); }
  .offline-btn--ghost:hover { background: #faf7fd; }
  .offline-btn--text { background: transparent; border-color: transparent; color: var(--fedex-purple); text-decoration: underline; padding: 0 8px; }
  .offline-last { margin-top: 18px; background: #fff; border: 1px solid var(--fedex-line); border-left: 5px solid var(--fedex-purple); border-radius: 8px; padding: 18px 20px; }
  .offline-last[hidden], .offline-empty[hidden] { display: none; }
  .offline-eyebrow { margin: 0 0 4px; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--fedex-muted); }
  .offline-status { margin: 0 0 6px; font-size: 21px; font-weight: 700; color: var(--fedex-purple-dark); line-height: 1.25; overflow-wrap: anywhere; }
  .offline-meta { margin: 0; font-size: 13px; color: var(--fedex-muted); display: flex; flex-wrap: wrap; gap: 4px 14px; align-items: center; }
  .offline-meta strong { color: var(--fedex-ink); overflow-wrap: anywhere; }
  .offline-meta span[hidden] { display: none; }
  .offline-empty { margin: 18px 0 0; padding: 14px 16px; background: #fff8e6; border: 1px solid #e8cf8a; border-radius: 8px; font-size: 14px; color: #5c4300; }
  .offline-note { margin: 18px 0 0; font-size: 13px; line-height: 1.55; color: var(--fedex-muted); }
  .offline-note strong { color: var(--fedex-ink); }
  .offline-foot { max-width: 760px; margin: 0 auto; padding: 0 16px 24px; font-size: 12px; color: #767676; }
  @media (max-width: 520px) {
    .offline-main { padding-top: 18px; }
    .offline-card { padding: 20px 16px; }
    h1 { font-size: 26px; }
    .offline-actions .offline-btn { flex: 1 1 100%; }
  }
</style>
</head>
<body data-pwa-offline-page="1">
  <header class="offline-header">
    <div class="offline-header__inner">
      <a class="offline-header__logo" href="/" aria-label="FedEx">
        <img src="{{ $logo }}" alt="FedEx" width="88" height="25">
        <span class="offline-header__title">{{ __('ship.pwa.offline_title') }}</span>
      </a>
    </div>
  </header>

  <main class="offline-main" id="main">
    <section class="offline-card" aria-labelledby="offline-title">
      <span class="offline-badge" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 8.82a15 15 0 0 1 20 0"/><path d="M5 12.55a10.94 10.94 0 0 1 5.17-2.39"/><path d="M8.5 16.2a5 5 0 0 1 7 0"/><circle cx="12" cy="20" r="1"/><path d="M2 2l20 20"/></svg>
      </span>
      <h1 id="offline-title">{{ __('ship.pwa.offline_heading') }}</h1>
      <p class="offline-copy">{{ __('ship.pwa.offline_copy') }}</p>
      <div class="offline-actions">
        <button type="button" class="offline-btn offline-btn--primary" data-offline-retry>{{ __('ship.pwa.offline_retry') }}</button>
        <a class="offline-btn offline-btn--ghost" href="/portal/track">{{ __('ship.pwa.offline_track') }}</a>
        <a class="offline-btn offline-btn--text" href="/">{{ __('ship.pwa.offline_home') }}</a>
      </div>
    </section>

    {{-- Filled from localStorage by pwa.js after the last successful tracking lookup. --}}
    <section class="offline-last" data-offline-saved hidden aria-live="polite">
      <p class="offline-eyebrow" data-offline-status-label>{{ __('ship.pwa.offline_last_known') }}</p>
      <p class="offline-status" data-offline-status></p>
      <p class="offline-meta">
        <span>{{ __('ship.pwa.offline_last_number') }}: <strong data-offline-number></strong></span>
        <span data-offline-updated></span>
      </p>
    </section>
    <p class="offline-empty" data-offline-empty>{{ __('ship.pwa.offline_no_status') }}</p>

    <p class="offline-note">{{ __('ship.pwa.offline_note') }}</p>
  </main>

  <footer class="offline-foot">&copy; FedEx {{ date('Y') }}</footer>

  <script type="application/json" id="pwa-i18n">{!! json_encode($pwaI18n, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
  <script src="/portal-assets/pwa.js?v=20261214b" defer></script>
</body>
</html>
