<?php

declare(strict_types=1);

namespace App\UseCases\UserPreference;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 本人のパスワードを変更するユースケース(現在のパスワードの確認は Settings/UpdatePasswordRequest で実施済)。
 */
final class UpdatePasswordAction
{
    public function __invoke(User $user, string $newPassword): void
    {
        DB::transaction(function () use ($user, $newPassword): void {
            // 【解説】Hash::make() = パスワードを元に戻せない形(ハッシュ)に変換する。DB には生のパスワードを保存しない。
            // 【解説】forceFill = $fillable に関係なく値を入れる(password は一括代入を許可していないため)。
            $user->forceFill(['password' => Hash::make($newPassword)])->save();
        });
    }
}
