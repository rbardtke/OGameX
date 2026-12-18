@extends('ingame.layouts.main')

@section('content')

    @foreach (['success' => '#99cc00', 'error' => '#d43635'] as $key => $colour)
        @if (session($key))
            <div class="alert" style="color: {{ $colour }}; padding: 5px; text-align: center;">{{ session($key) }}</div>
        @endif
    @endforeach

    <style>
        #shopCategoriesAdmin table { width: 100%; border-collapse: collapse; }
        #shopCategoriesAdmin th { color: #6f9fc8; font-weight: normal; text-align: left; padding: 3px 4px; }
        #shopCategoriesAdmin td { padding: 2px 4px; border-bottom: 1px solid #1e2328; vertical-align: middle; }
        #shopCategoriesAdmin input.order { width: 30px; text-align: center; }
        #shopCategoriesAdmin input.label { width: 170px; }
        #shopCategoriesAdmin input.key { width: 120px; }
        #shopCategoriesAdmin .itemPic { width: 32px; height: 32px; background-size: 32px 32px; border: 1px solid #444; }
        #shopCategoriesAdmin .itemPic.r_common { border-color: #834b2d; }
        #shopCategoriesAdmin .itemPic.r_uncommon { border-color: #808080; }
        #shopCategoriesAdmin .itemPic.r_rare { border-color: #ba7f23; }
        #shopCategoriesAdmin .itemPic.r_epic { border-color: #854195; }
        #shopCategoriesAdmin tr.moved td { background: #1d2a1a; }
        #shopCategoriesAdmin .section { padding: 8px; }
        #shopCategoriesAdmin .buttons { padding: 8px; text-align: center; }
    </style>

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_items.shop_categories.admin_title') }}</h2>
        </div>

        <div id="buttonz">
            <div class="header"><h2>{{ __('t_items.shop_categories.admin_title') }}</h2></div>
            <div class="content" id="shopCategoriesAdmin">
                <form action="{{ route('admin.shopcategories.update') }}" method="post">
                    {{ csrf_field() }}
                    <p class="smallFont section">{{ __('t_items.shop_categories.admin_intro') }}</p>

                    <div class="section">
                        <p class="textBeefy">{{ __('t_items.shop_categories.admin_categories') }}</p>
                        <table>
                            <tr>
                                <th>{{ __('t_items.shop_categories.admin_order') }}</th>
                                <th>{{ __('t_items.shop_categories.admin_key') }}</th>
                                <th>{{ __('t_items.shop_categories.admin_label') }}</th>
                                <th>{{ __('t_items.shop_categories.admin_in_shop') }}</th>
                                <th>{{ __('t_items.shop_categories.admin_in_inventory') }}</th>
                                <th>{{ __('t_items.shop_categories.admin_delete') }}</th>
                            </tr>
                            @foreach ($categories as $i => $category)
                                <tr>
                                    <td><input type="text" class="textInput order" name="categories[{{ $i }}][order]" value="{{ ($i + 1) * 10 }}"></td>
                                    <td><input type="hidden" name="categories[{{ $i }}][key]" value="{{ $category['key'] }}">{{ $category['key'] }}</td>
                                    <td><input type="text" class="textInput label" name="categories[{{ $i }}][label]" value="{{ $category['label'] }}" placeholder="{{ $category['default_label'] }}"></td>
                                    <td><input type="checkbox" name="categories[{{ $i }}][shop]" value="1" @checked($category['shop'])></td>
                                    <td><input type="checkbox" name="categories[{{ $i }}][inventory]" value="1" @checked($category['inventory'])></td>
                                    <td><input type="checkbox" name="categories[{{ $i }}][delete]" value="1"></td>
                                </tr>
                            @endforeach
                            <tr>
                                <td>{{ __('t_items.shop_categories.admin_new') }}</td>
                                <td><input type="text" class="textInput key" name="new[key]" placeholder="{{ __('t_items.shop_categories.admin_key_hint') }}"></td>
                                <td><input type="text" class="textInput label" name="new[label]"></td>
                                <td><input type="checkbox" name="new[shop]" value="1" checked></td>
                                <td><input type="checkbox" name="new[inventory]" value="1" checked></td>
                                <td></td>
                            </tr>
                        </table>
                        <p class="smallFont">{{ __('t_items.shop_categories.admin_all_note') }}</p>
                    </div>

                    <div class="section">
                        <p class="textBeefy">{{ __('t_items.shop_categories.admin_items') }}</p>
                        <p><input type="text" class="textInput" id="shopCategoriesFilter" placeholder="{{ __('t_items.shop_categories.admin_filter') }}" style="width: 260px;"></p>
                        <table>
                            <tr>
                                <th></th>
                                <th>{{ __('t_items.shop_categories.admin_item') }}</th>
                                <th>{{ __('t_items.shop_categories.admin_duration') }}</th>
                                <th>{{ __('t_items.shop_categories.admin_price') }}</th>
                                <th>{{ __('t_items.shop_categories.admin_category') }}</th>
                            </tr>
                            @foreach ($items as $item)
                                <tr class="js_itemRow {{ $item['category'] !== $item['default'] ? 'moved' : '' }}" data-search="{{ strtolower($item['title'] . ' ' . $item['duration']) }}">
                                    <td><div class="itemPic r_{{ $item['rarity'] }}" style="background-image: url('{{ $item['image'] }}');"></div></td>
                                    <td>{{ $item['title'] }}</td>
                                    <td>{{ $item['duration'] }}</td>
                                    <td>{{ $item['price'] === null ? '—' : \OGame\Facades\AppUtil::formatNumber($item['price']) . ' DM' }}</td>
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
                        </table>
                    </div>

                    <div class="buttons">
                        <input type="submit" class="btn_blue" value="{{ __('t_items.shop_categories.admin_save') }}">
                        <button type="submit" class="btn_blue" name="reset" value="1" onclick="return confirm(@json(__('t_items.shop_categories.admin_reset_confirm')));">{{ __('t_items.shop_categories.admin_reset') }}</button>
                    </div>
                </form>
            </div>
            <div class="footer"></div>
        </div>
    </div>

    <script type="text/javascript">
        $('#shopCategoriesFilter').on('input', function () {
            var q = $(this).val().toLowerCase();
            $('.js_itemRow').each(function () { $(this).toggle(q === '' || $(this).data('search').indexOf(q) !== -1); });
        });
    </script>
@endsection
