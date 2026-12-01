<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `POST /enrollments/{enrollment}/goals`: 目標の追加(未達成で作成)と入力チェック。
 */
class StoreTest extends TestCase
{
    use GoalTestHelpers;
    use RefreshDatabase;

    public function test_owner_adds_goal(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();

        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), [
                'title' => '過去問 3 年分を解く',
                'description' => '間違えた問題をまとめる',
                'target_date' => '2026-12-15',
                // 【解説】達成日時を送っても無視されること(rules にない)を確認するため、わざと送る。
                'achieved_at' => '2026-11-01 10:00:00',
            ])
            ->assertRedirect(route('enrollments.show', $enrollment))
            ->assertSessionHas('success', '目標を追加しました。');

        $goal = EnrollmentGoal::sole();
        $this->assertSame($enrollment->id, $goal->enrollment_id);
        $this->assertSame('過去問 3 年分を解く', $goal->title);
        $this->assertSame('間違えた問題をまとめる', $goal->description);
        $this->assertSame('2026-12-15', $goal->target_date->format('Y-m-d'));
        $this->assertFalse($goal->isAchieved());
    }

    public function test_optional_fields_and_past_date(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();

        // 【解説】詳細と期日は空でもよい。
        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => '毎日学習する', 'description' => '', 'target_date' => ''])
            ->assertSessionHasNoErrors();
        // 【解説】過去の日付も入力できる。
        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => '先週の目標', 'target_date' => '2020-01-01'])
            ->assertSessionHasNoErrors();

        $noDate = EnrollmentGoal::where('title', '毎日学習する')->sole();
        $this->assertNull($noDate->description);
        $this->assertNull($noDate->target_date);
        $this->assertSame('2020-01-01', EnrollmentGoal::where('title', '先週の目標')->sole()->target_date->format('Y-m-d'));
    }

    public function test_validation(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();

        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => ''])
            ->assertSessionHasErrors(['title' => '目標を入力してください。']);

        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), [
                'title' => str_repeat('あ', 101),
                'description' => str_repeat('あ', 1001),
                'target_date' => '2026/12/15',
            ])
            ->assertSessionHasErrors([
                'title' => '目標は100文字以内で入力してください。',
                'description' => '詳細は1000文字以内で入力してください。',
                'target_date' => '目標期日は正しい日付で入力してください。',
            ]);

        // 【解説】存在しない日付(2 月 30 日)もエラーになる。
        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => 'x', 'target_date' => '2026-02-30'])
            ->assertSessionHasErrors(['target_date' => '目標期日は正しい日付で入力してください。']);

        $this->assertDatabaseCount('enrollment_goals', 0);
    }

    public function test_boundary_lengths_are_accepted(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();

        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => str_repeat('あ', 100), 'description' => str_repeat('あ', 1000)])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('enrollment_goals', 1);
    }

    public function test_can_add_to_passed_enrollment(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $enrollment->update(['status' => 'passed', 'passed_at' => now()]);

        // 【解説】案 A: 修了した受講登録でも、受講中の本人なら目標を追加できる。
        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => '振り返りをまとめる'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('enrollment_goals', 1);
    }
}
