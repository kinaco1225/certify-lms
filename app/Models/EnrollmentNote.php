<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 受講登録(Enrollment)配下のコーチメモ。担当コーチ / 管理者が書く業務記録で、受講生本人には一切見せない。
 *
 * - 閲覧 / 追加: 担当コーチ・管理者(EnrollmentNotePolicy)
 * - 編集 / 削除: 作成者本人(担当中のコーチ)・管理者
 * - 履歴は持たず、削除は物理削除
 *
 * 関連: Enrollment(enrollment_id) / User(author_user_id)
 */
class EnrollmentNote extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'enrollment_id',
        'author_user_id',
        'body',
    ];

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    // 【解説】このメモが属する受講登録。受講登録がソフトデリートされていると null になる(Policy で操作を拒否する)。
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    // 【解説】書いた人。外部キーのカラム名が author_user_id なので、第 2 引数で指定する。
    // 【解説】withTrashed() = 書いた人がソフトデリート(退会・離任など)されていても、名前を表示できるように取り出す。
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id')->withTrashed();
    }
}
