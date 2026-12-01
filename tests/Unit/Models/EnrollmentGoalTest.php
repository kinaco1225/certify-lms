<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EnrollmentGoal モデル: isAchieved / 並び順スコープ(displayOrder)/ 親の受講登録との関係。
 */
class EnrollmentGoalTest extends TestCase
{
    use RefreshDatabase;

    public function test_is_achieved(): void
    {
        $this->assertFalse(EnrollmentGoal::factory()->unachieved()->create()->isAchieved());
        $this->assertTrue(EnrollmentGoal::factory()->achieved()->create()->isAchieved());
    }

    public function test_display_order(): void
    {
        $enrollment = Enrollment::factory()->create();
        $make = fn (array $attrs) => EnrollmentGoal::factory()->for($enrollment)->create($attrs);

        // 【解説】わざとバラバラの順番で作り、並び替えの結果を確認する。
        $achieved = $make(['target_date' => '2026-12-01', 'achieved_at' => now()]);
        $noDate = $make(['target_date' => null, 'achieved_at' => null]);
        $later = $make(['target_date' => '2026-12-20', 'achieved_at' => null]);
        $sooner = $make(['target_date' => '2026-12-10', 'achieved_at' => null]);

        $ids = $enrollment->goals()->displayOrder()->pluck('id')->all();

        // 【解説】① 未達成が先(期日が近い順 → 期日なしは最後)→ ② 達成済みが後。
        $this->assertSame([$sooner->id, $later->id, $noDate->id, $achieved->id], $ids);
    }

    public function test_same_condition_is_newest_first(): void
    {
        $enrollment = Enrollment::factory()->create();
        $old = EnrollmentGoal::factory()->for($enrollment)->withoutTargetDate()->create(['created_at' => now()->subDay()]);
        $new = EnrollmentGoal::factory()->for($enrollment)->withoutTargetDate()->create();

        // 【解説】未達成・期日なしで条件が同じなら、新しく作った順。
        $this->assertSame([$new->id, $old->id], $enrollment->goals()->displayOrder()->pluck('id')->all());
    }

    public function test_goals_are_deleted_when_enrollment_row_is_force_deleted(): void
    {
        $goal = EnrollmentGoal::factory()->create();

        // 【解説】forceDelete() = ソフトデリートではなく、行そのものを消す。外部キーの cascadeOnDelete で目標も消える。
        $goal->enrollment->forceDelete();

        $this->assertModelMissing($goal);
    }
}
