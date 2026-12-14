{{-- Minimal EN/ES switcher for guests: plain links, query only (?lang=en|es), nothing persisted. --}}
<div class="lang-switch" style="padding:12px 16px;font-size:13px;text-align:center;color:#58595b">
  <span>{{ __('fedex.language') }}:</span>
  <a href="?lang=en"@if(app()->getLocale() !== 'es') style="font-weight:700;color:#4d148c"@endif>{{ __('ui.user.account.english') }}</a>
  <span aria-hidden="true">/</span>
  <a href="?lang=es"@if(app()->getLocale() === 'es') style="font-weight:700;color:#4d148c"@endif>{{ __('ui.user.account.espanol') }}</a>
</div>
