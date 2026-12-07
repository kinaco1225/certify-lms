<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET / PATCH /settings/profile`: 全ロール + 修了済受講生がプロフィールを表示・更新できる。メールは変更不可、固定面談 URL はコーチのみ。
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_roles_and_graduated_student_can_open_profile(): void
    {
        $users = [
            User::factory()->student()->inProgress()->create(['name' => '受講生A']),
            User::factory()->student()->graduated()->create(['name' => '修了生B']),
            User::factory()->coach()->inProgress()->create(['name' => 'コーチC']),
            User::factory()->admin()->inProgress()->create(['name' => '管理者D']),
        ];

        foreach ($users as $user) {
            // 【解説】本人の氏名・メール・ロール・状態が表示される。
            $this->actingAs($user)->get(route('settings.profile.edit'))
                ->assertOk()
                ->assertSee('プロフィール設定')
                ->assertSee($user->name)
                ->assertSee($user->email)
                ->assertSee($user->role->label())
                ->assertSee($user->status->label());
        }
    }

    public function test_meeting_url_field_is_shown_only_to_coach(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();

        $this->actingAs($coach)->get(route('settings.profile.edit'))->assertSee('固定面談 URL');
        $this->actingAs($student)->get(route('settings.profile.edit'))->assertDontSee('固定面談 URL');
        $this->actingAs($admin)->get(route('settings.profile.edit'))->assertDontSee('固定面談 URL');
    }

    public function test_user_updates_name_and_bio_but_not_email(): void
    {
        $user = User::factory()->student()->graduated()->create(['email' => 'before@example.test']);

        $this->actingAs($user)
            ->patch(route('settings.profile.update'), [
                'name' => '新しい名前',
                'bio' => '新しい自己紹介',
                // 【解説】メールを送っても変わらないこと(rules にない)を確認するため、わざと送る。
                'email' => 'hacked@example.test',
            ])
            ->assertRedirect(route('settings.profile.edit'))
            ->assertSessionHas('success', 'プロフィールを更新しました。');

        $fresh = $user->fresh();
        $this->assertSame('新しい名前', $fresh->name);
        $this->assertSame('新しい自己紹介', $fresh->bio);
        $this->assertSame('before@example.test', $fresh->email);
    }

    public function test_empty_bio_becomes_null(): void
    {
        $user = User::factory()->admin()->inProgress()->create(['bio' => '元の自己紹介']);

        $this->actingAs($user)->patch(route('settings.profile.update'), ['name' => '管理者', 'bio' => ''])->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->bio);
    }

    public function test_coach_updates_meeting_url(): void
    {
        $coach = User::factory()->coach()->inProgress()->create(['meeting_url' => 'https://meet.example.com/old']);

        $this->actingAs($coach)
            ->patch(route('settings.profile.update'), ['name' => 'コーチ', 'meeting_url' => 'https://zoom.example.com/new'])
            ->assertSessionHasNoErrors();
        $this->assertSame('https://zoom.example.com/new', $coach->fresh()->meeting_url);

        // 【解説】空にすると、固定面談 URL なし(null)になる。
        $this->actingAs($coach)->patch(route('settings.profile.update'), ['name' => 'コーチ', 'meeting_url' => ''])->assertSessionHasNoErrors();
        $this->assertNull($coach->fresh()->meeting_url);
    }

    public function test_non_coach_cannot_change_meeting_url(): void
    {
        // 【解説】受講生・管理者が meeting_url を送っても保存されない(rules にコーチのときしか入らないため)。
        foreach ([User::factory()->student()->inProgress(), User::factory()->admin()->inProgress()] as $factory) {
            $user = $factory->create(['meeting_url' => null]);

            $this->actingAs($user)
                ->patch(route('settings.profile.update'), ['name' => '名前', 'meeting_url' => 'https://evil.example.com'])
                ->assertSessionHasNoErrors();

            $this->assertNull($user->fresh()->meeting_url);
        }
    }

    public function test_validation_messages(): void
    {
        $coach = User::factory()->coach()->inProgress()->create(['name' => '元の名前']);

        $this->actingAs($coach)
            ->from(route('settings.profile.edit'))
            ->patch(route('settings.profile.update'), [
                'name' => '',
                'bio' => str_repeat('あ', 1001),
                'meeting_url' => 'javascript:alert(1)',
            ])
            // 【解説】エラーのときは設定画面に戻り、各入力欄の下にメッセージが出る。
            ->assertRedirect(route('settings.profile.edit'))
            ->assertSessionHasErrors([
                'name' => '氏名を入力してください。',
                'bio' => '自己紹介は1000文字以内で入力してください。',
                'meeting_url' => '固定面談 URL は http:// または https:// で始まる URL を入力してください。',
            ]);

        $this->actingAs($coach)
            ->patch(route('settings.profile.update'), ['name' => str_repeat('あ', 51), 'meeting_url' => 'https://example.com/'.str_repeat('a', 500)])
            ->assertSessionHasErrors([
                'name' => '氏名は50文字以内で入力してください。',
                'meeting_url' => '固定面談 URL は500文字以内で入力してください。',
            ]);

        $this->assertSame('元の名前', $coach->fresh()->name);
    }

    public function test_boundary_lengths_are_accepted(): void
    {
        $user = User::factory()->student()->inProgress()->create();

        $this->actingAs($user)
            ->patch(route('settings.profile.update'), ['name' => str_repeat('あ', 50), 'bio' => str_repeat('あ', 1000)])
            ->assertSessionHasNoErrors();
    }
}
