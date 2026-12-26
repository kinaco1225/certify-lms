<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\Invitation;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * B-B-12: オンボーディング完了後、ユーザーが「受講中」になり、ログアウト後も再ログインできることを検証する。
 *
 * 【解説】チケットの再現手順をそのままテストにしている。
 *   1. 招待 URL からオンボーディングを完了する(このときは Auth::login で自動ログインされる)
 *   2. ログアウトする
 *   3. 設定したメールアドレス・パスワードでログインし直す
 *   修正前は User.status が invited のままだったため、3 のログイン処理(AuthenticateUserUsing)で拒否されていた。
 */
class OnboardingReLoginTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create(['duration_days' => 90, 'default_meeting_quota' => 6]);
        $this->user = User::factory()->invited()->withPlan($plan)->create(['email' => 'relogin@example.com']);

        $invitation = Invitation::factory()
            ->forUser($this->user)
            ->pending()
            ->create(['invited_by_user_id' => $admin->id]);

        $postUrl = URL::temporarySignedRoute(
            'onboarding.store',
            $invitation->expires_at,
            ['invitation' => $invitation->id],
        );

        // 1. オンボーディングを完了する
        $this->post($postUrl, [
            'name' => '再ログイン太郎',
            'password' => 'my-new-password',
            'password_confirmation' => 'my-new-password',
        ])->assertRedirect(route('dashboard.index'));
    }

    public function test_user_status_becomes_in_progress_after_onboarding(): void
    {
        $this->assertSame(UserStatus::InProgress, $this->user->fresh()->status);

        // 【解説】状態変更ログも「invited → in_progress」で記録されていること(変更前が正しく残る)
        $this->assertDatabaseHas('user_status_logs', [
            'user_id' => $this->user->id,
            'from_status' => UserStatus::Invited->value,
            'to_status' => UserStatus::InProgress->value,
        ]);
    }

    public function test_user_can_log_in_again_after_logout(): void
    {
        // 2. ログアウトする
        $this->post(route('logout'));
        $this->assertGuest();

        // 3. 設定したメールアドレス・パスワードでログインし直す
        $response = $this->post(route('login'), [
            'email' => 'relogin@example.com',
            'password' => 'my-new-password',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user->fresh());
    }

    public function test_user_can_use_student_features_after_logging_in_again(): void
    {
        $this->post(route('logout'));
        $this->post(route('login'), [
            'email' => 'relogin@example.com',
            'password' => 'my-new-password',
        ]);

        // 【解説】再ログイン後に、受講生向けの画面(プラン機能)が開けること
        $this->get(route('dashboard.index'))->assertOk();
        $this->get(route('enrollments.index'))->assertOk();
        $this->get(route('meetings.index'))->assertOk();
    }
}
