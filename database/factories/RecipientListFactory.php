<?php

namespace CSeidl\EmailComposer\Database\Factories;

use CSeidl\EmailComposer\Models\RecipientList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecipientList>
 */
class RecipientListFactory extends Factory
{
    protected $model = RecipientList::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
        ];
    }
}
