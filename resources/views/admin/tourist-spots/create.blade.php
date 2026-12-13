@extends('admin.layouts.app')

@section('title', 'CityPulse | Add Tourist Spot')
@section('body-class', 'tourist-spot-create-page')

@push('styles')
    <link rel="stylesheet" href="/css/pages/tourist-spot-create.css">
@endpush

@section('content')

    <div class="spot-create-header">

        <div class="spot-create-heading">

            <a
                href="{{ route('admin.tourist-spots.index') }}"
                class="spot-create-back"
            >
                Back to Tourist Spots
            </a>

            <h1>
                Add Tourist Spot
            </h1>

        </div>


        <div class="spot-create-header-actions">

            <a
                href="{{ route('admin.tourist-spots.index') }}"
                class="spot-create-cancel-button"
            >
                Cancel
            </a>

            <button
                type="submit"
                form="tourist-spot-form"
                class="spot-create-save-button"
            >
                Save Spot
            </button>

        </div>

    </div>


    @if($errors->any())

        <div class="spot-form-errors">

            <strong>
                Check the highlighted fields.
            </strong>

            <ul>

                @foreach($errors->all() as $error)

                    <li>
                        {{ $error }}
                    </li>

                @endforeach

            </ul>

        </div>

    @endif


    <form
        id="tourist-spot-form"
        method="POST"
        action="{{ route('admin.tourist-spots.store') }}"
        class="spot-create-form"
        enctype="multipart/form-data"
    >

        @csrf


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
                            value="{{ old('name') }}"
                            placeholder="e.g. Fort San Pedro"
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
                            value="{{ old('category') }}"
                            list="category-list"
                            placeholder="e.g. Historical Landmark"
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
                        placeholder="Enter a short description"
                        required
                    >{{ old('description') }}</textarea>

                </div>


                <div class="spot-form-group">

                    <label for="history">
                        History
                    </label>

                    <textarea
                        id="history"
                        name="history"
                        rows="4"
                        placeholder="Enter historical information"
                    >{{ old('history') }}</textarea>

                </div>

            </div>

        </section>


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
                            value="{{ old('latitude') }}"
                            step="0.00000001"
                            placeholder="10.315699"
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
                            value="{{ old('longitude') }}"
                            step="0.00000001"
                            placeholder="123.885437"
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
                        value="{{ old('address') }}"
                        placeholder="Street, barangay, or area"
                    >

                </div>

            </div>

        </section>


        @include('admin.tourist-spots.partials.operating-schedule')

        <section class="spot-form-card">

            <div class="spot-form-card-header">
                <h2>Media</h2>
            </div>

            <div class="spot-form-card-body">

                <div class="spot-form-group">

                    <label>
                        Tourist Spot Photo <span class="required-mark" aria-hidden="true">*</span>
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
                            Add Photo
                        </label>

                    </div>

                    <div class="spot-photo-selection" id="photo-selection" hidden>
                        <span id="photo-filename"></span>
                        <button type="button" class="spot-photo-clear" id="photo-clear">Clear</button>
                    </div>

                    <small>
                        Required for new spots. JPG, JPEG, PNG, or WEBP. Maximum file size: 10 MB.
                    </small>

                </div>


                <div
                    id="photo-preview-container"
                    class="spot-form-group"
                    hidden
                >

                    <label>
                        Photo Preview
                    </label>

                    <div>

                        <img
                            id="photo-preview"
                            src=""
                            alt="Tourist spot photo preview"
                            width="240"
                        >

                    </div>

                </div>

            </div>

        </section>


        <div class="spot-form-bottom-actions">

            <a
                href="{{ route('admin.tourist-spots.index') }}"
                class="spot-create-cancel-button"
            >
                Cancel
            </a>

            <button
                type="submit"
                class="spot-create-save-button"
            >
                Save Spot
            </button>

        </div>

</form>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const photoInput = document.getElementById('spot_photo');
    const previewContainer = document.getElementById('photo-preview-container');
    const preview = document.getElementById('photo-preview');
    let previewUrl = null;

    photoInput.addEventListener('change', function () {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        const file = photoInput.files[0];
        if (!file) {
            preview.removeAttribute('src');
            previewContainer.hidden = true;
            return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 10 * 1024 * 1024) {
            photoInput.value = '';
            preview.removeAttribute('src');
            previewContainer.hidden = true;
            return;
        }
        document.getElementById('photo-selection').hidden = false;
        document.getElementById('photo-filename').textContent = file.name;
        previewUrl = URL.createObjectURL(file);
        preview.src = previewUrl;
        previewContainer.hidden = false;
    });
    document.getElementById('photo-clear').addEventListener('click', function () {
        photoInput.value = '';
        preview.removeAttribute('src');
        previewContainer.hidden = true;
        document.getElementById('photo-selection').hidden = true;
    });
    document.getElementById('tourist-spot-form').addEventListener('submit', function () {
        this.querySelectorAll('button[type="submit"]').forEach(button => {
            button.disabled = true;
            button.setAttribute('aria-disabled', 'true');
        });
    });
});
</script>
@endpush
