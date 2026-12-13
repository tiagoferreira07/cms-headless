<?php

namespace Database\Factories;

use App\Models\FormSubmission;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormSubmission>
 */
class FormSubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'site_id' => Site::factory(),
            'form' => 'contacto',
            'data' => ['name' => fake()->name(), 'email' => fake()->safeEmail(), 'message' => fake()->paragraph()],
            'ip_hash' => FormSubmission::hashIp(fake()->ipv4()),
        ];
    }

    public function read(): static
    {
        return $this->state(fn () => ['read_at' => now()]);
    }
}
