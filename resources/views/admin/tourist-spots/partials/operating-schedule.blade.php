@php
    $scheduleRows = collect(old('schedule', isset($spot) ? ($spot->schedule_rows ?? []) : []))->keyBy('day_of_week');
    $scheduleDays = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    $hasStructuredSchedule = isset($spot) && count($spot->schedule_rows ?? []) === 7;
    $structuredRows = collect($spot->schedule_rows ?? []);
    $existingMode = '';
    if ($hasStructuredSchedule) {
        $existingMode = $structuredRows->every(fn ($row) => ($row['status'] ?? null) === 'open' && !empty($row['is_24_hours']))
            ? 'always'
            : ($structuredRows->every(fn ($row) => ($row['status'] ?? null) === 'unknown') ? 'unavailable' : 'weekly');
    }
    $scheduleMode = old('schedule_mode', $existingMode);
    $firstOpen = $structuredRows->first(fn ($row) => ($row['status'] ?? null) === 'open' && empty($row['is_24_hours'])) ?? [];
    $weeklyTimedRows = $structuredRows->filter(fn ($row) => ($row['status'] ?? null) === 'open' && empty($row['is_24_hours']));
    $sameHoursDefault = $weeklyTimedRows->isNotEmpty() && $weeklyTimedRows->every(fn ($row) => ($row['opens_at'] ?? null) === ($firstOpen['opens_at'] ?? null) && ($row['closes_at'] ?? null) === ($firstOpen['closes_at'] ?? null));
    $sameHours = old('same_hours', $scheduleMode === 'weekly' && ($sameHoursDefault || !$hasStructuredSchedule) ? '1' : null);
    $sharedOpen = old('shared_opens_at', $firstOpen['opens_at'] ?? '09:00');
    $sharedClose = old('shared_closes_at', $firstOpen['closes_at'] ?? '17:00');
@endphp

<section class="spot-form-card operating-schedule-card" data-schedule-editor data-schedule-available="{{ $scheduleAvailable ? '1' : '0' }}">
    <div class="spot-form-card-header">
        <div>
            <h2>Operating schedule</h2>
            <p class="operating-schedule-subtitle">Philippine Standard Time (Asia/Manila)</p>
        </div>
    </div>

    <div class="spot-form-card-body">
        @if(!$scheduleAvailable)
            <div class="operating-schedule-notice">Weekly schedule controls are unavailable until the schedule table is deployed.</div>
        @endif

        <fieldset class="operating-schedule-types" @disabled(!$scheduleAvailable)>
            <legend>Schedule type</legend>
            <label class="operating-schedule-type">
                <input type="radio" name="schedule_mode" value="weekly" @checked($scheduleMode === 'weekly') data-schedule-mode>
                <span><strong>Weekly schedule</strong><small>Set opening hours for each day.</small></span>
            </label>
            <label class="operating-schedule-type">
                <input type="radio" name="schedule_mode" value="always" @checked($scheduleMode === 'always') data-schedule-mode>
                <span><strong>Open 24/7</strong><small>Open every day, all day.</small></span>
            </label>
            <label class="operating-schedule-type">
                <input type="radio" name="schedule_mode" value="unavailable" @checked($scheduleMode === 'unavailable') data-schedule-mode>
                <span><strong>Hours not available</strong><small>Keep the schedule explicitly unknown.</small></span>
            </label>
        </fieldset>

        <input type="hidden" name="schedule_enabled" value="0" data-schedule-enabled>

        <div class="operating-schedule-weekly" data-weekly-panel @if($scheduleMode !== 'weekly') hidden @endif>
            <div class="operating-schedule-controls">
                <label class="operating-schedule-same-hours">
                    <input type="checkbox" name="same_hours" value="1" @checked($sameHours) data-same-hours>
                    <span><strong>Use the same hours for all open days</strong><small>Changing these times updates every day marked Open.</small></span>
                </label>
                <div class="operating-schedule-shared" data-shared-hours @if(!$sameHours) hidden @endif>
                    <label>Opens <input type="time" name="shared_opens_at" value="{{ $sharedOpen }}" data-shared-open></label>
                    <label>Closes <input type="time" name="shared_closes_at" value="{{ $sharedClose }}" data-shared-close></label>
                </div>
            </div>

            <div class="operating-schedule-table-wrap">
                <table class="operating-schedule-table">
                    <thead><tr><th scope="col">Day</th><th scope="col">Status</th><th scope="col">Opens</th><th scope="col">Closes</th></tr></thead>
                    <tbody>
                    @foreach($scheduleDays as $day => $dayName)
                        @php
                            $row = $scheduleRows->get($day, ['status' => 'unknown', 'opens_at' => null, 'closes_at' => null, 'is_24_hours' => false]);
                            $displayStatus = !empty($row['is_24_hours']) ? '24_hours' : ($row['status'] ?? 'unknown');
                        @endphp
                        <tr data-schedule-row="{{ $day }}">
                            <th scope="row">{{ $dayName }}</th>
                            <td>
                                <input type="hidden" name="schedule[{{ $day }}][day_of_week]" value="{{ $day }}">
                                <select name="schedule[{{ $day }}][status]" data-day-status aria-label="{{ $dayName }} status">
                                    <option value="open" @selected($displayStatus === 'open')>Open</option>
                                    <option value="closed" @selected($displayStatus === 'closed')>Closed</option>
                                    <option value="24_hours" @selected($displayStatus === '24_hours')>24 hours</option>
                                    <option value="unknown" @selected($displayStatus === 'unknown')>Unknown</option>
                                </select>
                            </td>
                            <td><span data-time-control><input type="time" name="schedule[{{ $day }}][opens_at]" value="{{ $row['opens_at'] ?? '' }}" data-day-open aria-label="{{ $dayName }} opening time"></span><span class="operating-schedule-time-placeholder" data-time-placeholder>—</span></td>
                            <td><span data-time-control><input type="time" name="schedule[{{ $day }}][closes_at]" value="{{ $row['closes_at'] ?? '' }}" data-day-close aria-label="{{ $dayName }} closing time"></span><span class="operating-schedule-time-placeholder" data-time-placeholder>—</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="operating-schedule-help">Closing earlier than opening is supported for overnight hours. All times follow Philippine Standard Time.</p>
        </div>

        <div class="operating-schedule-preview" data-schedule-preview hidden>
            <div class="operating-schedule-preview-heading"><strong>Preview</strong><span data-schedule-status>Hours Unknown</span></div>
            <div data-schedule-summary></div>
        </div>
    </div>
</section>

<script>
(() => {
    const editor = document.querySelector('[data-schedule-editor]');
    if (!editor) return;
    const rows = [...editor.querySelectorAll('[data-schedule-row]')];
    const modes = [...editor.querySelectorAll('[data-schedule-mode]')];
    const weekly = editor.querySelector('[data-weekly-panel]');
    const sameHours = editor.querySelector('[data-same-hours]');
    const shared = editor.querySelector('[data-shared-hours]');
    const sharedOpen = editor.querySelector('[data-shared-open]');
    const sharedClose = editor.querySelector('[data-shared-close]');
    const preview = editor.querySelector('[data-schedule-preview]');
    const summary = editor.querySelector('[data-schedule-summary]');
    const statusText = editor.querySelector('[data-schedule-status]');
    const dayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    const selectedMode = () => editor.querySelector('[data-schedule-mode]:checked')?.value || '';
    const timeText = value => {
        if (!value) return '—';
        const [hour, minute] = value.split(':').map(Number);
        const suffix = hour >= 12 ? 'PM' : 'AM';
        const displayHour = hour % 12 || 12;
        return `${displayHour}:${String(minute).padStart(2, '0')} ${suffix}`;
    };
    const rowValue = row => {
        const status = row.querySelector('[data-day-status]').value;
        return { status, open: row.querySelector('[data-day-open]').value, close: row.querySelector('[data-day-close]').value };
    };
    const key = value => `${value.status}|${value.open}|${value.close}`;
    const label = days => days.length === 1 ? dayNames[days[0] - 1] : `${dayNames[days[0] - 1]}–${dayNames[days[days.length - 1] - 1]}`;

    function syncRow(row) {
        const active = row.querySelector('[data-day-status]').value === 'open';
        row.classList.toggle('is-open', active);
        row.querySelector('[data-day-open]').disabled = !active || sameHours.checked;
        row.querySelector('[data-day-close]').disabled = !active || sameHours.checked;
        row.querySelectorAll('[data-time-control]').forEach(control => control.hidden = !active);
        row.querySelectorAll('[data-time-placeholder]').forEach(placeholder => placeholder.hidden = active);
    }

    function applySharedHours() {
        if (!sameHours.checked) return;
        rows.forEach(row => {
            if (row.querySelector('[data-day-status]').value === 'open') {
                row.querySelector('[data-day-open]').value = sharedOpen.value;
                row.querySelector('[data-day-close]').value = sharedClose.value;
            }
        });
    }

    function renderPreview() {
        const mode = selectedMode();
        preview.hidden = !mode;
        weekly.hidden = mode !== 'weekly';
        if (mode === 'always') {
            statusText.textContent = 'Open Now';
            summary.textContent = 'Monday–Sunday: Open 24 hours';
            return;
        }
        if (mode === 'unavailable') {
            statusText.textContent = 'Hours Unknown';
            summary.textContent = 'Monday–Sunday: Hours unknown';
            return;
        }
        if (mode !== 'weekly') {
            statusText.textContent = 'Hours Unknown';
            summary.textContent = '';
            return;
        }
        const values = rows.map(rowValue);
        const groups = [];
        values.forEach((value, index) => {
            const previous = groups[groups.length - 1];
            if (previous && key(previous.value) === key(value)) previous.days.push(index + 1);
            else groups.push({ value, days: [index + 1] });
        });
        const lastGroup = groups[groups.length - 1];
        if (groups.length > 1 && key(groups[0].value) === key(lastGroup.value)) {
            groups[0].days = [...lastGroup.days, ...groups[0].days];
            groups.pop();
        }
        summary.innerHTML = groups.map(group => {
            const value = group.value;
            let display = value.status === 'closed' ? 'Closed' : value.status === 'unknown' ? 'Hours unknown' : value.status === '24_hours' ? 'Open 24 hours' : `${timeText(value.open)} – ${timeText(value.close)}${value.open > value.close ? ' (overnight)' : ''}`;
            return `<div><strong>${label(group.days)}:</strong> ${display}</div>`;
        }).join('');
        statusText.textContent = 'Preview only';
    }

    function syncMode() {
        const mode = selectedMode();
        editor.querySelector('[data-schedule-enabled]').value = mode ? '1' : '0';
        shared.hidden = !sameHours.checked || mode !== 'weekly';
        rows.forEach(syncRow);
        renderPreview();
    }

    modes.forEach(input => input.addEventListener('change', syncMode));
    rows.forEach(row => {
        row.querySelector('[data-day-status]').addEventListener('change', () => { syncRow(row); if (sameHours.checked) applySharedHours(); renderPreview(); });
        row.querySelector('[data-day-open]').addEventListener('input', renderPreview);
        row.querySelector('[data-day-close]').addEventListener('input', renderPreview);
    });
    sameHours?.addEventListener('change', () => { shared.hidden = !sameHours.checked; if (sameHours.checked) applySharedHours(); rows.forEach(syncRow); renderPreview(); });
    sharedOpen?.addEventListener('input', () => { applySharedHours(); renderPreview(); });
    sharedClose?.addEventListener('input', () => { applySharedHours(); renderPreview(); });
    syncMode();
})();
</script>
