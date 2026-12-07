<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\EnrollmentNote;
use App\Policies\EnrollmentNotePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Http\EnrollmentNote\NoteTestHelpers;
use Tests\TestCase;

/**
 * EnrollmentNotePolicy: 閲覧 / 追加は担当コーチ・管理者、編集 / 削除は作成者本人(担当中)・管理者。受講生は全拒否。
 */
class EnrollmentNotePolicyTest extends TestCase
{
    use NoteTestHelpers;
    use RefreshDatabase;

    public function test_view_and_create(): void
    {
        $ctx = $this->noteContext();
        $policy = new EnrollmentNotePolicy;

        // 【解説】担当コーチ 2 人と管理者は、閲覧も追加もできる。
        foreach (['coach', 'otherCoach', 'admin'] as $key) {
            $this->assertTrue($policy->viewAny($ctx[$key], $ctx['enrollment']), "{$key} viewAny");
            $this->assertTrue($policy->create($ctx[$key], $ctx['enrollment']), "{$key} create");
        }
        // 【解説】受講生本人と担当外のコーチは、閲覧も追加もできない。
        foreach (['student', 'unassignedCoach'] as $key) {
            $this->assertFalse($policy->viewAny($ctx[$key], $ctx['enrollment']), "{$key} viewAny");
            $this->assertFalse($policy->create($ctx[$key], $ctx['enrollment']), "{$key} create");
        }
    }

    public function test_update_and_delete(): void
    {
        $ctx = $this->noteContext();
        $policy = new EnrollmentNotePolicy;
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create();

        foreach (['update', 'delete'] as $ability) {
            // 【解説】書いた本人のコーチと、管理者は操作できる。
            $this->assertTrue($policy->$ability($ctx['coach'], $note), "author {$ability}");
            $this->assertTrue($policy->$ability($ctx['admin'], $note), "admin {$ability}");
            // 【解説】同じ資格を担当していても、他のコーチのメモは操作できない(閲覧のみ)。
            $this->assertFalse($policy->$ability($ctx['otherCoach'], $note), "other coach {$ability}");
            $this->assertFalse($policy->$ability($ctx['unassignedCoach'], $note), "unassigned {$ability}");
            $this->assertFalse($policy->$ability($ctx['student'], $note), "student {$ability}");
        }
    }

    public function test_author_who_was_unassigned_cannot_manage_own_note(): void
    {
        $ctx = $this->noteContext();
        $policy = new EnrollmentNotePolicy;
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['coach'])->create();

        // 【解説】担当を外れる(unassigned_at を入れる)と、自分が書いたメモでも操作できない。管理者は引き続き操作できる。
        $ctx['enrollment']->certification->coaches()->updateExistingPivot($ctx['coach']->id, ['unassigned_at' => now()]);
        $ctx['enrollment']->unsetRelation('certification');

        $this->assertFalse($policy->update($ctx['coach'], $note->fresh()));
        $this->assertFalse($policy->viewAny($ctx['coach'], $ctx['enrollment']->fresh()));
        $this->assertTrue($policy->update($ctx['admin'], $note->fresh()));
    }

    public function test_soft_deleted_enrollment_denies_everything(): void
    {
        $ctx = $this->noteContext();
        $policy = new EnrollmentNotePolicy;
        $note = EnrollmentNote::factory()->for($ctx['enrollment'])->by($ctx['admin'])->create();

        $ctx['enrollment']->delete();

        // 【解説】削除済みの受講登録では、管理者でも一覧に出さず、操作もさせない(メモは残る)。
        $this->assertFalse($policy->viewAny($ctx['admin'], $ctx['enrollment']));
        $this->assertFalse($policy->create($ctx['admin'], $ctx['enrollment']));
        $this->assertFalse($policy->update($ctx['admin'], $note->fresh()));
        $this->assertFalse($policy->delete($ctx['admin'], $note->fresh()));
    }
}
