<?php

declare(strict_types=1);

namespace App\UseCases\Enrollment;

use App\Models\Enrollment;

/**
 * Enrollment 詳細取得 Action。受講生 / コーチ / admin 共通(認可は Controller の Policy で済ませる前提)。
 *
 * 詳細ビューで必要な coaches / 修了証 / 最新の状態遷移ログを eager load する。
 */
final class ShowAction
{
    public function __invoke(Enrollment $enrollment): Enrollment
    {
        return $enrollment->loadMissing([
            'certification.category',
            'certification.coaches',
            'certificate',
            'latestStatusLog.changedBy',
            // 【解説】個人目標を、一覧の並び順(未達成が先 → 期日が近い順 → 新しい順)で読み込む。
            // 【解説】'goals' => fn ($query) => ... のように書くと、読み込むときの並び順を指定できる。
            'goals' => fn ($query) => $query->displayOrder(),
        ]);
    }
}
