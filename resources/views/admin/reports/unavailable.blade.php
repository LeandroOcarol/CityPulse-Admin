@extends('admin.layouts.app')

@section('title', 'CityPulse | Reports Unavailable')

@section('content')
    <section class="reports-card reports-validation-card">
        <div class="reports-card-body">
            <h1>Report unavailable</h1>
            <p>
                Report data is temporarily unavailable. No empty report was generated.
                Please try again later.
            </p>
            <a href="{{ route('admin.reports.index') }}" class="panel-link">
                Return to Reports
            </a>
        </div>
    </section>
@endsection
