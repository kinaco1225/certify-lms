<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Actions\Fortify\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * パスワード変更リクエスト(全ロール・本人のみ)。現在のパスワードを確認し、新しいパスワードは
 * 既存の PasswordValidationRules(パスワード再設定と同じルール: 必須 / 8 文字以上 / 確認用と一致)で検証する。
 */
class UpdatePasswordRequest extends FormRequest
{
    // 【解説】trait を use すると、その中のメソッド(passwordRules())をこのクラスでも使える。既存のルールを使い回す。
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // 【解説】current_password:web = ログイン中のユーザーの今のパスワードと一致すること(web ガードで判定)。
            'current_password' => ['required', 'string', 'current_password:web'],
            // 【解説】passwordRules() = ['required', 'string', Password::default(), 'confirmed']。
            // 【解説】confirmed = password_confirmation(確認用)と同じ値であること。
            'password' => $this->passwordRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => '現在のパスワードを入力してください。',
            'current_password.current_password' => '現在のパスワードが正しくありません。',
            'password.required' => '新しいパスワードを入力してください。',
            'password.min' => '新しいパスワードは8文字以上で入力してください。',
            'password.confirmed' => '新しいパスワードと確認用のパスワードが一致しません。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => '現在のパスワード',
            'password' => '新しいパスワード',
        ];
    }
}
