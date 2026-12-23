{{-- The fields of the event banner setup, used by the classic admin page and the Admin Panel. --}}
<style>
    .bannerSetup { padding: 10px 14px; }
    .bannerSetup h3 { margin: 14px 0 6px; font-size: 13px; font-weight: 600; color: #6f9fc8; }
    .bannerSetup h3:first-child { margin-top: 0; }
    .bannerSetup .note { opacity: .7; font-size: 11px; }
    .bannerSetup .line { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; margin-bottom: 8px; }
    .bannerSetup .bannerRow { display: flex; gap: 14px; padding: 10px; margin-bottom: 10px; border: 1px solid #2b333c; border-radius: 4px; }
    .bannerSetup .bannerRow.off { opacity: .65; }
    .bannerSetup .thumb { flex: none; width: 48px; height: 240px; object-fit: contain; object-position: top; background: #0b0f13; }
    .bannerSetup .fields { flex: 1; min-width: 0; display: grid; grid-template-columns: 90px minmax(0, 1fr); gap: 6px 10px; align-items: center; }
    .bannerSetup .fields .wide { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 6px 16px; align-items: center; }
    .bannerSetup input[type=text], .bannerSetup select { width: 320px; max-width: 100%; box-sizing: border-box; }
    .bannerSetup input.number { width: 60px; text-align: center; }
    .bannerSetup input[type=file] { max-width: 100%; }
    .bannerSetup table { width: 100%; border-collapse: collapse; }
    .bannerSetup th, .bannerSetup td { text-align: left; padding: 4px 6px; }
    .bannerSetup .state { font-weight: 600; }
    .bannerSetup .state.shown, .bannerSetup .state.running { color: #99cc00; }
    .bannerSetup .state.hidden { color: #ffa500; }
    .bannerSetup .state.waiting, .bannerSetup .state.off { opacity: .7; }
</style>

<div class="bannerSetup">
    <p class="note">{{ __('t_banners.intro') }}</p>

    <h3>{{ __('t_banners.overlap') }}</h3>
    <div class="line">
        <label>{{ __('t_banners.display') }}
            <select name="display">
                <option value="rotate" @selected($display === 'rotate')>{{ __('t_banners.display_rotate') }}</option>
                <option value="first" @selected($display === 'first')>{{ __('t_banners.display_first') }}</option>
                @foreach ($banners as $banner)
                    <option value="{{ $banner['id'] }}" @selected($display === (string)$banner['id'])>{{ __('t_banners.display_picked', ['id' => $banner['id'], 'title' => $banner['title'] !== '' ? $banner['title'] : $whenOptions[$banner['when']]]) }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('t_banners.seconds') }}
            <input type="number" class="number" name="seconds" min="0" max="3600" value="{{ $seconds }}">
        </label>
        <span class="note">{{ __('t_banners.seconds_hint') }}</span>
    </div>

    <h3>{{ __('t_banners.events') }}</h3>
    <table>
        <tr>
            <th>{{ __('t_banners.event') }}</th>
            <th></th>
            <th>{{ __('t_banners.event_banners') }}</th>
        </tr>
        @foreach ($events as $event)
            <tr>
                <td>{{ $event['title'] }}</td>
                <td class="state {{ $event['active'] ? 'running' : 'waiting' }}">{{ __($event['active'] ? 't_banners.running' : 't_banners.not_running') }}</td>
                <td>{{ $event['banners'] > 0 ? $event['banners'] : __('t_banners.event_without_banner') }}</td>
            </tr>
        @endforeach
    </table>

    <h3>{{ __('t_banners.banners') }}</h3>
    @foreach ([...$banners, null] as $i => $banner)
        <div class="bannerRow {{ $banner !== null && !$banner['enabled'] ? 'off' : '' }}">
            <img class="thumb js_bannerThumb" src="{{ $banner['image'] ?? '/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif' }}" alt="">
            <div class="fields">
                <div class="wide">
                    <strong>{{ $banner === null ? __('t_banners.new') : '#' . $banner['id'] }}</strong>
                    @if ($banner !== null)
                        <input type="hidden" name="banners[{{ $i }}][id]" value="{{ $banner['id'] }}">
                        <span class="state {{ $banner['status'] }}">{{ __('t_banners.status_' . $banner['status']) }}</span>
                    @endif
                    <label>{{ __('t_banners.order') }}
                        <input type="number" class="number" name="banners[{{ $i }}][order]" value="{{ ($i + 1) * 10 }}">
                    </label>
                    <label><input type="checkbox" name="banners[{{ $i }}][enabled]" value="1" @checked($banner['enabled'] ?? true)> {{ __('t_banners.enabled') }}</label>
                    @if ($banner !== null)
                        <label><input type="checkbox" name="banners[{{ $i }}][delete]" value="1"> {{ __('t_banners.delete') }}</label>
                    @endif
                </div>
                <span>{{ __('t_banners.image') }}</span>
                <div>
                    <select name="banners[{{ $i }}][image]" class="js_bannerImage">
                        <option value="">{{ __('t_banners.choose_image') }}</option>
                        @foreach (array_unique([...$images, ...($banner === null ? [] : [$banner['image']])]) as $image)
                            <option value="{{ $image }}" @selected($image === ($banner['image'] ?? null))>{{ basename($image) }}</option>
                        @endforeach
                    </select>
                    {{ __('t_banners.upload') }}
                    <input type="file" class="js_bannerUpload" name="banners[{{ $i }}][upload]" accept="image/jpeg,image/png,image/gif,image/webp">
                    <div class="note">{{ __('t_banners.image_hint', ['size' => $maxImageSize]) }}</div>
                </div>
                <span>{{ __('t_banners.name') }}</span>
                <input type="text" class="textInput" name="banners[{{ $i }}][title]" maxlength="100" value="{{ $banner['title'] ?? '' }}">
                <span>{{ __('t_banners.link') }}</span>
                <input type="text" class="textInput" name="banners[{{ $i }}][link]" pattern="\s*((/(?![/\\])|https?://)[^\s&quot;&lt;&gt;]*)?\s*" value="{{ $banner['link'] ?? '' }}" placeholder="{{ __('t_banners.link_hint') }}" title="/shop, https://…">
                <span>{{ __('t_banners.when') }}</span>
                <select name="banners[{{ $i }}][when]" class="js_bannerWhen">
                    @foreach ($whenOptions as $key => $label)
                        <option value="{{ $key }}" @selected($key === ($banner['when'] ?? null))>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="wide js_bannerPeriod">
                    <label>{{ __('t_banners.start') }} <input type="datetime-local" name="banners[{{ $i }}][start]" value="{{ $banner['start'] ?? '' }}"></label>
                    <label>{{ __('t_banners.end') }} <input type="datetime-local" name="banners[{{ $i }}][end]" value="{{ $banner['end'] ?? '' }}"></label>
                    <span class="note">{{ __('t_banners.period_hint') }}</span>
                </div>
            </div>
        </div>
    @endforeach
</div>

<script>
    document.querySelectorAll('.bannerSetup .bannerRow').forEach(function (row) {
        var when = row.querySelector('.js_bannerWhen');
        var thumb = row.querySelector('.js_bannerThumb');
        var empty = thumb.src;
        // Start and end only matter for a set period.
        function period() { row.querySelector('.js_bannerPeriod').style.display = when.value === 'period' ? '' : 'none'; }
        // The in-game select boxes report changes through jQuery only.
        function onChange(element, handler) {
            if (window.jQuery) { jQuery(element).on('change', handler); } else { element.addEventListener('change', handler); }
        }
        onChange(when, period);
        onChange(row.querySelector('.js_bannerImage'), function () { thumb.src = this.value || empty; });
        onChange(row.querySelector('.js_bannerUpload'), function () { if (this.files[0]) { thumb.src = URL.createObjectURL(this.files[0]); } });
        period();
    });
</script>
