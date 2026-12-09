<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Models\Announcement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * 管理者お知らせの配信履歴を、配信日時の新しい順に取得するユースケース。
 */
final class IndexAction
{
    public const PER_PAGE = 20;

    public function __invoke(): LengthAwarePaginator
    {
        return Announcement::query()
            // 【解説】一覧で使う対象資格・対象受講生・配信者をまとめて読み込む(N+1 を防ぐ)。
            ->with(['targetCertification', 'targetUser', 'createdBy'])
            ->latest('dispatched_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }
}
