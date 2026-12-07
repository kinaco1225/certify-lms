<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EnrollmentNote モデル: リレーションと、親の受講登録 / 書いた人が消えたときの扱い。
 */
class EnrollmentNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_relations(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $enrollment = Enrollment::factory()->create();
        $note = EnrollmentNote::factory()->for($enrollment)->by($coach)->create();

        $this->assertTrue($note->enrollment->is($enrollment));
        $this->assertTrue($note->author->is($coach));
        $this->assertSame([$note->id], $enrollment->notes()->pluck('id')->all());
    }

    public function test_soft_deleted_author_is_still_shown(): void
    {
        $coach = User::factory()->coach()->inProgress()->create(['name' => '離任したコーチ']);
        $note = EnrollmentNote::factory()->by($coach)->create();

        // 【解説】書いた人がソフトデリートされても、author リレーション(withTrashed)で名前を表示できる。
        $coach->delete();

        $this->assertSame('離任したコーチ', $note->fresh()->author->name);
    }

    public function test_note_remains_when_enrollment_is_soft_deleted(): void
    {
        $note = EnrollmentNote::factory()->create();

        // 【解説】受講登録のソフトデリートでは、メモは消えない(Policy で一覧から除外する)。
        $note->enrollment->delete();

        $this->assertModelExists($note);
        $this->assertNull($note->fresh()->enrollment);
    }

    public function test_note_is_deleted_when_enrollment_row_is_force_deleted(): void
    {
        $note = EnrollmentNote::factory()->create();

        // 【解説】受講登録の行そのものが消えたら、外部キーの cascadeOnDelete でメモも消える。
        $note->enrollment->forceDelete();

        $this->assertModelMissing($note);
    }

    public function test_author_becomes_null_when_user_row_is_force_deleted(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $note = EnrollmentNote::factory()->by($coach)->create();

        // 【解説】ユーザーの行そのものが消えたら、nullOnDelete で author_user_id が null になり、メモは残る。
        $coach->forceDelete();

        $this->assertModelExists($note);
        $this->assertNull($note->fresh()->author_user_id);
    }
}
