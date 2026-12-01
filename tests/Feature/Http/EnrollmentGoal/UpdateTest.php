<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /enrollment-goals/{goal}/edit` + `PATCH /enrollment-goals/{goal}`: 目標の編集(達成状態は変えない)。
 */
class UpdateTest extends TestCase
{
    use GoalTestHelpers;
    use RefreshDatabase;

    public function test_edit_page_shows_current_values(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->withTargetDate('2026-12-15')->create(['title' => '編集前の目標']);

        $this->actingAs($student)->get(route('enrollment-goals.edit', $goal))
            ->assertOk()
            ->assertSee('目標を編集')
            ->assertSee('編集前の目標')
            ->assertSee('2026-12-15')
            ->assertSee(route('enrollment-goals.update', $goal));
    }

    public function test_owner_updates_goal_without_changing_achievement(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->achieved()->withTargetDate('2026-12-15')->create();
        $achievedAt = $goal->achieved_at->toDateTimeString();

        $this->actingAs($student)
            ->patch(route('enrollment-goals.update', $goal), [
                'title' => '新しい目標',
                'description' => '',
                // 【解説】期日を空にして保存すると、期日なしに戻る。
                'target_date' => '',
                'achieved_at' => null,
            ])
            ->assertRedirect(route('enrollments.show', $enrollment))
            ->assertSessionHas('success', '目標を更新しました。');

        $fresh = $goal->fresh();
        $this->assertSame('新しい目標', $fresh->title);
        $this->assertNull($fresh->description);
        $this->assertNull($fresh->target_date);
        // 【解説】達成状態は変わらない(編集フォームでは達成を扱わない)。
        $this->assertSame($achievedAt, $fresh->achieved_at->toDateTimeString());
    }

    public function test_validation(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create(['title' => '元の目標']);

        $this->actingAs($student)
            ->patch(route('enrollment-goals.update', $goal), ['title' => '', 'target_date' => 'abc'])
            ->assertSessionHasErrors([
                'title' => '目標を入力してください。',
                'target_date' => '目標期日は正しい日付で入力してください。',
            ]);

        $this->assertSame('元の目標', $goal->fresh()->title);
    }
}
