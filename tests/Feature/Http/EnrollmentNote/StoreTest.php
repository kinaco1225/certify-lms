<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `POST /enrollments/{enrollment}/notes`: 担当コーチ / 管理者のメモ追加と入力チェック。
 */
class StoreTest extends TestCase
{
    use NoteTestHelpers;
    use RefreshDatabase;

    public function test_assigned_coach_and_admin_add_notes(): void
    {
        $ctx = $this->noteContext();

        foreach (['coach', 'admin'] as $key) {
            $this->actingAs($ctx[$key])
                ->post(route('enrollments.notes.store', $ctx['enrollment']), [
                    'body' => "{$key} のメモ",
                    // 【解説】作成者を送っても無視されること(rules にない)を確認するため、わざと他人の ID を送る。
                    'author_user_id' => $ctx['otherCoach']->id,
                ])
                ->assertRedirect(route('enrollments.show', $ctx['enrollment']))
                ->assertSessionHas('success', 'メモを追加しました。');

            // 【解説】作成者は、ログイン中のユーザーになっている。
            $note = EnrollmentNote::where('body', "{$key} のメモ")->sole();
            $this->assertSame($ctx[$key]->id, $note->author_user_id);
            $this->assertSame($ctx['enrollment']->id, $note->enrollment_id);
        }
    }

    public function test_validation(): void
    {
        $ctx = $this->noteContext();

        $this->actingAs($ctx['coach'])
            ->post(route('enrollments.notes.store', $ctx['enrollment']), ['body' => ''])
            ->assertSessionHasErrors(['body' => 'メモの本文を入力してください。']);
        $this->actingAs($ctx['coach'])
            ->post(route('enrollments.notes.store', $ctx['enrollment']), ['body' => str_repeat('あ', 2001)])
            ->assertSessionHasErrors(['body' => 'メモの本文は2000文字以内で入力してください。']);

        $this->assertDatabaseCount('enrollment_notes', 0);

        // 【解説】ちょうど 2000 文字は OK。
        $this->actingAs($ctx['coach'])
            ->post(route('enrollments.notes.store', $ctx['enrollment']), ['body' => str_repeat('あ', 2000)])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('enrollment_notes', 1);
    }
}
