<?php

namespace Database\Factories;

use App\Enums\ComplaintCategory;
use App\Enums\ComplaintStatus;
use App\Models\Booking;
use App\Models\BookingComplaint;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open report on a trip. Real reports are written by ComplaintService (it also puts the earnings on hold).
 *
 * @extends Factory<BookingComplaint>
 */
class BookingComplaintFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'category' => ComplaintCategory::Cleanliness,
            'description' => 'The cabin was not cleaned before our trip and the cooler was broken.',
            'status' => ComplaintStatus::Open,
            'opened_at' => CarbonImmutable::now(),
        ];
    }
}
