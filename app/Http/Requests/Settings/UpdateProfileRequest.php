<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

/**
 * プロフィール更新リクエスト(全ロール・本人のみ)。氏名 / 自己紹介を更新し、コーチのみ固定面談 URL も更新できる。
 *
 * メールアドレスは rules に含めないため、送信されても validated() に現れず変更されない(変更は管理者経由のみ)。
 * 固定面談 URL はコーチのときだけ rules に含めるため、受講生 / 管理者が送信しても保存されない。
 */
class UpdateProfileRequest extends FormRequest
{
    // 【解説】設定画面は「ログイン中の本人」の情報だけを扱う(URL にユーザー ID がない)ので、ログインしていれば許可する。
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            // 【解説】画面の maxlength="50" に合わせる。
            'name' => ['required', 'string', 'max:50'],
            // 【解説】画面の :maxlength="1000" に合わせる。
            'bio' => ['nullable', 'string', 'max:1000'],
        ];

        // 【解説】コーチのときだけ meeting_url のルールを足す。
        // 【解説】ルールにない項目は validated() に入らないので、受講生や管理者が送ってきても保存されない。
        if ($this->user()?->role === UserRole::Coach) {
            // 【解説】url:http,https = http か https で始まる URL だけ許可する(javascript: などは弾く)。max:500 は DB の長さ。
            $rules['meeting_url'] = ['nullable', 'string', 'url:http,https', 'max:500'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '氏名を入力してください。',
            'name.string' => '氏名は文字列で入力してください。',
            'name.max' => '氏名は50文字以内で入力してください。',
            'bio.string' => '自己紹介は文字列で入力してください。',
            'bio.max' => '自己紹介は1000文字以内で入力してください。',
            'meeting_url.string' => '固定面談 URL は文字列で入力してください。',
            'meeting_url.url' => '固定面談 URL は http:// または https:// で始まる URL を入力してください。',
            'meeting_url.max' => '固定面談 URL は500文字以内で入力してください。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '氏名',
            'bio' => '自己紹介',
            'meeting_url' => '固定面談 URL',
        ];
    }
}
