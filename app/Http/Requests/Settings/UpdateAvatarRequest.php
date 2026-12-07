<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * アイコン画像アップロードリクエスト(全ロール・本人のみ)。PNG / JPG / WebP、2MB 以内。自動リサイズはしない。
 */
class UpdateAvatarRequest extends FormRequest
{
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
            // 【解説】required = ファイルが選ばれていること。image = 画像ファイルであること。
            // 【解説】mimes = ファイルの中身から判定した形式が png / jpg / jpeg / webp のどれかであること(拡張子だけでは判定しない)。
            // 【解説】max:2048 = ファイルのときは KB 単位なので、2048KB = 2MB 以内(画面の hint「2MB 以内」)。
            'avatar' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.required' => 'アップロードする画像を選択してください。',
            'avatar.image' => 'アイコン画像は画像ファイルを選択してください。',
            'avatar.mimes' => 'アイコン画像は PNG / JPG / WebP のいずれかを選択してください。',
            'avatar.max' => 'アイコン画像は2MB以内のファイルを選択してください。',
            // 【解説】uploaded = サーバーの上限などでアップロード自体に失敗したとき。
            'avatar.uploaded' => 'アイコン画像をアップロードできませんでした。2MB以内のファイルを選択してください。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'avatar' => 'アイコン画像',
        ];
    }
}
