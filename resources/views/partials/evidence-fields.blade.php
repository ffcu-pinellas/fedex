{{-- Reusable photo/document upload fields for claims and support tickets.
     Vars: $idPrefix (string, unique per form), $withKind (bool, default true for claims). --}}
@php $withKind = $withKind ?? true; @endphp
<div class="upload-grid">
  <div class="upload-field">
    <label class="f" for="{{ $idPrefix }}-photos">{{ __('claims.evidence.photos_label') }}</label>
    <input id="{{ $idPrefix }}-photos" class="upload-input" type="file" name="photos[]"
           accept="image/jpeg,image/png,image/webp" capture="environment" multiple>
    <p class="small upload-hint">{{ __('claims.evidence.photos_hint') }}</p>
  </div>
  <div class="upload-field">
    <label class="f" for="{{ $idPrefix }}-documents">{{ __('claims.evidence.documents_label') }}</label>
    <input id="{{ $idPrefix }}-documents" class="upload-input" type="file" name="documents[]"
           accept="application/pdf,image/jpeg,image/png,image/webp" multiple>
    <p class="small upload-hint">{{ __('claims.evidence.documents_hint') }}</p>
    @if($withKind)
      <label class="f" for="{{ $idPrefix }}-document-kind">{{ __('claims.evidence.document_kind_label') }}</label>
      <select id="{{ $idPrefix }}-document-kind" name="document_kind">
        <option value="invoice">{{ __('claims.kinds.invoice') }}</option>
        <option value="receipt">{{ __('claims.kinds.receipt') }}</option>
      </select>
    @endif
  </div>
</div>
