<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Support\Facades\DB;

/**
 * コーチメモの本文を更新するユースケース。書いた人(author_user_id)は変えない(管理者が編集しても作成者は元のまま)。
 */
final class UpdateAction
{
    /**
     * @param array{body: string} $validated EnrollmentNote/UpdateRequest で検証済
     */
    public function __invoke(EnrollmentNote $note, array $validated): EnrollmentNote
    {
        return DB::transaction(function () use ($note, $validated) {
            // 【解説】body だけを更新する。author_user_id を書かないので、作成者は変わらない。
            $note->update(['body' => $validated['body']]);

            return $note->fresh();
        });
    }
}
