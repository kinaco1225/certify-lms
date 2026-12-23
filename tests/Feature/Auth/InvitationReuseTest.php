<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\InvitationStatus;
use App\Models\Invitation;
use App\Models\Plan;
use App\Models\User;
use App\Services\InvitationTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * B-B-06: 一度オンボーディングを完了した招待 URL は使い回せないことを検証する。
 *
 * 【解説】このテストの流れ
 *   1. 招待 URL からオンボーディングを完了する(1 回目)
 *   2. 同じ招待 URL を開く → 「招待リンクが無効」の画面になること
 *   3. 同じ URL からもう一度送信する → 拒否され、名前・パスワードが上書きされないこと
 *   修正前は招待が pending(未使用)のまま残っていたため、2・3 がどちらも通ってしまっていた。
 */
class InvitationReuseTest extends TestCase
{
    use RefreshDatabase;

    private Invitation $invitation;

    private string $showUrl;

    private string $postUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create(['duration_days' => 90, 'default_meeting_quota' => 6]);
        $invitedUser = User::factory()->invited()->withPlan($plan)->create();

        $this->invitation = Invitation::factory()
            ->forUser($invitedUser)
            ->pending()
            ->create(['invited_by_user_id' => $admin->id]);

        // 【解説】招待メールに載る URL(画面表示用)と、画面のフォームの送信先 URL。どちらも署名付き。
        $this->showUrl = app(InvitationTokenService::class)->generateUrl($this->invitation);
        $this->postUrl = URL::temporarySignedRoute(
            'onboarding.store',
            $this->invitation->expires_at,
            ['invitation' => $this->invitation->id],
        );

        // 1 回目のオンボーディング(正常に完了する)
        $this->post($this->postUrl, [
            'name' => '1回目の名前',
            'password' => 'first-password',
            'password_confirmation' => 'first-password',
        ])->assertRedirect(route('dashboard.index'));

        // 【解説】自動ログインされた状態を解除し、別のブラウザで URL を開いた状況にそろえる
        auth()->logout();
    }

    public function test_invitation_is_marked_accepted_after_onboarding(): void
    {
        $invitation = $this->invitation->fresh();

        $this->assertSame(InvitationStatus::Accepted, $invitation->status);
        $this->assertNotNull($invitation->accepted_at);
    }

    public function test_reopening_same_invitation_url_shows_invalid_view(): void
    {
        $response = $this->get($this->showUrl);

        $response->assertViewIs('auth.invitation-invalid');
    }

    public function test_resubmitting_same_invitation_does_not_overwrite_user(): void
    {
        $response = $this->post($this->postUrl, [
            'name' => '2回目の名前',
            'password' => 'second-password',
            'password_confirmation' => 'second-password',
        ]);

        // 【解説】InvalidInvitationTokenException は 410(Gone = もう使えない)を返す
        $response->assertStatus(410);
        $this->assertGuest();

        // 【解説】名前もパスワードも 1 回目のまま変わっていないこと
        $user = $this->invitation->user->fresh();
        $this->assertSame('1回目の名前', $user->name);
        $this->assertTrue(Hash::check('first-password', $user->password));
    }
}
