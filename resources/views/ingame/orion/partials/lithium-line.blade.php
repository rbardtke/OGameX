{{-- The account's Lithium and its storage, as live shows them under each tab's header. --}}
<div class="orionLithium" id="orion_lithium">{{ __('t_orion.lithium') }}: {{ \OGame\Facades\AppUtil::formatNumber($lithium) }} / {{ \OGame\Facades\AppUtil::formatNumber($lithium_storage) }}</div>
