<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\Announcement\AnnouncementNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AnnouncementNotification: 種別 admin_announcement、本文の全文を保存し、移動先は通知自身の詳細ページ。
 */
class AnnouncementNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_contains_full_body_and_points_to_own_detail_page(): void
    {
        $announcement = Announcement::factory()->create(['title' => 'メンテナンスのお知らせ', 'body' => "1 行目\n2 行目"]);
        $student = User::factory()->student()->inProgress()->create();
        $notification = new AnnouncementNotification($announcement);
        // 【解説】送信時は Laravel が ID を入れる。テストでは自分で入れて、URL にその ID が使われることを確かめる。
        $notification->id = 'test-notification-id';

        $data = $notification->toArray($student);

        $this->assertSame('admin_announcement', $data['notification_type']);
        $this->assertSame('メンテナンスのお知らせ', $data['title']);
        $this->assertSame("1 行目\n2 行目", $data['message']);
        // 【解説】通知詳細ページで全文を表示できるよう、本文の全文も保存する。
        $this->assertSame("1 行目\n2 行目", $data['body']);
        $this->assertSame($announcement->id, $data['announcement_id']);
        $this->assertSame('/notifications/test-notification-id', $data['url']);

        // 【解説】メールのボタンも、同じ通知詳細ページを開く。
        $mail = $notification->toMail($student);
        $this->assertSame('【Certify LMS】メンテナンスのお知らせ', $mail->subject);
        $this->assertSame(url('/notifications/test-notification-id'), $mail->actionUrl);
    }

    public function test_message_is_truncated_to_80_characters(): void
    {
        $announcement = Announcement::factory()->create(['body' => str_repeat('あ', 100)]);
        $notification = new AnnouncementNotification($announcement);
        $notification->id = 'x';

        $data = $notification->toArray(User::factory()->student()->create());

        // 【解説】一覧用のメッセージは文字数で 80 文字 + 「...」、全文(body)はそのまま。
        $this->assertSame(str_repeat('あ', 80).'...', $data['message']);
        $this->assertSame(str_repeat('あ', 100), $data['body']);
    }
}
