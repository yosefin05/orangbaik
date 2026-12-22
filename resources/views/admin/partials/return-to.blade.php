@php($__returnTo = \App\Support\ReturnUrl::forForm())
@if ($__returnTo)
    <input type="hidden" name="return_to" value="{{ $__returnTo }}">
@endif
