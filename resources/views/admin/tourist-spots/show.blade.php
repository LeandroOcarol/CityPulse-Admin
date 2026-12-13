@extends('admin.layouts.app')
@section('title', 'CityPulse | Tourist Spot')
@section('body-class', 'tourist-spot-show-page')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/pages/tourist-spot-show.css') }}">
<link rel="stylesheet" href="{{ asset('css/pages/tourist-spots.css') }}">
@endpush
@php
    $scheduleRows = $spot->schedule_rows ?? [];
    $scheduleGroups = $scheduleRows ? app(\App\Services\TouristSpotOperatingSchedule::class)->groups($scheduleRows) : [];
    $hasStructuredSchedule = !empty($scheduleGroups);
    $hoursLabel = $hasStructuredSchedule ? ($spot->schedule_status ?? 'Hours Not Available') : (!empty($spot->opening_hours) ? 'Opening Hours' : 'Hours Not Available');
    $hoursClass = match ($hoursLabel) { 'Open Now' => 'spot-hours-open', 'Closed Now' => 'spot-hours-closed', default => 'spot-hours-neutral' };
@endphp
@section('content')
<div class="spot-show-header">
    <div><a href="{{ route('admin.tourist-spots.index') }}" class="spot-show-back">Back to Tourist Spots</a><h1>Tourist Spot</h1></div>
    <div class="spot-show-actions">
        <a href="{{ route('admin.tourist-spots.edit', $spot->tourist_id) }}" class="spot-show-edit">Edit Spot</a>
        <form method="POST" action="{{ route('admin.tourist-spots.status', $spot->tourist_id) }}" class="spot-show-status-form" data-spot-status-form data-spot-name="{{ $spot->name }}" data-next-status="{{ $spot->is_active ? 'inactive' : 'active' }}">
            @csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $spot->is_active ? 0 : 1 }}">
            <button type="submit" class="{{ $spot->is_active ? 'spot-show-deactivate' : 'spot-show-reactivate' }}">{{ $spot->is_active ? 'Deactivate' : 'Activate' }}</button>
        </form>
    </div>
</div>
@if(session('success'))<div class="spot-show-success">{{ session('success') }}</div>@endif
<section class="spot-overview"><div class="spot-overview-main"><div><div class="spot-title-row"><h2>{{ $spot->name }}</h2><span class="spot-status {{ $spot->is_active ? 'spot-status-active' : 'spot-status-inactive' }}">{{ $spot->is_active ? 'Active' : 'Inactive' }}</span></div><p class="spot-overview-category">{{ $spot->category ?: 'Category unavailable' }}</p></div></div></section>
<div class="spot-details-grid">
    <section class="spot-card"><div class="spot-card-header"><h2>Information</h2></div><div class="spot-card-body">
        <div class="spot-info-row"><span class="spot-info-label">Spot ID</span><span class="spot-info-value">#{{ $spot->tourist_id }}</span></div>
        <div class="spot-info-row"><span class="spot-info-label">Date Added</span><span class="spot-info-value">{{ $spot->created_at ? \Carbon\Carbon::parse($spot->created_at)->format('F d, Y') : 'Unavailable' }}</span></div>
        <div class="spot-info-row"><span class="spot-info-label">{{ $hoursLabel }}</span><span class="spot-info-value {{ $hoursClass }}">{!! $hasStructuredSchedule ? nl2br(e($spot->schedule_summary ?? 'Hours Not Available')) : e($spot->opening_hours ?: 'Hours Not Available') !!}</span></div>
        @if($hasStructuredSchedule)<div class="spot-timezone-note">Times shown in Philippine Standard Time (Asia/Manila).</div>@endif
    </div></section>
    <section class="spot-card"><div class="spot-card-header"><h2>Location</h2></div><div class="spot-card-body">
        <div class="spot-info-row"><span class="spot-info-label">Address</span><span class="spot-info-value">{{ $spot->address ?: 'Not provided' }}</span></div>
        <div class="spot-info-row"><span class="spot-info-label">Latitude</span><span class="spot-info-value">{{ $spot->latitude !== null ? number_format($spot->latitude, 8, '.', '') : 'Unavailable' }}</span></div>
        <div class="spot-info-row"><span class="spot-info-label">Longitude</span><span class="spot-info-value">{{ $spot->longitude !== null ? number_format($spot->longitude, 8, '.', '') : 'Unavailable' }}</span></div>
    </div></section>
    <section class="spot-card spot-photo-card"><div class="spot-card-header"><h2>Tourist Spot Photo</h2></div><div class="spot-image-container">@if(!empty($spot->image_url))<img src="{{ $spot->image_url }}" alt="{{ $spot->name }}" class="spot-image">@else<div class="spot-image-unavailable">Image unavailable</div>@endif</div></section>
    <div class="spot-text-column"><section class="spot-card"><div class="spot-card-header"><h2>Description</h2></div><div class="spot-text-content"><p>{{ $spot->description ?: 'Not provided' }}</p></div></section><section class="spot-card"><div class="spot-card-header"><h2>History</h2></div><div class="spot-text-content"><p>{{ $spot->history ?: 'Not provided' }}</p></div></section></div>
</div>
@include('admin.tourist-spots.partials.status-modal')
@endsection
