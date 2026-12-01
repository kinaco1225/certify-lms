<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Exceptions\Enrollment\EnrollmentGoalInvalidTransitionException;
use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 個人目標の達成マークを取り消す(achieved_at = null)ユースケース。未達成の目標なら 409。
 */
final class UnmarkAchievedAction
{
    /**
     * @throws EnrollmentGoalInvalidTransitionException 未達成の目標
     */
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        // 【解説】! = 否定。達成済みでない(= 未達成)なら 409。
        if (! $goal->isAchieved()) {
            throw EnrollmentGoalInvalidTransitionException::forUnmarkAchieved();
        }

        return DB::transaction(function () use ($goal) {
            // 【解説】achieved_at を null に戻す = 未達成にする(達成日時の履歴は残さない)。
            $goal->update(['achieved_at' => null]);

            return $goal->fresh();
        });
    }
}
