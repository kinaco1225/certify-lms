<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * `PUT /settings/password`: 現在のパスワードを確認したうえで新しいパスワードに変更する。
 */
class PasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_roles_can_change_password(): void
    {
        $users = [
            User::factory()->student()->inProgress()->create(['password' => Hash::make('old-password')]),
            User::factory()->student()->graduated()->create(['password' => Hash::make('old-password')]),
            User::factory()->coach()->inProgress()->create(['password' => Hash::make('old-password')]),
            User::factory()->admin()->inProgress()->create(['password' => Hash::make('old-password')]),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->put(route('settings.password.update'), [
                    'current_password' => 'old-password',
                    'password' => 'new-password-123',
                    'password_confirmation' => 'new-password-123',
                ])
                // 【解説】成功したらパスワードタブ(?tab=password)に戻る。
                ->assertRedirect(route('settings.profile.edit', ['tab' => 'password']))
                ->assertSessionHas('success', 'パスワードを変更しました。');

            // 【解説】Hash::check(平文, ハッシュ) = 新しいパスワードで照合できること。DB には平文が入っていないことも確認する。
            $fresh = $user->fresh();
            $this->assertTrue(Hash::check('new-password-123', $fresh->password));
            $this->assertNotSame('new-password-123', $fresh->password);
        }
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->student()->inProgress()->create(['password' => Hash::make('old-password')]);
        $passwordTab = route('settings.profile.edit', ['tab' => 'password']);

        $this->actingAs($user)
            ->from($passwordTab)
            ->put(route('settings.password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            // 【解説】エラーのときは、パスワードタブに戻ってメッセージを出す。
            ->assertRedirect($passwordTab)
            ->assertSessionHasErrors(['current_password' => '現在のパスワードが正しくありません。']);

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_new_password_rules(): void
    {
        $user = User::factory()->coach()->inProgress()->create(['password' => Hash::make('old-password')]);

        $this->actingAs($user)
            ->put(route('settings.password.update'), ['current_password' => '', 'password' => '', 'password_confirmation' => ''])
            ->assertSessionHasErrors([
                'current_password' => '現在のパスワードを入力してください。',
                'password' => '新しいパスワードを入力してください。',
            ]);

        $this->actingAs($user)
            ->put(route('settings.password.update'), ['current_password' => 'old-password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['password' => '新しいパスワードは8文字以上で入力してください。']);

        $this->actingAs($user)
            ->put(route('settings.password.update'), ['current_password' => 'old-password', 'password' => 'new-password-123', 'password_confirmation' => 'different-123'])
            ->assertSessionHasErrors(['password' => '新しいパスワードと確認用のパスワードが一致しません。']);

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_password_tab_shows_errors(): void
    {
        $user = User::factory()->student()->inProgress()->create(['password' => Hash::make('old-password')]);

        // 【解説】followingRedirects() = リダイレクト先の画面まで表示する。エラーメッセージが画面に出ていることを確認する。
        $this->actingAs($user)
            ->from(route('settings.profile.edit', ['tab' => 'password']))
            ->followingRedirects()
            ->put(route('settings.password.update'), ['current_password' => 'wrong', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
            ->assertOk()
            ->assertSee('パスワード変更')
            ->assertSee('現在のパスワードが正しくありません。');
    }
}
