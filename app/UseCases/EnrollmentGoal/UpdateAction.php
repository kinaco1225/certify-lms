<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 個人目標のタイトル / 詳細 / 目標期日を更新するユースケース。達成状態はここでは変えない。
 */
final class UpdateAction
{
    /**
     * @param array{title: string, description?: ?string, target_date?: ?string} $validated EnrollmentGoal/UpdateRequest で検証済
     */
    public function __invoke(EnrollmentGoal $goal, array $validated): EnrollmentGoal
    {
        return DB::transaction(function () use ($goal, $validated) {
            // 【解説】achieved_at は書いていないので、編集で達成状態が変わることはない。
            $goal->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                // 【解説】期日の欄を空にして保存したら、期日なし(null)に戻す。
                'target_date' => $validated['target_date'] ?? null,
            ]);

            return $goal->fresh();
        });
    }
}
