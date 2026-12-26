<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\InvitationStatus;
use App\Enums\UserStatus;
use App\Models\Invitation;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * B-B-13: オンボーディングで「パスワード」と「確認用パスワード」が一致しないときは入力エラーになり、
 * オンボーディングが完了しないことを検証する。
 *
 * 【解説】JSON で送る(postJson)とバリデーションエラーは 422 で返るので、チケットの「入力エラー(422)」をそのまま確認できる。
 *   エラーのあとは、ユーザー・招待が何も変わっていない(招待中のまま・未使用のまま)ことも確認する。
 */
class OnboardingPasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private Invitation $invitation;

    private string $postUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create(['duration_days' => 90, 'default_meeting_quota' => 6]);
        $invitedUser = User::factory()->invited()->withPlan($plan)->create(['name' => '招待時の名前']);

        $this->invitation = Invitation::factory()
            ->forUser($invitedUser)
            ->pending()
            ->create(['invited_by_user_id' => $admin->id]);

        $this->postUrl = URL::temporarySignedRoute(
            'onboarding.store',
            $this->invitation->expires_at,
            ['invitation' => $this->invitation->id],
        );
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function invalidConfirmations(): array
    {
        return [
            '確認用が違う値' => ['different-pass'],
            '確認用が空' => [''],
            '確認用を送らない' => [null],
        ];
    }

    #[DataProvider('invalidConfirmations')]
    public function test_mismatched_confirmation_returns_422_and_does_not_complete_onboarding(?string $confirmation): void
    {
        $payload = ['name' => '新しい名前', 'password' => 'secret-pass'];
        if ($confirmation !== null) {
            $payload['password_confirmation'] = $confirmation;
        }

        $response = $this->postJson($this->postUrl, $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('password');

        // 【解説】オンボーディングが何も進んでいないこと
        $user = $this->invitation->user->fresh();
        $this->assertSame(UserStatus::Invited, $user->status);
        $this->assertSame('招待時の名前', $user->name);
        $this->assertFalse($user->password !== null && Hash::check('secret-pass', $user->password));
        $this->assertSame(InvitationStatus::Pending, $this->invitation->fresh()->status);
        $this->assertGuest();
    }

    public function test_mismatch_error_message_is_shown_in_japanese(): void
    {
        $response = $this->postJson($this->postUrl, [
            'name' => '新しい名前',
            'password' => 'secret-pass',
            'password_confirmation' => 'different-pass',
        ]);

        $response->assertJsonValidationErrors(['password' => 'パスワード と確認用の入力が一致しません。']);
    }

    public function test_matching_confirmation_completes_onboarding(): void
    {
        $response = $this->post($this->postUrl, [
            'name' => '新しい名前',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ]);

        $response->assertRedirect(route('dashboard.index'));
        $user = $this->invitation->user->fresh();
        $this->assertSame('新しい名前', $user->name);
        $this->assertTrue(Hash::check('secret-pass', $user->password));
    }
}
