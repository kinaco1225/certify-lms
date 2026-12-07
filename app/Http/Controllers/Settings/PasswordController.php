<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePasswordRequest;
use App\UseCases\UserPreference\UpdatePasswordAction;
use Illuminate\Http\RedirectResponse;

/**
 * 本人のパスワード変更(全ロール共通)。Fortify 既定の PUT /user/password は登録せず、本 Controller で受ける。
 *
 * 現在のパスワード確認と新パスワードのルール(PasswordValidationRules)は Settings/UpdatePasswordRequest で検証し、
 * エラーメッセージは日本語で各入力欄の下に表示する(Fortify の UpdateUserPassword は英語メッセージのため使わない)。
 */
class PasswordController extends Controller
{
    // 【解説】パスワード変更(PUT /settings/password)。入力エラーのときは FormRequest が自動で元の画面(パスワードタブ)に戻す。
    public function update(UpdatePasswordRequest $request, UpdatePasswordAction $action): RedirectResponse
    {
        // 【解説】validated('password') = チェック済みの値の中から 1 項目だけ取り出す。
        $action($request->user(), $request->validated('password'));

        // 【解説】route() の第 2 引数でクエリ ?tab=password を付け、パスワードタブに戻す。
        return redirect()
            ->route('settings.profile.edit', ['tab' => 'password'])
            ->with('success', 'パスワードを変更しました。');
    }
}
