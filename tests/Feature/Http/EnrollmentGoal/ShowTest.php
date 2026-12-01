<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 受講登録詳細画面の「個人目標」カード: 本人は追加フォーム + 操作ボタン、担当コーチ / 管理者は閲覧のみ。
 */
class ShowTest extends TestCase
{
    use GoalTestHelpers;
    use RefreshDatabase;

    public function test_owner_sees_form_and_actions_in_display_order(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $achieved = EnrollmentGoal::factory()->for($enrollment)->achieved()->create(['title' => '達成した目標']);
        $open = EnrollmentGoal::factory()->for($enrollment)->unachieved()->withTargetDate('2026-12-10')->create(['title' => '未達成の目標']);

        $response = $this->actingAs($student)->get(route('enrollments.show', $enrollment));

        $response->assertOk()
            ->assertSee('個人目標')
            // 【解説】追加フォーム(本人だけに出る)。
            ->assertSee(route('enrollments.goals.store', $enrollment))
            // 【解説】未達成の目標には「達成」ボタン、達成済みの目標には「未達成」ボタン。
            ->assertSee(route('enrollment-goals.markAchieved', $open))
            ->assertSee(route('enrollment-goals.unmarkAchieved', $achieved))
            ->assertSee(route('enrollment-goals.edit', $open))
            ->assertSee(route('enrollment-goals.destroy', $open))
            // 【解説】assertSeeInOrder = この順番で画面に出ていること。未達成が先、達成済みが後。
            ->assertSeeInOrder(['未達成の目標', '達成した目標']);
        $this->assertSame([$open->id, $achieved->id], $response->viewData('enrollment')->goals->pluck('id')->all());
    }

    public function test_goals_are_listed_by_due_date_with_no_date_last(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        // 【解説】期日なし → 遅い期日 → 早い期日 の順にわざと作る。並び順を指定し忘れると、作った順や索引の順で表示されてしまう。
        $noDate = EnrollmentGoal::factory()->for($enrollment)->unachieved()->withoutTargetDate()->create();
        $later = EnrollmentGoal::factory()->for($enrollment)->unachieved()->withTargetDate('2026-12-20')->create();
        $sooner = EnrollmentGoal::factory()->for($enrollment)->unachieved()->withTargetDate('2026-12-10')->create();

        $goals = $this->actingAs($student)->get(route('enrollments.show', $enrollment))->viewData('enrollment')->goals;

        // 【解説】期日が近い順で、期日なしは最後。
        $this->assertSame([$sooner->id, $later->id, $noDate->id], $goals->pluck('id')->all());
    }

    public function test_assigned_coach_and_admin_can_only_view(): void
    {
        [, $enrollment, $coach] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create(['title' => '受講生の目標']);
        $admin = User::factory()->admin()->inProgress()->create();

        foreach ([$coach, $admin] as $viewer) {
            $this->actingAs($viewer)->get(route('enrollments.show', $enrollment))
                ->assertOk()
                ->assertSee('受講生の目標')
                // 【解説】閲覧のみ: 追加フォームも、達成・編集・削除のボタンも出ない。
                ->assertDontSee(route('enrollments.goals.store', $enrollment))
                ->assertDontSee(route('enrollment-goals.markAchieved', $goal))
                ->assertDontSee(route('enrollment-goals.edit', $goal))
                ->assertDontSee(route('enrollment-goals.destroy', $goal));
        }
    }

    public function test_empty_messages_differ_for_owner_and_viewer(): void
    {
        [$student, $enrollment, $coach] = $this->studentEnrollmentWithCoach();

        $this->actingAs($student)->get(route('enrollments.show', $enrollment))->assertSee('まだ目標が登録されていません。');
        $this->actingAs($coach)->get(route('enrollments.show', $enrollment))->assertSee('この受講生はまだ目標を登録していません。');
    }

    public function test_other_student_cannot_open_enrollment_page(): void
    {
        [, $enrollment] = $this->studentEnrollmentWithCoach();
        EnrollmentGoal::factory()->for($enrollment)->create();

        // 【解説】ほかの受講生は受講登録の詳細画面自体を開けない(既存の EnrollmentPolicy::view)ので、目標一覧にも到達しない。
        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->get(route('enrollments.show', $enrollment))
            ->assertForbidden();
    }

    public function test_student_dashboard_shows_goal_timeline(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        EnrollmentGoal::factory()->for($enrollment)->create(['title' => 'ダッシュボードに出る目標']);

        // 【解説】ダッシュボードの既存コードは、目標のルートがあると目標タイムラインを表示する。
        $this->actingAs($student)->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('ダッシュボードに出る目標');
    }
}
