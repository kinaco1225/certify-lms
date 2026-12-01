<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\EnrollmentGoal\StoreRequest;
use App\Http\Requests\EnrollmentGoal\UpdateRequest;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\UseCases\EnrollmentGoal\DestroyAction;
use App\UseCases\EnrollmentGoal\MarkAchievedAction;
use App\UseCases\EnrollmentGoal\StoreAction;
use App\UseCases\EnrollmentGoal\UnmarkAchievedAction;
use App\UseCases\EnrollmentGoal\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 個人目標の操作 Controller(受講中の受講生本人のみ)。
 * 一覧と追加フォームは受講登録詳細画面(enrollments.show)の中にあるため、操作後はそこへ戻す。編集のみ専用ページ。
 */
class EnrollmentGoalController extends Controller
{
    // 【解説】追加(POST /enrollments/{enrollment}/goals)。権限チェックは StoreRequest の authorize() で済んでいる。
    public function store(Enrollment $enrollment, StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $action($enrollment, $request->validated());

        return $this->backToEnrollment($enrollment->id, '目標を追加しました。');
    }

    // 【解説】編集ページ(GET /enrollment-goals/{goal}/edit)。引数名 $goal と URL の {goal} が一致しているので自動で取り出される。
    public function edit(EnrollmentGoal $goal): View
    {
        $this->authorize('update', $goal);

        return view('enrollment-goal.edit', [
            'goal' => $goal,
        ]);
    }

    // 【解説】更新(PATCH /enrollment-goals/{goal})。
    public function update(EnrollmentGoal $goal, UpdateRequest $request, UpdateAction $action): RedirectResponse
    {
        $action($goal, $request->validated());

        return $this->backToEnrollment($goal->enrollment_id, '目標を更新しました。');
    }

    // 【解説】削除(DELETE /enrollment-goals/{goal})。
    public function destroy(EnrollmentGoal $goal, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $goal);

        // 【解説】削除すると $goal から受講登録を辿れなくなるので、先に受講登録の ID を取っておく。
        $enrollmentId = $goal->enrollment_id;
        $action($goal);

        return $this->backToEnrollment($enrollmentId, '目標を削除しました。');
    }

    // 【解説】達成マーク(POST /enrollment-goals/{goal}/achieve)。すでに達成済みなら Action が 409 を投げる。
    public function markAchieved(EnrollmentGoal $goal, MarkAchievedAction $action): RedirectResponse
    {
        $this->authorize('markAchieved', $goal);

        $action($goal);

        return $this->backToEnrollment($goal->enrollment_id, '目標を達成済みにしました。');
    }

    // 【解説】達成解除(DELETE /enrollment-goals/{goal}/achieve)。未達成なら Action が 409 を投げる。
    public function unmarkAchieved(EnrollmentGoal $goal, UnmarkAchievedAction $action): RedirectResponse
    {
        $this->authorize('unmarkAchieved', $goal);

        $action($goal);

        return $this->backToEnrollment($goal->enrollment_id, '目標を未達成に戻しました。');
    }

    // 【解説】6 つのメソッドのうち 5 つで同じ「受講登録の詳細画面に戻ってメッセージを出す」処理を使うので、1 つにまとめた。
    private function backToEnrollment(string $enrollmentId, string $message): RedirectResponse
    {
        return redirect()
            ->route('enrollments.show', $enrollmentId)
            ->with('success', $message);
    }
}
