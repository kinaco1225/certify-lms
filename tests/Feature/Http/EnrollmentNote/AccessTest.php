<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * コーチメモの 4 ルート: 受講生 / 担当外コーチ / 他コーチ(他人のメモ)は 403、未ログインはログイン画面へ。
 */
class AccessTest extends TestCase
{
    use NoteTestHelpers;
    use RefreshDatabase;

    public function test_student_and_unassigned_coach_are_forbidden_on_all_routes(): void
    {
        $ctx = $this->noteContext();
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => '元のメモ']);

        foreach (['student', 'unassignedCoach'] as $key) {
            foreach ($this->routes($ctx['enrollment']->id, $note) as [$method, $url]) {
                // 【解説】受講生は role:admin,coach のミドルウェアで、担当外のコーチは Policy で 403 になる。
                $this->actingAs($ctx[$key])->$method($url, ['body' => '書き換え'])->assertForbidden();
            }
        }

        $this->assertSame('元のメモ', $note->fresh()->body);
        $this->assertSame(1, $ctx['enrollment']->notes()->count());
    }

    public function test_other_coach_cannot_edit_or_delete_note(): void
    {
        $ctx = $this->noteContext();
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => '元のメモ']);

        // 【解説】同じ資格を担当していても、他のコーチのメモの編集・削除は 403。
        $this->actingAs($ctx['otherCoach'])->get(route('enrollment-notes.edit', $note))->assertForbidden();
        $this->actingAs($ctx['otherCoach'])->patch(route('enrollment-notes.update', $note), ['body' => '書き換え'])->assertForbidden();
        $this->actingAs($ctx['otherCoach'])->delete(route('enrollment-notes.destroy', $note))->assertForbidden();

        $this->assertSame('元のメモ', $note->fresh()->body);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $ctx = $this->noteContext();
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->create();

        foreach ($this->routes($ctx['enrollment']->id, $note) as [$method, $url]) {
            $this->$method($url)->assertRedirect(route('login'));
        }
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function routes(string $enrollmentId, EnrollmentNote $note): array
    {
        return [
            ['post', route('enrollments.notes.store', $enrollmentId)],
            ['get', route('enrollment-notes.edit', $note)],
            ['patch', route('enrollment-notes.update', $note)],
            ['delete', route('enrollment-notes.destroy', $note)],
        ];
    }
}
