<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `POST / DELETE /enrollment-goals/{goal}/achieve`: 達成マークと達成解除。すでにその状態なら 409(元の画面にエラー表示)。
 */
class AchieveTest extends TestCase
{
    use GoalTestHelpers;
    use RefreshDatabase;

    public function test_mark_and_unmark(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->unachieved()->create();

        // 【解説】travelTo = テストの中の「今」を固定する。達成日時が今になっていることを確かめるため。
        $this->travelTo(now()->setSeconds(0));

        $this->actingAs($student)
            ->post(route('enrollment-goals.markAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $enrollment))
            ->assertSessionHas('success', '目標を達成済みにしました。');
        $this->assertSame(now()->toDateTimeString(), $goal->fresh()->achieved_at->toDateTimeString());

        $this->actingAs($student)
            ->delete(route('enrollment-goals.unmarkAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $enrollment))
            ->assertSessionHas('success', '目標を未達成に戻しました。');
        $this->assertNull($goal->fresh()->achieved_at);
    }

    public function test_mark_already_achieved_returns_conflict(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->achieved()->create();
        $achievedAt = $goal->achieved_at->toDateTimeString();

        $this->actingAs($student)
            ->from(route('enrollments.show', $enrollment))
            ->post(route('enrollment-goals.markAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $enrollment))
            ->assertSessionHas('error', 'すでに達成済みの目標です。');

        // 【解説】達成日時は上書きされない。
        $this->assertSame($achievedAt, $goal->fresh()->achieved_at->toDateTimeString());
    }

    public function test_unmark_unachieved_returns_conflict(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->unachieved()->create();

        $this->actingAs($student)
            ->from(route('enrollments.show', $enrollment))
            ->delete(route('enrollment-goals.unmarkAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $enrollment))
            ->assertSessionHas('error', '未達成の目標です。');

        $this->assertNull($goal->fresh()->achieved_at);
    }
}
