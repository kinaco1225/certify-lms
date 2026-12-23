<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\MockExamSession;

use App\Enums\MockExamSessionStatus;
use App\Models\MockExam;
use App\Models\MockExamAnswer;
use App\Models\MockExamQuestion;
use App\Models\MockExamSession;
use App\UseCases\MockExamSession\GradeAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GradeActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_grades_session_with_mixed_correct_and_wrong_answers(): void
    {
        $mockExam = MockExam::factory()->published()->passingScore(60)->create();
        $questions = collect();
        for ($i = 0; $i < 5; $i++) {
            $questions->push(MockExamQuestion::factory()->forMockExam($mockExam)->withOptions(4, 0)->create(['order' => $i]));
        }

        $session = MockExamSession::factory()
            ->forMockExam($mockExam)
            ->inProgress()
            ->create([
                'generated_question_ids' => $questions->pluck('id')->all(),
                'total_questions' => 5,
                'passing_score_snapshot' => 60,
            ]);

        // 3 問正解(60%) - 合格点ぴったり
        foreach ($questions as $index => $question) {
            $correctOption = $question->options->firstWhere('is_correct', true);
            $wrongOption = $question->options->firstWhere('is_correct', false);
            $selected = $index < 3 ? $correctOption : $wrongOption;

            MockExamAnswer::factory()->create([
                'mock_exam_session_id' => $session->id,
                'mock_exam_question_id' => $question->id,
                'selected_option_id' => $selected->id,
                'selected_option_body' => $selected->body,
                'is_correct' => false,
                'answered_at' => now(),
            ]);
        }

        (app(GradeAction::class))($session);

        $session->refresh();
        $this->assertSame(MockExamSessionStatus::Graded, $session->status);
        $this->assertSame(3, $session->total_correct);
        $this->assertEquals(60.00, (float) $session->score_percentage);
        $this->assertTrue($session->pass);
    }

    public function test_grades_session_below_passing_score_as_fail(): void
    {
        $mockExam = MockExam::factory()->published()->passingScore(70)->create();
        $questions = collect();
        for ($i = 0; $i < 4; $i++) {
            $questions->push(MockExamQuestion::factory()->forMockExam($mockExam)->withOptions(4, 0)->create(['order' => $i]));
        }

        $session = MockExamSession::factory()
            ->forMockExam($mockExam)
            ->inProgress()
            ->create([
                'generated_question_ids' => $questions->pluck('id')->all(),
                'total_questions' => 4,
                'passing_score_snapshot' => 70,
            ]);

        // 2 問正解(50%、合格点 70% 未満)
        foreach ($questions as $index => $question) {
            $correctOption = $question->options->firstWhere('is_correct', true);
            $wrongOption = $question->options->firstWhere('is_correct', false);
            $selected = $index < 2 ? $correctOption : $wrongOption;

            MockExamAnswer::factory()->create([
                'mock_exam_session_id' => $session->id,
                'mock_exam_question_id' => $question->id,
                'selected_option_id' => $selected->id,
                'selected_option_body' => $selected->body,
                'is_correct' => false,
                'answered_at' => now(),
            ]);
        }

        (app(GradeAction::class))($session);

        $session->refresh();
        $this->assertFalse($session->pass);
        $this->assertEquals(50.00, (float) $session->score_percentage);
    }

    public function test_unanswered_questions_count_as_incorrect(): void
    {
        $mockExam = MockExam::factory()->published()->passingScore(50)->create();
        $questions = collect();
        for ($i = 0; $i < 3; $i++) {
            $questions->push(MockExamQuestion::factory()->forMockExam($mockExam)->withOptions(4, 0)->create(['order' => $i]));
        }

        $session = MockExamSession::factory()
            ->forMockExam($mockExam)
            ->inProgress()
            ->create([
                'generated_question_ids' => $questions->pluck('id')->all(),
                'total_questions' => 3,
                'passing_score_snapshot' => 50,
            ]);

        // 1 問のみ正解、残り 2 問は未解答(MockExamAnswer レコードなし)
        $firstQuestion = $questions->first();
        $correctOption = $firstQuestion->options->firstWhere('is_correct', true);
        MockExamAnswer::factory()->create([
            'mock_exam_session_id' => $session->id,
            'mock_exam_question_id' => $firstQuestion->id,
            'selected_option_id' => $correctOption->id,
            'selected_option_body' => $correctOption->body,
            'is_correct' => false,
            'answered_at' => now(),
        ]);

        (app(GradeAction::class))($session);

        $session->refresh();
        $this->assertSame(1, $session->total_correct);
        // 1/3 = 33.33% — 50% 未満で不合格
        $this->assertFalse($session->pass);
    }

    /**
     * 【解説】B-B-05: 満点なら合格になること。
     *   修正前は得点率が 0〜1 の割合で計算されていたため、満点でも 1.0 >= 60 → false で不合格だった。
     *   合格点 100(上限ちょうど)でも満点なら合格できることも同時に確認する。
     */
    public function test_full_score_passes_even_when_passing_score_is_100(): void
    {
        $session = $this->createSessionWithAnswers(totalQuestions: 4, correctCount: 4, passingScore: 100);

        (app(GradeAction::class))($session);

        $session->refresh();
        $this->assertEquals(100.00, (float) $session->score_percentage);
        $this->assertTrue($session->pass);
    }

    /**
     * 【解説】B-B-05: 合格点に 1% でも届かなければ不合格になること(「未満で不合格」の境界)。
     *   4 問中 3 問正解 = 75% / 合格点 76% → 不合格。
     */
    public function test_score_just_below_passing_score_fails(): void
    {
        $session = $this->createSessionWithAnswers(totalQuestions: 4, correctCount: 3, passingScore: 76);

        (app(GradeAction::class))($session);

        $session->refresh();
        $this->assertEquals(75.00, (float) $session->score_percentage);
        $this->assertFalse($session->pass);
    }

    /**
     * 【解説】上の 2 テスト用のヘルパー。
     *   問題を $totalQuestions 問作り、先頭 $correctCount 問だけ正解の選択肢、残りは不正解の選択肢で解答する。
     */
    private function createSessionWithAnswers(int $totalQuestions, int $correctCount, int $passingScore): MockExamSession
    {
        $mockExam = MockExam::factory()->published()->passingScore($passingScore)->create();
        $questions = collect();
        for ($i = 0; $i < $totalQuestions; $i++) {
            $questions->push(MockExamQuestion::factory()->forMockExam($mockExam)->withOptions(4, 0)->create(['order' => $i]));
        }

        $session = MockExamSession::factory()
            ->forMockExam($mockExam)
            ->inProgress()
            ->create([
                'generated_question_ids' => $questions->pluck('id')->all(),
                'total_questions' => $totalQuestions,
                'passing_score_snapshot' => $passingScore,
            ]);

        foreach ($questions as $index => $question) {
            $selected = $index < $correctCount
                ? $question->options->firstWhere('is_correct', true)
                : $question->options->firstWhere('is_correct', false);

            MockExamAnswer::factory()->create([
                'mock_exam_session_id' => $session->id,
                'mock_exam_question_id' => $question->id,
                'selected_option_id' => $selected->id,
                'selected_option_body' => $selected->body,
                'is_correct' => false,
                'answered_at' => now(),
            ]);
        }

        return $session;
    }
}
