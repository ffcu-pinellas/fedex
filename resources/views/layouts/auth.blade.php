<!DOCTYPE html>
<html lang="en" data-beasties-container>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#4d148c">
<title>@yield('title', 'Login')</title>
<style>
/* Fallback layout for fdx-* design-system elements (FedEx app CSS below
   overrides these where it defines its own rules). */
fdx-grid,fdx-grid-row,fdx-grid-item,fdx-form-field,fdx-label,fdx-button-group,fdx-message{display:block}
fdx-grid-row{display:flex;flex-wrap:wrap}
fdx-grid-item{flex:1 1 100%;min-width:0}
fdx-form-field{position:relative;margin-bottom:18px;text-align:left}
fdx-label{display:block;font-weight:500;font-size:16px;color:#232323;margin-bottom:8px}
fdx-checkbox{display:inline-flex;vertical-align:middle;margin-right:8px}
fdx-message{color:#b9002b;font-size:14px;margin-top:8px}
fdx-suffix{position:absolute;right:2px;top:34px}
fdx-suffix button{background:none;border:0;color:#007ab7;cursor:pointer;font-family:inherit;font-size:13px;font-weight:700;letter-spacing:.04em;display:inline-flex;align-items:center;gap:4px;padding:6px 8px}
fdx-button-group{text-align:center}
input[fdxinput],input[fdxInput]{width:100%;height:56px;border:1px solid #767676;border-radius:2px;padding:0 48px 0 16px;font-family:inherit;font-size:16px;color:#232323;background:#fff;box-sizing:border-box}
input[fdxinput]:focus{border-color:#4d148c;outline:2px solid #4d148c;outline-offset:0}
h2#title{font-size:28px;font-weight:300;color:#333;text-align:center;margin:0 0 8px;line-height:1.25}
.wlgn-wrap{max-width:464px;margin:0 auto;padding:0 16px}
.mode-banner{background:#4d148c;color:#fff;text-align:center;font-size:13px;font-weight:600;letter-spacing:.02em;padding:9px 16px}
.flash-fdx{max-width:464px;margin:0 auto 16px;padding:12px 16px;border-radius:2px;font-size:15px}
.flash-fdx.ok{background:#e6f4ea;border:1px solid #1e7e34;color:#14532d}
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
</style>
<link rel="stylesheet" href="/portal-assets/fedex-shf/css/common-core_SHF.css">
@yield('auth-css')
<meta content="no-cache, no-store, must-revalidate" http-equiv="Cache-Control">
<meta content="no-cache" http-equiv="Pragma">
<meta content="0" http-equiv="Expires">
</head>
<body>
@if(!empty($mode) && in_array($mode, ['admin', 'staff'], true))
<div class="mode-banner">
  @if($mode === 'admin') Administrator sign-in — {{ url('/admin/login') }} · Restricted access for FedEx operations administrators.
  @else Staff sign-in — {{ url('/staff/login') }} · Restricted access for FedEx officers and staff.
  @endif
</div>
@endif
<main>
  <div class="fxg-main-content" style="margin:0 !important;max-width:unset !important">
    <div class="fdx-u-mt--16" style="padding-top:2em">
      @if(session('success'))<div class="flash-fdx ok">{{ session('success') }}</div>@endif
      @yield('content')
    </div>
  </div>
</main>
<script src="/portal-assets/fedex-shf/js/script.js?onSHFInit"></script>
<script src="/portal-assets/fedex-bridge.js?v=4" defer></script>
@stack('scripts')
</body>
</html>
