<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EnrollmentNote>
 */
class EnrollmentNoteFactory extends Factory
{
    protected $model = EnrollmentNote::class;

    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),
            'author_user_id' => User::factory()->coach()->inProgress(),
            'body' => fake()->randomElement([
                '最近 chat の応答が遅れている。次回面談で学習時間を確認する。',
                'Q&A でサブネットの計算に躓いていた。演習問題を追加で案内。',
                '模試の正答率が上がってきている。この調子で継続。',
                '次回面談で目標受験日の再設定を相談したい。',
            ]),
        ];
    }

    public function by(User $author): static
    {
        return $this->state(fn () => ['author_user_id' => $author->id]);
    }
}
