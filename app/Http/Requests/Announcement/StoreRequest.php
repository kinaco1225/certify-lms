<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * 管理者お知らせの配信リクエスト(管理者のみ)。タイトル / 本文 / 配信対象を検証する。
 *
 * 対象資格 / 対象受講生の欄は常に画面に表示されているため、選んだ配信対象タイプに関係ない欄は
 * exclude_unless で validated() から除外する(入力されていても使わない)。
 */
class StoreRequest extends FormRequest
{
    // 【解説】Policy の create(配信してよいか)を呼ぶ。管理者だけ true。
    public function authorize(): bool
    {
        return $this->user()?->can('create', Announcement::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // 【解説】画面の maxlength="200" / :maxlength="5000" に合わせる。
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            // 【解説】AnnouncementTargetType に存在する値(all_students / certification / user)だけ許可する。
            'target_type' => ['required', Rule::enum(AnnouncementTargetType::class)],
            // 【解説】exclude_unless:target_type,certification = 配信対象タイプが「資格指定」でなければ、この項目を丸ごと除外する
            // 【解説】(ほかのルールも実行されず、validated() にも入らない)。「資格指定」のときは必須。
            'target_certification_id' => [
                'exclude_unless:target_type,'.AnnouncementTargetType::Certification->value,
                'required',
                'ulid',
                // 【解説】存在する資格で、下書きではないこと(下書きの資格には受講生がいないため)。
                Rule::exists('certifications', 'id')
                    ->where(fn (Builder $q) => $q->where('status', '!=', CertificationStatus::Draft->value)),
            ],
            // 【解説】「ユーザー指定」のときだけ必須。受講中の受講生(退会していない)であること。
            // 【解説】画面の選択肢も受講中の受講生だけだが、画面を改ざんして別のユーザーの ID を送られた場合に備えてここでも確認する。
            'target_user_id' => [
                'exclude_unless:target_type,'.AnnouncementTargetType::User->value,
                'required',
                'ulid',
                Rule::exists('users', 'id')->where(fn (Builder $q) => $q
                    ->where('role', UserRole::Student->value)
                    ->where('status', UserStatus::InProgress->value)
                    ->whereNull('deleted_at')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'タイトルを入力してください。',
            'title.string' => 'タイトルは文字列で入力してください。',
            'title.max' => 'タイトルは200文字以内で入力してください。',
            'body.required' => '本文を入力してください。',
            'body.string' => '本文は文字列で入力してください。',
            'body.max' => '本文は5000文字以内で入力してください。',
            'target_type.required' => '配信対象を選択してください。',
            // 【解説】Rule::enum のメッセージのキーは '項目名.クラス名'(Laravel 10 の仕様。S-B-02 で確認済み)。
            'target_type.'.Enum::class => '配信対象は「全受講生」「資格指定」「ユーザー指定」から選択してください。',
            'target_certification_id.required' => '対象資格を選択してください。',
            'target_certification_id.ulid' => '対象資格の指定が正しくありません。',
            'target_certification_id.exists' => '配信できる資格を選択してください。',
            'target_user_id.required' => '対象受講生を選択してください。',
            'target_user_id.ulid' => '対象受講生の指定が正しくありません。',
            'target_user_id.exists' => '受講中の受講生を選択してください。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'タイトル',
            'body' => '本文',
            'target_type' => '配信対象',
            'target_certification_id' => '対象資格',
            'target_user_id' => '対象受講生',
        ];
    }
}
