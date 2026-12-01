<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 個人目標を物理削除するユースケース(履歴は残さない。誤削除は画面の確認ダイアログで防ぐ)。
 */
final class DestroyAction
{
    public function __invoke(EnrollmentGoal $goal): void
    {
        // 【解説】EnrollmentGoal は SoftDeletes を使っていないので、delete() で行ごと消える。
        DB::transaction(fn () => $goal->delete());
    }
}
