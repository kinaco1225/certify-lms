<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use App\Policies\EnrollmentGoalPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EnrollmentGoalPolicy: 操作は「受講中の受講生本人 かつ 受講登録が削除されていない」ときだけ。受講登録の状態は問わない。
 */
class EnrollmentGoalPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const GOAL_ABILITIES = ['update', 'delete', 'markAchieved', 'unmarkAchieved'];

    public function test_in_progress_owner_can_do_everything_regardless_of_enrollment_status(): void
    {
        $policy = new EnrollmentGoalPolicy;
        $student = User::factory()->student()->inProgress()->create();

        // 【解説】案 A: 学習中・修了・不合格のどの受講登録でも、本人なら操作できる。
        foreach (['learning', 'passed', 'failed'] as $state) {
            $enrollment = Enrollment::factory()->for($student)->{$state}()->create();
            $goal = EnrollmentGoal::factory()->for($enrollment)->create();

            $this->assertTrue($policy->create($student, $enrollment), "create on {$state}");
            foreach (self::GOAL_ABILITIES as $ability) {
                $this->assertTrue($policy->$ability($student, $goal), "{$ability} on {$state}");
            }
        }
    }

    public function test_others_cannot_operate(): void
    {
        $policy = new EnrollmentGoalPolicy;
        $enrollment = Enrollment::factory()->for(User::factory()->student()->inProgress())->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();

        // 【解説】ほかの受講生・コーチ・管理者は、どの操作もできない(コーチと管理者は閲覧のみ)。
        $others = [
            User::factory()->student()->inProgress()->create(),
            User::factory()->coach()->inProgress()->create(),
            User::factory()->admin()->inProgress()->create(),
        ];

        foreach ($others as $user) {
            $this->assertFalse($policy->create($user, $enrollment));
            foreach (self::GOAL_ABILITIES as $ability) {
                $this->assertFalse($policy->$ability($user, $goal), "{$user->role->value} {$ability}");
            }
        }
    }

    public function test_owner_who_is_not_in_progress_cannot_operate(): void
    {
        $policy = new EnrollmentGoalPolicy;

        // 【解説】本人でも、卒業・退会・招待中なら操作できない。
        foreach (['graduated', 'withdrawn', 'invited'] as $state) {
            $student = User::factory()->student()->{$state}()->create();
            $enrollment = Enrollment::factory()->for($student)->create();
            $goal = EnrollmentGoal::factory()->for($enrollment)->create();

            $this->assertFalse($policy->create($student, $enrollment), "create by {$state}");
            foreach (self::GOAL_ABILITIES as $ability) {
                $this->assertFalse($policy->$ability($student, $goal), "{$ability} by {$state}");
            }
        }
    }

    public function test_owner_cannot_operate_on_soft_deleted_enrollment(): void
    {
        $policy = new EnrollmentGoalPolicy;
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->create();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();

        $enrollment->delete();

        // 【解説】削除済みの受講登録には追加できない。目標から見た受講登録も null になるので操作できない。
        $this->assertFalse($policy->create($student, $enrollment));
        $this->assertFalse($policy->update($student, $goal->fresh()));
    }
}
