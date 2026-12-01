<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `DELETE /enrollment-goals/{goal}`: 目標の物理削除。
 */
class DestroyTest extends TestCase
{
    use GoalTestHelpers;
    use RefreshDatabase;

    public function test_owner_deletes_goal(): void
    {
        [$student, $enrollment] = $this->studentEnrollmentWithCoach();
        $goal = EnrollmentGoal::factory()->for($enrollment)->create();
        $other = EnrollmentGoal::factory()->for($enrollment)->create();

        $this->actingAs($student)
            ->delete(route('enrollment-goals.destroy', $goal))
            ->assertRedirect(route('enrollments.show', $enrollment))
            ->assertSessionHas('success', '目標を削除しました。');

        // 【解説】指定した目標だけが消え、ほかの目標は残る。
        $this->assertModelMissing($goal);
        $this->assertModelExists($other);
    }
}
