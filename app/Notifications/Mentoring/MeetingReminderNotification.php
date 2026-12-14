<?php

declare(strict_types=1);

namespace App\Notifications\Mentoring;

use App\Enums\MeetingReminderWindow;
use App\Models\Meeting;
use App\Notifications\BaseNotification;

/**
 * 予約済み面談のリマインダー(前日 / 1 時間前)。面談の当事者(受講生・担当コーチ)へ送る。
 */
final class MeetingReminderNotification extends BaseNotification
{
    public function __construct(
        private readonly Meeting $meeting,
        private readonly MeetingReminderWindow $window,
    ) {
        // 【解説】メッセージに受講生とコーチの名前を出すので、まとめて読み込んでおく。
        $this->meeting->loadMissing(['student', 'coach']);
    }

    public function type(): string
    {
        return 'meeting_reminder';
    }

    public function title(): string
    {
        // 【解説】タイトルはタイミング(前日 / 1 時間前)で変わるので、Enum に任せる。
        return $this->window->title();
    }

    public function message(): string
    {
        $at = $this->meeting->scheduled_at->format('Y/m/d H:i');

        // 【解説】受講生とコーチのどちらが受け取っても分かるよう、両方の名前を入れる。
        return "{$at} から面談があります(受講生: {$this->meeting->student->name} さん / コーチ: {$this->meeting->coach->name} さん)。";
    }

    public function url(): string
    {
        return route('meetings.show', $this->meeting, false);
    }
}
