<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * 面談リマインダーの配信タイミング。前日(eve)/ 開始 1 時間前(one_hour_before)の 2 種類。
 *
 * コマンド `notifications:send-meeting-reminders --window=...` の値、対象にする面談の時間帯、
 * 送信済みを記録する meetings のカラム、通知のタイトルをタイミングごとにまとめて持つ。
 */
enum MeetingReminderWindow: string
{
    case Eve = 'eve';
    case OneHourBefore = 'one_hour_before';

    // 【解説】送信済みの日時を記録する meetings のカラム名。
    public function sentAtColumn(): string
    {
        return match ($this) {
            self::Eve => 'eve_reminder_sent_at',
            self::OneHourBefore => 'one_hour_reminder_sent_at',
        };
    }

    /**
     * 対象にする面談の開始日時の範囲 [from, to](両端を含む)。
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    // 【解説】前日 = 翌日の 0:00:00 〜 23:59:59 に始まる面談。1 時間前 = 今より後 〜 1 時間後までに始まる面談。
    public function range(CarbonInterface $now): array
    {
        return match ($this) {
            // 【解説】copy() で $now を複製してから計算する(元の $now を書き換えないため)。
            self::Eve => [$now->copy()->addDay()->startOfDay(), $now->copy()->addDay()->endOfDay()],
            // 【解説】今ちょうど始まる面談は対象外にしたいので、1 秒後からにする(開始時刻を過ぎた面談には送らない)。
            self::OneHourBefore => [$now->copy()->addSecond(), $now->copy()->addHour()],
        };
    }

    // 【解説】通知のタイトル(一覧の太字部分 / メールの件名)。
    public function title(): string
    {
        return match ($this) {
            self::Eve => '明日の面談のお知らせ',
            self::OneHourBefore => 'まもなく面談が始まります',
        };
    }
}
