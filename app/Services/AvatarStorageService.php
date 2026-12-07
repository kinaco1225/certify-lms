<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * avatar_url(公開 URL)から public ディスク上の avatars/ 配下のファイルを特定して削除する補助クラス。
 * UserPreference\UpdateAvatarAction / DestroyAvatarAction で共用する。avatars/ 以外を指す URL(外部 URL 等)は削除しない。
 */
// 【解説】画像の差し替えと削除の両方で「古いファイルを消す」処理を使うので、1 つのクラスにまとめた。
// 【解説】app/UseCases には Action(1 業務操作)だけを置く決まりがあるため、共通の補助処理は app/Services に置く。
final class AvatarStorageService
{
    private const DIRECTORY = 'avatars/';

    public function delete(?string $avatarUrl): void
    {
        if ($avatarUrl === null) {
            return;
        }

        // 【解説】'/storage/avatars/xxx.png' から、ディスク上のパス 'avatars/xxx.png' を取り出す。
        // 【解説】Str::after(文字列, 区切り) = 区切りより後ろの部分。Storage::url('') は '/storage/' のような先頭部分。
        $path = Str::after($avatarUrl, Storage::disk('public')->url(''));

        // 【解説】avatars/ 配下で、'..' を含まない(フォルダの外を指さない)パスのときだけ消す。それ以外は何もしない。
        if (! Str::startsWith($path, self::DIRECTORY) || Str::contains($path, '..')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
