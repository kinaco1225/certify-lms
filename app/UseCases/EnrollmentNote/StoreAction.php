<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentNote;

use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 受講登録にコーチメモを追加するユースケース。書いた人(担当コーチ / 管理者)を記録する。
 */
final class StoreAction
{
    /**
     * @param array{body: string} $validated EnrollmentNote/StoreRequest で検証済
     */
    public function __invoke(Enrollment $enrollment, User $author, array $validated): EnrollmentNote
    {
        // 【解説】$enrollment->notes()->create([...]) = この受講登録のメモとして作る(enrollment_id は自動で入る)。
        return DB::transaction(fn () => $enrollment->notes()->create([
            // 【解説】書いた人は入力値ではなく、ログイン中のユーザー(なりすましを防ぐ)。
            'author_user_id' => $author->id,
            'body' => $validated['body'],
        ]));
    }
}
