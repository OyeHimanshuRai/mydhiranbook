<?php

namespace Tests\Feature\Adversarial;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OnboardingFixtures;
use Tests\TestCase;

class EmailInputShapeTest extends TestCase
{
    use RefreshDatabase, OnboardingFixtures;

    public function test_verification_email_array_is_a_validation_error(): void
    {
        $user = $this->newOwner(['email_verified_at' => null]);
        $this->actingAs($user)->postJson('/verify-email/send', ['email' => ['unexpected' => 'value']])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }
}
