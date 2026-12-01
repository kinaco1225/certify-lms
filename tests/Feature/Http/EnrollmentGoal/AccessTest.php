<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 個人目標の 6 ルートは受講中の受講生本人のみ。他受講生 / 担当コーチ / 管理者 / 卒業した本人は 403、未ログインはログイン画面へ。
 */
class AccessTest extends TestCase
{
    use GoalTestHelpers;
    use RefreshDatabase;

    public function test_non_owners_are_forbidden_on_all_routes(): void
    {
        [, $enrollment, $coach] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->achieved()->create(['title' => '元の目標']);

        $users = [
            'other student' => User::factory()->student()->inProgress()->create(),
            'assigned coach' => $coach,
            'admin' => User::factory()->admin()->inProgress()->create(),
        ];

        foreach ($users as $label => $user) {
            foreach ($this->routes($enrollment->id, $goal) as [$method, $url]) {
                // 【解説】ほかの受講生は Policy で、コーチと管理者はルートの role:student で 403 になる。
                $this->actingAs($user)->$method($url, ['title' => '書き換え'])->assertForbidden();
            }
        }

        // 【解説】何も変わっていない(削除・編集・達成解除されていない)。
        $this->assertSame('元の目標', $goal->fresh()->title);
        $this->assertTrue($goal->fresh()->isAchieved());
        $this->assertSame(1, $enrollment->goals()->count());
    }

    public function test_graduated_owner_is_forbidden(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();
        // 【解説】本人が卒業した場合。active-learning ミドルウェアは卒業を弾けていない(既存の不具合)ので、Policy で 403 になること。
        $student->update(['status' => 'graduated']);

        foreach ($this->routes($enrollment->id, $goal) as [$method, $url]) {
            $this->actingAs($student)->$method($url, ['title' => '書き換え'])->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        [, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();

        foreach ($this->routes($enrollment->id, $goal) as [$method, $url]) {
            $this->$method($url)->assertRedirect(route('login'));
        }
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function routes(string $enrollmentId, EnrollmentGoal $goal): array
    {
        return [
            ['post', route('enrollments.goals.store', $enrollmentId)],
            ['get', route('enrollment-goals.edit', $goal)],
            ['patch', route('enrollment-goals.update', $goal)],
            ['delete', route('enrollment-goals.destroy', $goal)],
            ['post', route('enrollment-goals.markAchieved', $goal)],
            ['delete', route('enrollment-goals.unmarkAchieved', $goal)],
        ];
    }
}
