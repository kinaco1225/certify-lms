<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;

/**
 * コーチメモの認可ルール。受講生は閲覧を含めすべて拒否する(業務記録の性質を保つ)。
 *
 * - 閲覧 / 追加: 担当コーチ(資格の現担当)・管理者
 * - 編集 / 削除: 管理者は任意のメモ。コーチは「自分が書いた」かつ「今も担当している」メモのみ
 * - 受講登録がソフトデリート済みなら、すべて拒否(メモは残すが一覧から除外する)
 */
class EnrollmentNotePolicy
{
    // 【解説】メモ一覧を見てよいか。受講登録詳細の @can('viewAny', [EnrollmentNote::class, $enrollment]) から呼ばれ、
    // 【解説】false ならコーチメモのカード自体が表示されない(受講生にはメモの存在も見せない)。
    public function viewAny(User $user, Enrollment $enrollment): bool
    {
        return $this->canAccessEnrollment($user, $enrollment);
    }

    // 【解説】メモを追加してよいか。閲覧できる人(担当コーチ・管理者)なら追加もできる。
    public function create(User $user, Enrollment $enrollment): bool
    {
        return $this->canAccessEnrollment($user, $enrollment);
    }

    // 【解説】メモを編集してよいか。
    public function update(User $user, EnrollmentNote $note): bool
    {
        return $this->canManageNote($user, $note);
    }

    // 【解説】メモを削除してよいか(条件は編集と同じ)。
    public function delete(User $user, EnrollmentNote $note): bool
    {
        return $this->canManageNote($user, $note);
    }

    // 【解説】受講登録に対して、メモを見たり追加したりできるか。
    private function canAccessEnrollment(User $user, ?Enrollment $enrollment): bool
    {
        // 【解説】受講登録が無い(ソフトデリートで取り出せない)か、削除済みなら拒否する → 一覧から除外される。
        if ($enrollment === null || $enrollment->trashed()) {
            return false;
        }

        // 【解説】match = 値ごとに結果を書き分ける。受講生(default)は常に false。
        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::Coach => $this->isAssignedCoach($user, $enrollment),
            default => false,
        };
    }

    // 【解説】そのメモを編集・削除できるか。
    private function canManageNote(User $user, EnrollmentNote $note): bool
    {
        // 【解説】$note->enrollment は、受講登録がソフトデリートされていると null になる。
        $enrollment = $note->enrollment;

        // 【解説】まず「その受講登録のメモを扱える人か」を確認する(受講生・担当外のコーチ・削除済みの受講登録はここで拒否)。
        if (! $this->canAccessEnrollment($user, $enrollment)) {
            return false;
        }

        // 【解説】管理者はどのメモでも操作できる。コーチは自分が書いたメモだけ。
        return $user->role === UserRole::Admin
            || $note->author_user_id === $user->id;
    }

    // 【解説】その受講登録の資格を、今担当しているコーチか(既存の EnrollmentPolicy と同じ判定)。
    private function isAssignedCoach(User $coach, Enrollment $enrollment): bool
    {
        // 【解説】loadMissing = まだ読み込んでいなければ、資格と担当コーチを読み込む。
        // 【解説】Certification::coaches() は担当を外れた人(unassigned_at あり)を含まない。
        $enrollment->loadMissing('certification.coaches');

        return $enrollment->certification?->coaches->contains('id', $coach->id) ?? false;
    }
}
