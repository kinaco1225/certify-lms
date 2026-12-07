<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 受講登録詳細画面の「コーチメモ」カード: コーチは自分のメモだけ編集・削除、管理者は全メモ、受講生にはカード自体が出ない。
 */
class ShowTest extends TestCase
{
    use NoteTestHelpers;
    use RefreshDatabase;

    public function test_coach_sees_all_notes_but_can_manage_only_own(): void
    {
        $ctx = $this->noteContext();
        $own = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => '自分のメモ', 'created_at' => now()->subDay()]);
        $others = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['otherCoach'])->create(['body' => '他コーチのメモ']);

        $this->actingAs($ctx['coach'])->get(route('enrollments.show', $ctx['enrollment']))
            ->assertOk()
            ->assertSee('コーチメモ')
            ->assertSee(route('enrollments.notes.store', $ctx['enrollment']))
            // 【解説】他のコーチのメモも見えるが、編集・削除のボタンは自分のメモにだけ出る。
            ->assertSee('他コーチのメモ')
            ->assertSee(route('enrollment-notes.edit', $own))
            ->assertSee(route('enrollment-notes.destroy', $own))
            ->assertDontSee(route('enrollment-notes.edit', $others))
            ->assertDontSee(route('enrollment-notes.destroy', $others))
            // 【解説】新しいメモが上(時系列の新しい順)。
            ->assertSeeInOrder(['他コーチのメモ', '自分のメモ']);
    }

    public function test_admin_can_manage_all_notes(): void
    {
        $ctx = $this->noteContext();
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => 'コーチのメモ']);

        $this->actingAs($ctx['admin'])->get(route('enrollments.show', $ctx['enrollment']))
            ->assertOk()
            ->assertSee('コーチのメモ')
            ->assertSee(route('enrollments.notes.store', $ctx['enrollment']))
            ->assertSee(route('enrollment-notes.edit', $note))
            ->assertSee(route('enrollment-notes.destroy', $note));
    }

    public function test_student_never_sees_notes(): void
    {
        $ctx = $this->noteContext();
        EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => '受講生に見せないメモ']);

        // 【解説】受講生本人の受講登録詳細画面には、コーチメモのカード自体が出ない。
        $this->actingAs($ctx['student'])->get(route('enrollments.show', $ctx['enrollment']))
            ->assertOk()
            ->assertDontSee('コーチメモ')
            ->assertDontSee('受講生に見せないメモ')
            ->assertDontSee(route('enrollments.notes.store', $ctx['enrollment']));
    }

    public function test_unassigned_coach_cannot_open_enrollment(): void
    {
        $ctx = $this->noteContext();

        // 【解説】担当外のコーチは、受講登録詳細画面自体を開けない(既存の EnrollmentPolicy::view)。
        $this->actingAs($ctx['unassignedCoach'])->get(route('enrollments.show', $ctx['enrollment']))->assertForbidden();
    }

    public function test_notes_are_excluded_on_soft_deleted_enrollment(): void
    {
        $ctx = $this->noteContext();
        EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create(['body' => '削除された受講登録のメモ']);
        $ctx['enrollment']->delete();

        // 【解説】管理者は削除済みの受講登録詳細も開ける(withTrashed)が、メモは一覧から除外される。
        $this->actingAs($ctx['admin'])->get(route('enrollments.show', $ctx['enrollment']->id))
            ->assertOk()
            ->assertDontSee('削除された受講登録のメモ');
    }

    public function test_empty_message(): void
    {
        $ctx = $this->noteContext();

        $this->actingAs($ctx['coach'])->get(route('enrollments.show', $ctx['enrollment']))->assertSee('まだメモがありません。');
    }
}
