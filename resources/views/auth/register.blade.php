@extends('layouts.auth')
@section('title', 'FedEx user ID and account registration')
@section('auth-css')
<link rel="stylesheet" href="/portal-assets/fedex-register/styles.css">
@endsection
@section('content')
<div style="max-width:760px;margin:0 auto;padding:0 16px">
<reg-app>
  <app-registration-progress>
    <app-progress-bar class="registration-progress-bar" ariaLabel="Registration progress" activeStepLabel="Contact details" style="display:block;margin-bottom:24px">
      <div class="fdx-c-progress" role="progressbar" aria-valuemin="1" aria-valuemax="3" aria-valuenow="1" aria-label="Registration progress" aria-valuetext="Step 1 of 3: Contact details">
        <div class="fdx-c-progress__message">Step 1 of 3</div>
        <div class="fdx-c-progress__indicators" aria-hidden="true">
          <span class="progress-button fdx-c-progress__indicators__button fdx-c-progress__indicators__button--active"><span class="fdx-c-progress__indicators__button__text">Contact details</span></span>
          <span class="progress-button fdx-c-progress__indicators__button"><span class="fdx-c-progress__indicators__button__text">Account details</span></span>
          <span class="progress-button fdx-c-progress__indicators__button"><span class="fdx-c-progress__indicators__button__text">Complete</span></span>
        </div>
      </div>
    </app-progress-bar>
  </app-registration-progress>

  <div class="wreg-grey-form-wrapper">
    <form id="register-form" method="POST" action="{{ route('portal.register.post') }}" novalidate>
      @csrf
      <input type="hidden" name="name" id="fullName">
      <input type="hidden" name="password_confirmation" id="password_confirmation">

      <h2 class="fdx-c-heading fdx-c-heading--h4 fdx-u-align--center fdx-u-mb--6">Create a user ID</h2>

      <fdx-form-field>
        <fdx-label id="email_label" for="email">Email address</fdx-label>
        <app-email-input identifier="email">
          <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required>
        </app-email-input>
      </fdx-form-field>

      <div class="fdx-u-mb--4">
        <fdx-checkbox><input type="checkbox" id="useMyOwnUserId" value="1"></fdx-checkbox>
        <fdx-label for="useMyOwnUserId">Use a different user ID</fdx-label>
      </div>
      <fdx-form-field id="userIdField" hidden>
        <fdx-label id="userId_label" for="userId">User ID</fdx-label>
        <input id="userId" type="email" autocomplete="username" placeholder="name@example.com">
        <div class="fdx-c-form__hint">Your user ID must be a valid email address — it is how you will sign in.</div>
      </fdx-form-field>

      <fdx-form-field>
        <fdx-label id="password_label" for="password">Password</fdx-label>
        <app-password-input identifier="password">
          <input id="password" name="password" type="password" autocomplete="new-password" required>
        </app-password-input>
        <div class="fdx-c-form__hint" id="passwordRules">Your password must be at least 8 characters long and include a combination of letters and numbers.</div>
      </fdx-form-field>

      <h2 class="fdx-c-heading fdx-c-heading--h4 fdx-u-align--center fdx-u-my--8">Contact information</h2>

      <div class="fdx-o-gridhd">
        <div class="fdx-o-gridhd__row fdx-o-gridhd__row--guttered-medium">
          <div class="fdx-o-gridhd__item--24 fdx-o-gridhd__item--12@medium">
            <fdx-form-field>
              <fdx-label for="first_name">First name</fdx-label>
              <input id="first_name" name="first_name" type="text" autocomplete="given-name" value="{{ old('first_name') }}" required>
            </fdx-form-field>
          </div>
          <div class="fdx-o-gridhd__item--24 fdx-o-gridhd__item--12@medium">
            <fdx-form-field>
              <fdx-label for="last_name">Last name</fdx-label>
              <input id="last_name" name="last_name" type="text" autocomplete="family-name" value="{{ old('last_name') }}" required>
            </fdx-form-field>
          </div>
        </div>
      </div>

      <fdx-form-field>
        <fdx-label for="phone">Phone number</fdx-label>
        <div style="display:flex;gap:10px">
          <select id="countryCallingCode" aria-label="Country calling code" style="max-width:150px">
            <option value="+1" selected>+1 (US)</option>
            <option value="+44">+44 (UK)</option>
            <option value="+1">+1 (CA)</option>
            <option value="+52">+52 (MX)</option>
            <option value="+49">+49 (DE)</option>
            <option value="+61">+61 (AU)</option>
            <option value="+81">+81 (JP)</option>
            <option value="+91">+91 (IN)</option>
          </select>
          <input id="phone" name="phone" type="tel" autocomplete="tel" value="{{ old('phone') }}">
        </div>
      </fdx-form-field>

      <fdx-form-field>
        <fdx-label for="address1">Street address</fdx-label>
        <input id="address1" name="address_line1" type="text" autocomplete="street-address" value="{{ old('address_line1') }}">
      </fdx-form-field>
      <fdx-form-field>
        <fdx-label for="address2">Apartment, suite, etc. <span class="fdx-u-fontsize--small">(optional)</span></fdx-label>
        <input id="address2" name="address_line2" type="text" value="{{ old('address_line2') }}">
      </fdx-form-field>
      <div class="fdx-o-gridhd__row fdx-o-gridhd__row--guttered-medium" style="display:flex;gap:16px;flex-wrap:wrap">
        <div style="flex:1 1 200px">
          <fdx-form-field>
            <fdx-label for="city">City</fdx-label>
            <input id="city" name="city" type="text" autocomplete="address-level2" value="{{ old('city') }}">
          </fdx-form-field>
        </div>
        <div style="flex:1 1 160px">
          <fdx-form-field>
            <fdx-label for="state">State / Province</fdx-label>
            <input id="state" name="state" type="text" autocomplete="address-level1" value="{{ old('state') }}">
          </fdx-form-field>
        </div>
        <div style="flex:1 1 160px">
          <fdx-form-field>
            <fdx-label for="postal">ZIP / Postal code</fdx-label>
            <input id="postal" name="postal" type="text" autocomplete="postal-code" value="{{ old('postal') }}">
          </fdx-form-field>
        </div>
      </div>
      <fdx-form-field>
        <fdx-label for="country">Country</fdx-label>
        <select id="country" name="country">
          <option value="US" selected>United States</option>
          <option value="CA">Canada</option>
          <option value="MX">Mexico</option>
          <option value="GB">United Kingdom</option>
          <option value="DE">Germany</option>
          <option value="AU">Australia</option>
          <option value="JP">Japan</option>
          <option value="IN">India</option>
        </select>
      </fdx-form-field>

      <div class="fdx-u-mb--4">
        <fdx-checkbox><input type="checkbox" id="consentMarketing" name="consent_marketing" value="1"></fdx-checkbox>
        <fdx-label for="consentMarketing">Email me about FedEx products, services and offers.</fdx-label>
      </div>
      <div class="fdx-u-mb--4">
        <fdx-checkbox><input type="checkbox" id="terms" required></fdx-checkbox>
        <fdx-label for="terms">I agree to the FedEx Terms and Conditions and Privacy Policy.</fdx-label>
      </div>

      <div class="action-bar fdx-u-mt--8" style="text-align:center">
        <button fdkButton="" type="submit" data-test-id="contactFormSubmitButton" id="registerSubmit" class="fdx-c-button fdx-c-button--primary fdx-c-button--full-width fdx-c-button--responsive">Create user ID</button>
      </div>
    </form>
  </div>

  <p style="text-align:center;margin-top:24px">Already have a user ID? <a href="{{ url('/secure-login/en-us') }}">Log in</a></p>
</reg-app>
</div>

<script>
(function () {
  var form = document.getElementById('register-form');
  var email = document.getElementById('email');
  var userIdToggle = document.getElementById('useMyOwnUserId');
  var userIdField = document.getElementById('userIdField');
  var userId = document.getElementById('userId');
  userIdToggle.addEventListener('change', function () {
    userIdField.hidden = !userIdToggle.checked;
    if (userIdToggle.checked) userId.focus();
  });
  form.addEventListener('submit', function (e) {
    var first = document.getElementById('first_name').value.trim();
    var last = document.getElementById('last_name').value.trim();
    document.getElementById('fullName').value = (first + ' ' + last).trim();
    document.getElementById('password_confirmation').value = document.getElementById('password').value;
    if (userIdToggle.checked && userId.value.trim()) {
      email.value = userId.value.trim();
    }
    if (!document.getElementById('terms').checked) {
      e.preventDefault();
      document.getElementById('terms').focus();
    }
  });
})();
</script>
@endsection
