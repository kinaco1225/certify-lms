<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * コーチメモのテスト用ヘルパー: 担当コーチ 2 人付きの資格と、受講生の受講登録を作る。
 */
trait NoteTestHelpers
{
    /**
     * @return array{student: User, enrollment: Enrollment, coach: User, otherCoach: User, admin: User, unassignedCoach: User}
     */
    // 【解説】連想配列(キー付きの配列)で返すので、テストでは $ctx['coach'] のように名前で取り出せる。
    private function noteContext(): array
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create(['name' => 'コーチA']);
        $otherCoach = User::factory()->coach()->inProgress()->create(['name' => 'コーチB']);
        // 【解説】この資格を担当していないコーチ。
        $unassignedCoach = User::factory()->coach()->inProgress()->create(['name' => '担当外コーチ']);
        $certification = Certification::factory()->published()->create();
        foreach ([$coach, $otherCoach] as $c) {
            $this->assignCoach($certification, $c, $admin);
        }
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->for($certification)->learning()->create();

        return compact('student', 'enrollment', 'coach', 'otherCoach', 'admin', 'unassignedCoach');
    }

    private function assignCoach(Certification $certification, User $coach, User $admin): void
    {
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);
    }
}
