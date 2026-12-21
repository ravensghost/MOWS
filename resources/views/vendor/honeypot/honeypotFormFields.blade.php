{{-- resources/views/vendor/honeypot/honeypotFormFields.blade.php --}}
@if($enabled)
    <div id="{{ $nameFieldName }}_wrap" class="hidden" aria-hidden="true">
        <input id="{{ $nameFieldName }}"
               name="{{ $nameFieldName }}"
               type="text"
               value=""
               autocomplete="off"
               tabindex="-1">
        <input name="{{ $validFromFieldName }}"
               type="hidden"
               value="{{ $encryptedValidFrom }}"
               autocomplete="off"
               tabindex="-1">
    </div>
@endif