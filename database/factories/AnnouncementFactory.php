<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AnnouncementTargetType;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    protected $model = Announcement::class;

    public function definition(): array
    {
        return [
            'title' => fake()->randomElement(['メンテナンスのお知らせ', '教材更新のお知らせ', '学習キャンペーンのご案内']),
            'body' => fake()->paragraph(),
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
            'dispatched_count' => fake()->numberBetween(1, 20),
            'dispatched_at' => now(),
            'created_by_user_id' => User::factory()->admin(),
        ];
    }
}
