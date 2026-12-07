<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateAvatarRequest;
use App\UseCases\UserPreference\DestroyAvatarAction;
use App\UseCases\UserPreference\UpdateAvatarAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * アイコン画像の保存 / 削除(全ロール共通・本人のみ)。
 */
class AvatarController extends Controller
{
    // 【解説】アップロード(POST /settings/avatar)。
    public function store(UpdateAvatarRequest $request, UpdateAvatarAction $action): RedirectResponse
    {
        // 【解説】$request->file('avatar') = フォームの <input type="file" name="avatar"> で送られたファイル(UploadedFile)。
        $action($request->user(), $request->file('avatar'));

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'アイコン画像を更新しました。');
    }

    // 【解説】削除(DELETE /settings/avatar)。
    public function destroy(Request $request, DestroyAvatarAction $action): RedirectResponse
    {
        $action($request->user());

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'アイコン画像を削除しました。');
    }
}
