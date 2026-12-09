<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AnnouncementTargetType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * 管理者お知らせの配信対象(受講生)を決める。配信 Action と初期データ(AnnouncementSeeder)で共用する。
 *
 * - 全受講生: 受講中(in_progress)の受講生すべて
 * - 資格指定: その資格の受講登録(状態は問わない。ソフトデリート済みは除く)がある、受講中の受講生
 * - ユーザー指定: 指定した 1 名(受講中の受講生のときだけ)
 *
 * コーチ / 管理者 / 卒業・退会・招待中の受講生は含めない(通知の受信対象の決まり User::canReceiveNotifications と同じ)。
 */
final class AnnouncementRecipientService
{
    /**
     * @return Collection<int, User>
     */
    public function resolve(AnnouncementTargetType $type, ?string $certificationId, ?string $userId): Collection
    {
        // 【解説】まず「受講中の受講生」に絞ったクエリを作り、配信対象タイプごとに条件を足す。
        $query = User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value);

        // 【解説】match は値を返すので、条件を足したクエリを $query に入れ直す。
        $query = match ($type) {
            AnnouncementTargetType::AllStudents => $query,
            // 【解説】whereHas('enrollments', ...) = 条件に合う受講登録を 1 件以上持つユーザーだけ。
            // 【解説】ソフトデリートされた受講登録は自動で除外される。受講登録の状態(学習中 / 修了 / 不合格)は問わない(案 A)。
            AnnouncementTargetType::Certification => $query->whereHas(
                'enrollments',
                fn (Builder $q) => $q->where('certification_id', $certificationId),
            ),
            AnnouncementTargetType::User => $query->whereKey($userId),
        };

        return $query->orderBy('created_at')->get();
    }
}
