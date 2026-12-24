<?php

declare(strict_types=1);

namespace Tests\Feature\Http\CertificationCategory;

use App\Models\Certification;
use App\Models\CertificationCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-B-07: 資格分類の削除に成功したとき、成功メッセージ(フラッシュ)が表示されることを検証する。
 *
 * 【解説】既存の DestroyTest は「success というキーがあるか」だけを見ているので、
 *   ここでは「文言」と「リダイレクト先の一覧画面に実際に表示されるか」まで確認する。
 *   また、削除できなかった(資格に紐づいている)ときは成功メッセージが出ないことも確認する。
 */
class DestroyFlashMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_success_message_is_flashed_after_destroy(): void
    {
        $admin = User::factory()->admin()->create();
        $category = CertificationCategory::factory()->create();

        $response = $this->actingAs($admin)->delete(route('admin.certification-categories.destroy', $category));

        $response->assertRedirect(route('admin.certification-categories.index'));
        $response->assertSessionHas('success', '分類を削除しました。');
    }

    public function test_success_message_is_displayed_on_index_after_destroy(): void
    {
        $admin = User::factory()->admin()->create();
        $category = CertificationCategory::factory()->create();

        // 【解説】followingRedirects() を使うと、リダイレクト先(一覧画面)まで実際に開いた結果を検証できる
        $response = $this->actingAs($admin)
            ->followingRedirects()
            ->delete(route('admin.certification-categories.destroy', $category));

        $response->assertOk();
        $response->assertSee('分類を削除しました。');
    }

    public function test_success_message_is_not_flashed_when_category_is_in_use(): void
    {
        $admin = User::factory()->admin()->create();
        $category = CertificationCategory::factory()->create();
        Certification::factory()->draft()->create(['category_id' => $category->id]);

        $response = $this->actingAs($admin)
            ->from(route('admin.certification-categories.index'))
            ->delete(route('admin.certification-categories.destroy', $category));

        // 【解説】削除できなかったのに「削除しました」と出てしまわないこと
        $response->assertSessionMissing('success');
        $this->assertDatabaseHas('certification_categories', ['id' => $category->id]);
    }
}
