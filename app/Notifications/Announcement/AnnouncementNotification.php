<?php

declare(strict_types=1);

namespace App\Notifications\Announcement;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\BaseNotification;
use Illuminate\Support\Str;

/**
 * 管理者お知らせを受講生へ届ける通知(種別 admin_announcement)。
 *
 * 遷移先の業務画面を持たない自己完結型の通知のため、遷移先はこの通知自身の詳細ページ(/notifications/{id})。
 * 通知詳細ページ(notifications/show.blade.php)が全文を表示できるよう、DB には本文の全文(body)も保存する。
 */
final class AnnouncementNotification extends BaseNotification
{
    // 【解説】通知一覧の 2 行目に出す本文の先頭部分の最大文字数。全文は通知詳細ページで読む。
    private const PREVIEW_LENGTH = 80;

    public function __construct(private readonly Announcement $announcement) {}

    public function type(): string
    {
        return 'admin_announcement';
    }

    public function title(): string
    {
        return $this->announcement->title;
    }

    public function message(): string
    {
        // 【解説】文字数で 80 文字を超えたら切って「...」を付ける(Str::limit は表示幅で数えるため使わない。S-B-04 と同じ理由)。
        $body = $this->announcement->body;

        return Str::length($body) > self::PREVIEW_LENGTH
            ? Str::substr($body, 0, self::PREVIEW_LENGTH).'...'
            : $body;
    }

    public function url(): string
    {
        // 【解説】$this->id = この通知の ID。Laravel は送信する前に、受け取る人ごとに ID(UUID)を決めて入れてくれる。
        // 【解説】その ID を使って、通知詳細ページ(/notifications/{id})を移動先にする(メールのボタンも同じページを開く)。
        return route('notifications.show', $this->id, false);
    }

    /**
     * @return array{notification_type: string, title: string, message: string, url: string, body: string, announcement_id: string}
     */
    // 【解説】親クラスの 4 項目に加えて、本文の全文(body)と、どのお知らせか(announcement_id)も保存する。
    // 【解説】array_merge(配列1, 配列2) = 2 つの配列をつなげる。
    public function toArray(User $notifiable): array
    {
        return array_merge(parent::toArray($notifiable), [
            'body' => $this->announcement->body,
            'announcement_id' => $this->announcement->id,
        ]);
    }
}
