<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Exceptions\Announcement\AnnouncementNoRecipientsException;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\Announcement\AnnouncementNotification;
use App\Services\AnnouncementRecipientService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

/**
 * 管理者お知らせを配信するユースケース。配信対象の受講生を決め、配信履歴を記録し、通知(アプリ内 + メール)を送る。
 *
 * 配信対象が 0 人なら AnnouncementNoRecipientsException(配信も履歴の記録もしない)。
 * 通知は NotificationService 経由で、トランザクション確定後に同期送信される。配信は不可逆(編集 / 取消 / 再配信なし)。
 */
final class StoreAction
{
    public function __construct(
        private readonly AnnouncementRecipientService $recipients,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param array{title: string, body: string, target_type: string, target_certification_id?: string, target_user_id?: string} $validated Announcement/StoreRequest で検証済
     *
     * @throws AnnouncementNoRecipientsException 配信対象の受講生がいない
     */
    public function __invoke(User $admin, array $validated): Announcement
    {
        // 【解説】文字列('certification' など)から Enum を作る。FormRequest で正しい値だけに絞っているので失敗しない。
        $type = AnnouncementTargetType::from($validated['target_type']);
        // 【解説】選んだタイプに関係ない欄は、FormRequest の exclude_unless で validated() から外れているので ?? null になる。
        $certificationId = $validated['target_certification_id'] ?? null;
        $userId = $validated['target_user_id'] ?? null;

        $recipients = $this->recipients->resolve($type, $certificationId, $userId);

        // 【解説】対象が 0 人なら、ここで止める(履歴を残さない)。
        if ($recipients->isEmpty()) {
            throw new AnnouncementNoRecipientsException;
        }

        return DB::transaction(function () use ($admin, $validated, $type, $certificationId, $userId, $recipients) {
            $announcement = Announcement::create([
                'title' => $validated['title'],
                'body' => $validated['body'],
                'target_type' => $type->value,
                'target_certification_id' => $certificationId,
                'target_user_id' => $userId,
                'dispatched_at' => now(),
                // 【解説】配信者は入力値ではなく、ログイン中の管理者。
                'created_by_user_id' => $admin->id,
            ]);

            // 【解説】通知を送る(実際の送信はこのトランザクションが確定した後)。戻り値は送る相手の人数。
            $count = $this->notifications->send($recipients, new AnnouncementNotification($announcement));

            // 【解説】配信件数を記録する。
            $announcement->update(['dispatched_count' => $count]);

            return $announcement->fresh();
        });
    }
}
