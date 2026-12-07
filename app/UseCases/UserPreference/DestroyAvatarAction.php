<?php

declare(strict_types=1);

namespace App\UseCases\UserPreference;

use App\Models\User;
use App\Services\AvatarStorageService;
use Illuminate\Support\Facades\DB;

/**
 * 本人のアイコン画像を削除するユースケース。avatar_url を null に戻し(画面はイニシャル表示に戻る)、画像ファイルも削除する。
 */
final class DestroyAvatarAction
{
    public function __construct(private readonly AvatarStorageService $avatarStorage) {}

    public function __invoke(User $user): User
    {
        $oldUrl = $user->avatar_url;

        $user = DB::transaction(function () use ($user) {
            // 【解説】null にすると、<x-avatar> は画像ではなく氏名の頭文字を表示する。
            $user->update(['avatar_url' => null]);

            return $user->fresh();
        });

        $this->avatarStorage->delete($oldUrl);

        return $user;
    }
}
