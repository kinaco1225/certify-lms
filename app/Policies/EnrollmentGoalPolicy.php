<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;

/**
 * 個人目標の認可ルール。追加 / 編集 / 削除 / 達成マーク / 達成解除は、受講中(in_progress)の受講生本人のみ。
 *
 * - 担当コーチ / 管理者は閲覧のみ(閲覧の可否は親の EnrollmentPolicy::view に従い、本 Policy では扱わない)
 * - 受講登録の状態(学習中 / 修了 / 不合格)は問わない。ただしソフトデリート済みの受講登録は操作不可
 * - active-learning Middleware は現状 user === null しか判定しないため、ユーザーの状態もここで判定する
 * - 達成 / 未達成の状態による可否は Action が判定する(不正なら 409)
 */
class EnrollmentGoalPolicy
{
    // 【解説】追加してよいか。目標はまだ無いので、親の受講登録を受け取る。
    // 【解説】Blade では @can('create', [EnrollmentGoal::class, $enrollment]) のように配列で渡している。
    // 【解説】配列の 1 つ目(クラス名)で「どの Policy か」が決まり、2 つ目以降がこのメソッドの引数になる。
    public function create(User $user, Enrollment $enrollment): bool
    {
        return $this->ownsActiveEnrollment($user, $enrollment);
    }

    // 【解説】編集・削除・達成・未達成は、どれも「その目標の受講登録の本人か」で判定する。
    public function update(User $user, EnrollmentGoal $goal): bool
    {
        return $this->ownsActiveEnrollment($user, $goal->enrollment);
    }

    public function delete(User $user, EnrollmentGoal $goal): bool
    {
        return $this->ownsActiveEnrollment($user, $goal->enrollment);
    }

    public function markAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->ownsActiveEnrollment($user, $goal->enrollment);
    }

    public function unmarkAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->ownsActiveEnrollment($user, $goal->enrollment);
    }

    // 【解説】5 つの権限で共通の判定。4 つの条件をすべて満たすときだけ true。
    private function ownsActiveEnrollment(User $user, ?Enrollment $enrollment): bool
    {
        // 【解説】?Enrollment = null の可能性がある型。$goal->enrollment は、受講登録がソフトデリートされていると null になる
        // 【解説】(SoftDeletes の受講登録は通常の取得から除外されるため)。null なら操作させない。
        return $enrollment !== null
            // 【解説】① 受講生である(コーチ・管理者は閲覧のみ)
            && $user->role === UserRole::Student
            // 【解説】② 受講中のユーザー(卒業・退会・招待中は操作できない)
            && $user->status === UserStatus::InProgress
            // 【解説】③ 受講登録の本人
            && $enrollment->user_id === $user->id
            // 【解説】④ 受講登録が削除されていない(削除済みの受講登録の詳細画面も開けるため、ここで弾く)
            && ! $enrollment->trashed();
    }
}
