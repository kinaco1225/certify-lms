<?php

declare(strict_types=1);

namespace Tests\Feature\Http\ContentManagement;

use App\Enums\ContentStatus;
use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Part;
use App\Models\QuestionCategory;
use App\Models\Section;
use App\Models\SectionQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * B-B-01: コーチの教材管理(Part / Chapter / Section / 演習問題 / 教材内画像 / 出題分野マスタ)へのアクセス。
 * 担当資格の配下は閲覧・操作でき、担当外の資格・担当を外れた資格の配下は 403 になることを HTTP 経由で確認する。
 */
class CoachAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $coach;

    private Certification $certification;

    private Part $part;

    private Chapter $chapter;

    private Section $section;

    private SectionQuestion $question;

    private QuestionCategory $category;

    // 【解説】担当資格 1 つと、その配下の教材(Part → Chapter → Section → 演習問題)・出題分野を用意する。
    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->inProgress()->create();
        $this->coach = User::factory()->coach()->inProgress()->create();
        $this->certification = Certification::factory()->published()->create();
        $this->assign($this->certification, $this->coach);

        $this->part = Part::factory()->forCertification($this->certification)->create();
        $this->chapter = Chapter::factory()->for($this->part)->create();
        $this->section = Section::factory()->for($this->chapter)->create();
        $this->question = SectionQuestion::factory()->for($this->section)->create();
        $this->category = QuestionCategory::factory()->for($this->certification)->create();
    }

    public function test_assigned_coach_can_open_management_screens(): void
    {
        foreach ($this->screenUrls() as $url) {
            // 【解説】修正前はすべて 403 だった画面が、担当コーチなら表示できる。
            $this->actingAs($this->coach)->get($url)->assertOk();
        }
    }

    public function test_assigned_coach_can_operate(): void
    {
        Storage::fake('public');

        // 【解説】公開: 下書きの Part を公開できる。
        $this->actingAs($this->coach)->post(route('admin.parts.publish', $this->part))->assertRedirect();
        $this->assertSame(ContentStatus::Published, $this->part->fresh()->status);

        // 【解説】作成: Part の新規作成と、出題分野の新規作成ができる。
        $this->actingAs($this->coach)
            ->post(route('admin.certifications.parts.store', $this->certification), ['title' => 'コーチが作った Part'])
            ->assertRedirect();
        $this->assertDatabaseHas('parts', ['certification_id' => $this->certification->id, 'title' => 'コーチが作った Part']);

        $this->actingAs($this->coach)
            ->post(route('admin.certifications.question-categories.store', $this->certification), ['name' => 'コーチが作った分野', 'slug' => 'coach-made'])
            ->assertRedirect();
        $this->assertDatabaseHas('question_categories', ['certification_id' => $this->certification->id, 'name' => 'コーチが作った分野']);

        // 【解説】画像アップロード: 教材内画像を追加できる(JSON で 201 が返る)。
        $this->actingAs($this->coach)
            ->post(route('admin.sections.images.store', $this->section), ['file' => UploadedFile::fake()->image('figure.png')])
            ->assertCreated();

        // 【解説】並び替え・編集・削除なども、すべて同じ判定(canManage)を通るので 403 にならない。
        $this->assertNotForbidden($this->actingAs($this->coach)->patch(route('admin.certifications.parts.reorder', $this->certification), ['ids' => [$this->part->id]]));
        $this->assertNotForbidden($this->actingAs($this->coach)->patch(route('admin.chapters.update', $this->chapter), ['title' => '編集した Chapter']));
        $this->assertNotForbidden($this->actingAs($this->coach)->post(route('admin.sections.preview', $this->section), ['body' => '# 見出し']));
        $this->assertNotForbidden($this->actingAs($this->coach)->delete(route('admin.question-categories.destroy', $this->category)));
    }

    public function test_coach_of_other_certification_is_forbidden(): void
    {
        // 【解説】別の資格だけを担当しているコーチは、この資格の教材管理には入れない(引き続き 403)。
        $otherCoach = User::factory()->coach()->inProgress()->create();
        $this->assign(Certification::factory()->published()->create(), $otherCoach);

        $this->assertForbiddenEverywhere($otherCoach);
    }

    public function test_coach_removed_from_assignment_is_forbidden(): void
    {
        // 【解説】担当を外れた(unassigned_at が入った)コーチも、担当外として 403 になる。
        $this->certification->coaches()->updateExistingPivot($this->coach->id, ['unassigned_at' => now()]);

        $this->assertForbiddenEverywhere($this->coach);
    }

    public function test_admin_still_can_access(): void
    {
        foreach ($this->screenUrls() as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }

    /**
     * @return array<int, string>
     */
    // 【解説】チケットに挙がっている教材管理の画面(一覧・詳細・作成フォーム)の URL。
    private function screenUrls(): array
    {
        return [
            route('admin.certifications.parts.index', $this->certification),
            route('admin.parts.show', $this->part),
            route('admin.chapters.show', $this->chapter),
            route('admin.sections.show', $this->section),
            route('admin.sections.questions.index', $this->section),
            route('admin.sections.questions.create', $this->section),
            route('admin.section-questions.show', $this->question),
            route('admin.certifications.question-categories.index', $this->certification),
        ];
    }

    private function assertForbiddenEverywhere(User $coach): void
    {
        foreach ($this->screenUrls() as $url) {
            $this->actingAs($coach)->get($url)->assertForbidden();
        }

        $this->actingAs($coach)->post(route('admin.parts.publish', $this->part))->assertForbidden();
        $this->actingAs($coach)->post(route('admin.certifications.parts.store', $this->certification), ['title' => 'x'])->assertForbidden();
        $this->actingAs($coach)->post(route('admin.sections.images.store', $this->section), ['file' => UploadedFile::fake()->image('x.png')])->assertForbidden();
        $this->actingAs($coach)->delete(route('admin.question-categories.destroy', $this->category))->assertForbidden();

        // 【解説】403 で弾かれたので、何も変わっていない。
        $this->assertSame(ContentStatus::Draft, $this->part->fresh()->status);
        $this->assertModelExists($this->category);
    }

    // 【解説】入力内容によっては 302(バリデーションエラーで戻る)や 422 になるが、認可で拒否される 403 ではないことだけを確かめる。
    private function assertNotForbidden(TestResponse $response): void
    {
        $this->assertNotSame(403, $response->status(), '担当コーチの操作が 403 になった');
    }

    private function assign(Certification $certification, User $coach): void
    {
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $this->admin->id,
            'assigned_at' => now(),
        ]);
    }
}
