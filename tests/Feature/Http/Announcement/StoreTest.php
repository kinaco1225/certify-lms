<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Models\Announcement;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\Announcement\AnnouncementNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * `GET /admin/announcements/create` + `POST /admin/announcements`: 配信フォームと 3 種類の配信、入力チェック、対象 0 人。
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->inProgress()->create();
        // 【解説】実際には送らず、誰に送ったかだけを記録する。
        Notification::fake();
    }

    public function test_create_form_lists_non_draft_certifications_and_in_progress_students(): void
    {
        Certification::factory()->published()->create(['name' => '公開中の資格']);
        Certification::factory()->archived()->create(['name' => 'アーカイブの資格']);
        Certification::factory()->draft()->create(['name' => '下書きの資格']);
        User::factory()->student()->inProgress()->create(['name' => '受講中の受講生']);
        User::factory()->student()->graduated()->create(['name' => '卒業した受講生']);

        $this->actingAs($this->admin)->get(route('admin.announcements.create'))
            ->assertOk()
            ->assertSee('公開中の資格')
            ->assertSee('アーカイブの資格')
            ->assertDontSee('下書きの資格')
            ->assertSee('受講中の受講生')
            ->assertDontSee('卒業した受講生');
    }

    public function test_dispatch_to_all_students(): void
    {
        $students = User::factory()->count(2)->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $graduated = User::factory()->student()->graduated()->create();

        $response = $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => 'メンテナンスのお知らせ',
            'body' => '本文です',
            'target_type' => 'all_students',
            // 【解説】「全受講生」のときは、対象受講生の欄に値があっても使わない(exclude_unless)。
            'target_user_id' => $students[0]->id,
        ]);

        $announcement = Announcement::sole();
        $response->assertRedirect(route('admin.announcements.show', $announcement))
            ->assertSessionHas('success', 'お知らせを 2 件配信しました。');

        $this->assertSame('メンテナンスのお知らせ', $announcement->title);
        $this->assertSame(2, $announcement->dispatched_count);
        $this->assertNotNull($announcement->dispatched_at);
        $this->assertSame($this->admin->id, $announcement->created_by_user_id);
        $this->assertNull($announcement->target_user_id);

        Notification::assertSentTo($students, AnnouncementNotification::class);
        // 【解説】コーチと卒業した受講生には届かない。
        Notification::assertNotSentTo([$coach, $graduated, $this->admin], AnnouncementNotification::class);
    }

    public function test_dispatch_to_certification(): void
    {
        $certification = Certification::factory()->published()->create();
        $enrolled = Enrollment::factory()->for(User::factory()->student()->inProgress())->for($certification)->create();
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => '教材更新',
            'body' => '本文',
            'target_type' => 'certification',
            'target_certification_id' => $certification->id,
        ])->assertSessionHasNoErrors();

        $announcement = Announcement::sole();
        $this->assertSame($certification->id, $announcement->target_certification_id);
        $this->assertSame(1, $announcement->dispatched_count);
        Notification::assertSentTo($enrolled->user, AnnouncementNotification::class);
        Notification::assertNotSentTo($other, AnnouncementNotification::class);
    }

    public function test_dispatch_to_single_user(): void
    {
        $target = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => '個別連絡',
            'body' => '本文',
            'target_type' => 'user',
            'target_user_id' => $target->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Announcement::sole()->dispatched_count);
        Notification::assertSentTo($target, AnnouncementNotification::class);
        Notification::assertNotSentTo($other, AnnouncementNotification::class);
    }

    public function test_no_recipients_returns_to_form_with_input_and_flash(): void
    {
        // 【解説】受講生がいない資格を選ぶ → 配信対象 0 人。
        $certification = Certification::factory()->published()->create();
        $form = route('admin.announcements.create');

        $this->actingAs($this->admin)
            ->from($form)
            ->post(route('admin.announcements.store'), [
                'title' => '入力したタイトル',
                'body' => '入力した本文',
                'target_type' => 'certification',
                'target_certification_id' => $certification->id,
            ])
            ->assertRedirect($form)
            // 【解説】フラッシュメッセージ(右上のトースト)が出て、入力したタイトル・本文は残る(withInput)。
            ->assertSessionHas('error', '配信対象の受講生がいません。')
            ->assertSessionHasInput('title', '入力したタイトル')
            ->assertSessionHasInput('body', '入力した本文');

        // 【解説】配信もしないし、履歴も残さない。
        $this->assertDatabaseCount('announcements', 0);
        Notification::assertNothingSent();
    }

    public function test_validation(): void
    {
        $draft = Certification::factory()->draft()->create();
        $graduated = User::factory()->student()->graduated()->create();
        $coach = User::factory()->coach()->inProgress()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), ['title' => '', 'body' => '', 'target_type' => 'xxx'])
            ->assertSessionHasErrors([
                'title' => 'タイトルを入力してください。',
                'body' => '本文を入力してください。',
                'target_type' => '配信対象は「全受講生」「資格指定」「ユーザー指定」から選択してください。',
            ]);

        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), ['title' => str_repeat('あ', 201), 'body' => str_repeat('あ', 5001), 'target_type' => 'all_students'])
            ->assertSessionHasErrors([
                'title' => 'タイトルは200文字以内で入力してください。',
                'body' => '本文は5000文字以内で入力してください。',
            ]);

        // 【解説】資格指定・ユーザー指定なのに、対象を選んでいない。
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), ['title' => 't', 'body' => 'b', 'target_type' => 'certification'])
            ->assertSessionHasErrors(['target_certification_id' => '対象資格を選択してください。']);
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), ['title' => 't', 'body' => 'b', 'target_type' => 'user'])
            ->assertSessionHasErrors(['target_user_id' => '対象受講生を選択してください。']);

        // 【解説】下書きの資格、卒業した受講生、コーチは選べない(画面の改ざん対策)。
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), ['title' => 't', 'body' => 'b', 'target_type' => 'certification', 'target_certification_id' => $draft->id])
            ->assertSessionHasErrors(['target_certification_id' => '配信できる資格を選択してください。']);
        foreach ([$graduated, $coach] as $user) {
            $this->actingAs($this->admin)
                ->post(route('admin.announcements.store'), ['title' => 't', 'body' => 'b', 'target_type' => 'user', 'target_user_id' => $user->id])
                ->assertSessionHasErrors(['target_user_id' => '受講中の受講生を選択してください。']);
        }

        $this->assertDatabaseCount('announcements', 0);
        Notification::assertNothingSent();
    }
}
