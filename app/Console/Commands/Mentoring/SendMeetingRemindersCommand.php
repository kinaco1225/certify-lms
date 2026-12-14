<?php

declare(strict_types=1);

namespace App\Console\Commands\Mentoring;

use App\Enums\MeetingReminderWindow;
use App\UseCases\Meeting\SendMeetingRemindersAction;
use Illuminate\Console\Command;

/**
 * 予約済み面談のリマインダーを送る Schedule Command(前日 / 開始 1 時間前)。
 *
 * - `--window=eve`             : 毎日 18:00 に起動し、翌日に始まる面談の当事者へ送る
 * - `--window=one_hour_before` : 15 分ごとに起動し、1 時間以内に始まる面談の当事者へ送る
 *
 * 面談ごとに送信済み日時を記録するため、重複して起動・再実行しても二重に届かない(SendMeetingRemindersAction)。
 */
class SendMeetingRemindersCommand extends Command
{
    // 【解説】{--window=} = 値を受け取るオプション。sail artisan notifications:send-meeting-reminders --window=eve のように使う。
    protected $signature = 'notifications:send-meeting-reminders {--window= : 配信タイミング(eve / one_hour_before)}';

    protected $description = '予約済み面談のリマインダー(前日 / 開始 1 時間前)を当事者へ送る';

    public function handle(SendMeetingRemindersAction $action): int
    {
        // 【解説】tryFrom = 文字列から Enum を作る。存在しない値なら例外ではなく null を返す(from との違い)。
        $window = MeetingReminderWindow::tryFrom((string) $this->option('window'));

        if ($window === null) {
            // 【解説】error() = コマンドの出力に赤字でメッセージを出す。
            $this->error('--window には eve または one_hour_before を指定してください。');

            // 【解説】self::FAILURE(= 1)を返すと、コマンドが失敗したことになる(定期実行のログにも残る)。
            return self::FAILURE;
        }

        $result = $action($window, now());

        $this->info("面談リマインダー({$window->value})を {$result['sent']} 件の面談に送りました。");

        if ($result['failed'] > 0) {
            // 【解説】送信に失敗した面談は、送信済みの印を戻してあるので、次回の定期実行で再送される。
            $this->warn("{$result['failed']} 件の面談で送信に失敗しました(次回の定期実行で再送します)。");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
