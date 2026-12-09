<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /notifications/{notification}`: 本人宛の通知の詳細(お知らせの全文)。開くと既読。他人の通知は 404。
 * あわせて、管理者の配信から受講生が全文を読むまでの流れを実際の送信で確認する。
 */
class ShowTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_owner_reads_full_body_and_notification_becomes_read(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($student, [
            'notification_type' => 'admin_announcement',
            'title' => '年末年始のお知らせ',
            'message' => '短いプレビュー',
            'body' => "全文 1 行目\n全文 2 行目",
        ]);

        $this->actingAs($student)->get(route('notifications.show', $notification->id))
            ->assertOk()
            ->assertSee('年末年始のお知らせ')
            ->assertSee('運営からのお知らせ')
            ->assertSee("全文 1 行目\n全文 2 行目");

        // 【解説】詳細を開いたら既読になる(メールのリンクから直接開いた場合も同じ)。
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_cannot_open_others_notification(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($owner, ['title' => '他人のお知らせ']);

        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->get(route('notifications.show', $notification->id))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $notification = $this->createNotification(User::factory()->student()->inProgress()->create());

        $this->get(route('notifications.show', $notification->id))->assertRedirect(route('login'));
    }

    public function test_admin_dispatch_reaches_student_list_badge_and_detail(): void
    {
        // 【解説】Notification::fake() を使わず、実際に配信して、受講生の通知一覧 → 詳細までつながることを確認する。
        $admin = User::factory()->admin()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '運営からの重要なお知らせ',
            'body' => "詳細な本文です。\n2 行目もあります。",
            'target_type' => 'all_students',
        ])->assertSessionHasNoErrors();

        $notification = $student->notifications()->sole();
        $this->assertSame('/notifications/'.$notification->id, $notification->data['url']);

        // 【解説】通知一覧に出て、未読バッジ(ベル)にも数が出る。
        $this->actingAs($student)->get(route('notifications.index'))
            ->assertSee('運営からの重要なお知らせ')
            ->assertSee('通知 (1 件未読)');

        // 【解説】行をクリック(既読化)すると、通知詳細ページへ移動し、全文が読める。
        $this->actingAs($student)
            ->post(route('notifications.markAsRead', $notification->id))
            ->assertRedirect('/notifications/'.$notification->id);
        $this->actingAs($student)->get(route('notifications.show', $notification->id))
            ->assertOk()
            ->assertSee("詳細な本文です。\n2 行目もあります。");
    }
}
