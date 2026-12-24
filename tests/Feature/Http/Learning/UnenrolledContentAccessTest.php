<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Learning;

use App\Enums\ContentStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\LearningSession;
use App\Models\Part;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * B-B-09: 受講生は、自分が受講登録(受講中 / 合格)している資格の教材だけを閲覧できることを検証する。
 *
 * 【解説】テストの組み立て
 *   - 公開中の資格 X(受講登録あり)と資格 Y(受講登録なし)を用意し、それぞれに公開済みの Part / Chapter / Section を作る
 *   - 資格 Y の教材 URL を直接開くと 403、資格 X の教材は表示される(対比)ことを Part / Chapter / Section の 3 画面で確認する
 *   - DataProvider で「どの画面か」を差し替え、同じテストを 3 回実行する
 */
class UnenrolledContentAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function contentPages(): array
    {
        return [
            'Part 詳細' => ['part'],
            'Chapter 詳細' => ['chapter'],
            'Section 詳細' => ['section'],
        ];
    }

    #[DataProvider('contentPages')]
    public function test_student_cannot_view_content_of_unenrolled_certification(string $page): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrolledCert = Certification::factory()->published()->create();
        Enrollment::factory()->for($student)->for($enrolledCert)->learning()->create();

        // 【解説】受講登録していない資格 Y(公開中・教材も公開済み)
        $otherCert = Certification::factory()->published()->create();

        $response = $this->actingAs($student)->get($this->urlFor($page, $this->buildContent($otherCert)));

        $response->assertForbidden();
    }

    #[DataProvider('contentPages')]
    public function test_student_can_view_content_of_learning_certification(string $page): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $cert = Certification::factory()->published()->create();
        Enrollment::factory()->for($student)->for($cert)->learning()->create();

        $response = $this->actingAs($student)->get($this->urlFor($page, $this->buildContent($cert)));

        $response->assertOk();
    }

    #[DataProvider('contentPages')]
    public function test_student_can_view_content_of_passed_certification(string $page): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $cert = Certification::factory()->published()->create();
        // 【解説】合格(passed)後も復習のため閲覧できる仕様
        Enrollment::factory()->for($student)->for($cert)->state(['status' => EnrollmentStatus::Passed->value])->create();

        $response = $this->actingAs($student)->get($this->urlFor($page, $this->buildContent($cert)));

        $response->assertOk();
    }

    public function test_opening_unenrolled_section_does_not_create_learning_session(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $otherCert = Certification::factory()->published()->create();
        $content = $this->buildContent($otherCert);

        $this->actingAs($student)->get($this->urlFor('section', $content))->assertForbidden();

        // 【解説】403 で弾かれたうえで、学習時間の記録(学習セッション)も作られていないこと
        $this->assertSame(0, LearningSession::where('user_id', $student->id)->count());
    }

    /**
     * 指定資格の配下に、公開済みの Part → Chapter → Section を 1 つずつ作る。
     *
     * @return array{part: Part, chapter: Chapter, section: Section}
     */
    private function buildContent(Certification $certification): array
    {
        $part = Part::factory()->for($certification)->create(['status' => ContentStatus::Published->value]);
        $chapter = Chapter::factory()->for($part)->create(['status' => ContentStatus::Published->value]);
        $section = Section::factory()->for($chapter)->create([
            'status' => ContentStatus::Published->value,
            'body' => '# テスト本文',
        ]);

        return ['part' => $part, 'chapter' => $chapter, 'section' => $section];
    }

    /**
     * @param array{part: Part, chapter: Chapter, section: Section} $content
     */
    private function urlFor(string $page, array $content): string
    {
        return match ($page) {
            'part' => route('learning.parts.show', $content['part']),
            'chapter' => route('learning.chapters.show', $content['chapter']),
            'section' => route('learning.sections.show', $content['section']),
        };
    }
}
