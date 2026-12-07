<?php

declare(strict_types=1);

namespace App\UseCases\UserPreference;

use App\Models\User;
use App\Services\AvatarStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 本人のアイコン画像を保存(差し替え)するユースケース。public ディスクの avatars/ に保存し、avatar_url に公開 URL を記録する。
 * 差し替え前の画像が avatars/ 配下のファイルなら削除する(不要ファイルを残さない)。
 */
final class UpdateAvatarAction
{
    public function __construct(private readonly AvatarStorageService $avatarStorage) {}

    public function __invoke(User $user, UploadedFile $file): User
    {
        // 【解説】store('avatars', 'public') = public ディスク(storage/app/public)の avatars フォルダにランダムなファイル名で保存し、
        // 【解説】保存したパス(例: 'avatars/AbCd....png')を返す。
        $path = $file->store('avatars', 'public');

        // 【解説】保存に失敗すると store() は false を返す(フォルダに書き込めない場合など)。
        // 【解説】そのまま進むと、ファイル名のない壊れた URL を保存してしまうので、ここで止めてエラーにする。
        if ($path === false) {
            throw new \RuntimeException('アイコン画像を保存できませんでした。');
        }

        // 【解説】差し替える前の URL を覚えておく(保存が成功したあとで古いファイルを消すため)。
        $oldUrl = $user->avatar_url;

        $user = DB::transaction(function () use ($user, $path) {
            // 【解説】Storage::disk('public')->url(パス) = ブラウザから見える URL(例: '/storage/avatars/AbCd....png')。
            $user->update(['avatar_url' => Storage::disk('public')->url($path)]);

            return $user->fresh();
        });

        // 【解説】DB の更新が成功してから、古い画像ファイルを消す(先に消すと、失敗したときに画像が無くなってしまう)。
        $this->avatarStorage->delete($oldUrl);

        return $user;
    }
}
