<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * 個人目標テスト用ヘルパー: 受講中の受講生 + 担当コーチ付き資格の受講登録を作る。
 */
trait GoalTestHelpers
{
    /**
     * @return array{0: User, 1: Enrollment, 2: User}
     */
    // 【解説】[受講生, 受講登録, 担当コーチ] の 3 つを返す。担当コーチは受講登録の詳細画面を閲覧できる。
    private function studentEnrollmentWithCoach(): array
    {
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => User::factory()->admin()->create()->id,
            'assigned_at' => now(),
        ]);
        $enrollment = Enrollment::factory()->for($student)->for($certification)->learning()->create();

        return [$student, $enrollment, $coach];
    }
}
