<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 配信履歴の一覧(新しい順)と詳細(配信済み内容の閲覧)。
 */
class IndexShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_lists_newest_first(): void
    {
        $admin = User::factory()->admin()->inProgress()->create(['name' => '配信した管理者']);
        $certification = Certification::factory()->published()->create(['name' => '基本情報']);
        $old = Announcement::factory()->create(['title' => '古いお知らせ', 'dispatched_at' => now()->subDays(2), 'created_by_user_id' => $admin->id]);
        $new = Announcement::factory()->create([
            'title' => '新しいお知らせ',
            'target_type' => 'certification',
            'target_certification_id' => $certification->id,
            'dispatched_count' => 7,
            'dispatched_at' => now(),
            'created_by_user_id' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.announcements.index'));

        $response->assertOk()
            ->assertSeeInOrder(['新しいお知らせ', '古いお知らせ'])
            // 【解説】対象のバッジ(資格指定)と資格名、配信件数、配信者が表示される。
            ->assertSee('資格指定')
            ->assertSee('基本情報')
            ->assertSee('配信した管理者')
            ->assertSee(route('admin.announcements.show', $new));
        $this->assertSame([$new->id, $old->id], $response->viewData('announcements')->pluck('id')->all());
    }

    public function test_index_empty_state(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();

        $this->actingAs($admin)->get(route('admin.announcements.index'))->assertOk()->assertSee('まだ配信履歴がありません');
    }

    public function test_show_displays_dispatched_content(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create(['name' => '対象の受講生']);
        $announcement = Announcement::factory()->create([
            'title' => '個別のお知らせ',
            'body' => "本文 1 行目\n本文 2 行目",
            'target_type' => 'user',
            'target_user_id' => $student->id,
            'dispatched_count' => 1,
        ]);

        $this->actingAs($admin)->get(route('admin.announcements.show', $announcement))
            ->assertOk()
            ->assertSee('個別のお知らせ')
            ->assertSee('ユーザー指定')
            ->assertSee('対象の受講生')
            ->assertSee('1 件')
            ->assertSee("本文 1 行目\n本文 2 行目");
    }
}
