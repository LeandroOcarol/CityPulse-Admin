@extends('admin.layouts.app')

@section('title', 'CityPulse | Review Details')
@section('body-class', 'rating-feedback-show-page')

@push('styles')

    <link
        rel="stylesheet"
        href="{{ asset('css/pages/rating-feedback-show.css') }}"
    >

@endpush


@section('content')

    @php

        $touristName = trim(
            ($review->first_name ?? '') . ' ' .
            ($review->last_name ?? '')
        );

        if ($touristName === '') {
            $touristName = 'Unknown Tourist';
        }

        $ratingValue = is_numeric($review->rating ?? null)
            && (float) $review->rating >= 1
            && (float) $review->rating <= 5
            ? (float) $review->rating
            : null;

        $ratingStars = $ratingValue !== null ? (int) round($ratingValue) : 0;
        $submittedAt = !empty($review->created_at)
            ? \Carbon\Carbon::parse($review->created_at)->timezone('Asia/Manila')->format('M d, Y h:i A')
            : 'Not available';

    @endphp


    <div class="review-show-header">

        <div>

            <a
                href="{{ route('admin.ratings-feedback.index') }}"
                class="review-back-link"
            >
                Back to Ratings & Feedback
            </a>

            <h1>
                Review Details
            </h1>

        </div>

    </div>


    <div class="review-show-layout">

        <section class="review-card review-information-card">
            <div class="review-information-heading">
                <h2>Review Information</h2>
                <span class="review-rating-label">Rating</span>
            </div>
            <div class="review-information-content">
                <div class="review-info-list">
                    <div><span>Review ID</span><strong>#{{ $review->review_id }}</strong></div>
                    <div><span>Submitted</span><strong>{{ $submittedAt }}</strong></div>
                </div>
                <div class="review-rating-display">
                    @if ($ratingValue !== null)
                        <strong class="review-large-rating">{{ number_format($ratingValue, 0) }} / 5</strong>
                        <span class="review-stars" role="img" aria-label="{{ number_format($ratingValue, 0) }} out of 5 stars">@for($star = 1; $star <= 5; $star++)<span class="review-star {{ $star <= $ratingStars ? 'is-filled' : '' }}" aria-hidden="true">★</span>@endfor</span>
                    @else
                        <strong class="review-large-rating review-rating-unavailable">Not available</strong>
                        <span class="review-rating-text">Rating unavailable</span>
                    @endif
                </div>
            </div>
        </section>


        <section class="review-card">

            <h2>
                Tourist
            </h2>

            <div class="review-info-list">

                <div>

                    <span>
                        Name
                    </span>

                    <strong>
                        {{ $touristName }}
                    </strong>

                </div>


            </div>

        </section>


        <section class="review-card">

            <h2>
                Tourist Spot
            </h2>

            <div class="review-info-list">

                <div>

                    <span>
                        Destination
                    </span>

                    <strong>
                        {{ $review->tourist_spot ?? 'Unknown Tourist Spot' }}
                    </strong>

                </div>


                <div>

                    <span>
                        Category
                    </span>

                    <strong>
                        {{ $review->tourist_spot_category ?? 'Not available' }}
                    </strong>

                </div>


                <div>

                    <span>
                        Address
                    </span>

                    <strong>
                        {{ $review->tourist_spot_address ?? 'Not available' }}
                    </strong>

                </div>

            </div>

        </section>


        <section class="review-card review-feedback-card">

            <h2>
                Feedback
            </h2>

            <div class="review-feedback-text">@if(!empty($review->comment)){{ $review->comment }}@else No written feedback was provided.@endif</div>

        </section>


    </div>

@endsection
