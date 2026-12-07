<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /enrollment-notes/{note}/edit` / `PATCH` / `DELETE`: 作成者本人と管理者による編集・削除。
 */
class UpdateDestroyTest extends TestCase
{
    use NoteTestHelpers;
    use RefreshDatabase;

    public function test_author_edits_own_note(): void
    {
        $ctx = $this->noteContext();
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => '編集前のメモ']);

        $this->actingAs($ctx['coach'])->get(route('enrollment-notes.edit', $note))
            ->assertOk()
            ->assertSee('コーチメモを編集')
            ->assertSee('編集前のメモ')
            ->assertSee(route('enrollment-notes.update', $note));

        $this->actingAs($ctx['coach'])
            ->patch(route('enrollment-notes.update', $note), ['body' => '編集後のメモ'])
            ->assertRedirect(route('enrollments.show', $ctx['enrollment']))
            ->assertSessionHas('success', 'メモを更新しました。');

        $this->assertSame('編集後のメモ', $note->fresh()->body);
    }

    public function test_admin_edits_coach_note_without_changing_author(): void
    {
        $ctx = $this->noteContext();
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => '不適切な記述']);

        // 【解説】管理者は他人のメモも是正できる。作成者はコーチのまま(自動で書き換えない)。
        $this->actingAs($ctx['admin'])
            ->patch(route('enrollment-notes.update', $note), ['body' => '是正した記述'])
            ->assertSessionHasNoErrors();

        $fresh = $note->fresh();
        $this->assertSame('是正した記述', $fresh->body);
        $this->assertSame($ctx['coach']->id, $fresh->author_user_id);
    }

    public function test_update_validation(): void
    {
        $ctx = $this->noteContext();
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => '元のメモ']);

        $this->actingAs($ctx['coach'])
            ->patch(route('enrollment-notes.update', $note), ['body' => ''])
            ->assertSessionHasErrors(['body' => 'メモの本文を入力してください。']);

        $this->assertSame('元のメモ', $note->fresh()->body);
    }

    public function test_author_and_admin_delete_notes(): void
    {
        $ctx = $this->noteContext();
        $own = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create();
        $byOther = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['otherCoach'])->create();

        $this->actingAs($ctx['coach'])
            ->delete(route('enrollment-notes.destroy', $own))
            ->assertRedirect(route('enrollments.show', $ctx['enrollment']))
            ->assertSessionHas('success', 'メモを削除しました。');
        // 【解説】管理者は他のコーチのメモも削除できる。
        $this->actingAs($ctx['admin'])->delete(route('enrollment-notes.destroy', $byOther))->assertSessionHasNoErrors();

        $this->assertModelMissing($own);
        $this->assertModelMissing($byOther);
    }
}
