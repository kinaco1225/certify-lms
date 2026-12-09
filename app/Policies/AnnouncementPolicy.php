<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\User;

/**
 * 管理者お知らせの認可ルール。配信履歴の閲覧と新規配信は管理者のみ。
 *
 * 配信は不可逆のため、update / delete(編集・取消・再配信)の ability は定義しない
 * (定義しない ability は常に拒否される)。
 */
class AnnouncementPolicy
{
    // 【解説】配信履歴の一覧を見てよいか。
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    // 【解説】配信の詳細を見てよいか。$announcement は使わないが、Laravel が渡してくる形に合わせて受け取る。
    public function view(User $user, Announcement $announcement): bool
    {
        return $user->role === UserRole::Admin;
    }

    // 【解説】新しく配信してよいか。
    public function create(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }
}
