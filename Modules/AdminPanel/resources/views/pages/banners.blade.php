@extends('adminpanel::layouts.panel')
@section('title', __('t_banners.title'))

@section('content')
    <form action="{{ route('admin.banners.update') }}" method="post" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <div class="card">
            @include('ingame.admin.partials.banner-setup')
        </div>
        <div class="actions-bar">
            <button type="submit">{{ __('t_banners.save') }}</button>
            <button type="submit" class="danger" name="reset" value="1" formnovalidate onclick="return confirm(this.dataset.confirm);" data-confirm="{{ __('t_banners.reset_confirm') }}">{{ __('t_banners.reset') }}</button>
        </div>
    </form>
@endsection
