<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Support\Facades\DB;

/**
 * コーチメモを物理削除するユースケース(履歴は残さない)。
 */
final class DestroyAction
{
    public function __invoke(EnrollmentNote $note): void
    {
        // 【解説】EnrollmentNote は SoftDeletes を使っていないので、delete() で行ごと消える。
        DB::transaction(fn () => $note->delete());
    }
}
