<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 受講登録に個人目標を追加するユースケース。未達成(achieved_at = null)で作成する。
 */
final class StoreAction
{
    /**
     * @param array{title: string, description?: ?string, target_date?: ?string} $validated EnrollmentGoal/StoreRequest で検証済
     */
    public function __invoke(Enrollment $enrollment, array $validated): EnrollmentGoal
    {
        // 【解説】$enrollment->goals()->create([...]) = この受講登録の目標として作る(enrollment_id は自動で入る)。
        return DB::transaction(fn () => $enrollment->goals()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'target_date' => $validated['target_date'] ?? null,
            // 【解説】作った時点では未達成。
            'achieved_at' => null,
        ]));
    }
}
