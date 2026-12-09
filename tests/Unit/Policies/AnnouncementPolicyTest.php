<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AnnouncementPolicy: 閲覧と配信は管理者のみ。編集 / 削除(不可逆)の ability は誰にも許可しない。
 */
class AnnouncementPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_view_and_create(): void
    {
        $announcement = Announcement::factory()->create();
        $admin = User::factory()->admin()->create();

        // 【解説】$user->can(...) で、AuthServiceProvider に登録した Policy を通して判定する。
        $this->assertTrue($admin->can('viewAny', Announcement::class));
        $this->assertTrue($admin->can('view', $announcement));
        $this->assertTrue($admin->can('create', Announcement::class));

        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->coach()->inProgress()->create()] as $user) {
            $this->assertFalse($user->can('viewAny', Announcement::class));
            $this->assertFalse($user->can('view', $announcement));
            $this->assertFalse($user->can('create', Announcement::class));
        }
    }

    public function test_no_one_can_update_or_delete(): void
    {
        $announcement = Announcement::factory()->create();
        $admin = User::factory()->admin()->create();

        // 【解説】Policy に update / delete を定義していないので、管理者でも false(配信の不可逆性)。
        $this->assertFalse($admin->can('update', $announcement));
        $this->assertFalse($admin->can('delete', $announcement));
    }
}
