@extends('admin.layouts.app')

@section('title', 'CityPulse | Safety Alert')
@section('body-class', 'safety-alert-show-page')

@push('styles')
    <link
        rel="stylesheet"
        href="{{ asset('css/pages/safety-alert-show.css') }}"
    >
    <link
        rel="stylesheet"
        href="{{ asset('css/pages/safety-alert-modal.css') }}"
    >
@endpush

@section('content')

    @php

        $levelClass = strtolower(
            $alert->alert_level
        );

        $creatorName = trim(
            ($alert->creator_first_name ?? '') . ' ' .
            ($alert->creator_last_name ?? '')
        );

        if ($creatorName === '') {
            $creatorName = 'Not recorded';
        }

    @endphp


    <div class="alert-show-header">

        <div>

            <a
                href="{{ route('admin.safety-alerts.index') }}"
                class="alert-show-back"
            >
                Back to Safety Alerts
            </a>

            <h1>
                Safety Alert
            </h1>

        </div>


        <div class="alert-show-actions">

            <a
                href="{{ route('admin.safety-alerts.edit', $alert->alert_id) }}"
                class="alert-show-edit"
            >
                Edit Alert
            </a>


            @if($alert->is_active)

                <form
                    method="POST"
                    action="{{ route('admin.safety-alerts.status', $alert->alert_id) }}"
                    data-safety-alert-action-form
                >
                    @csrf
                    @method('PATCH')

                    <input
                        type="hidden"
                        name="is_active"
                        value="0"
                    >

                    <button
                        class="alert-show-deactivate"
                        type="submit"
                        data-safety-alert-action
                        data-safety-action="deactivate"
                        data-alert-title="{{ $alert->title }}"
                        data-alert-id="{{ $alert->alert_id }}"
                        data-alert-level="{{ $alert->alert_level }}"
                        data-alert-status="{{ ucfirst($alert->effective_status) }}"
                    >
                        Deactivate
                    </button>

                </form>

            @else

                <form
                    method="POST"
                    action="{{ route('admin.safety-alerts.status', $alert->alert_id) }}"
                    data-safety-alert-action-form
                >
                    @csrf
                    @method('PATCH')

                    <input
                        type="hidden"
                        name="is_active"
                        value="1"
                    >

                    <button
                        class="alert-show-reactivate"
                        type="submit"
                        data-safety-alert-action
                        data-safety-action="activate"
                        data-alert-title="{{ $alert->title }}"
                        data-alert-id="{{ $alert->alert_id }}"
                        data-alert-level="{{ $alert->alert_level }}"
                        data-alert-status="{{ ucfirst($alert->effective_status) }}"
                    >
                        Reactivate
                    </button>

                </form>

            @endif


            <form
                method="POST"
                action="{{ route('admin.safety-alerts.destroy', $alert->alert_id) }}"
                data-safety-alert-action-form
            >
                @csrf
                @method('DELETE')

                <button
                    class="alert-show-delete"
                    type="submit"
                    data-safety-alert-action
                    data-safety-action="delete"
                    data-alert-title="{{ $alert->title }}"
                    data-alert-id="{{ $alert->alert_id }}"
                    data-alert-level="{{ $alert->alert_level }}"
                    data-alert-status="{{ ucfirst($alert->effective_status) }}"
                >
                    Delete Alert
                </button>

            </form>

        </div>

    </div>


    @if(session('success'))

        <div class="alert-show-success">
            {{ session('success') }}
        </div>

    @endif


    <section class="alert-show-overview">

        <div>

            <h2>
                {{ $alert->title }}
            </h2>

            <div class="alert-show-badges">

                <span class="alert-show-level alert-show-level-{{ $levelClass }}">
                    {{ $alert->alert_level }}
                </span>


                <span class="alert-show-status alert-show-status-{{ $alert->effective_status }}">
                    {{ ucfirst($alert->effective_status) }}
                </span>

            </div>

        </div>


        <div class="alert-show-id">

            <span>Alert ID</span>

            <strong>
                #{{ $alert->alert_id }}
            </strong>

        </div>

    </section>


    <div class="alert-show-grid">

        <div class="alert-show-column">

            <section class="alert-show-card">

                <div class="alert-show-card-header">
                    <h2>Alert Information</h2>
                </div>


                <div class="alert-show-card-body">

                    <div class="alert-show-row">
                        <span>Created By</span>
                        <strong>{{ $creatorName }}</strong>
                    </div>

                    <div class="alert-show-row">

                        <span>Created At</span>

                        <strong>
                            {{
                                \Carbon\Carbon::parse(
                                    $alert->created_at
                                )
                                ->timezone('Asia/Manila')
                                ->format('F d, Y h:i A')
                            }}
                        </strong>

                    </div>

                </div>

            </section>


            <section class="alert-show-card">

                <div class="alert-show-card-header">
                    <h2>Schedule</h2>
                </div>


                <div class="alert-show-card-body">

                    <div class="alert-show-row">

                        <span>Starts At</span>

                        <strong>
                            {{
                                \Carbon\Carbon::parse(
                                    $alert->starts_at
                                )
                                ->timezone('Asia/Manila')
                                ->format('F d, Y h:i A')
                            }}
                        </strong>

                    </div>


                    <div class="alert-show-row">

                        <span>Ends At</span>

                        <strong>

                            @if(!empty($alert->ends_at))

                                {{
                                    \Carbon\Carbon::parse(
                                        $alert->ends_at
                                    )
                                    ->timezone('Asia/Manila')
                                    ->format('F d, Y h:i A')
                                }}

                            @else

                                No scheduled end

                            @endif

                        </strong>

                    </div>

                </div>

            </section>

        </div>


        <div class="alert-show-column">

            <section class="alert-show-card">

                <div class="alert-show-card-header">
                    <h2>Geofence Zone</h2>
                </div>


                <div class="alert-show-card-body">

                    <div class="alert-show-row">
                        <span>Zone</span>
                        <strong>{{ $alert->zone_name ?? 'Unknown' }}</strong>
                    </div>

                    <div class="alert-show-row">
                        <span>Zone Type</span>
                        <strong>{{ $alert->zone_type ?? '—' }}</strong>
                    </div>

                    <div class="alert-show-row">

                        <span>Radius</span>

                        <strong>

                            @if($alert->radius_meters !== null)

                                {{ number_format($alert->radius_meters) }} meters

                            @else

                                —

                            @endif

                        </strong>

                    </div>

                </div>

            </section>


            <section class="alert-show-card alert-message-card">

                <div class="alert-show-card-header">
                    <h2>Alert Message</h2>
                </div>

                <div class="alert-show-message">
                    <p>{{ $alert->message }}</p>
                </div>

            </section>

        </div>

    </div>

@endsection

@push('scripts')
    @include('admin.safety-alerts.partials.confirmation-modal')
@endpush
