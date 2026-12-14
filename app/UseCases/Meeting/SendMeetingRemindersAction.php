<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Enums\MeetingReminderWindow;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Notifications\Mentoring\MeetingReminderNotification;
use App\Services\NotificationService;
use Carbon\CarbonInterface;

/**
 * 予約済み面談のリマインダーを、指定したタイミング(前日 / 1 時間前)の分だけ送るユースケース。
 *
 * 二重配信防止: 面談ごとに「送信済み日時が null の行だけを送信済みにする」UPDATE で送る権利を取り、
 * 更新できた(= 権利を取れた)ときだけ送る。処理が同時に 2 つ動いても、片方しか送らない。
 * 送信に失敗したら送信済みの印を null に戻し、次回の定期実行でもう一度送られるようにする。
 */
final class SendMeetingRemindersAction
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * @return array{sent: int, failed: int} 送った面談の数 / 送信に失敗した面談の数
     */
    public function __invoke(MeetingReminderWindow $window, CarbonInterface $now): array
    {
        $column = $window->sentAtColumn();
        // 【解説】[$from, $to] = 配列を 2 つの変数に分けて受け取る書き方。
        [$from, $to] = $window->range($now);
        $sent = 0;
        $failed = 0;

        Meeting::query()
            // 【解説】予約済み(キャンセル済み・完了済みは除く)で、まだこのタイミングのリマインダーを送っていない面談。
            ->where('status', MeetingStatus::Reserved->value)
            ->whereBetween('scheduled_at', [$from, $to])
            ->whereNull($column)
            ->with(['student', 'coach'])
            // 【解説】chunkById(100) = id 順に 100 件ずつ取り出して処理する(件数が多くてもメモリを使い過ぎない)。
            // 【解説】処理中に送信済みのカラムを書き換えても取りこぼさないよう、chunk ではなく chunkById を使う。
            ->chunkById(100, function ($meetings) use ($window, $column, $now, &$sent, &$failed): void {
                foreach ($meetings as $meeting) {
                    // 【解説】① 送る権利を取る: 送信済みが null の行だけを更新する。戻り値は更新した行数(0 か 1)。
                    // 【解説】ほかの処理が先に送っていれば 0 になるので、何もしない(二重配信防止)。
                    $claimed = Meeting::query()
                        ->whereKey($meeting->id)
                        ->where('status', MeetingStatus::Reserved->value)
                        ->whereNull($column)
                        ->update([$column => $now]);

                    if ($claimed === 0) {
                        continue;
                    }

                    try {
                        // 【解説】② 面談の当事者(受講生とコーチ)に送る。受講中でない人は NotificationService が除外する。
                        // 【解説】トランザクションの外で呼んでいるので、その場で送られる(失敗したら例外がここに来る)。
                        $this->notifications->send(
                            [$meeting->student, $meeting->coach],
                            new MeetingReminderNotification($meeting, $window),
                        );
                        $sent++;
                    } catch (\Throwable $e) {
                        // 【解説】③ 送信に失敗したら、送信済みの印を null に戻す → 次回の定期実行でもう一度送られる。
                        Meeting::query()->whereKey($meeting->id)->update([$column => null]);
                        // 【解説】report() = 例外をログに記録する(処理は止めず、ほかの面談の送信を続ける)。
                        report($e);
                        $failed++;
                    }
                }
            });

        return ['sent' => $sent, 'failed' => $failed];
    }
}
