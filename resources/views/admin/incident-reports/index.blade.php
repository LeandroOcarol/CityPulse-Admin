@extends('admin.layouts.app')

@section('title', 'CityPulse | Incident Reports')
@section('body-class', 'incident-reports-page')

@push('styles')
    <link
        rel="stylesheet"
        href="{{ asset('css/pages/incident-reports.css') }}"
    >
@endpush

@section('content')

    <div class="incident-header">
        <h1>Incident Reports</h1>
    </div>


    @if(session('success'))

        <div class="incident-success">
            {{ session('success') }}
        </div>

    @endif


    <section class="incident-summary-grid">

        <div class="incident-summary-card">

            <span class="incident-summary-label">
                Total Reports
            </span>

            <strong class="incident-summary-value">
                @if($statisticsAvailable ?? false)
                    {{ number_format((int) $totalIncidents) }}
                @else
                    Unavailable
                @endif
            </strong>

        </div>


        <div class="incident-summary-card">

            <span class="incident-summary-label">
                Pending
            </span>

            <strong class="incident-summary-value">
                @if($statisticsAvailable ?? false)
                    {{ number_format((int) $pendingIncidents) }}
                @else
                    Unavailable
                @endif
            </strong>

        </div>


        <div class="incident-summary-card">

            <span class="incident-summary-label">
                Approved
            </span>

            <strong class="incident-summary-value">
                @if($statisticsAvailable ?? false)
                    {{ number_format((int) $approvedIncidents) }}
                @else
                    Unavailable
                @endif
            </strong>

        </div>


        <div class="incident-summary-card">

            <span class="incident-summary-label">
                Rejected
            </span>

            <strong class="incident-summary-value">
                @if($statisticsAvailable ?? false)
                    {{ number_format((int) $rejectedIncidents) }}
                @else
                    Unavailable
                @endif
            </strong>

        </div>

    </section>


    <section class="incident-filter-card">

        <form
            method="GET"
            action="{{ route('admin.incident-reports.index') }}"
            class="incident-filter-form"
        >

            <div class="incident-search">

                <input
                    type="search"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Search incident reports"
                >

            </div>


            <div class="incident-filter-controls">

                <select name="type">

                    <option value="all">
                        All Types
                    </option>

                    @foreach($incidentTypes as $incidentType)

                        <option
                            value="{{ $incidentType->type_id }}"
                            {{ (string) $type === (string) $incidentType->type_id ? 'selected' : '' }}
                        >
                            {{ $incidentType->incident_name }}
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
                        value="Pending"
                        {{ $status === 'Pending' ? 'selected' : '' }}
                    >
                        Pending
                    </option>

                    <option
                        value="Approved"
                        {{ $status === 'Approved' ? 'selected' : '' }}
                    >
                        Approved
                    </option>

                    <option
                        value="Rejected"
                        {{ $status === 'Rejected' ? 'selected' : '' }}
                    >
                        Rejected
                    </option>

                </select>


                <button
                    type="submit"
                    class="incident-filter-button"
                >
                    Filter
                </button>


                @if(
                    $search !== '' ||
                    $type !== 'all' ||
                    $status !== 'all'
                )

                    <a
                        href="{{ route('admin.incident-reports.index') }}"
                        class="incident-clear-button"
                    >
                        Clear
                    </a>

                @endif

            </div>

        </form>

    </section>


    <section class="incident-table-card">

        <div class="incident-table-header">

            <div>

                <h2>
                    Incident Directory
                </h2>

                <span>
                    {{ number_format($incidents->total()) }} records
                </span>

            </div>

        </div>


        <div class="incident-table-wrapper">

            <table class="incident-table">

                <thead>

                    <tr>
                        <th>Report</th>
                        <th>Type</th>
                        <th>Reporter</th>
                        <th>Status</th>
                        <th>Date Submitted</th>
                        <th>Actions</th>
                    </tr>

                </thead>


                <tbody>

                    @forelse($incidents as $incident)

                        @php

                            $reporterName = trim(
                                ($incident->first_name ?? '') . ' ' .
                                ($incident->last_name ?? '')
                            );

                            if ($reporterName === '') {
                                $reporterName = 'Unknown';
                            }

                            $incidentType =
                                $incident->incident_name
                                ?? $incident->other_type
                                ?? 'Other';

                            $statusClass = strtolower(
                                $incident->status ?? 'pending'
                            );

                        @endphp


                        <tr>

                            <td>

                                <div class="incident-report-cell">

                                    <strong>
                                        {{ $incident->title }}
                                    </strong>

                                    <span>
                                        #{{ $incident->incident_id }}
                                    </span>

                                </div>

                            </td>


                            <td>
                                {{ $incidentType }}
                            </td>


                            <td>

                                <div class="incident-reporter-cell">

                                    <strong>
                                        {{ $reporterName }}
                                    </strong>

                                </div>

                            </td>


                            <td>

                                <span class="incident-status incident-status-{{ $statusClass }}">
                                    {{ $incident->status }}
                                </span>

                            </td>


                            <td>

                                @if(!empty($incident->created_at))

                                    {{
                                        \App\Services\IncidentTimestampFormatter::date(
                                            $incident->created_at
                                        )
                                    }}

                                @else

                                    —

                                @endif

                            </td>


                            <td>

                                <div class="incident-actions">

                                    <a
                                        href="{{ route('admin.incident-reports.show', $incident->incident_id) }}"
                                        class="incident-view-button"
                                    >
                                        View
                                    </a>


                                    <form
                                        method="POST"
                                        action="{{ route('admin.incident-reports.destroy', $incident->incident_id) }}"
                                        class="incident-delete-form"
                                        data-incident-delete-form
                                    >
                                        @csrf
                                        @method('DELETE')

                                        <button
                                            type="submit"
                                            class="incident-delete-button"
                                            data-incident-title="{{ $incident->title }}"
                                            data-incident-id="{{ $incident->incident_id }}"
                                            data-incident-status="{{ $incident->status }}"
                                            aria-haspopup="dialog"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="6"
                                class="incident-empty"
                            >
                                No incident reports found.
                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        <div class="incident-pagination">

            <div class="incident-pagination-info">

                Showing

                <strong>
                    {{ $incidents->firstItem() ?? 0 }}
                </strong>

                –

                <strong>
                    {{ $incidents->lastItem() ?? 0 }}
                </strong>

                of

                <strong>
                    {{ number_format($incidents->total()) }}
                </strong>

            </div>


            <div class="incident-pagination-controls">

                @if($incidents->onFirstPage())

                    <span class="incident-page-button disabled">
                        Previous
                    </span>

                @else

                    <a
                        href="{{ $incidents->previousPageUrl() }}"
                        class="incident-page-button"
                    >
                        Previous
                    </a>

                @endif


                <span class="incident-page-current">
                    {{ $incidents->currentPage() }}
                    /
                    {{ $incidents->lastPage() }}
                </span>


                @if($incidents->hasMorePages())

                    <a
                        href="{{ $incidents->nextPageUrl() }}"
                        class="incident-page-button"
                    >
                        Next
                    </a>

                @else

                    <span class="incident-page-button disabled">
                        Next
                    </span>

                @endif

            </div>

        </div>

    </section>

    <div
        class="incident-delete-modal"
        data-incident-delete-modal
        hidden
        role="dialog"
        aria-modal="true"
        aria-labelledby="incident-delete-modal-title"
        aria-describedby="incident-delete-modal-message"
    >
        <div class="incident-delete-backdrop" data-incident-delete-dismiss></div>
        <section class="incident-delete-dialog">
            <button
                type="button"
                class="incident-delete-close"
                data-incident-delete-dismiss
                aria-label="Close delete confirmation"
            >
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="M6 6l12 12M18 6L6 18"></path>
                </svg>
            </button>

            <div class="incident-delete-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false">
                    <path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"></path>
                </svg>
            </div>

            <h2 id="incident-delete-modal-title">Delete Incident Report</h2>
            <p id="incident-delete-modal-message">
                Are you sure you want to permanently delete this incident report?
            </p>

            <div class="incident-delete-summary">
                <strong data-incident-delete-title></strong>
                <span>Incident ID: <b data-incident-delete-id></b></span>
                <span class="incident-delete-summary-status">
                    Status:
                    <b data-incident-delete-status></b>
                </span>
            </div>

            <p class="incident-delete-warning">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="M12 3l9 17H3L12 3zM12 9v4M12 17h.01"></path>
                </svg>
                <span>This action cannot be undone.</span>
            </p>

            <div class="incident-delete-modal-actions">
                <button type="button" class="incident-delete-cancel" data-incident-delete-dismiss>
                    Cancel
                </button>
                <button type="button" class="incident-delete-confirm" data-incident-delete-confirm>
                    Delete Report
                </button>
            </div>
        </section>
    </div>

@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.querySelector('[data-incident-delete-modal]');
            if (!modal) return;

            const title = modal.querySelector('[data-incident-delete-title]');
            const id = modal.querySelector('[data-incident-delete-id]');
            const status = modal.querySelector('[data-incident-delete-status]');
            const cancel = modal.querySelector('.incident-delete-cancel');
            const confirm = modal.querySelector('[data-incident-delete-confirm]');
            const close = modal.querySelector('.incident-delete-close');
            let activeTrigger = null;
            let pendingForm = null;
            let previousBodyOverflow = '';

            const closeModal = () => {
                modal.hidden = true;
                document.body.style.overflow = previousBodyOverflow;
                pendingForm = null;
                if (activeTrigger && document.contains(activeTrigger)) {
                    activeTrigger.focus();
                }
                activeTrigger = null;
            };

            const openModal = (trigger, form) => {
                activeTrigger = trigger;
                pendingForm = form;
                title.textContent = trigger.dataset.incidentTitle || 'Incident report';
                id.textContent = '#' + (trigger.dataset.incidentId || 'Unavailable');
                status.textContent = trigger.dataset.incidentStatus || 'Unavailable';
                status.className = 'incident-delete-status-badge incident-status-' +
                    (trigger.dataset.incidentStatus || 'pending').toLowerCase();
                confirm.disabled = false;
                confirm.textContent = 'Delete Report';
                cancel.disabled = false;
                close.disabled = false;
                modal.hidden = false;
                previousBodyOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
                window.requestAnimationFrame(() => cancel.focus());
            };

            document.querySelectorAll('[data-incident-delete-form]').forEach(form => {
                form.addEventListener('submit', function (event) {
                    if (form.dataset.confirmed === '1') return;
                    event.preventDefault();
                    const trigger = form.querySelector('.incident-delete-button');
                    if (trigger) openModal(trigger, form);
                });
            });

            modal.querySelectorAll('[data-incident-delete-dismiss]').forEach(button => {
                button.addEventListener('click', closeModal);
            });

            confirm.addEventListener('click', function () {
                if (!pendingForm || pendingForm.dataset.confirmed === '1') return;
                pendingForm.dataset.confirmed = '1';
                confirm.disabled = true;
                cancel.disabled = true;
                close.disabled = true;
                confirm.textContent = 'Deleting...';
                const submitButton = pendingForm.querySelector('.incident-delete-button');
                if (submitButton) submitButton.disabled = true;
                pendingForm.requestSubmit();
            });

            document.addEventListener('keydown', function (event) {
                if (modal.hidden) return;
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeModal();
                    return;
                }
                if (event.key !== 'Tab') return;
                const focusable = [close, cancel, confirm].filter(button => button && !button.disabled);
                if (!focusable.length) return;
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            });
        });
    </script>
@endpush
