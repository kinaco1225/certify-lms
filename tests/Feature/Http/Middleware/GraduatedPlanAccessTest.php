<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-B-16: 修了(graduated)したユーザーはプラン機能に入れず、修了後も使える画面は引き続き使えることを検証する。
 *
 * 【解説】プラン機能のルートには 'active-learning' ミドルウェアが付いている。
 *   修了した受講生でアクセスすると 403、受講中の受講生では 403 にならないことを確認する。
 *   あわせて、ミドルウェアが付いていない「修了後も使える画面」は修了した受講生でも開けることを確認する。
 */
class GraduatedPlanAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 【解説】プラン機能(active-learning が付いているルート)の代表例。
     *
     * @return list<string>
     */
    private function planRoutes(): array
    {
        return [
            'learning.index',
            'mock-exam.fallback.index',
            'mock-exam-sessions.index',
            'meetings.index',
            'chat.index',
            'qa-board.index',
            'qa-board.create',
            'meeting-quota.history',
        ];
    }

    public function test_graduated_student_is_forbidden_on_plan_features(): void
    {
        $graduated = $this->studentWithEnrollment(graduated: true);

        foreach ($this->planRoutes() as $name) {
            $this->actingAs($graduated)->get(route($name))
                ->assertForbidden();
        }
    }

    public function test_graduated_student_can_still_use_non_plan_pages(): void
    {
        $graduated = $this->studentWithEnrollment(graduated: true);

        // 【解説】ダッシュボード / 受講登録の閲覧 / プロフィール / 通知は修了後も使える
        foreach (['dashboard.index', 'enrollments.index', 'settings.profile.edit', 'notifications.index'] as $name) {
            $this->actingAs($graduated)->get(route($name))
                ->assertOk();
        }
    }

    public function test_in_progress_student_is_not_forbidden_on_plan_features(): void
    {
        $student = $this->studentWithEnrollment(graduated: false);

        foreach ($this->planRoutes() as $name) {
            $status = $this->actingAs($student)->get(route($name))->getStatusCode();

            // 【解説】画面によっては受講登録の画面へ転送(302)されるため、「403 ではない」ことを確認する
            $this->assertNotSame(403, $status, "{$name} が受講中の受講生で 403 になりました");
        }
    }

    private function studentWithEnrollment(bool $graduated): User
    {
        $factory = User::factory()->student();
        $user = ($graduated ? $factory->graduated() : $factory->inProgress())->create();

        $certification = Certification::factory()->published()->create();
        Enrollment::factory()->learning()->for($certification)->for($user)->create();

        return $user;
    }
}
