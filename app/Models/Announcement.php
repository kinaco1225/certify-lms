<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnnouncementTargetType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 管理者お知らせ(配信履歴)。管理者が受講生集合へ一斉配信した内容と実績(配信件数 / 配信日時)を記録する。
 *
 * 配信は不可逆: 再配信 / 編集 / 取消の機能は持たない(更新・削除のルートも Policy の ability もない)。
 * 受講生へは AnnouncementNotification(既存の通知基盤)でアプリ内通知 + メールとして届く。
 *
 * 関連: Certification(target_certification_id) / User(target_user_id / created_by_user_id)
 */
class Announcement extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'title',
        'body',
        'target_type',
        'target_certification_id',
        'target_user_id',
        'dispatched_count',
        'dispatched_at',
        'created_by_user_id',
    ];

    // 【解説】target_type は Enum に、dispatched_at は日時(Carbon)に自動変換する。
    protected $casts = [
        'target_type' => AnnouncementTargetType::class,
        'dispatched_count' => 'integer',
        'dispatched_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Certification, $this>
     */
    // 【解説】資格指定のときの対象資格(画面の $announcement->targetCertification)。
    public function targetCertification(): BelongsTo
    {
        return $this->belongsTo(Certification::class, 'target_certification_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    // 【解説】ユーザー指定のときの対象受講生。退会(ソフトデリート)していても名前を表示できるよう withTrashed。
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    // 【解説】配信した管理者(画面の $announcement->createdBy)。
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id')->withTrashed();
    }
}
