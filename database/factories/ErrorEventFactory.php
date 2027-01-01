<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ErrorEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use RuntimeException;

/** @extends Factory<ErrorEvent> */
final class ErrorEventFactory extends Factory
{
    protected $model = ErrorEvent::class;

    public function definition(): array
    {
        return [
            'fingerprint' => hash('sha256', fake()->unique()->uuid()),
            'kind' => ErrorEvent::EXCEPTION,
            'exception' => RuntimeException::class,
            'message' => 'Something went wrong.',
            'file' => 'app/Services/ExampleService.php',
            'line' => 42,
            'origin' => 'GET example',
            'tenant_id' => null,
            'occurrences' => 1,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }
}
