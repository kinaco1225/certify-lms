<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AnnouncementTargetType;
use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use App\Notifications\Announcement\AnnouncementNotification;
use App\Services\AnnouncementRecipientService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 開発用 管理者お知らせシーダー。配信対象の 3 種類(全受講生 / 資格指定 / ユーザー指定)のお知らせと、
 * 各受講生に届いた通知(admin_announcement)を投入する。
 *
 * 通知は notifications テーブルへ直接保存するため、メールは送られない。
 * 依存: UserSeeder / CertificationSeeder / EnrollmentSeeder(DatabaseSeeder の最後に呼ぶ)。
 */
class AnnouncementSeeder extends Seeder
{
    public function run(AnnouncementRecipientService $recipients): void
    {
        // 【解説】run() の引数に型を書くと、Laravel が AnnouncementRecipientService を自動で用意してくれる。
        $admin = User::query()->where('role', UserRole::Admin->value)->orderBy('created_at')->first();
        $certification = Certification::query()
            ->where('status', CertificationStatus::Published->value)
            ->orderBy('created_at')
            ->first();
        $student = User::query()->where('email', 'student@certify-lms.test')->first();

        if ($admin === null || $certification === null || $student === null) {
            $this->command?->warn('AnnouncementSeeder: 管理者 / 公開中の資格 / 固定の受講生が存在しません。');

            return;
        }

        // 【解説】[タイトル, 本文, 配信対象タイプ, 対象資格 ID, 対象ユーザー ID, 何日前に配信したか]
        $rows = [
            [
                '年末年始の運営休止について',
                "12/29 〜 1/3 は運営を休止します。\nこの期間の面談予約はできません。チャット・質問掲示板への回答は 1/4 以降に順次行います。",
                AnnouncementTargetType::AllStudents, null, null, 6,
            ],
            [
                "【{$certification->name}】教材更新のお知らせ",
                "第 2 章の演習問題を追加しました。\n最新の出題傾向に合わせて解説も見直しています。ぜひ取り組んでみてください。",
                AnnouncementTargetType::Certification, $certification->id, null, 3,
            ],
            [
                '面談日程の調整について',
                '次回の面談日程について、ご都合の良い時間帯を担当コーチへチャットでお知らせください。',
                AnnouncementTargetType::User, null, $student->id, 1,
            ],
        ];

        foreach ($rows as [$title, $body, $type, $certificationId, $userId, $daysAgo]) {
            $users = $recipients->resolve($type, $certificationId, $userId);
            $dispatchedAt = now()->subDays($daysAgo)->setTime(10, 0);

            $announcement = Announcement::create([
                'title' => $title,
                'body' => $body,
                'target_type' => $type->value,
                'target_certification_id' => $certificationId,
                'target_user_id' => $userId,
                'dispatched_count' => $users->count(),
                'dispatched_at' => $dispatchedAt,
                'created_by_user_id' => $admin->id,
            ]);

            foreach ($users as $index => $user) {
                $this->saveNotification($announcement, $user, $dispatchedAt, read: $index % 2 === 0 && $daysAgo > 1);
            }
        }
    }

    /**
     * 受講生 1 人分の通知を保存する。本物の配信と同じ形になるよう、通知クラスの toArray() で中身を作る。
     */
    private function saveNotification(Announcement $announcement, User $user, Carbon $dispatchedAt, bool $read): void
    {
        $notification = new AnnouncementNotification($announcement);
        // 【解説】本物の配信では Laravel が通知の ID を入れてくれるが、ここでは直接保存するので自分で UUID を入れる。
        // 【解説】url()(通知詳細ページ /notifications/{id})がこの ID を使う。
        $notification->id = (string) Str::uuid();

        $user->notifications()->create([
            'id' => $notification->id,
            'type' => AnnouncementNotification::class,
            'data' => $notification->toArray($user),
            'read_at' => $read ? $dispatchedAt->copy()->addHours(2) : null,
            'created_at' => $dispatchedAt,
            'updated_at' => $dispatchedAt,
        ]);
    }
}
