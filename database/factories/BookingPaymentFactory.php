<?php

namespace Database\Factories;

use App\Models\BookingPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BookingPayment>
 */
class BookingPaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'reference' => 'BKG_'.Str::ulid(),
            'purpose' => BookingPayment::PURPOSE_BOOKING,
            'amount' => 25000,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => BookingPayment::STATUS_PAID,
            'paid_at' => now(),
            'applied_at' => now(),
        ]);
    }
}
