<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Enrollment;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use App\UseCases\Enrollment\DestroyAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Enrollment\DestroyAction(受講解除 = ソフトデリート)で、配下の個人目標が物理削除されること。
 */
class DestroyActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_goals_are_deleted_with_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $goals = EnrollmentGoal::factory()->count(2)->for($enrollment)->create();
        // 【解説】ほかの受講登録の目標は消えないこと。
        $otherGoal = EnrollmentGoal::factory()->create();

        app(DestroyAction::class)($enrollment);

        // 【解説】受講登録はソフトデリート(行は残る)、目標は物理削除(行ごと消える)。
        $this->assertSoftDeleted($enrollment);
        $goals->each(fn (EnrollmentGoal $goal) => $this->assertModelMissing($goal));
        $this->assertModelExists($otherGoal);
    }
}
