<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Enums\MeetingReminderWindow;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\Mentoring\MeetingReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * MeetingReminderNotification: 種別 meeting_reminder、タイミングごとのタイトル、両当事者の名前入りメッセージ。
 */
class MeetingReminderNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_contents_for_each_window(): void
    {
        $student = User::factory()->student()->inProgress()->create(['name' => '受講生A']);
        $coach = User::factory()->coach()->inProgress()->create(['name' => 'コーチB']);
        $meeting = Meeting::factory()->reserved()->forStudent($student)->forCoach($coach)->create(['scheduled_at' => '2026-12-11 19:00:00']);

        $eve = (new MeetingReminderNotification($meeting, MeetingReminderWindow::Eve))->toArray($student);
        $this->assertSame('meeting_reminder', $eve['notification_type']);
        $this->assertSame('明日の面談のお知らせ', $eve['title']);
        $this->assertSame('2026/12/11 19:00 から面談があります(受講生: 受講生A さん / コーチ: コーチB さん)。', $eve['message']);
        $this->assertSame("/meetings/{$meeting->id}", $eve['url']);

        $oneHour = new MeetingReminderNotification($meeting, MeetingReminderWindow::OneHourBefore);
        $this->assertSame('まもなく面談が始まります', $oneHour->toArray($coach)['title']);
        // 【解説】アプリ内通知とメールの両方で送る。
        $this->assertSame(['database', 'mail'], $oneHour->via($coach));
    }
}
