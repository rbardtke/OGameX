@extends('adminpanel::layouts.panel')
@section('title', __('t_items.shop_categories.admin_title'))

@section('content')
    <style>
        .shopcat input.order { width: 50px; text-align: center; }
        .shopcat input.label { width: 200px; }
        .shopcat input.key { width: 140px; }
        .shopcat .itemPic { width: 32px; height: 32px; background-size: 32px 32px; border: 1px solid #444; border-radius: 3px; }
        .shopcat .itemPic.r_common { border-color: #834b2d; }
        .shopcat .itemPic.r_uncommon { border-color: #808080; }
        .shopcat .itemPic.r_rare { border-color: #ba7f23; }
        .shopcat .itemPic.r_epic { border-color: #854195; }
        .shopcat tr.moved td { background: #1d2a1a; }
    </style>

    <form action="{{ route('admin.shopcategories.update') }}" method="post" class="shopcat">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <p class="muted">{{ __('t_items.shop_categories.admin_intro') }}</p>

        <div class="card">
            <h2>{{ __('t_items.shop_categories.admin_categories') }}</h2>
            <table>
                <thead>
                <tr>
                    <th>{{ __('t_items.shop_categories.admin_order') }}</th>
                    <th>{{ __('t_items.shop_categories.admin_key') }}</th>
                    <th>{{ __('t_items.shop_categories.admin_label') }}</th>
                    <th>{{ __('t_items.shop_categories.admin_in_shop') }}</th>
                    <th>{{ __('t_items.shop_categories.admin_in_inventory') }}</th>
                    <th>{{ __('t_items.shop_categories.admin_delete') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($categories as $i => $category)
                    <tr>
                        <td><input type="text" class="order" name="categories[{{ $i }}][order]" value="{{ ($i + 1) * 10 }}"></td>
                        <td><input type="hidden" name="categories[{{ $i }}][key]" value="{{ $category['key'] }}">{{ $category['key'] }}</td>
                        <td><input type="text" class="label" name="categories[{{ $i }}][label]" value="{{ $category['label'] }}" placeholder="{{ $category['default_label'] }}"></td>
                        <td><input type="checkbox" name="categories[{{ $i }}][shop]" value="1" @checked($category['shop'])></td>
                        <td><input type="checkbox" name="categories[{{ $i }}][inventory]" value="1" @checked($category['inventory'])></td>
                        <td><input type="checkbox" name="categories[{{ $i }}][delete]" value="1"></td>
                    </tr>
                @endforeach
                <tr>
                    <td>{{ __('t_items.shop_categories.admin_new') }}</td>
                    <td><input type="text" class="key" name="new[key]" placeholder="{{ __('t_items.shop_categories.admin_key_hint') }}"></td>
                    <td><input type="text" class="label" name="new[label]"></td>
                    <td><input type="checkbox" name="new[shop]" value="1" checked></td>
                    <td><input type="checkbox" name="new[inventory]" value="1" checked></td>
                    <td></td>
                </tr>
                </tbody>
            </table>
            <div class="body muted">{{ __('t_items.shop_categories.admin_all_note') }}</div>
        </div>

        <div class="card mt">
            <h2>{{ __('t_items.shop_categories.admin_items') }}</h2>
            <div class="body">
                <input type="text" id="shopCategoriesFilter" placeholder="{{ __('adminpanel::t_adminpanel.items_filter') }}" style="width: 320px;">
            </div>
            <table>
                <thead>
                <tr>
                    <th></th>
                    <th>{{ __('t_items.shop_categories.admin_item') }}</th>
                    <th>{{ __('t_items.shop_categories.admin_duration') }}</th>
                    <th class="num">{{ __('t_items.shop_categories.admin_price') }}</th>
                    <th>{{ __('t_items.shop_categories.admin_category') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($items as $item)
                    <tr class="js_itemRow {{ $item['category'] !== $item['default'] ? 'moved' : '' }}" data-search="{{ strtolower($item['title'] . ' ' . $item['duration']) }}">
                        <td><div class="itemPic r_{{ $item['rarity'] }}" style="background-image: url('{{ $item['image'] }}');"></div></td>
                        <td>{{ $item['title'] }}</td>
                        <td>{{ $item['duration'] }}</td>
                        <td class="num">{{ $item['price'] === null ? '—' : \OGame\Facades\AppUtil::formatNumber($item['price']) . ' DM' }}</td>
                        <td>
                            <select name="items[{{ $item['ref'] }}]">
                                <option value="" @selected($item['category'] === '')>{{ __('t_items.shop_categories.admin_only_all') }}</option>
                                @foreach ($labels as $key => $label)
                                    <option value="{{ $key }}" @selected($item['category'] === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="actions-bar">
            <button type="submit">{{ __('t_items.shop_categories.admin_save') }}</button>
            <button type="submit" class="danger" name="reset" value="1" data-confirm-click="{{ __('t_items.shop_categories.admin_reset_confirm') }}">{{ __('t_items.shop_categories.admin_reset') }}</button>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        // The reset button asks before it submits (the save button does not).
        document.querySelectorAll('button[data-confirm-click]').forEach(function (button) {
            button.addEventListener('click', function (e) { if (!confirm(button.dataset.confirmClick)) { e.preventDefault(); } });
        });
        document.getElementById('shopCategoriesFilter').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
        // Filter the item rows by title, duration and current category; every typed word must match (hidden rows
        // still submit their category).
        document.getElementById('shopCategoriesFilter').addEventListener('input', function () {
            var words = this.value.toLowerCase().split(/\s+/).filter(Boolean);
            document.querySelectorAll('.js_itemRow').forEach(function (row) {
                var select = row.querySelector('select');
                var text = row.dataset.search + ' ' + select.options[select.selectedIndex].text.toLowerCase();
                row.style.display = words.every(function (w) { return text.indexOf(w) !== -1; }) ? '' : 'none';
            });
        });
    </script>
@endpush
