<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Exceptions\Enrollment\EnrollmentGoalInvalidTransitionException;
use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 個人目標に達成マークを付ける(achieved_at = 現在日時)ユースケース。すでに達成済みなら 409。
 */
final class MarkAchievedAction
{
    /**
     * @throws EnrollmentGoalInvalidTransitionException すでに達成済み
     */
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        // 【解説】すでに達成済みなら 409(別のタブで先に「達成」を押した場合など)。
        if ($goal->isAchieved()) {
            throw EnrollmentGoalInvalidTransitionException::forMarkAchieved();
        }

        return DB::transaction(function () use ($goal) {
            // 【解説】achieved_at に今の日時を入れる = 達成済みにする。
            $goal->update(['achieved_at' => now()]);

            return $goal->fresh();
        });
    }
}
