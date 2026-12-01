<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 受講登録(Enrollment)配下の個人目標。受講生本人のみ CRUD / 達成マークでき、担当コーチ / 管理者は閲覧のみ。
 *
 * 達成状態は achieved_at(null = 未達成)の 1 カラムで管理し、状態遷移の履歴は持たない。
 * 一覧の並び順は scopeDisplayOrder(受講登録詳細 / 受講生ダッシュボードで共通)。
 *
 * 関連: Enrollment(enrollment_id)
 */
class EnrollmentGoal extends Model
{
    use HasFactory, HasUlids;

    // 【解説】$fillable = create() / update() で一括代入してよいカラム。enrollment_id はリレーション経由で入れる。
    protected $fillable = [
        'enrollment_id',
        'title',
        'description',
        'target_date',
        'achieved_at',
    ];

    // 【解説】$casts = DB の値を PHP で扱いやすい型に自動変換する。
    // 【解説】'date' / 'datetime' にすると Carbon(日付を扱うクラス)になり、Blade で ->format('Y-m-d') が使える。
    protected $casts = [
        'target_date' => 'date',
        'achieved_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    // 【解説】belongsTo = 「この目標は 1 つの受講登録に属する」。$goal->enrollment で受講登録を取り出せる。
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    // 【解説】達成済みかどうか。achieved_at が入っていれば達成済み(ダッシュボードの Blade が使う)。
    public function isAchieved(): bool
    {
        return $this->achieved_at !== null;
    }

    /**
     * 一覧の並び順: 未達成が先 → 目標期日が近い順(期日未設定は末尾)→ 新しく作成した順 → id。
     *
     * @param Builder<EnrollmentGoal> $query
     *
     * @return Builder<EnrollmentGoal>
     */
    // 【解説】ローカルスコープ。->displayOrder() と呼べる。受講登録詳細とダッシュボードで同じ並び順を使う。
    public function scopeDisplayOrder(Builder $query): Builder
    {
        return $query
            // 【解説】orderByRaw = SQL をそのまま書いて並べる。'achieved_at IS NOT NULL' は未達成なら 0、達成済みなら 1。
            // 【解説】小さい順なので、未達成(0)が先、達成済み(1)が後になる。
            ->orderByRaw('achieved_at IS NOT NULL')
            // 【解説】期日あり(0)が先、期日なし(1)が後。
            ->orderByRaw('target_date IS NULL')
            // 【解説】期日が近い(早い)順。
            ->orderBy('target_date')
            // 【解説】同じ条件なら新しく作った順。最後に id で順番を完全に固定する。
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
