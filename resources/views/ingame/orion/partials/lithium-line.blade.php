{{-- The account's Lithium and its storage, as live shows them under each tab's header. It counts up every second
     at the converting planets' rate and stops at the storage capacity (where conversion switches off). --}}
<div class="orionLithium" id="orion_lithium" data-amount="{{ $lithium }}" data-storage="{{ $lithium_storage }}" data-per-second="{{ $lithium_per_hour_now / 3600 }}">{{ __('t_orion.lithium') }}: <span class="js_lithium_amount">{{ \OGame\Facades\AppUtil::formatNumber($lithium) }}</span> / {{ \OGame\Facades\AppUtil::formatNumber($lithium_storage) }}</div>
@once
    <script type="text/javascript">
        (function () {
            var line = document.getElementById('orion_lithium');
            if (!line) {
                return;
            }
            var start = Date.now();
            var amount = parseFloat(line.dataset.amount), storage = parseFloat(line.dataset.storage), perSecond = parseFloat(line.dataset.perSecond);
            if (!(perSecond > 0) || amount >= storage) {
                return;
            }
            var target = line.querySelector('.js_lithium_amount');
            setInterval(function () {
                var now = Math.min(storage, amount + perSecond * (Date.now() - start) / 1000);
                target.textContent = Math.floor(now).toLocaleString('en-US');
            }, 1000);
        })();
    </script>
@endonce
