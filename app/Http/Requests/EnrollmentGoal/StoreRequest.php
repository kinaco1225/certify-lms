<?php

declare(strict_types=1);

namespace App\Http\Requests\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 個人目標の追加リクエスト(受講中の受講生本人のみ)。タイトル必須、詳細・目標期日は任意。
 */
class StoreRequest extends FormRequest
{
    // 【解説】URL の {enrollment} の受講登録を取り出し、Policy の create に [クラス名, 受講登録] の形で渡す。
    public function authorize(): bool
    {
        $enrollment = $this->route('enrollment');

        return $enrollment instanceof Enrollment
            && ($this->user()?->can('create', [EnrollmentGoal::class, $enrollment]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // 【解説】画面の maxlength="100" と DB の string('title', 100) に合わせる。
            'title' => ['required', 'string', 'max:100'],
            // 【解説】画面の :maxlength="1000" に合わせる。
            'description' => ['nullable', 'string', 'max:1000'],
            // 【解説】date_format:Y-m-d = 「2026-12-01」の形の日付だけ許可する(画面の <input type="date"> が送る形)。
            // 【解説】過去の日付も許可する(期日を過ぎた目標を編集してもエラーにならないように)。
            'target_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => '目標を入力してください。',
            'title.string' => '目標は文字列で入力してください。',
            'title.max' => '目標は100文字以内で入力してください。',
            'description.string' => '詳細は文字列で入力してください。',
            'description.max' => '詳細は1000文字以内で入力してください。',
            'target_date.date_format' => '目標期日は正しい日付で入力してください。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => '目標',
            'description' => '詳細',
            'target_date' => '目標期日',
        ];
    }
}
