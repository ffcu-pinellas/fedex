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
[hidden]{display:none!important}
fdx-grid,fdx-grid-row,fdx-grid-item,fdx-form-field,fdx-label,fdx-button-group,fdx-message,fdx-checkbox,app-progress-bar,reg-app{display:block}
fdx-grid-row{display:flex;flex-wrap:wrap}
fdx-grid-item{flex:1 1 100%;min-width:0}
fdx-form-field{position:relative;margin-bottom:18px;text-align:left}
fdx-label{display:block;font-weight:500;font-size:16px;color:#232323;margin-bottom:8px}
fdx-checkbox{display:inline-flex;vertical-align:middle;margin-right:8px}
fdx-message{color:#b9002b;font-size:14px;margin-top:8px}
fdx-message[hidden]{display:none!important}
fdx-suffix{position:absolute;right:2px;top:34px}
fdx-suffix button{background:none;border:0;color:#007ab7;cursor:pointer;font-family:inherit;font-size:13px;font-weight:700;letter-spacing:.04em;display:inline-flex;align-items:center;gap:4px;padding:6px 8px}
fdx-button-group{text-align:center}
input[fdxinput],input[fdxInput]{width:100%;height:56px;border:1px solid #767676;border-radius:2px;padding:0 48px 0 16px;font-family:inherit;font-size:16px;color:#232323;background:#fff;box-sizing:border-box}
input[fdxinput]:focus,input[fdxInput]:focus{border-color:#4d148c;outline:2px solid #4d148c;outline-offset:0}
.wlgn-wrap input[type="text"],.wlgn-wrap input[type="email"],.wlgn-wrap input[type="password"],.wlgn-wrap input[type="tel"],.wlgn-wrap input[type="number"],.wlgn-wrap select,.wlgn-wrap textarea,
reg-app input[type="text"],reg-app input[type="email"],reg-app input[type="password"],reg-app input[type="tel"],reg-app input[type="number"],reg-app select,reg-app textarea{width:100%;height:52px;border:1px solid #767676;border-radius:2px;padding:0 14px;font-family:inherit;font-size:16px;color:#232323;background:#fff;box-sizing:border-box}
.wlgn-wrap input:focus,reg-app input:focus,.wlgn-wrap select:focus,reg-app select:focus{border-color:#4d148c;outline:2px solid #4d148c;outline-offset:0}
.wlgn-wrap input[type="checkbox"],reg-app input[type="checkbox"]{width:20px;height:20px;accent-color:#4d148c;padding:0}
.wreg-grey-form-wrapper{background:#f7f7fa;border:1px solid #e3e3ea;border-radius:4px;padding:28px 24px}
.registration-progress-bar{display:block;margin-bottom:24px}
.fdx-c-progress__indicators{display:flex;gap:8px;margin-top:10px}
.fdx-c-progress__indicators__button{flex:1;text-align:center;padding:8px 4px;border-top:4px solid #d9d9e3;color:#58595b;font-size:13px;font-weight:600}
.fdx-c-progress__indicators__button--active{border-top-color:#4d148c;color:#4d148c}
.fdx-c-progress__message{font-size:13px;color:#767676;text-transform:uppercase;letter-spacing:.06em}
h2#title{font-size:28px;font-weight:300;color:#333;text-align:center;margin:0 0 8px;line-height:1.25}
.wlgn-wrap{max-width:464px;margin:0 auto;padding:0 16px}
.mode-banner{background:#4d148c;color:#fff;text-align:center;font-size:13px;font-weight:600;letter-spacing:.02em;padding:9px 16px}
.flash-fdx{max-width:464px;margin:14px auto 0;padding:12px 16px;border-radius:2px;font-size:15px;background:#e6f4ea;border:1px solid #1e7e34;color:#14532d}
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
/* Simplified Header (static replica of FedEx SHF) */
.fedex-shf-header{background:#fff;border-bottom:1px solid #e3e3ea}
.fedex-shf-header .fxg-wrapper{max-width:1280px;margin:0 auto;padding:14px 22px;display:flex;align-items:center;gap:26px;flex-wrap:wrap}
.fedex-shf-logo{display:inline-block;width:130px;height:34px;background:url('/portal-assets/fedex-logo.png') left center/contain no-repeat}
.fedex-shf-nav{display:flex;gap:20px;align-items:center;flex-wrap:wrap}
.fedex-shf-nav a{color:#333;text-decoration:none;font-size:15px;font-weight:600;padding:8px 2px}
.fedex-shf-nav a:hover{color:#4d148c;text-decoration:underline}
.fedex-shf-right{margin-left:auto;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
.fedex-shf-search{display:flex;border:1px solid #767676;border-radius:2px;overflow:hidden}
.fedex-shf-search input{border:0;height:38px;padding:0 10px;font-family:inherit;font-size:14px;width:170px}
.fedex-shf-search button{background:#fff;border:0;border-left:1px solid #e3e3ea;color:#4d148c;font-weight:700;padding:0 12px;cursor:pointer;font-size:13px}
.fedex-shf-signin{border:2px solid #4d148c;color:#4d148c;border-radius:999px;padding:7px 16px;font-weight:700;font-size:13px;text-decoration:none;text-transform:uppercase;letter-spacing:.04em}
.fedex-shf-signin:hover{background:#4d148c;color:#fff}
/* Simplified Footer (static replica of FedEx SHF) */
.fedex-shf-footer{border-top:1px solid #e3e3ea;margin-top:56px;background:#fff}
.fedex-shf-footer .fxg-wrapper{max-width:1280px;margin:0 auto;padding:26px 22px}
.fedex-shf-footer-cols{display:flex;gap:36px;flex-wrap:wrap;margin-bottom:18px}
.fedex-shf-footer-cols h4{color:#4d148c;font-size:13px;text-transform:uppercase;letter-spacing:.08em;margin:0 0 10px}
.fedex-shf-footer-cols ul{list-style:none;margin:0;padding:0}
.fedex-shf-footer-cols li{margin:6px 0}
.fedex-shf-footer-cols a{color:#333;text-decoration:none;font-size:14px}
.fedex-shf-footer-cols a:hover{text-decoration:underline;color:#4d148c}
.fedex-shf-footer-bottom{border-top:1px solid #e3e3ea;padding-top:16px;display:flex;gap:18px;flex-wrap:wrap;color:#767676;font-size:13px;align-items:center}
.fedex-shf-footer-bottom a{color:#767676;text-decoration:none}
.fedex-shf-footer-bottom a:hover{text-decoration:underline}
.fedex-shf-footer-bottom .spacer{flex:1}
</style>
<link rel="stylesheet" href="/portal-assets/fedex-shf/css/common-core_SHF.css">
@yield('auth-css')
<meta content="no-cache, no-store, must-revalidate" http-equiv="Cache-Control">
<meta content="no-cache" http-equiv="Pragma">
<meta content="0" http-equiv="Expires">
</head>
<body>
<header class="fdx-simplified-header fedex-shf-header">
  <div class="fxg-nav fdx-sjson-c-nav">
    <div id="global-nav" class="fdx-sjson-c-nav__main fxg-wrapper">
      <a class="fdx-sjson-c-nav__main__logo fxg-header__logo fedex-shf-logo" href="/" aria-label="FedEx Home"><span class="fdx-sjson-u-visual-hidden" style="position:absolute;left:-9999px">Fedex Home</span></a>
      <nav class="fedex-shf-nav" aria-label="Primary">
        <a href="/en-us/shipping/ship-manager/login.html">Shipping</a>
        <a href="/portal/track">Tracking</a>
        <a href="https://www.office.fedex.com/en-us.html" rel="noopener">Design &amp; Print</a>
        <a href="/portal/locations">Locations</a>
        <a href="/portal/support">Support</a>
      </nav>
      <div class="fedex-shf-right">
        <form class="fedex-shf-search" method="GET" action="/portal/search" role="search">
          <input type="search" name="q" placeholder="Search FedEx" aria-label="Search FedEx website">
          <button type="submit">Search</button>
        </form>
        @auth
          <a class="fedex-shf-signin" href="{{ auth()->user()->dashboardPath() }}">My Dashboard</a>
        @else
          <a class="fedex-shf-signin" href="{{ url('/secure-login/en-us') }}">Sign Up or Log In</a>
        @endauth
      </div>
    </div>
  </div>
</header>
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
      @if(session('success'))<div class="flash-fdx">{{ session('success') }}</div>@endif
      @yield('content')
    </div>
  </div>
</main>
<footer class="fdx-simplified-footer fedex-shf-footer">
  <div class="fxg-wrapper">
    <div class="fedex-shf-footer-cols">
      <div>
        <h4>Customer Service</h4>
        <ul>
          <li><a href="/portal/support">Contact Us</a></li>
          <li><a href="/portal/track">Track a Package</a></li>
          <li><a href="/portal/locations">Locations</a></li>
        </ul>
      </div>
      <div>
        <h4>Shipping</h4>
        <ul>
          <li><a href="/en-us/shipping/ship-manager/login.html">Ship Manager</a></li>
          <li><a href="/portal/ship">Rates &amp; Ship</a></li>
          <li><a href="/en-us/shipping/hold-at-location.html">Hold at Location</a></li>
        </ul>
      </div>
      <div>
        <h4>About FedEx</h4>
        <ul>
          <li><a href="/">FedEx Home</a></li>
          <li><a href="{{ url('/register') }}">Register</a></li>
          <li><a href="{{ url('/secure-login/en-us') }}">Log In</a></li>
        </ul>
      </div>
    </div>
    <div class="fedex-shf-footer-bottom">
      <span>© {{ date('Y') }} FedEx. All rights reserved.</span>
      <a href="/portal/support">Terms of Use</a>
      <a href="/portal/support">Privacy Policy</a>
      <a href="/portal/support">Security</a>
      <a href="/portal/support">Accessibility</a>
      <span class="spacer"></span>
      <span>United States</span>
    </div>
  </div>
</footer>
<script src="/portal-assets/fedex-bridge.js?v=5" defer></script>
@stack('scripts')
</body>
</html>
