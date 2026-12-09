<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * お知らせ配信の管理画面は管理者のみ。編集 / 更新 / 削除 / 再配信のルートは存在しない。
 */
class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_and_coach_are_forbidden(): void
    {
        $announcement = Announcement::factory()->create();

        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->coach()->inProgress()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.announcements.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.announcements.create'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.announcements.store'), ['title' => 'x', 'body' => 'x', 'target_type' => 'all_students'])->assertForbidden();
            $this->actingAs($user)->get(route('admin.announcements.show', $announcement))->assertForbidden();
        }

        $this->assertDatabaseCount('announcements', 1);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.announcements.index'))->assertRedirect(route('login'));
        $this->post(route('admin.announcements.store'))->assertRedirect(route('login'));
    }

    public function test_no_edit_update_or_delete_routes(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $announcement = Announcement::factory()->create(['title' => '元のタイトル']);
        $url = "/admin/announcements/{$announcement->id}";

        // 【解説】配信は不可逆なので、編集ページ(404)も、更新・削除(そのメソッドのルートがないので 405)もない。
        $this->assertFalse(Route::has('admin.announcements.edit'));
        $this->assertFalse(Route::has('admin.announcements.update'));
        $this->assertFalse(Route::has('admin.announcements.destroy'));
        $this->actingAs($admin)->get("{$url}/edit")->assertNotFound();
        $this->actingAs($admin)->patch($url, ['title' => '書き換え'])->assertMethodNotAllowed();
        $this->actingAs($admin)->delete($url)->assertMethodNotAllowed();

        $this->assertSame('元のタイトル', $announcement->fresh()->title);
    }
}
