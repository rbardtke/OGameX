{{-- A searchable picker (see ItemPicker and the script in the panel layout). Expects $list (the id of the page's
     option list, rendered once with partials.item-picker-options), $name, $value and $label (the current choice). --}}
<span class="picker">
    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    <input type="text" data-picker="{{ $list }}" value="{{ $label }}" data-label="{{ $label }}" title="{{ $label }}" placeholder="{{ __('adminpanel::t_adminpanel.picker_placeholder') }}" autocomplete="off" spellcheck="false">
    <button type="button" class="picker-clear" title="{{ __('adminpanel::t_adminpanel.picker_clear') }}" aria-label="{{ __('adminpanel::t_adminpanel.picker_clear') }}">&times;</button>
</span>
