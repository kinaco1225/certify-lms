<?php

declare(strict_types=1);

namespace App\Http\Requests\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Foundation\Http\FormRequest;

/**
 * コーチメモの更新リクエスト(作成者本人のコーチ / 管理者のみ)。
 */
class UpdateRequest extends FormRequest
{
    // 【解説】URL の {note} のメモを取り出し、Policy の update に渡す。
    public function authorize(): bool
    {
        $note = $this->route('note');

        return $note instanceof EnrollmentNote
            && ($this->user()?->can('update', $note) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // 【解説】必須。画面の :maxlength="2000" に合わせて 2000 文字以内。
            'body' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'メモの本文を入力してください。',
            'body.string' => 'メモの本文は文字列で入力してください。',
            'body.max' => 'メモの本文は2000文字以内で入力してください。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'body' => 'メモの本文',
        ];
    }
}
