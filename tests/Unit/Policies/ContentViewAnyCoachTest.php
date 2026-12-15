<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Part;
use App\Models\User;
use App\Policies\ChapterPolicy;
use App\Policies\PartPolicy;
use App\Policies\SectionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * B-B-01: Part / Chapter / Section の viewAny(一覧を見てよいか)は、担当コーチだけ true、担当外のコーチは false。
 * Chapter / Section の viewAny は今の画面からは呼ばれていないため、Policy を直接呼んで確認する。
 */
class ContentViewAnyCoachTest extends TestCase
{
    use RefreshDatabase;

    public function test_view_any_is_allowed_only_for_assigned_coach(): void
    {
        $admin = User::factory()->admin()->create();
        $assigned = User::factory()->coach()->inProgress()->create();
        $other = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($assigned->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);
        $part = Part::factory()->forCertification($certification)->create();
        $chapter = Chapter::factory()->for($part)->create();

        // 【解説】[Policy, 一覧の親] の組ごとに、担当コーチは true、担当外のコーチは false になることを確かめる。
        $cases = [
            [new PartPolicy, $certification],
            [new ChapterPolicy, $part],
            [new SectionPolicy, $chapter],
        ];

        foreach ($cases as [$policy, $parent]) {
            $this->assertTrue($policy->viewAny($assigned, $parent), $policy::class.' assigned');
            $this->assertFalse($policy->viewAny($other, $parent), $policy::class.' other');
            $this->assertTrue($policy->viewAny($admin, $parent), $policy::class.' admin');
        }
    }
}
