<?php

declare(strict_types=1);

namespace App\Http\Requests\EnrollmentNote;

use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use Illuminate\Foundation\Http\FormRequest;

/**
 * コーチメモの追加リクエスト(担当コーチ / 管理者のみ)。
 */
class StoreRequest extends FormRequest
{
    // 【解説】URL の {enrollment} の受講登録を取り出し、Policy の create に [クラス名, 受講登録] の形で渡す。
    public function authorize(): bool
    {
        $enrollment = $this->route('enrollment');

        return $enrollment instanceof Enrollment
            && ($this->user()?->can('create', [EnrollmentNote::class, $enrollment]) ?? false);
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
