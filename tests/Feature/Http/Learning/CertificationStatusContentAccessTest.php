<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Learning;

use App\Enums\ContentStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\Part;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-B-03: 受講生の教材詳細(Part / Chapter / Section)は、親の資格が公開中のときだけ表示し、
 * 公開停止(アーカイブ / 下書き)になったら 404 にする。同じ教材・同じ受講生で、資格の状態だけを変えて比べる。
 */
class CertificationStatusContentAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_is_visible_only_while_certification_is_published(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        Enrollment::factory()->for($student)->for($certification)->state(['status' => EnrollmentStatus::Learning->value])->create();
        $part = Part::factory()->for($certification)->create(['status' => ContentStatus::Published->value]);
        $chapter = Chapter::factory()->for($part)->create(['status' => ContentStatus::Published->value]);
        $section = Section::factory()->for($chapter)->create(['status' => ContentStatus::Published->value, 'body' => '# 本文']);

        $urls = [
            route('learning.parts.show', $part),
            route('learning.chapters.show', $chapter),
            route('learning.sections.show', $section),
        ];

        // 【解説】資格が公開中なら、受講登録している受講生は教材を開ける(対比用)。
        foreach ($urls as $url) {
            $this->actingAs($student)->get($url)->assertOk();
        }

        // 【解説】資格をアーカイブ(公開停止)・下書きにすると、同じ教材が 404 になる。教材自体は公開中のまま。
        foreach (['archived', 'draft'] as $status) {
            $certification->update(['status' => $status]);

            foreach ($urls as $url) {
                $this->actingAs($student)->get($url)->assertNotFound();
            }
        }
    }
}
