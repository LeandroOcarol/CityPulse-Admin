@extends('admin.layouts.app')

@section('title', 'CityPulse | Tourist Spots')
@section('body-class', 'tourist-spots-page')

@push('styles')
    <link
        rel="stylesheet"
        href="{{ asset('css/pages/tourist-spots.css') }}"
    >
@endpush

@section('content')

    <div class="spots-header">

        <h1>
            Tourist Spots
        </h1>

        <a
            href="{{ route('admin.tourist-spots.create') }}"
            class="spots-add-button"
        >
            Add Tourist Spot
        </a>

    </div>


    @if(session('success'))

        <div class="spots-success">
            {{ session('success') }}
        </div>

    @endif


    <section class="spots-summary-grid">

        <div class="spots-summary-card">

            <span class="spots-summary-label">
                Total Tourist Spots
            </span>

            <strong class="spots-summary-value">
                {{ number_format($totalSpots) }}
            </strong>

        </div>


        <div class="spots-summary-card">

            <span class="spots-summary-label">
                Active Spots
            </span>

            <strong class="spots-summary-value">
                {{ number_format($activeSpots) }}
            </strong>

        </div>


        <div class="spots-summary-card">

            <span class="spots-summary-label">
                Inactive Spots
            </span>

            <strong class="spots-summary-value">
                {{ number_format($inactiveSpots) }}
            </strong>

        </div>


        <div class="spots-summary-card">

            <span class="spots-summary-label">
                Categories
            </span>

            <strong class="spots-summary-value">
                {{ number_format($totalCategories) }}
            </strong>

        </div>

    </section>


    <section class="spots-filter-card">

        <form
            method="GET"
            action="{{ route('admin.tourist-spots.index') }}"
            class="spots-filter-form"
        >

            <div class="spots-search">

                <input
                    type="search"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Search tourist spots"
                >

            </div>


            <div class="spots-filter-controls">

                <select name="category">

                    <option value="all">
                        All Categories
                    </option>

                    @foreach($categories as $categoryOption)

                        <option
                            value="{{ $categoryOption }}"
                            {{ $category === $categoryOption ? 'selected' : '' }}
                        >
                            {{ $categoryOption }}
                        </option>

                    @endforeach

                </select>


                <select name="status">

                    <option
                        value="all"
                        {{ $status === 'all' ? 'selected' : '' }}
                    >
                        All Statuses
                    </option>

                    <option
                        value="active"
                        {{ $status === 'active' ? 'selected' : '' }}
                    >
                        Active
                    </option>

                    <option
                        value="inactive"
                        {{ $status === 'inactive' ? 'selected' : '' }}
                    >
                        Inactive
                    </option>

                </select>


                <button
                    type="submit"
                    class="spots-filter-button"
                >
                    Filter
                </button>


                @if(
                    $search !== '' ||
                    $category !== 'all' ||
                    $status !== 'all'
                )

                    <a
                        href="{{ route('admin.tourist-spots.index') }}"
                        class="spots-clear-button"
                    >
                        Clear
                    </a>

                @endif

            </div>

        </form>

    </section>


    <section class="spots-table-card">

        <div class="spots-table-header">

            <div>

                <h2>
                    Tourist Spot Directory
                </h2>

                <span>
                    {{ number_format($touristSpots->total()) }} records
                </span>

            </div>

        </div>


        <div class="spots-table-wrapper">

            <table class="spots-table">

                <colgroup>
                    <col class="spots-column-spot">
                    <col class="spots-column-category">
                    <col class="spots-column-status">
                    <col class="spots-column-hours">
                    <col class="spots-column-added">
                    <col class="spots-column-actions">
                </colgroup>

                <thead>

                    <tr>
                        <th>Spot</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th>Hours</th>
                        <th>Added</th>
                        <th>Actions</th>
                    </tr>

                </thead>


                <tbody>

                    @forelse($touristSpots as $spot)

                        <tr class="{{ !$spot->is_active ? 'spots-row-inactive' : '' }}">

                            <td class="spots-table-cell spots-table-cell-spot">

                                <div class="spots-name-cell">

                                    <strong>
                                        {{ $spot->name }}
                                    </strong>

                                    @if(!empty($spot->address))

                                        <span>
                                            {{ $spot->address }}
                                        </span>

                                    @endif

                                </div>

                            </td>


                            <td class="spots-table-cell spots-table-cell-category">
                                {{ $spot->category }}
                            </td>


                            <td class="spots-table-cell spots-table-cell-status">

                                @if($spot->is_active)

                                    <span class="spots-status spots-status-active">
                                        Active
                                    </span>

                                @else

                                    <span class="spots-status spots-status-inactive">
                                        Inactive
                                    </span>

                                @endif

                            </td>


                            @if(false)
                            <td class="spots-table-cell spots-table-cell-coordinates">

                                @if(
                                    $spot->latitude !== null &&
                                    $spot->longitude !== null
                                )

                                    <div class="spots-coordinates">

                                        <span>
                                            Lat:
                                            {{ number_format($spot->latitude, 5) }}
                                        </span>

                                        <span>
                                            Lng:
                                            {{ number_format($spot->longitude, 5) }}
                                        </span>

                                    </div>

                                @else

                                    —

                                @endif

                            </td>

                            @endif

                            <td class="spots-table-cell spots-table-cell-hours">
                                @php
                                    $scheduleRows = $spot->schedule_rows ?? [];
                                    $scheduleGroups = $scheduleRows
                                        ? app(\App\Services\TouristSpotOperatingSchedule::class)->groups($scheduleRows)
                                        : [];
                                    $shortDays = [
                                        1 => 'Mon',
                                        2 => 'Tue',
                                        3 => 'Wed',
                                        4 => 'Thu',
                                        5 => 'Fri',
                                        6 => 'Sat',
                                        7 => 'Sun',
                                    ];
                                    $formatScheduleDays = static function (array $days) use ($shortDays): string {
                                        $labels = array_map(fn ($day) => $shortDays[$day] ?? '', $days);
                                        if (count($labels) === 1) {
                                            return $labels[0];
                                        }

                                        return $labels[0] . '–' . $labels[count($labels) - 1];
                                    };
                                    $formatScheduleTime = static function (?string $time): string {
                                        return \Carbon\CarbonImmutable::createFromFormat(
                                            'H:i',
                                            substr((string) $time, 0, 5),
                                            \App\Services\TouristSpotOperatingSchedule::TIMEZONE
                                        )->format('g:i A');
                                    };
                                    $hasKnownSchedule = collect($scheduleGroups)
                                        ->contains(fn (array $group) => $group['status'] !== 'unknown');
                                    $hoursStatus = $scheduleGroups
                                        ? ($spot->schedule_status ?? 'Hours Not Available')
                                        : (!empty($spot->opening_hours) ? 'Opening Hours' : 'Hours Not Available');
                                    $hoursStatusClass = match ($hoursStatus) {
                                        'Open Now' => 'spots-hours-status-open',
                                        'Closed Now' => 'spots-hours-status-closed',
                                        'Hours Not Available' => 'spots-hours-status-unknown',
                                        default => 'spots-hours-status-legacy',
                                    };
                                @endphp

                                <div class="spots-hours-cell">
                                    @if($hoursStatus)
                                        <strong class="spots-hours-status {{ $hoursStatusClass }}">
                                            {{ $hoursStatus }}
                                        </strong>
                                    @endif

                                    @if($scheduleGroups && $hasKnownSchedule)
                                        <div class="spots-hours-schedule">
                                            @foreach($scheduleGroups as $scheduleGroup)
                                                @if($scheduleGroup['status'] === 'unknown' && !$hasKnownSchedule)
                                                    @continue
                                                @endif

                                                <span>
                                                    {{ $formatScheduleDays($scheduleGroup['days']) }}:
                                                    @if($scheduleGroup['status'] === 'closed')
                                                        Closed
                                                    @elseif($scheduleGroup['status'] === 'unknown')
                                                        Hours unknown
                                                    @elseif($scheduleGroup['is_24_hours'])
                                                        Open 24 hours
                                                    @else
                                                        {{ $formatScheduleTime($scheduleGroup['opens_at']) }}
                                                        –
                                                        {{ $formatScheduleTime($scheduleGroup['closes_at']) }}
                                                    @endif
                                                </span>
                                            @endforeach
                                        </div>
                                    @elseif(!$scheduleGroups && !empty($spot->opening_hours))
                                        <span class="spots-hours-schedule spots-hours-schedule-legacy">
                                            {{ $spot->opening_hours }}
                                        </span>
                                    @endif
                                </div>
                            </td>


                            <td class="spots-table-cell spots-table-cell-added">

                                @if(!empty($spot->created_at))

                                    {{
                                        \Carbon\Carbon::parse(
                                            $spot->created_at
                                        )->format('M d, Y')
                                    }}

                                @else

                                    —

                                @endif

                            </td>


                            <td class="spots-table-cell spots-table-cell-actions">

                                <div class="spots-actions">

                                    <a
                                        href="{{ route('admin.tourist-spots.show', $spot->tourist_id) }}"
                                        class="spots-view-button"
                                    >
                                        View
                                    </a>


                                    <a
                                        href="{{ route('admin.tourist-spots.edit', $spot->tourist_id) }}"
                                        class="spots-edit-button"
                                    >
                                        Edit
                                    </a>


                                    @if($spot->is_active)

                                        <form
                                            method="POST"
                                            action="{{ route('admin.tourist-spots.status', $spot->tourist_id) }}"
                                            class="spots-status-form"
                                            data-spot-status-form
                                            data-spot-name="{{ $spot->name }}"
                                            data-next-status="inactive"
                                        >
                                            @csrf
                                            @method('PATCH')

                                            <input
                                                type="hidden"
                                                name="is_active"
                                                value="0"
                                            >

                                            <button
                                                type="submit"
                                                class="spots-deactivate-button"
                                            >
                                                Deactivate
                                            </button>

                                        </form>

                                    @else

                                        <form
                                            method="POST"
                                            action="{{ route('admin.tourist-spots.status', $spot->tourist_id) }}"
                                            class="spots-status-form"
                                            data-spot-status-form
                                            data-spot-name="{{ $spot->name }}"
                                            data-next-status="active"
                                        >
                                            @csrf
                                            @method('PATCH')

                                            <input
                                                type="hidden"
                                                name="is_active"
                                                value="1"
                                            >

                                            <button
                                                type="submit"
                                                class="spots-reactivate-button"
                                            >
                                                Activate
                                            </button>

                                        </form>

                                    @endif

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="6"
                                class="spots-empty"
                            >
                                No tourist spots found.
                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        <div class="spots-pagination">

            <div class="spots-pagination-info">

                Showing

                <strong>
                    {{ $touristSpots->firstItem() ?? 0 }}
                </strong>

                –

                <strong>
                    {{ $touristSpots->lastItem() ?? 0 }}
                </strong>

                of

                <strong>
                    {{ number_format($touristSpots->total()) }}
                </strong>

            </div>


            <div class="spots-pagination-controls">

                @if($touristSpots->onFirstPage())

                    <span class="spots-page-button disabled">
                        Previous
                    </span>

                @else

                    <a
                        href="{{ $touristSpots->previousPageUrl() }}"
                        class="spots-page-button"
                    >
                        Previous
                    </a>

                @endif


                <span class="spots-page-current">

                    {{ $touristSpots->currentPage() }}
                    /
                    {{ $touristSpots->lastPage() }}

                </span>


                @if($touristSpots->hasMorePages())

                    <a
                        href="{{ $touristSpots->nextPageUrl() }}"
                        class="spots-page-button"
                    >
                        Next
                    </a>

                @else

                    <span class="spots-page-button disabled">
                        Next
                    </span>

                @endif

            </div>

        </div>

    </section>

    @include('admin.tourist-spots.partials.status-modal')

@endsection
