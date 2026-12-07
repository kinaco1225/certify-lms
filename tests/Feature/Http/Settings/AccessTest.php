<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 設定ルートは認証必須。Fortify のプロフィール更新ルート(メールを書き換えられる)は無効化されている。
 */
class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $routes = [
            ['get', route('settings.profile.edit')],
            ['patch', route('settings.profile.update')],
            ['post', route('settings.avatar.store')],
            ['delete', route('settings.avatar.destroy')],
            ['put', route('settings.password.update')],
        ];

        foreach ($routes as [$method, $url]) {
            $this->$method($url)->assertRedirect(route('login'));
        }
    }

    public function test_fortify_profile_information_route_is_disabled(): void
    {
        $user = User::factory()->student()->inProgress()->create(['email' => 'before@example.test']);

        // 【解説】config/fortify.php から Features::updateProfileInformation() を外したので、このルートは存在しない(404)。
        $this->actingAs($user)
            ->put('/user/profile-information', ['name' => '名前', 'email' => 'hacked@example.test'])
            ->assertNotFound();

        $this->assertSame('before@example.test', $user->fresh()->email);
    }

    public function test_sidebar_shows_profile_link(): void
    {
        $user = User::factory()->coach()->inProgress()->create();

        // 【解説】ルートを登録したので、サイドバーに「プロフィール」へのリンクが出る(Route::has で判定されている)。
        $this->actingAs($user)->get(route('settings.profile.edit'))->assertSee(route('settings.profile.edit'));
    }
}
