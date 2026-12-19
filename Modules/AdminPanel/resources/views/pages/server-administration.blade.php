@extends('adminpanel::layouts.panel')
@section('title', __('Server Administration'))

@section('content')
    @php
        $attackBlockDateValue = $attackBlockUntil > 0
            ? \Illuminate\Support\Carbon::createFromTimestamp($attackBlockUntil)->format('Y-m-d')
            : '';
        $attackBlockTimeValue = $attackBlockUntil > 0
            ? \Illuminate\Support\Carbon::createFromTimestamp($attackBlockUntil)->format('H:i')
            : '';
        $nothingFlagged = $sharedIpGroups->isEmpty() && $botSuspects->isEmpty();
        $totalDismissed = $dismissedIpCount + $dismissedSuspectCount;
    @endphp

    <style>
        .sa-small { font-size: 12px; }
        .sa-scroll { max-height: 420px; overflow-y: auto; }
        .sa-group { padding: 12px 16px; border-bottom: 1px solid var(--line); }
        .sa-group:last-child { border-bottom: 0; }
        .sa-group-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 8px; }
        .sa-section-head { padding: 8px 16px; background: var(--panel-2); color: var(--muted); font-size: 11px; text-transform: uppercase; letter-spacing: .8px; border-bottom: 1px solid var(--line); }
        .sa-section-head .muted { text-transform: none; letter-spacing: 0; margin-left: 8px; }
        .sa-actions { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
        .sa-actions form { display: inline; margin: 0; }
        .sa-actions button { padding: 3px 10px; font-size: 12px; }
        .sa-warn { color: var(--bad); }
        code { background: var(--panel-2); padding: 2px 6px; border-radius: 3px; }
        .sa-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .sa-transfers { margin: 8px 0 4px; font-size: 12px; color: var(--muted); }
        .sa-transfers .badge { margin: 2px 6px 2px 0; }
    </style>

    <div data-tabs>
        <nav class="tabs">
            <a data-tab="flagged">@lang('Flagged Accounts')</a>
            <a data-tab="bans">@lang('Ban a Player')</a>
            <a data-tab="stuck">@lang('Stuck Fleet Missions')</a>
            <a data-tab="detection">@lang('Bot Detection Settings')</a>
            <a data-tab="attack-block">@lang('Attack Block')</a>
            <a data-tab="masquerade">@lang('Masquerade as User')</a>
        </nav>

        {{-- ===== FLAGGED ACCOUNTS ===== --}}
        <section data-tab-panel="flagged">
            <div class="card">
                <h2>@lang('Flagged Accounts')</h2>
                @if ($nothingFlagged)
                    <div class="body">
                        No suspicious accounts detected.
                        @if ($totalDismissed > 0)
                            <span class="muted sa-small">({{ $totalDismissed }} dismissed)</span>
                        @endif
                    </div>
                @else
                    <div class="sa-scroll">

                        {{-- Shared IP groups --}}
                        @if ($sharedIpGroups->isNotEmpty())
                            <div class="sa-section-head">
                                Shared IP Groups
                                @if ($dismissedIpCount > 0)
                                    <span class="muted">({{ $dismissedIpCount }} dismissed)</span>
                                @endif
                            </div>
                            @foreach ($sharedIpGroups as $group)
                                <div class="sa-group">
                                    <div class="sa-group-head">
                                        <span>
                                            <strong>{{ $group['type'] }}:</strong>
                                            <code>{{ $group['ip'] }}</code>
                                            @if ($group['cross_missions']->isNotEmpty())
                                                <span class="badge bad">&#9888; Cross-account missions detected</span>
                                            @endif
                                        </span>
                                        <span class="sa-actions">
                                            <form action="{{ route('admin.server-administration.dismiss') }}" method="post">
                                                @csrf
                                                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                <input type="hidden" name="type" value="shared_ip">
                                                <input type="hidden" name="value" value="{{ $group['ip'] }}">
                                                <button type="submit" class="secondary" title="Hide this IP group from the panel">Dismiss</button>
                                            </form>
                                        </span>
                                    </div>

                                    <table>
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Username</th>
                                                <th>Email</th>
                                                <th>Registered</th>
                                                <th>Last Active</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($group['users'] as $user)
                                                <tr>
                                                    <td>{{ $user->id }}</td>
                                                    <td>
                                                        {{ $user->username }}
                                                        @if ($user->hasRole('admin'))
                                                            <span class="badge warn">[ADMIN]</span>
                                                        @endif
                                                    </td>
                                                    <td>{{ $user->email }}</td>
                                                    <td>{{ $user->created_at?->format('Y-m-d') }}</td>
                                                    <td>{{ $user->time ? \Illuminate\Support\Carbon::createFromTimestamp((int)$user->time)->format('Y-m-d H:i') : '-' }}</td>
                                                    <td>
                                                        @if ($user->isBanned())
                                                            <span class="badge bad">Banned</span>
                                                        @else
                                                            <span class="badge ok">Active</span>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        <div class="sa-actions">
                                                            @if (!$user->hasRole('admin') && !$user->isBanned())
                                                                <form action="{{ route('admin.server-administration.ban') }}" method="post">
                                                                    @csrf
                                                                    <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                                    <input type="hidden" name="username" value="{{ $user->username }}">
                                                                    <input type="hidden" name="reason" value="Multi-account violation">
                                                                    <input type="hidden" name="duration" value="permanent">
                                                                    <button type="submit" class="danger">Quick Ban</button>
                                                                </form>
                                                            @elseif (!$user->hasRole('admin') && $user->isBanned())
                                                                <form action="{{ route('admin.server-administration.unban') }}" method="post">
                                                                    @csrf
                                                                    <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                                    <input type="hidden" name="user_id" value="{{ $user->id }}">
                                                                    <button type="submit">Unban</button>
                                                                </form>
                                                            @else
                                                                <span class="muted">—</span>
                                                            @endif
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>

                                    @if ($group['cross_missions']->isNotEmpty())
                                        @php
                                            // Aggregate transport totals by direction to surface one-sided pushing.
                                            $transferByDir = [];
                                            foreach ($group['cross_missions'] as $m) {
                                                if ($m->mission_type !== 3) { continue; }
                                                $dir = $m->sender_username . '→' . $m->target_username;
                                                if (!isset($transferByDir[$dir])) {
                                                    $transferByDir[$dir] = ['from' => $m->sender_username, 'to' => $m->target_username, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'count' => 0];
                                                }
                                                $transferByDir[$dir]['metal']      += $m->metal;
                                                $transferByDir[$dir]['crystal']    += $m->crystal;
                                                $transferByDir[$dir]['deuterium']  += $m->deuterium;
                                                $transferByDir[$dir]['count']++;
                                            }
                                        @endphp

                                        @if (!empty($transferByDir))
                                            <div class="sa-transfers">
                                                Resource transfer totals by direction:
                                                @foreach ($transferByDir as $dir => $t)
                                                    <span class="badge">
                                                        <strong>{{ $t['from'] }} → {{ $t['to'] }}</strong>:
                                                        {{ number_format($t['metal'] + $t['crystal'] + $t['deuterium']) }} total res
                                                        ({{ $t['count'] }}×)
                                                    </span>
                                                @endforeach
                                                @if (count($transferByDir) === 1)
                                                    <span class="badge bad">&#9888; One-directional</span>
                                                @endif
                                            </div>
                                        @endif

                                        <div class="sa-small muted mt">Fleet missions between these accounts (most recent 20):</div>
                                        <table class="sa-small">
                                            <thead>
                                                <tr>
                                                    <th>Type</th>
                                                    <th>From</th>
                                                    <th>To</th>
                                                    <th>Resources</th>
                                                    <th>Date</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($group['cross_missions'] as $mission)
                                                    @php
                                                        $missionLabel = match($mission->mission_type) {
                                                            1 => ['label' => 'Attack',    'color' => '#e74c3c'],
                                                            3 => ['label' => 'Transport', 'color' => '#3498db'],
                                                            6 => ['label' => 'Espionage', 'color' => '#f39c12'],
                                                            default => ['label' => 'Unknown', 'color' => '#aaa'],
                                                        };
                                                        $resources = array_filter([
                                                            $mission->metal     ? number_format($mission->metal)     . ' M' : null,
                                                            $mission->crystal   ? number_format($mission->crystal)   . ' C' : null,
                                                            $mission->deuterium ? number_format($mission->deuterium) . ' D' : null,
                                                        ]);
                                                    @endphp
                                                    <tr>
                                                        <td style="color: {{ $missionLabel['color'] }};">{{ $missionLabel['label'] }}</td>
                                                        <td>{{ $mission->sender_username }}</td>
                                                        <td>{{ $mission->target_username }}</td>
                                                        <td class="muted">{{ $resources ? implode(', ', $resources) : '—' }}</td>
                                                        <td class="muted">{{ \Illuminate\Support\Carbon::createFromTimestamp($mission->time_departure)->format('Y-m-d H:i') }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    @endif
                                </div>
                            @endforeach
                        @endif

                        {{-- Unusual activity (bot-like behaviour) --}}
                        @if ($botSuspects->isNotEmpty())
                            <div class="sa-section-head">
                                Unusual Activity
                                @if ($dismissedSuspectCount > 0)
                                    <span class="muted">({{ $dismissedSuspectCount }} dismissed)</span>
                                @endif
                            </div>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Username</th>
                                        <th title="18+ distinct active hours AND missions/slot/day above threshold">Round-the-clock</th>
                                        <th title="Expedition re-dispatched within {{ $detectionSettings['expedition_gap_seconds'] }}s of return">Instant re-dispatch</th>
                                        <th title="Fleet sent within {{ $detectionSettings['attack_reaction_seconds'] }}s of incoming attack">Instant fleet-save</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($botSuspects as $suspect)
                                        @php $user = $suspect['user']; $signals = $suspect['signals']; @endphp
                                        <tr>
                                            <td>
                                                {{ $user->username }}
                                                @if ($user->hasRole('admin'))
                                                    <span class="badge warn">[ADMIN]</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if (isset($signals['round_the_clock']))
                                                    @php $rtc = $signals['round_the_clock']; @endphp
                                                    <strong class="sa-warn">&#9888;</strong>
                                                    <span class="sa-small muted">
                                                        {{ $rtc['active_hours'] }}/24h &middot;
                                                        {{ $rtc['missions_per_slot_per_day'] }}/slot/day &middot;
                                                        {{ number_format($rtc['mission_count']) }} total
                                                    </span>
                                                @else
                                                    <span class="muted">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if (isset($signals['instant_expedition']))
                                                    <strong class="sa-warn">&#9888;</strong>
                                                    <span class="sa-small muted">{{ $signals['instant_expedition']['occurrences'] }}×</span>
                                                @else
                                                    <span class="muted">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if (isset($signals['instant_attack_reaction']))
                                                    <strong class="sa-warn">&#9888;</strong>
                                                    <span class="sa-small muted">{{ $signals['instant_attack_reaction']['occurrences'] }}×</span>
                                                @else
                                                    <span class="muted">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($user->isBanned())
                                                    <span class="badge bad">Banned</span>
                                                @else
                                                    <span class="badge ok">Active</span>
                                                @endif
                                            </td>
                                            <td>
                                                <div class="sa-actions">
                                                    @if (!$user->hasRole('admin') && !$user->isBanned())
                                                        <form action="{{ route('admin.server-administration.ban') }}" method="post">
                                                            @csrf
                                                            <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                            <input type="hidden" name="username" value="{{ $user->username }}">
                                                            <input type="hidden" name="reason" value="Suspected botting">
                                                            <input type="hidden" name="duration" value="permanent">
                                                            <button type="submit" class="danger">Quick Ban</button>
                                                        </form>
                                                    @elseif (!$user->hasRole('admin') && $user->isBanned())
                                                        <form action="{{ route('admin.server-administration.unban') }}" method="post">
                                                            @csrf
                                                            <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                            <input type="hidden" name="user_id" value="{{ $user->id }}">
                                                            <button type="submit">Unban</button>
                                                        </form>
                                                    @else
                                                        <span class="muted">—</span>
                                                    @endif
                                                    <form action="{{ route('admin.server-administration.dismiss') }}" method="post">
                                                        @csrf
                                                        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                        <input type="hidden" name="type" value="bot_suspect">
                                                        <input type="hidden" name="value" value="{{ $user->id }}">
                                                        <button type="submit" class="secondary" title="Hide this player from the panel">Dismiss</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif

                    </div>
                @endif
            </div>
        </section>

        {{-- ===== BANS ===== --}}
        <section data-tab-panel="bans">
            <form action="{{ route('admin.server-administration.ban') }}" method="post" class="card">
                @csrf
                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                <h2>@lang('Ban a Player')</h2>
                <div class="field">
                    <label for="ban_username">Username:</label>
                    <div><input type="text" id="ban_username" name="username" placeholder="Enter username" required></div>
                </div>
                <div class="field">
                    <label for="ban_reason">Reason:</label>
                    <div><input type="text" id="ban_reason" name="reason" placeholder="Reason for ban" required></div>
                </div>
                <div class="field">
                    <label for="ban_duration">Duration:</label>
                    <div>
                        <select id="ban_duration" name="duration">
                            <option value="86400">1 Day</option>
                            <option value="259200">3 Days</option>
                            <option value="604800">7 Days</option>
                            <option value="2592000">30 Days</option>
                            <option value="permanent">Permanent</option>
                        </select>
                    </div>
                </div>
                <div class="body actions-bar" style="margin-top: 0;"><button type="submit" class="danger">Ban Player</button></div>
            </form>

            <div class="card mt">
                <h2>@lang('Currently Banned Players')</h2>
                @if ($activeBans->isEmpty())
                    <div class="body muted">No players are currently banned.</div>
                @else
                    <table>
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Reason</th>
                                <th>Banned Until</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($activeBans as $ban)
                                <tr>
                                    <td>{{ $ban->user->username }}</td>
                                    <td>{{ $ban->reason }}</td>
                                    <td>{{ $ban->banned_until ? $ban->banned_until->format('Y-m-d H:i') . ' UTC' : 'Permanent' }}</td>
                                    <td>
                                        <div class="sa-actions">
                                            <form action="{{ route('admin.server-administration.unban') }}" method="post">
                                                @csrf
                                                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                <input type="hidden" name="user_id" value="{{ $ban->user_id }}">
                                                <button type="submit">Unban</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            @if ($banHistory->isNotEmpty())
                <div class="card mt">
                    <h2>@lang('Ban History')</h2>
                    <table class="sa-small">
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Reason</th>
                                <th>Banned Until</th>
                                <th>Banned At</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($banHistory as $ban)
                                @php
                                    $isActive = !$ban->canceled && ($ban->banned_until === null || $ban->banned_until->isFuture());
                                    $isExpired = !$ban->canceled && $ban->banned_until !== null && $ban->banned_until->isPast();
                                @endphp
                                <tr>
                                    <td>{{ $ban->user->username }}</td>
                                    <td>{{ $ban->reason }}</td>
                                    <td class="muted">{{ $ban->banned_until ? $ban->banned_until->format('Y-m-d H:i') . ' UTC' : 'Permanent' }}</td>
                                    <td class="muted">{{ $ban->created_at?->format('Y-m-d H:i') }}</td>
                                    <td>
                                        @if ($isActive)
                                            <span class="badge bad">Active</span>
                                        @elseif ($ban->canceled)
                                            <span class="badge">Canceled {{ $ban->canceled_at?->format('Y-m-d H:i') }}</span>
                                        @else
                                            <span class="muted">Expired</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- ===== STUCK FLEET MISSIONS ===== --}}
        <section data-tab-panel="stuck">
            <form action="{{ route('admin.server-administration.stuck-missions.settings') }}" method="post" class="card">
                @csrf
                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                <h2>@lang('Stuck Fleet Missions')</h2>
                <div class="field">
                    <label for="stuck_min_overdue_hours">Min. overdue (hours):</label>
                    <div><input type="text" id="stuck_min_overdue_hours" name="stuck_missions_min_overdue_hours" pattern="^[0-9]+$" value="{{ $stuckMissionsSettings['min_overdue_hours'] }}"></div>
                    <div class="hint">Only show missions that have been overdue for at least this many hours. Filters out healthy missions that are simply waiting for the player to log in.</div>
                </div>
                <div class="body actions-bar" style="margin-top: 0;"><button type="submit">Save Settings</button></div>
            </form>

            <div class="card mt">
                @if ($stuckMissions->isEmpty())
                    <div class="body muted">No missions overdue by more than {{ $stuckMissionsSettings['min_overdue_hours'] }}h found.</div>
                @else
                    <div class="body muted sa-small">
                        {{ $stuckMissions->count() }} mission(s) overdue by more than {{ $stuckMissionsSettings['min_overdue_hours'] }}h. Use normal processing for healthy rows, or recover broken fleets directly to the player's homeworld.
                    </div>
                    <div class="sa-scroll">
                        <table class="sa-small">
                            <thead>
                                <tr>
                                    <th>Mission</th>
                                    <th>Player</th>
                                    <th>From</th>
                                    <th>To</th>
                                    <th>Arrival (overdue)</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($stuckMissions as $mission)
                                    <tr>
                                        <td>
                                            <strong>#{{ $mission['id'] }}</strong>
                                            <span class="badge">{{ $mission['mission_label'] }}</span>
                                            @if ($mission['parent_id'])
                                                <div class="muted">↩ #{{ $mission['parent_id'] }}</div>
                                            @endif
                                        </td>
                                        <td>{{ $mission['user']?->username ?? 'Unknown' }}</td>
                                        <td class="sa-mono">{{ $mission['coordinates_from'] }}</td>
                                        <td class="sa-mono">{{ $mission['coordinates_to'] }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::createFromTimestamp($mission['time_arrival'])->format('Y-m-d H:i') }}</td>
                                        <td><strong style="color: {{ $mission['status_color'] }};">{{ $mission['status_label'] }}</strong></td>
                                        <td>
                                            <div class="sa-actions">
                                                @if ($mission['can_process'])
                                                    <form action="{{ route('admin.server-administration.stuck-missions.process') }}" method="post">
                                                        @csrf
                                                        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                        <input type="hidden" name="mission_id" value="{{ $mission['id'] }}">
                                                        <button type="submit">Process</button>
                                                    </form>
                                                @else
                                                    <span class="muted">Processing blocked</span>
                                                    <form action="{{ route('admin.server-administration.stuck-missions.recover-homeworld') }}" method="post">
                                                        @csrf
                                                        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                                                        <input type="hidden" name="mission_id" value="{{ $mission['id'] }}">
                                                        <button type="submit">Recover to Homeworld</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        {{-- ===== BOT DETECTION SETTINGS ===== --}}
        <section data-tab-panel="detection">
            <form action="{{ route('admin.server-administration.detection-settings') }}" method="post">
                @csrf
                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                <div class="card">
                    <h2>@lang('Signal 1 — Round-the-clock activity')</h2>
                    <div class="field">
                        <label for="bd_lookback_days">Lookback period (days):</label>
                        <div><input type="text" id="bd_lookback_days" name="bot_detection_lookback_days" pattern="^[0-9]+$" value="{{ $detectionSettings['lookback_days'] }}"></div>
                        <div class="hint">How many days back to scan for all signals</div>
                    </div>
                    <div class="field">
                        <label for="bd_active_hours">Min. active hours/day:</label>
                        <div><input type="text" id="bd_active_hours" name="bot_detection_active_hours" pattern="^[0-9]+$" value="{{ $detectionSettings['active_hours'] }}"></div>
                        <div class="hint">Minimum distinct hours of the day (0–23) that must have mission activity</div>
                    </div>
                    <div class="field">
                        <label for="bd_rate">Min. missions/slot/day:</label>
                        <div><input type="text" id="bd_rate" name="bot_detection_missions_per_slot_per_day" pattern="^[0-9]+$" value="{{ $detectionSettings['missions_per_slot_per_day'] }}"></div>
                        <div class="hint">Missions per fleet slot per day. Fleet slots = computer technology level + 1. Scales automatically with player progression.</div>
                    </div>
                    <div class="field">
                        <label for="bd_floor">Min. total missions (floor):</label>
                        <div><input type="text" id="bd_floor" name="bot_detection_min_missions_floor" pattern="^[0-9]+$" value="{{ $detectionSettings['min_missions_floor'] }}"></div>
                        <div class="hint">Minimum total missions required before a player can be flagged by signal 1. Protects new players whose rate looks suspicious due to tiny sample size.</div>
                    </div>
                </div>

                <div class="grid two mt">
                    <div class="card">
                        <h2>@lang('Signal 2 — Instant expedition re-dispatch')</h2>
                        <div class="field">
                            <label for="bd_exp_gap">Max. re-dispatch gap (seconds):</label>
                            <div><input type="text" id="bd_exp_gap" name="bot_detection_expedition_gap_seconds" pattern="^[0-9]+$" value="{{ $detectionSettings['expedition_gap_seconds'] }}"></div>
                            <div class="hint">Maximum seconds between an expedition returning and the next one departing from the same planet to count as an instant re-dispatch</div>
                        </div>
                        <div class="field">
                            <label for="bd_exp_min">Min. occurrences to flag:</label>
                            <div><input type="text" id="bd_exp_min" name="bot_detection_expedition_min_occurrences" pattern="^[0-9]+$" value="{{ $detectionSettings['expedition_min_occurrences'] }}"></div>
                            <div class="hint">How many instant re-dispatches must be observed before flagging</div>
                        </div>
                    </div>
                    <div class="card">
                        <h2>@lang('Signal 3 — Instant fleet-save after attack')</h2>
                        <div class="field">
                            <label for="bd_atk_gap">Max. reaction gap (seconds):</label>
                            <div><input type="text" id="bd_atk_gap" name="bot_detection_attack_reaction_seconds" pattern="^[0-9]+$" value="{{ $detectionSettings['attack_reaction_seconds'] }}"></div>
                            <div class="hint">Maximum seconds between an attack being dispatched and the defender sending a fleet</div>
                        </div>
                        <div class="field">
                            <label for="bd_atk_min">Min. occurrences to flag:</label>
                            <div><input type="text" id="bd_atk_min" name="bot_detection_attack_reaction_min_occurrences" pattern="^[0-9]+$" value="{{ $detectionSettings['attack_reaction_min_occurrences'] }}"></div>
                            <div class="hint">How many instant reactions must be observed before flagging</div>
                        </div>
                    </div>
                </div>

                <div class="actions-bar"><button type="submit">Save Settings</button></div>
            </form>

            <form action="{{ route('admin.server-administration.clear-cache') }}" method="post" class="actions-bar">
                @csrf
                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                <span class="muted sa-small">Clears the 30-minute cache and recomputes all detection results immediately</span>
                <button type="submit" class="secondary" title="Clears the 30-minute cache and recomputes all detection results immediately">Refresh Detection Results</button>
            </form>
        </section>

        {{-- ===== ATTACK BLOCK ===== --}}
        <section data-tab-panel="attack-block">
            <form action="{{ route('admin.server-administration.attack-block') }}" method="post" class="card">
                @csrf
                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                <h2>@lang('Attack Block')</h2>
                <div class="field">
                    <label for="attack_block_until_date">Block hostile fleets until:</label>
                    <div>
                        <input type="date" id="attack_block_until_date" name="attack_block_until_date" value="{{ $attackBlockDateValue }}">
                        <input type="time" id="attack_block_until_time" name="attack_block_until_time" step="60" value="{{ $attackBlockTimeValue }}">
                    </div>
                    <div class="hint">Hostile fleet missions are espionage, attack, ACS attack, and moon destruction.</div>
                </div>
                <div class="body">
                    @if ($attackBlockActive)
                        <span class="badge warn">Active until {{ \Illuminate\Support\Carbon::createFromTimestamp($attackBlockUntil)->format('d.m.Y H:i:s') }}.</span>
                    @else
                        <span class="muted">No attack block is active.</span>
                    @endif
                    <div class="actions-bar">
                        {{-- Save stays the first submit button so Enter in a field saves rather than clears. --}}
                        <button type="submit">Save Attack Block</button>
                        <button type="submit" name="clear_attack_block" value="1" class="secondary">Clear</button>
                    </div>
                </div>
            </form>
        </section>

        {{-- ===== MASQUERADE AS USER ===== --}}
        <section data-tab-panel="masquerade">
            <form action="{{ route('admin.developershortcuts.impersonate') }}" method="post" class="card">
                @csrf
                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                <h2>@lang('Masquerade as User')</h2>
                <div class="field">
                    <label for="masquerade_username">@lang('Username:')</label>
                    <div><input type="text" id="masquerade_username" name="username" placeholder="@lang('Enter username')"></div>
                </div>
                <div class="body actions-bar" style="margin-top: 0;"><button type="submit">@lang('Masquerade')</button></div>
            </form>
        </section>
    </div>
@endsection
