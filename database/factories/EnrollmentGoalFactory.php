<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EnrollmentGoal>
 */
class EnrollmentGoalFactory extends Factory
{
    protected $model = EnrollmentGoal::class;

    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),
            'title' => fake()->randomElement([
                '過去問 5 年分を解き終える',
                '模試で 70% 以上を取る',
                '第 1 章を読み終える',
                '毎日 30 分学習する',
                '苦手分野の演習問題を 50 問解く',
            ]),
            'description' => fake()->optional()->sentence(),
            'target_date' => fake()->optional()->dateTimeBetween('-10 days', '+60 days')?->format('Y-m-d'),
            'achieved_at' => null,
        ];
    }

    public function unachieved(): static
    {
        return $this->state(fn () => ['achieved_at' => null]);
    }

    public function achieved(): static
    {
        return $this->state(fn () => ['achieved_at' => now()->subDays(fake()->numberBetween(1, 10))]);
    }

    public function withTargetDate(string $date): static
    {
        return $this->state(fn () => ['target_date' => $date]);
    }

    public function withoutTargetDate(): static
    {
        return $this->state(fn () => ['target_date' => null]);
    }
}
