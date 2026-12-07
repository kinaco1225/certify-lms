<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateProfileRequest;
use App\UseCases\UserPreference\UpdateProfileAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * プロフィール設定画面(全ロール共通・本人のみ)。プロフィール表示 / 更新を扱う(パスワード変更は PasswordController)。
 * 対象は常にログイン中の本人のため、URL にユーザー ID を含めず、他人の情報は更新できない。
 */
class ProfileController extends Controller
{
    // 【解説】設定画面(GET /settings/profile)。タブ(?tab=profile / password)の切り替えは Blade 側で行う。
    public function edit(Request $request): View
    {
        return view('settings.profile', [
            'user' => $request->user(),
        ]);
    }

    // 【解説】プロフィール更新(PATCH /settings/profile)。
    public function update(UpdateProfileRequest $request, UpdateProfileAction $action): RedirectResponse
    {
        $action($request->user(), $request->validated());

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'プロフィールを更新しました。');
    }
}
