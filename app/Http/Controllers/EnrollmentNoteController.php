<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\EnrollmentNote\StoreRequest;
use App\Http\Requests\EnrollmentNote\UpdateRequest;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\UseCases\EnrollmentNote\DestroyAction;
use App\UseCases\EnrollmentNote\StoreAction;
use App\UseCases\EnrollmentNote\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * コーチメモの操作 Controller(担当コーチ / 管理者)。一覧と追加フォームは受講登録詳細画面にあるため、操作後はそこへ戻す。
 */
class EnrollmentNoteController extends Controller
{
    // 【解説】追加(POST /enrollments/{enrollment}/notes)。権限チェックは StoreRequest の authorize() で済んでいる。
    public function store(Enrollment $enrollment, StoreRequest $request, StoreAction $action): RedirectResponse
    {
        // 【解説】書いた人として、ログイン中のユーザー($request->user())を渡す。
        $action($enrollment, $request->user(), $request->validated());

        return $this->backToEnrollment($enrollment->id, 'メモを追加しました。');
    }

    // 【解説】編集ページ(GET /enrollment-notes/{note}/edit)。引数名 $note と URL の {note} が一致しているので自動で取り出される。
    public function edit(EnrollmentNote $note): View
    {
        $this->authorize('update', $note);

        return view('enrollment-note.edit', [
            'note' => $note,
        ]);
    }

    // 【解説】更新(PATCH /enrollment-notes/{note})。
    public function update(EnrollmentNote $note, UpdateRequest $request, UpdateAction $action): RedirectResponse
    {
        $action($note, $request->validated());

        return $this->backToEnrollment($note->enrollment_id, 'メモを更新しました。');
    }

    // 【解説】削除(DELETE /enrollment-notes/{note})。
    public function destroy(EnrollmentNote $note, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $note);

        // 【解説】削除する前に、戻り先の受講登録の ID を取っておく。
        $enrollmentId = $note->enrollment_id;
        $action($note);

        return $this->backToEnrollment($enrollmentId, 'メモを削除しました。');
    }

    // 【解説】「受講登録の詳細画面に戻ってメッセージを出す」処理を 1 つにまとめた。
    private function backToEnrollment(string $enrollmentId, string $message): RedirectResponse
    {
        return redirect()
            ->route('enrollments.show', $enrollmentId)
            ->with('success', $message);
    }
}
