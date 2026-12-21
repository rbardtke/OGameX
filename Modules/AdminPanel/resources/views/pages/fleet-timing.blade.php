@extends('adminpanel::layouts.panel')
@section('title', 'Fleet Timing Control')

@section('content')
    <style>
        .mission-actions { display: flex; flex-direction: column; gap: 4px; align-items: flex-start; }
        .mission-actions form { display: flex; align-items: center; gap: 4px; }
        .mission-actions input[type=number] { width: 70px; padding: 3px 6px; }
        .mission-actions .btn { padding: 3px 8px; font-size: 12px; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .main > .card + .card { margin-top: 16px; }
    </style>

    <div class="card">
        <h2>Fleet Timing Control</h2>
        <div class="body">
            Active missions: <strong>{{ $missions->total() }}</strong>
            &nbsp;|&nbsp;
            Server time: <strong id="server-clock" class="mono"></strong>
            &nbsp;
            <button type="button" class="secondary" onclick="location.reload()">Refresh</button>
        </div>
    </div>

    <div class="grid two mt">
        <div class="card">
            <h2>Filter by player</h2>
            <form method="GET" action="{{ route('adminpanel.page', ['page' => 'fleet-timing']) }}" id="filter-form">
                <datalist id="player-datalist">
                    @foreach ($allUsers as $uid => $uname)
                        <option value="{{ $uname }} (#{{ $uid }})"></option>
                    @endforeach
                </datalist>
                <input type="hidden" name="user_id" id="player-user-id" value="{{ $filterUserId ?? '' }}">
                <div class="field">
                    <label for="player-search">Player <span class="muted">({{ $allUsers->count() }} active)</span>:</label>
                    <div class="btn-row" style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                        <input type="text" id="player-search"
                               list="player-datalist"
                               placeholder="Search..."
                               autocomplete="off"
                               value="{{ $filterUserId && isset($allUsers[$filterUserId]) ? $allUsers[$filterUserId].' (#'.$filterUserId.')' : '' }}">
                        <input type="submit" class="btn" value="Go">
                        @if ($filterUserId)
                            <a href="{{ route('adminpanel.page', ['page' => 'fleet-timing']) }}" class="btn secondary">Clear</a>
                        @endif
                    </div>
                </div>
                <div class="field">
                    <label for="per-page">Results per page:</label>
                    <div>
                        <select name="per_page" id="per-page" data-autosubmit>
                            @foreach ($perPageOptions as $option)
                                <option value="{{ $option }}" {{ $perPage === $option ? 'selected' : '' }}>
                                    {{ $option }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>
        </div>

        <div class="card">
            <h2>Global action</h2>
            <form method="POST" action="{{ route('admin.fleettiming.fast-forward-all') }}"
                  data-confirm="Fast-forward ALL active missions to arrive NOW?">
                @csrf
                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                @if ($filterUserId)
                    <input type="hidden" name="user_id" value="{{ $filterUserId }}">
                @endif
                <div class="body">
                    <p class="muted" style="margin-top: 0;">Sets time_arrival = now and time_holding = 0 for all visible missions.</p>
                    <input type="submit" class="btn danger"
                           value="{{ $filterUserId ? 'Arrive ALL now (this player)' : 'Arrive ALL now (all players)' }}">
                </div>
            </form>
        </div>
    </div>

    <div class="card mt">
        @if ($missions->isEmpty())
            <div class="body muted">No active fleet missions found.</div>
        @else
            <h2>Active missions</h2>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th class="num">ID</th>
                            <th>Player</th>
                            <th>Type</th>
                            <th>From</th>
                            <th>To</th>
                            <th class="num">Hold (s)</th>
                            <th>Departure</th>
                            <th>Arrival</th>
                            <th>Time Left</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($missions as $mission)
                            @php
                                $username    = $users[$mission->user_id] ?? "User #{$mission->user_id}";
                                $typeLabel   = $missionTypeLabels[$mission->mission_type] ?? "Type {$mission->mission_type}";
                                $timeLeft    = $mission->time_arrival - $now;
                                $holdingDisp = $mission->time_holding ? $mission->time_holding : '—';
                                $isAttack    = in_array($mission->mission_type, [1, 2]);
                                $isExped     = $mission->mission_type === 15;
                                $badgeClass  = $isAttack ? 'bad' : ($isExped ? 'ok' : '');
                            @endphp
                            <tr data-arrival="{{ $mission->time_arrival }}">
                                <td class="num">{{ $mission->id }}</td>
                                <td>
                                    <strong>{{ $username }}</strong>
                                    <span class="muted" style="font-size: 11px;">#{{ $mission->user_id }}</span>
                                </td>
                                <td><span class="badge {{ $badgeClass }}">{{ $typeLabel }}</span></td>
                                <td class="mono">{{ $mission->galaxy_from }}:{{ $mission->system_from }}:{{ $mission->position_from }}</td>
                                <td class="mono">{{ $mission->galaxy_to }}:{{ $mission->system_to }}:{{ $mission->position_to }}</td>
                                <td class="num muted">{{ $holdingDisp }}</td>
                                <td class="muted">{{ date('H:i:s', $mission->time_departure) }}</td>
                                <td>
                                    {{ date('H:i:s', $mission->time_arrival) }}<br>
                                    <span class="muted" style="font-size: 11px;">{{ date('d/m', $mission->time_arrival) }}</span>
                                </td>
                                <td>
                                    <span class="countdown mono"
                                          data-arrival="{{ $mission->time_arrival }}"
                                          style="color: {{ $timeLeft <= 0 ? '#f44' : ($timeLeft <= 60 ? '#f00' : ($timeLeft <= 300 ? '#f90' : '#6cf')) }};
                                                 font-weight: {{ $timeLeft <= 60 ? 'bold' : 'normal' }};">
                                        {{ $timeLeft > 0 ? gmdate('H:i:s', $timeLeft) : 'ARRIVED' }}
                                    </span>
                                    @if ($mission->time_holding)
                                        <br><span style="font-size: 11px; color: #f90;">+{{ gmdate('H:i:s', $mission->time_holding) }} hold</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="mission-actions">
                                        {{-- Arrive Now --}}
                                        <form method="POST" action="{{ route('admin.fleettiming.fast-forward') }}"
                                              data-confirm="Arrive mission #{{ $mission->id }} immediately?">
                                            @csrf
                                            <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                            <input type="hidden" name="mission_id" value="{{ $mission->id }}">
                                            <input type="submit" class="btn" value="Now">
                                        </form>
                                        {{-- Reduce Time --}}
                                        <form method="POST" action="{{ route('admin.fleettiming.reduce') }}">
                                            @csrf
                                            <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                            <input type="hidden" name="mission_id" value="{{ $mission->id }}">
                                            <span class="muted">−</span>
                                            <input type="number" name="minutes" value="60" min="1" max="10000">
                                            <span class="muted">min</span>
                                            <input type="submit" class="btn secondary" value="Reduce">
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="body">
                @if ($missions->lastPage() > 1)
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 6px;">
                        <div class="muted">
                            Showing {{ $missions->firstItem() }}–{{ $missions->lastItem() }} of {{ $missions->total() }} missions
                        </div>
                        <div class="pager" style="margin-top: 0;">
                            @if ($missions->onFirstPage())
                                <span class="muted">Previous</span>
                            @else
                                <a href="{{ $missions->previousPageUrl() }}">Previous</a>
                            @endif

                            @foreach ($missions->getUrlRange(max(1, $missions->currentPage() - 2), min($missions->lastPage(), $missions->currentPage() + 2)) as $page => $url)
                                @if ($page === $missions->currentPage())
                                    <span class="current">{{ $page }}</span>
                                @else
                                    <a href="{{ $url }}">{{ $page }}</a>
                                @endif
                            @endforeach

                            @if ($missions->hasMorePages())
                                <a href="{{ $missions->nextPageUrl() }}">Next</a>
                            @else
                                <span class="muted">Next</span>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="muted">
                        Showing {{ $missions->total() }} mission(s)
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var serverNow   = {{ $now }};
    var clientStart = Math.floor(Date.now() / 1000);

    function srvNow() {
        return serverNow + (Math.floor(Date.now() / 1000) - clientStart);
    }
    function pad(n) { return String(n).padStart(2, '0'); }
    function hms(sec) {
        if (sec <= 0) return 'ARRIVED';
        return pad(Math.floor(sec / 3600)) + ':' + pad(Math.floor((sec % 3600) / 60)) + ':' + pad(sec % 60);
    }

    function tick() {
        var t = srvNow();
        var cl = document.getElementById('server-clock');
        if (cl) {
            var d = new Date(t * 1000);
            cl.textContent = pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
        }
        document.querySelectorAll('.countdown[data-arrival]').forEach(function (el) {
            var diff = parseInt(el.dataset.arrival, 10) - t;
            el.textContent = hms(diff);
            el.style.color      = diff <= 0 ? '#f44' : (diff <= 60 ? '#f00' : (diff <= 300 ? '#f90' : '#6cf'));
            el.style.fontWeight = diff <= 60 ? 'bold' : 'normal';
        });
    }

    setInterval(tick, 1000);
    tick();
})();

// Results per page submits the filter form on change.
document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () { select.form.submit(); });
});

// Player datalist filter: the visible text is "Name (#N)", the hidden user_id field gets N.
(function () {
    var input    = document.getElementById('player-search');
    var hiddenId = document.getElementById('player-user-id');
    var form     = document.getElementById('filter-form');
    var datalist = document.getElementById('player-datalist');
    if (!input || !hiddenId || !datalist) return;

    var map = {};
    Array.prototype.forEach.call(datalist.options, function (o) {
        var match = o.value.match(/#(\d+)\)$/);
        if (match) { map[o.value] = match[1]; }
    });

    input.addEventListener('change', function () {
        var uid = map[this.value] || '';
        hiddenId.value = uid;
        if (uid) { form.submit(); }
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            var uid = map[this.value] || '';
            hiddenId.value = uid;
            form.submit();
        }
    });
})();
</script>
@endpush
