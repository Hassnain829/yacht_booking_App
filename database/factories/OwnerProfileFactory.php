<?php

namespace Database\Factories;

use App\Enums\ConnectStatus;
use App\Models\OwnerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnerProfile>
 */
class OwnerProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->owner(),
            'business_type' => 'individual',
        ];
    }

    /** A payout account Stripe pays out to (7.1). */
    public function connected(): static
    {
        return $this->state(fn () => [
            'stripe_account_id' => 'acct_test_'.fake()->unique()->regexify('[A-Za-z0-9]{16}'),
            'connect_status' => ConnectStatus::Active,
            'payouts_enabled' => true,
            'payout_bank_name' => 'STRIPE TEST BANK',
            'payout_last4' => '6789',
            'connected_at' => now(),
            'connect_checked_at' => now(),
        ]);
    }
}
