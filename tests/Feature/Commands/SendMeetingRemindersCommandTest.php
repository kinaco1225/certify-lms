<?php

declare(strict_types=1);

namespace Tests\Feature\Commands;

use App\Models\Meeting;
use App\Models\User;
use App\Notifications\Mentoring\MeetingReminderNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * `notifications:send-meeting-reminders --window=eve|one_hour_before`:
 * 対象の時間帯 / 予約済みのみ / 当事者 2 人へ配信 / 重複起動・再実行でも二重配信しない / 失敗時は次回に再送。
 */
class SendMeetingRemindersCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        // 【解説】travelTo = テストの中の「今」を固定する。ここでは 12/10 18:00 にする(前日リマインダーの起動時刻)。
        $this->travelTo(Carbon::parse('2026-12-10 18:00:00'));
    }

    public function test_eve_sends_to_both_parties_of_tomorrows_reserved_meetings(): void
    {
        $target = $this->meeting('2026-12-11 19:00:00');
        // 【解説】対象外: 今日の面談 / 明後日の面談 / 明日だがキャンセル済み・完了済み。
        $today = $this->meeting('2026-12-10 20:00:00');
        $dayAfter = $this->meeting('2026-12-12 10:00:00');
        $canceled = $this->meeting('2026-12-11 10:00:00', 'canceled');
        $completed = $this->meeting('2026-12-11 11:00:00', 'completed');

        // 【解説】$this->artisan(...) = コマンドを実行する。expectsOutput で出力、assertExitCode で終了コードを確かめる。
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutput('面談リマインダー(eve)を 1 件の面談に送りました。')
            ->assertExitCode(0);

        // 【解説】面談の当事者(受講生とコーチ)の 2 人に届く。
        Notification::assertSentTo(
            [$target->student, $target->coach],
            MeetingReminderNotification::class,
            fn (MeetingReminderNotification $n) => $n->title() === '明日の面談のお知らせ',
        );
        foreach ([$today, $dayAfter, $canceled, $completed] as $other) {
            Notification::assertNotSentTo([$other->student, $other->coach], MeetingReminderNotification::class);
        }
        // 【解説】送信済みの日時が記録される(1 時間前の分は未送信のまま)。
        $this->assertNotNull($target->fresh()->eve_reminder_sent_at);
        $this->assertNull($target->fresh()->one_hour_reminder_sent_at);
    }

    public function test_one_hour_before_targets_meetings_starting_within_an_hour(): void
    {
        $target = $this->meeting('2026-12-10 19:00:00');
        // 【解説】対象外: 1 時間 15 分後 / ちょうど今始まる / もう始まっている。
        $later = $this->meeting('2026-12-10 19:15:00');
        $startingNow = $this->meeting('2026-12-10 18:00:00');
        $started = $this->meeting('2026-12-10 17:30:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before'])->assertExitCode(0);

        Notification::assertSentTo(
            [$target->student, $target->coach],
            MeetingReminderNotification::class,
            fn (MeetingReminderNotification $n) => $n->title() === 'まもなく面談が始まります',
        );
        foreach ([$later, $startingNow, $started] as $other) {
            Notification::assertNotSentTo([$other->student, $other->coach], MeetingReminderNotification::class);
        }
        $this->assertNotNull($target->fresh()->one_hour_reminder_sent_at);
    }

    public function test_running_every_15_minutes_sends_only_once(): void
    {
        $meeting = $this->meeting('2026-12-10 19:00:00');

        // 【解説】18:00 / 18:15 / 18:30 / 18:45 と 15 分ごとに起動しても、届くのは最初の 1 回だけ。
        foreach (['18:00', '18:15', '18:30', '18:45'] as $time) {
            $this->travelTo(Carbon::parse("2026-12-10 {$time}:00"));
            $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before'])->assertExitCode(0);
        }

        // 【解説】assertSentToTimes(相手, 種類, 回数) = 送られた回数。
        Notification::assertSentToTimes($meeting->student, MeetingReminderNotification::class, 1);
        Notification::assertSentToTimes($meeting->coach, MeetingReminderNotification::class, 1);
    }

    public function test_rerunning_eve_does_not_send_twice(): void
    {
        $meeting = $this->meeting('2026-12-11 19:00:00');

        // 【解説】同じコマンドを 2 回実行(運用ミスや二重起動を想定)しても、2 回目は送らない。
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])->assertExitCode(0);
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutput('面談リマインダー(eve)を 0 件の面談に送りました。')
            ->assertExitCode(0);

        Notification::assertSentToTimes($meeting->student, MeetingReminderNotification::class, 1);
    }

    public function test_concurrent_run_that_claimed_first_wins(): void
    {
        $meeting = $this->meeting('2026-12-11 19:00:00');

        // 【解説】2 つの処理が同時に動いた状況を再現する。
        // 【解説】Meeting::retrieved = モデルが DB から取り出された直後に呼ばれるイベント。
        // 【解説】この処理が面談を取り出した「直後」に、別の処理が先に送信済みにした、という状態を DB に作る。
        Meeting::retrieved(function (Meeting $retrieved) use ($meeting): void {
            if ($retrieved->id === $meeting->id) {
                Meeting::query()->whereKey($meeting->id)->update(['eve_reminder_sent_at' => now()->subMinute()]);
            }
        });

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutput('面談リマインダー(eve)を 0 件の面談に送りました。')
            ->assertExitCode(0);

        // 【解説】先に送信済みにした処理が送るので、この処理は送らない(送る権利を取る UPDATE が 0 件になる)。
        Notification::assertNothingSent();
    }

    public function test_eve_and_one_hour_are_independent(): void
    {
        // 【解説】前日リマインダーを送った面談にも、当日の 1 時間前リマインダーは別に届く(2 つのタイミングは独立)。
        $meeting = $this->meeting('2026-12-11 19:00:00');
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve']);

        $this->travelTo(Carbon::parse('2026-12-11 18:00:00'));
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before']);

        Notification::assertSentToTimes($meeting->student, MeetingReminderNotification::class, 2);
    }

    public function test_recipient_who_is_not_in_progress_is_skipped(): void
    {
        // 【解説】受講生が卒業している場合、受講生には届かず、コーチだけに届く(NotificationService の受信対象の決まり)。
        $student = User::factory()->student()->graduated()->create();
        $meeting = $this->meeting('2026-12-11 19:00:00', student: $student);

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])->assertExitCode(0);

        Notification::assertNotSentTo($student, MeetingReminderNotification::class);
        Notification::assertSentTo($meeting->coach, MeetingReminderNotification::class);
    }

    public function test_failure_resets_mark_and_next_run_retries(): void
    {
        $meeting = $this->meeting('2026-12-11 19:00:00');

        // 【解説】送信が失敗する状況を作る。NotificationService は final(継承できない)でモックにできないため、
        // 【解説】その中で呼ばれる Notification::send() を「例外を投げる」にせもの(モック)に差し替える。
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('mail server down'));

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutput('1 件の面談で送信に失敗しました(次回の定期実行で再送します)。')
            ->assertExitCode(1);

        // 【解説】送信に失敗したので、送信済みの印は null に戻っている。
        $this->assertNull($meeting->fresh()->eve_reminder_sent_at);

        // 【解説】送信できる状態(Notification::fake)に戻して、次の実行で送られることを確認する。
        Notification::fake();
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])->assertExitCode(0);

        Notification::assertSentTo($meeting->student, MeetingReminderNotification::class);
        $this->assertNotNull($meeting->fresh()->eve_reminder_sent_at);
    }

    public function test_invalid_or_missing_window_fails(): void
    {
        $this->meeting('2026-12-11 19:00:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'xxx'])
            ->expectsOutput('--window には eve または one_hour_before を指定してください。')
            ->assertExitCode(1);
        $this->artisan('notifications:send-meeting-reminders')->assertExitCode(1);

        Notification::assertNothingSent();
    }

    public function test_schedules_are_registered(): void
    {
        // 【解説】app(Schedule::class)->events() = Kernel に登録された定期実行の一覧。コマンドと実行タイミングを確かめる。
        $events = collect(app(Schedule::class)->events())
            ->mapWithKeys(fn ($event) => [trim(strstr($event->command, 'notifications:') ?: $event->command) => $event->expression]);

        $this->assertSame('0 18 * * *', $events['notifications:send-meeting-reminders --window=eve']);
        $this->assertSame('*/15 * * * *', $events['notifications:send-meeting-reminders --window=one_hour_before']);
    }

    // 【解説】受講中の受講生とコーチの面談を作る補助メソッド。status の既定は予約済み(reserved)。
    private function meeting(string $scheduledAt, string $status = 'reserved', ?User $student = null): Meeting
    {
        return Meeting::factory()
            ->forStudent($student ?? User::factory()->student()->inProgress()->create())
            ->forCoach(User::factory()->coach()->inProgress()->create())
            ->create(['scheduled_at' => $scheduledAt, 'status' => $status]);
    }
}
