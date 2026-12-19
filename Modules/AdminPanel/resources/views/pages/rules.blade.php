@extends('adminpanel::layouts.panel')
@section('title', __('Rules & Legal'))

@section('content')
    <form method="post" action="{{ route('admin.rules.update') }}" autocomplete="off">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <div data-tabs>
            <nav class="tabs">
                <a data-tab="rules">@lang('Rules')</a>
                <a data-tab="legal">@lang('Legal')</a>
                <a data-tab="privacy">@lang('Privacy Policy')</a>
                <a data-tab="terms">@lang('T&Cs')</a>
                <a data-tab="contact">@lang('Contact')</a>
            </nav>
            <section data-tab-panel="rules"><textarea name="rules_content">{{ $rules_content }}</textarea></section>
            <section data-tab-panel="legal"><textarea name="legal_content">{{ $legal_content }}</textarea></section>
            <section data-tab-panel="privacy"><textarea name="privacy_policy_content">{{ $privacy_policy_content }}</textarea></section>
            <section data-tab-panel="terms"><textarea name="terms_content">{{ $terms_content }}</textarea></section>
            <section data-tab-panel="contact"><textarea name="contact_content">{{ $contact_content }}</textarea></section>
        </div>
        <div class="actions-bar"><button type="submit">@lang('Save')</button></div>
    </form>
@endsection
