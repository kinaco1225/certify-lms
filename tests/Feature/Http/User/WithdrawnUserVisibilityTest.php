<?php

declare(strict_types=1);

namespace Tests\Feature\Http\User;

use App\Models\User;
use App\Services\UserWithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-B-04: 管理者のユーザー一覧では、状態フィルタが「退会済」のときだけ退会済みユーザーを表示する。
 * フィルタなし・それ以外の状態・キーワード検索では、退会済みユーザーは一覧に出ない。
 */
class WithdrawnUserVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_withdrawn_user_appears_only_with_withdrawn_filter(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $active = User::factory()->student()->inProgress()->create(['name' => '受講中の受講生']);
        $graduated = User::factory()->student()->graduated()->create(['name' => '卒業した受講生']);
        $gone = User::factory()->student()->inProgress()->create(['name' => '退会する受講生']);
        // 【解説】画面の「退会」操作と同じ処理で退会させる(状態が withdrawn になり、ソフトデリートされる)。
        app(UserWithdrawalService::class)->withdraw($gone);
        $goneId = $gone->id;

        // 【解説】一覧に出ている ID を取り出す補助(viewData('users') は Controller が画面に渡したページ分割済みの一覧)。
        $ids = fn (array $query) => $this->actingAs($admin)
            ->get(route('admin.users.index', $query))
            ->assertOk()
            ->viewData('users')
            ->pluck('id')
            ->all();

        // 【解説】フィルタなし・受講中・卒業・キーワード検索では、退会済みは出ない。
        $this->assertNotContains($goneId, $ids([]));
        $this->assertContains($active->id, $ids([]));
        $this->assertNotContains($goneId, $ids(['status' => 'in_progress']));
        $this->assertNotContains($goneId, $ids(['status' => 'graduated']));
        $this->assertContains($graduated->id, $ids(['status' => 'graduated']));
        $this->assertNotContains($goneId, $ids(['keyword' => '退会する']));

        // 【解説】「退会済」を選んだときだけ、退会済みが出る(ほかの状態のユーザーは出ない)。
        $this->assertSame([$goneId], $ids(['status' => 'withdrawn']));
    }
}
