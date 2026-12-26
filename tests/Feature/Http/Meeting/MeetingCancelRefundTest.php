<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Meeting;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingQuotaTransaction;
use App\Models\User;
use App\Services\MeetingQuotaService;
use App\UseCases\MeetingQuota\ConsumeQuotaAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-B-10: 予約済み面談をキャンセルすると、消費した面談回数 1 回分が受講生の残数に返却されることを検証する。
 *
 * 【解説】テストの前提づくり
 *   実際の予約と同じく ConsumeQuotaAction で「消費 -1」の履歴を作ってから、キャンセル前後の残数
 *   (MeetingQuotaService::remaining)を比べる。チケットの期待する結果「キャンセル後の残数 = キャンセル前 + 1」をそのまま確かめる。
 */
class MeetingCancelRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->inProgress()->create(['max_meetings' => 5]);
        $this->coach = User::factory()->coach()->create();
    }

    public function test_student_cancel_returns_one_meeting_to_remaining(): void
    {
        $meeting = $this->reserveMeeting(now()->addDays(3)->startOfHour());
        $before = $this->remaining();

        $response = $this->actingAs($this->student)->post(route('meetings.cancel', $meeting));

        $response->assertRedirect(route('meetings.show', $meeting));
        $response->assertSessionHas('success', '面談をキャンセルしました。面談回数を返却しました。');
        $this->assertSame(MeetingStatus::Canceled, $meeting->fresh()->status);
        $this->assertSame($before + 1, $this->remaining());
    }

    public function test_coach_cancel_returns_meeting_to_student_not_coach(): void
    {
        $meeting = $this->reserveMeeting(now()->addDays(3)->startOfHour());
        $before = $this->remaining();

        $this->actingAs($this->coach)->post(route('meetings.cancel', $meeting))->assertRedirect();

        // 【解説】キャンセルしたのはコーチでも、返却されるのは受講生の残数
        $this->assertSame($before + 1, $this->remaining());
        $this->assertSame(0, MeetingQuotaTransaction::where('user_id', $this->coach->id)->count());
    }

    public function test_second_cancel_does_not_refund_twice(): void
    {
        $meeting = $this->reserveMeeting(now()->addDays(3)->startOfHour());

        $this->actingAs($this->student)->post(route('meetings.cancel', $meeting))->assertRedirect();
        $afterFirst = $this->remaining();

        // 【解説】キャンセル済みの面談をもう一度キャンセルしようとしても、エラーになり返却は増えない
        $this->actingAs($this->student)->post(route('meetings.cancel', $meeting));

        $this->assertSame($afterFirst, $this->remaining());
        $this->assertSame(1, $this->refundCount($meeting));
    }

    public function test_cancel_after_start_does_not_refund(): void
    {
        // 【解説】開始時刻を過ぎた面談はキャンセルできない(MeetingAlreadyStartedException)。そのときは返却もしない
        $meeting = $this->reserveMeeting(now()->subHour()->startOfHour());
        $before = $this->remaining();

        $this->actingAs($this->student)->post(route('meetings.cancel', $meeting));

        $this->assertSame(MeetingStatus::Reserved, $meeting->fresh()->status);
        $this->assertSame($before, $this->remaining());
        $this->assertSame(0, $this->refundCount($meeting));
    }

    /**
     * 予約済み面談を作り、実際の予約と同じく面談回数を 1 消費する。
     */
    private function reserveMeeting(\DateTimeInterface $scheduledAt): Meeting
    {
        $meeting = Meeting::factory()->reserved()->forCoach($this->coach)->forStudent($this->student)->create([
            'scheduled_at' => $scheduledAt,
        ]);
        $transaction = app(ConsumeQuotaAction::class)($this->student, $meeting->id);
        $meeting->update(['meeting_quota_transaction_id' => $transaction->id]);

        return $meeting;
    }

    private function remaining(): int
    {
        return app(MeetingQuotaService::class)->remaining($this->student->fresh());
    }

    private function refundCount(Meeting $meeting): int
    {
        return MeetingQuotaTransaction::query()
            ->where('related_meeting_id', $meeting->id)
            ->where('type', MeetingQuotaTransactionType::Refunded)
            ->count();
    }
}
