<?php

namespace CSeidl\EmailComposer\Database\Factories;

use CSeidl\EmailComposer\Models\EmailTheme;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailTheme>
 */
class EmailThemeFactory extends Factory
{
    protected $model = EmailTheme::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'css' => 'body {font-weight: bold;}',
        ];
    }
}
