{{-- Status and error lines shown at the top of a card. $bag: the error bag of the form. --}}
@if (session('status'))
    <p class="msg ok" role="status">{{ session('status') }}</p>
@endif
@if (session('ban_message'))
    <p class="msg err" role="alert">{{ session('ban_message') }}</p>
@endif
@foreach ($fields as $field)
    @if ($bag->has($field))
        <p class="msg err" role="alert">{{ $bag->first($field) }}</p>
    @endif
@endforeach
