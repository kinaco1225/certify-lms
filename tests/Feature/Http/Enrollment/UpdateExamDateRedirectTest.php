<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Enrollment;

use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-B-08: 受講生が目標受験日を更新したあと、その受講登録の詳細画面に戻り、
 * 更新後の受験日と成功メッセージが表示されることを検証する。
 *
 * 【解説】既存の UpdateExamDateTest は「リダイレクト先の URL」までを確認している。
 *   ここでは followingRedirects() でリダイレクト先の画面を実際に開き、
 *   チケットの期待する結果(更新後の受験日と成功メッセージが表示される)まで確認する。
 */
class UpdateExamDateRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_enrollment_detail_with_new_exam_date_and_message_after_setting(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $cert = Certification::factory()->published()->create(['name' => '目標日テスト資格']);
        $enrollment = Enrollment::factory()->for($student)->for($cert)->learning()->create(['exam_date' => null]);
        $examDate = now()->addDays(30)->toDateString();

        $response = $this->actingAs($student)
            ->from(route('enrollments.show', $enrollment))
            ->followingRedirects()
            ->patch(route('enrollments.updateExamDate', $enrollment), ['exam_date' => $examDate]);

        $response->assertOk();
        // 【解説】ダッシュボードではなく、受講登録の詳細画面(enrollment.show)が表示されていること
        $response->assertViewIs('enrollment.show');
        $response->assertSee('目標日テスト資格');
        $response->assertSee($examDate);
        $response->assertSee('目標受験日を更新しました。');
    }

    public function test_shows_enrollment_detail_with_changed_exam_date_after_updating(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $cert = Certification::factory()->published()->create();
        $oldDate = now()->addDays(10)->toDateString();
        $newDate = now()->addDays(60)->toDateString();
        $enrollment = Enrollment::factory()->for($student)->for($cert)->learning()->create(['exam_date' => $oldDate]);

        $response = $this->actingAs($student)
            ->from(route('enrollments.show', $enrollment))
            ->patch(route('enrollments.updateExamDate', $enrollment), ['exam_date' => $newDate]);

        // 【解説】すでに設定済みの日付を「変更」した場合も、同じ受講登録の詳細画面に戻ること
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標受験日を更新しました。');

        $this->get(route('enrollments.show', $enrollment))
            ->assertSee($newDate)
            ->assertDontSee($oldDate);
    }
}
