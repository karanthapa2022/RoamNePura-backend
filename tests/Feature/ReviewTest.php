<?php

namespace Tests\Feature;

use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_can_only_see_approved_reviews_without_customer_emails(): void
    {
        Review::create([
            'name' => 'Test Customer',
            'email' => 'private@example.com',
            'tour' => 'Everest Base Camp Trek',
            'rating' => 5,
            'comment' => 'Excellent experience.',
            'is_approved' => true,
        ]);

        Review::create([
            'name' => 'Hidden Customer',
            'email' => 'hidden@example.com',
            'tour' => 'Annapurna Circuit',
            'rating' => 4,
            'comment' => 'This review is awaiting approval.',
            'is_approved' => false,
        ]);

        $response = $this->getJson('/api/reviews');

        $response->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'name' => 'Test Customer',
                'tour' => 'Everest Base Camp Trek',
                'rating' => 5,
            ])
            ->assertJsonMissing([
                'name' => 'Hidden Customer',
            ])
            ->assertJsonMissing([
                'email' => 'private@example.com',
            ])
            ->assertJsonMissing([
                'email' => 'hidden@example.com',
            ]);
    }
}
