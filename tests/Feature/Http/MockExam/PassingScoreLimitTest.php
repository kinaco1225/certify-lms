<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MockExam;

use App\Models\Certification;
use App\Models\MockExam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-B-05: 模試の合格点(passing_score)は 1〜100(%) の範囲でのみ保存できることを検証する。
 *
 * 【解説】境界値テスト
 *   バグは「上限がない」ことだったので、上限ちょうど(100)は保存でき、
 *   上限を超える値(150)は保存できない、という境目の両側を確認する。
 *   作成(store)と編集(update)は別の FormRequest なので、両方で確認する。
 */
class PassingScoreLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_accepts_passing_score_100(): void
    {
        $admin = User::factory()->admin()->create();
        $cert = Certification::factory()->published()->create();

        $response = $this->actingAs($admin)->post(route('admin.mock-exams.store'), [
            'certification_id' => $cert->id,
            'title' => '上限ちょうどの模試',
            'order' => 1,
            'passing_score' => 100,
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('mock_exams', ['title' => '上限ちょうどの模試', 'passing_score' => 100]);
    }

    public function test_store_rejects_passing_score_over_100(): void
    {
        $admin = User::factory()->admin()->create();
        $cert = Certification::factory()->published()->create();

        $response = $this->actingAs($admin)->post(route('admin.mock-exams.store'), [
            'certification_id' => $cert->id,
            'title' => '上限超えの模試',
            'order' => 1,
            'passing_score' => 150,
        ]);

        $response->assertSessionHasErrors('passing_score');
        // 【解説】エラーになるだけでなく、DB にも保存されていないことを確認する
        $this->assertDatabaseMissing('mock_exams', ['title' => '上限超えの模試']);
    }

    public function test_update_accepts_passing_score_100(): void
    {
        $admin = User::factory()->admin()->create();
        $mockExam = MockExam::factory()->draft()->passingScore(60)->create();

        $response = $this->actingAs($admin)->put(route('admin.mock-exams.update', $mockExam), [
            'title' => $mockExam->title,
            'order' => $mockExam->order,
            'passing_score' => 100,
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertSame(100, $mockExam->fresh()->passing_score);
    }

    public function test_update_rejects_passing_score_over_100(): void
    {
        $admin = User::factory()->admin()->create();
        $mockExam = MockExam::factory()->draft()->passingScore(60)->create();

        $response = $this->actingAs($admin)->put(route('admin.mock-exams.update', $mockExam), [
            'title' => $mockExam->title,
            'order' => $mockExam->order,
            'passing_score' => 150,
        ]);

        $response->assertSessionHasErrors('passing_score');
        // 【解説】元の合格点(60)のまま変わっていないこと
        $this->assertSame(60, $mockExam->fresh()->passing_score);
    }
}
