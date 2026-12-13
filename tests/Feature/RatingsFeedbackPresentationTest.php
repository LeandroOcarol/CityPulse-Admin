<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class RatingsFeedbackPresentationTest extends TestCase
{
    private function review(array $overrides = []): object
    {
        return (object) array_merge([
            'review_id' => 4,
            'first_name' => 'Ana',
            'last_name' => 'Santos',
            'rating' => 4,
            'comment' => "First line\n<strong>Second line</strong>",
            'created_at' => '2026-12-03 15:37:00',
            'tourist_spot' => 'City Museum',
            'tourist_spot_category' => 'Museum',
            'tourist_spot_address' => '1 Long Address Street',
        ], $overrides);
    }

    public function test_review_details_has_compact_information_card_dynamic_stars_and_no_contact_data(): void
    {
        $html = view('admin.ratings-feedback.show', ['review' => $this->review()])->render();

        self::assertSame(1, substr_count($html, 'Review Information'));
        self::assertStringContainsString('4 / 5', $html);
        self::assertSame(4, substr_count($html, 'review-star is-filled'));
        self::assertSame(5, substr_count($html, 'class="review-star '));
        self::assertStringContainsString('review-feedback-text">First line', $html);
        self::assertStringNotContainsString('review-feedback-text">' . "\n", $html);
        self::assertStringContainsString('First line', $html);
        self::assertStringContainsString('&lt;strong&gt;Second line&lt;/strong&gt;', $html);
        self::assertStringNotContainsString('Email', $html);
        self::assertStringNotContainsString('Phone', $html);
    }

    public function test_invalid_or_missing_rating_is_not_invented(): void
    {
        foreach ([null, 0, 6, 'not-a-rating'] as $rating) {
            $html = view('admin.ratings-feedback.show', [
                'review' => $this->review(['rating' => $rating]),
            ])->render();

            self::assertStringContainsString('Rating unavailable', $html);
            self::assertStringNotContainsString(' / 5', $html);
            self::assertStringNotContainsString('is-filled', $html);
        }
    }

    public function test_empty_feedback_keeps_the_existing_fallback(): void
    {
        $html = view('admin.ratings-feedback.show', [
            'review' => $this->review(['comment' => null]),
        ])->render();

        self::assertStringContainsString(
            'review-feedback-text"> No written feedback was provided.</div>',
            $html
        );
    }

    public function test_directory_preserves_kpis_filters_records_and_view_action(): void
    {
        $html = view('admin.ratings-feedback.index', [
            'totalReviews' => 12,
            'averageRating' => 4.25,
            'fiveStarReviews' => 5,
            'reviewedSpots' => 3,
            'search' => 'museum',
            'rating' => '4',
            'spot' => '7',
            'touristSpots' => collect([(object) ['tourist_id' => 7, 'name' => 'City Museum']]),
            'reviews' => new LengthAwarePaginator([(object) [
                'review_id' => 4, 'first_name' => 'Ana', 'last_name' => 'Santos',
                'rating' => 4, 'comment' => 'Good visit', 'created_at' => '2026-12-03 15:37:00',
                'tourist_spot' => 'City Museum',
            ]], 1, 8),
        ])->render();

        foreach (['Total Reviews', 'Average Rating', '5-Star Reviews', 'Tourist Spots Reviewed', 'Tourist Reviews', 'Review #4', 'View'] as $text) {
            self::assertStringContainsString($text, $html);
        }
        self::assertStringContainsString('name="search"', $html);
        self::assertStringContainsString('museum', $html);
        self::assertStringContainsString('name="rating"', $html);
        self::assertStringContainsString('name="spot"', $html);
    }

    public function test_review_detail_query_does_not_select_contact_fields(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/RatingFeedbackController.php'));

        self::assertIsString($source);
        self::assertStringNotContainsString("'p.phone_number'", $source);
        self::assertStringNotContainsString("'au.email'", $source);
        self::assertStringNotContainsString("'auth.users as au'", $source);
    }
}
