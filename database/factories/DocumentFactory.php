<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A passport scan on a booking, stored on the local driver.
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'documentable_type' => (new Booking)->getMorphClass(),
            'documentable_id' => Booking::factory(),
            'category' => Document::CATEGORY_PASSPORT,
            'driver' => 'local',
            'path' => 'documents/'.fake()->uuid().'.jpg',
            'resource_type' => 'image',
            'original_name' => 'passport.jpg',
            'mime' => 'image/jpeg',
            'size' => 120000,
            'uploaded_by' => User::factory(),
        ];
    }
}
