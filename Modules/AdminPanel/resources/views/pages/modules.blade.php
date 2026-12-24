@extends('adminpanel::layouts.panel')
@section('title', __('t_ingame.modules.title'))

@section('content')
    @if (\OGame\Services\ModuleSlotService::hasSlot('admin.modules'))
        <div class="card" style="margin-bottom: 16px;">
            <h2>{{ __('t_ingame.modules.admin_controls') }}</h2>
            <div class="body">
                @moduleSlot('admin.modules')
            </div>
        </div>
    @endif

    <div class="card">
        <h2>{{ __('t_ingame.modules.installed') }}</h2>
        <div class="body" style="display: flex; justify-content: space-between; align-items: center; gap: 12px;">
            <span class="muted">
                <span class="pos">{{ $enabledCount }}</span> {{ __('t_ingame.modules.enabled') }}
                &nbsp;/&nbsp;
                <span>{{ $disabledCount }}</span> {{ __('t_ingame.modules.disabled') }}
            </span>
            <input id="moduleSearch" type="text" placeholder="{{ __('t_ingame.modules.search_placeholder') }}" style="width: 220px;">
        </div>

        @if (empty($modules))
            <div class="body muted">
                {!! __('t_ingame.modules.none_installed', ['command' => '<code>php artisan module:make Blog</code>']) !!}
            </div>
        @else
            <table id="modulelist">
                <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('t_ingame.modules.module') }}</th>
                    <th>{{ __('t_ingame.modules.version') }}</th>
                    <th class="num">{{ __('t_ingame.modules.priority') }}</th>
                    <th>{{ __('t_ingame.modules.status') }}</th>
                    <th>{{ __('t_ingame.modules.actions') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($modules as $module)
                    <tr>
                        <td>{{ $loop->iteration }}.</td>
                        <td title="{{ $module['description'] }}">
                            {{ $module['name'] }}
                            <span class="muted" style="font-size: 11px;">{{ $module['alias'] }}</span>
                        </td>
                        <td>{{ $module['version'] }}</td>
                        <td class="num">{{ $module['priority'] }}</td>
                        <td>
                            @if ($module['enabled'])
                                <span class="badge ok">{{ __('t_ingame.modules.enabled') }}</span>
                            @else
                                <span class="badge">{{ __('t_ingame.modules.disabled') }}</span>
                            @endif
                        </td>
                        <td>
                            <form action="{{ route('admin.modules.toggle') }}" method="POST" class="inline"
                                  @if ($module['enabled']) data-confirm="{{ __('t_ingame.modules.disable_confirm', ['module' => $module['name']]) }}" @endif>
                                @csrf
                                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                <input type="hidden" name="module" value="{{ $module['name'] }}">
                                <button type="submit" class="{{ $module['enabled'] ? 'secondary' : '' }}">{{ $module['enabled'] ? __('t_ingame.modules.disable') : __('t_ingame.modules.enable') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif

        <div class="body muted" style="font-size: 12px;">
            {!! __('t_ingame.modules.state_help', ['file' => '<code>storage/app/modules_statuses.json</code>', 'command' => '<code>php artisan module:enable|disable|list</code>']) !!}
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var input = document.getElementById('moduleSearch');
            if (!input) return;

            input.addEventListener('keyup', function () {
                var query = this.value.toLowerCase();
                document.querySelectorAll('#modulelist tbody tr').forEach(function (row) {
                    row.style.display = row.textContent.toLowerCase().indexOf(query) !== -1 ? '' : 'none';
                });
            });
        })();
    </script>
@endpush
