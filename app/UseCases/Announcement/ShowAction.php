<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Models\Announcement;

/**
 * 管理者お知らせの詳細(配信済み内容)を取得するユースケース。
 */
final class ShowAction
{
    public function __invoke(Announcement $announcement): Announcement
    {
        return $announcement->load(['targetCertification', 'targetUser', 'createdBy']);
    }
}
