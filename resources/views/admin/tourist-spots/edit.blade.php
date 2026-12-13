@extends('admin.layouts.app')

@section('title', 'CityPulse | Edit Tourist Spot')
@section('body-class', 'tourist-spot-edit-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/pages/tourist-spot-create.css') }}">
@endpush

@section('content')

<div class="spot-create-header">

    <div class="spot-create-heading">

        <a
            href="{{ route('admin.tourist-spots.show', $spot->tourist_id) }}"
            class="spot-create-back"
        >
            Back to Tourist Spot
        </a>

        <h1>Edit Tourist Spot</h1>

    </div>

    <div class="spot-create-header-actions">

        <a
            href="{{ route('admin.tourist-spots.show', $spot->tourist_id) }}"
            class="spot-create-cancel-button"
        >
            Cancel
        </a>

        <button
            type="submit"
            form="tourist-spot-edit-form"
            class="spot-create-save-button"
        >
            Save Changes
        </button>

    </div>

</div>

@if($errors->any())

    <div class="spot-form-errors">

        <strong>Check the highlighted fields.</strong>

        <ul>
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>

    </div>

@endif

<form
    id="tourist-spot-edit-form"
    method="POST"
    action="{{ route('admin.tourist-spots.update', $spot->tourist_id) }}"
    class="spot-create-form"
    enctype="multipart/form-data"
>

    @csrf
    @method('PUT')

    {{-- =========================================
         INFORMATION
    ========================================= --}}

    <section class="spot-form-card">

        <div class="spot-form-card-header">
            <h2>Information</h2>
        </div>

        <div class="spot-form-card-body">

            <div class="spot-form-grid">

                <div class="spot-form-group">

                    <label for="name">
                        Spot Name <span class="required-mark" aria-hidden="true">*</span>
                    </label>

                    <input
                        id="name"
                        type="text"
                        name="name"
                        value="{{ old('name', $spot->name) }}"
                        maxlength="255"
                        required
                    >

                </div>

                <div class="spot-form-group">

                    <label for="category">
                        Category <span class="required-mark" aria-hidden="true">*</span>
                    </label>

                    <input
                        id="category"
                        type="text"
                        name="category"
                        value="{{ old('category', $spot->category) }}"
                        list="category-list"
                        maxlength="255"
                        required
                    >

                    <datalist id="category-list">

                        @foreach($categories as $categoryOption)
                            <option value="{{ $categoryOption }}"></option>
                        @endforeach

                    </datalist>

                </div>

            </div>

            <div class="spot-form-group">

                <label for="description">
                    Description <span class="required-mark" aria-hidden="true">*</span>
                </label>

                <textarea
                    id="description"
                    name="description"
                    rows="4"
                    required
                >{{ old('description', $spot->description) }}</textarea>

            </div>

            <div class="spot-form-group">

                <label for="history">
                    History
                </label>

                <textarea
                    id="history"
                    name="history"
                    rows="4"
                >{{ old('history', $spot->history) }}</textarea>

            </div>

        </div>

    </section>

    {{-- =========================================
         LOCATION
    ========================================= --}}

    <section class="spot-form-card">

        <div class="spot-form-card-header">
            <h2>Location</h2>
        </div>

        <div class="spot-form-card-body">

            <div class="spot-form-grid">

                <div class="spot-form-group">

                    <label for="latitude">
                        Latitude <span class="required-mark" aria-hidden="true">*</span>
                    </label>

                    <input
                        id="latitude"
                        type="number"
                        name="latitude"
                        value="{{ old('latitude', $spot->latitude) }}"
                        step="0.00000001"
                        min="-90"
                        max="90"
                        required
                    >

                </div>

                <div class="spot-form-group">

                    <label for="longitude">
                        Longitude <span class="required-mark" aria-hidden="true">*</span>
                    </label>

                    <input
                        id="longitude"
                        type="number"
                        name="longitude"
                        value="{{ old('longitude', $spot->longitude) }}"
                        step="0.00000001"
                        min="-180"
                        max="180"
                        required
                    >

                </div>

            </div>

            <div class="spot-form-group">

                <label for="address">
                    Address
                </label>

                <input
                    id="address"
                    type="text"
                    name="address"
                    value="{{ old('address', $spot->address) }}"
                    maxlength="500"
                >

            </div>

        </div>

    </section>

    @include('admin.tourist-spots.partials.operating-schedule')
    {{-- =========================================
         MEDIA — PHOTO UPLOAD ONLY
    ========================================= --}}

    <section class="spot-form-card">

        <div class="spot-form-card-header">
            <h2>Media</h2>
        </div>

        <div class="spot-form-card-body">

            <div class="spot-form-group">

                <label for="spot_photo">
                    Tourist Spot Photo
                </label>

                <input
                    id="spot_photo"
                    type="file"
                    name="spot_photo"
                    accept="image/jpeg,image/png,image/webp"
                    hidden
                >

                <div>

                    <label
                        for="spot_photo"
                        class="spot-photo-button"
                    >
                        Replace Photo
                    </label>

                </div>

                <small>
                    Optional. Leave unchanged to keep the current photo.
                    Accepted formats: JPG, JPEG, PNG, or WEBP.
                    Maximum file size: 10 MB.
                </small>

            </div>

            <div
                id="photo-preview-container"
                class="spot-form-group"
                {{ empty($spot->image_url) ? 'hidden' : '' }}
            >

                <label id="photo-preview-label">
                    Current Photo
                </label>

                <div>

                    <img
                        id="photo-preview"
                        @if(!empty($spot->image_url))
                            src="{{ $spot->image_url }}"
                        @endif
                        alt="Tourist spot photo preview"
                        width="240"
                    >

                </div>

            </div>

            <div class="spot-photo-selection" id="photo-selection" hidden>
                <span id="photo-filename"></span>
                <button type="button" class="spot-photo-clear" id="photo-clear">Clear replacement</button>
            </div>

        </div>

    </section>

    {{-- =========================================
         BOTTOM ACTIONS
    ========================================= --}}

    <div class="spot-form-bottom-actions">

        <a
            href="{{ route('admin.tourist-spots.show', $spot->tourist_id) }}"
            class="spot-create-cancel-button"
        >
            Cancel
        </a>

        <button
            type="submit"
            class="spot-create-save-button"
        >
            Save Changes
        </button>

    </div>

</form>

@endsection

@push('scripts')

<script>
document.addEventListener('DOMContentLoaded', function () {

    const photoInput =
        document.getElementById('spot_photo');

    const previewContainer =
        document.getElementById('photo-preview-container');

    const preview =
        document.getElementById('photo-preview');

    const previewLabel =
        document.getElementById('photo-preview-label');

    const existingUrl = @json($spot->image_url);

    let previewUrl = null;

    if (!photoInput || !previewContainer || !preview) {
        return;
    }

    photoInput.addEventListener('change', function () {

        if (previewUrl !== null) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        const file = photoInput.files[0];

        if (!file) {

            if (existingUrl) {
                preview.src = existingUrl;
                previewContainer.hidden = false;

                if (previewLabel) {
                    previewLabel.textContent = 'Current Photo';
                }
            } else {
                preview.removeAttribute('src');
                previewContainer.hidden = true;
            }

            return;
        }

        if (!file.type.startsWith('image/')) {
            photoInput.value = '';

            if (existingUrl) {
                preview.src = existingUrl;
                previewContainer.hidden = false;
            } else {
                preview.removeAttribute('src');
                previewContainer.hidden = true;
            }

            alert('Please select a valid image file.');
            return;
        }

        previewUrl = URL.createObjectURL(file);

        preview.src = previewUrl;
        previewContainer.hidden = false;
        document.getElementById('photo-selection').hidden = false;
        document.getElementById('photo-filename').textContent = file.name;

        if (previewLabel) {
            previewLabel.textContent = 'New Photo Preview';
        }

    });

    document.getElementById('photo-clear').addEventListener('click', function () {
        photoInput.value = '';
        if (existingUrl) {
            preview.src = existingUrl;
            previewContainer.hidden = false;
            if (previewLabel) previewLabel.textContent = 'Current Photo';
        } else {
            preview.removeAttribute('src');
            previewContainer.hidden = true;
        }
        document.getElementById('photo-selection').hidden = true;
    });

    document.getElementById('tourist-spot-edit-form').addEventListener('submit', function () {
        this.querySelectorAll('button[type="submit"]').forEach(button => {
            button.disabled = true;
            button.setAttribute('aria-disabled', 'true');
        });
    });

    window.addEventListener('pagehide', function () {
        if (previewUrl !== null) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
    });

});
</script>

@endpush
