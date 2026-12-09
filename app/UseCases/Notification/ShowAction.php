<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 本人宛の通知 1 件を取得し、既読にするユースケース(通知詳細ページ用)。
 *
 * 自分の通知の中からのみ探すため、他人宛の通知 ID を指定すると 404。
 * メールのリンクから直接開いた場合も既読になるよう、表示時に既読化する。
 */
final class ShowAction
{
    public function __invoke(User $user, string $notificationId): DatabaseNotification
    {
        // 【解説】findOrFail = 見つからなければ 404。自分の通知の中から探すので、他人の通知も 404。
        $notification = $user->notifications()->findOrFail($notificationId);

        // 【解説】markAsRead() = まだ未読なら既読にする(すでに既読なら何もしない)。
        $notification->markAsRead();

        return $notification;
    }
}
