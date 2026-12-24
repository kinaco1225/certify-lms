<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\Part;
use App\Models\Section;
use App\UseCases\Learning\IndexAction;
use App\UseCases\Learning\ShowChapterAction;
use App\UseCases\Learning\ShowEnrollmentAction;
use App\UseCases\Learning\ShowPartAction;
use App\UseCases\Learning\ShowSectionAction;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 受講生向け教材ブラウジング Controller。
 * /learning(empty-state)→/learning/enrollments/{enrollment}→/learning/parts/{part}→
 * /learning/chapters/{chapter}→/learning/sections/{section} の 5 階層動線を提供する。
 *
 * Section 閲覧時の LearningSession 自動開始は StartLearningSession ミドルウェアが、
 * AI 相談ウィジェット向けの Section 文脈 (pageMeta) は SectionPageMetaComposer が担う。
 */
class BrowseController extends Controller
{
    public function index(IndexAction $action): View
    {
        return view('learning.index', $action(auth()->user()));
    }

    public function showEnrollment(Enrollment $enrollment, Request $request, ShowEnrollmentAction $action): View
    {
        $this->authorize('view', $enrollment);

        $tab = $request->query('tab') === 'quizzes' ? 'quizzes' : 'contents';

        return view('learning.enrollments.show', $action($enrollment, $tab));
    }

    public function showPart(Part $part, ShowPartAction $action): View
    {
        // 【解説】受講生がこの Part の資格に受講登録しているか(受講中 / 合格)を PartViewPolicy で判定する。
        //   'learning.part.view' は AuthServiceProvider で Gate::define した名前。NG なら 403 で止まる。
        //   以前はこの判定を呼んでおらず、URL を直接開けば未登録資格の教材も見えていた(B-B-09)。
        //   教材を取得する Action より前に置き、未登録なら教材の中身に触れる前に止める。
        $this->authorize('learning.part.view', $part);

        return view('learning.parts.show', $action($part, auth()->user()));
    }

    public function showChapter(Chapter $chapter, ShowChapterAction $action): View
    {
        // 【解説】showPart と同じく、ChapterViewPolicy で受講登録を確認する(B-B-09)。
        $this->authorize('learning.chapter.view', $chapter);

        return view('learning.chapters.show', $action($chapter, auth()->user()));
    }

    public function showSection(Section $section, ShowSectionAction $action): View
    {
        // 【解説】showPart と同じく、SectionViewPolicy で受講登録を確認する(B-B-09)。
        $this->authorize('learning.section.view', $section);

        return view('learning.sections.show', $action($section, auth()->user()));
    }
}
