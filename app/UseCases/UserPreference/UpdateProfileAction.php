<?php

declare(strict_types=1);

namespace App\UseCases\UserPreference;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 本人のプロフィール(氏名 / 自己紹介、コーチのみ固定面談 URL)を更新するユースケース。メールアドレスは変更しない。
 */
final class UpdateProfileAction
{
    /**
     * @param array{name: string, bio?: ?string, meeting_url?: ?string} $validated Settings/UpdateProfileRequest で検証済
     */
    public function __invoke(User $user, array $validated): User
    {
        $attributes = [
            'name' => $validated['name'],
            'bio' => $validated['bio'] ?? null,
        ];

        // 【解説】array_key_exists = 配列にそのキーがあるか。meeting_url はコーチのときだけ validated() に入る。
        // 【解説】受講生 / 管理者では入らないので、既存の値を書き換えない(isset だと null を送ったときに区別できないので使わない)。
        if (array_key_exists('meeting_url', $validated)) {
            $attributes['meeting_url'] = $validated['meeting_url'];
        }

        return DB::transaction(function () use ($user, $attributes) {
            // 【解説】email はここに書いていないので、変更されることはない。
            $user->update($attributes);

            return $user->fresh();
        });
    }
}
