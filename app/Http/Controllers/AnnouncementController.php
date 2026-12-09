<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\Announcement\AnnouncementNoRecipientsException;
use App\Http\Requests\Announcement\StoreRequest;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use App\UseCases\Announcement\IndexAction;
use App\UseCases\Announcement\ShowAction;
use App\UseCases\Announcement\StoreAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 管理者お知らせ(配信履歴の一覧 / 詳細、新規配信)の Controller(管理者のみ)。
 * 配信は不可逆のため、編集 / 削除 / 再配信のメソッドは持たない。
 */
class AnnouncementController extends Controller
{
    // 【解説】配信履歴の一覧(GET /admin/announcements)。
    public function index(IndexAction $action): View
    {
        $this->authorize('viewAny', Announcement::class);

        return view('announcement.management.index', [
            'announcements' => $action(),
        ]);
    }

    // 【解説】配信フォーム(GET /admin/announcements/create)。対象資格と対象受講生の選択肢を渡す。
    public function create(): View
    {
        $this->authorize('create', Announcement::class);

        return view('announcement.management.create', [
            // 【解説】下書き以外(公開中・アーカイブ)の資格。下書きには受講生がいないため出さない。
            'certifications' => Certification::query()
                ->where('status', '!=', CertificationStatus::Draft->value)
                ->orderBy('name')
                ->get(),
            // 【解説】受講中の受講生だけ。卒業・退会・招待中の人は通知の受信対象ではないため出さない。
            'students' => User::query()
                ->where('role', UserRole::Student->value)
                ->where('status', UserStatus::InProgress->value)
                ->orderBy('name')
                ->get(),
        ]);
    }

    // 【解説】配信(POST /admin/announcements)。権限と入力のチェックは StoreRequest で済んでいる。
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        try {
            $announcement = $action($request->user(), $request->validated());
        } catch (AnnouncementNoRecipientsException $e) {
            // 【解説】配信対象が 0 人のときは、既存の Handler(409 / 422 を「元の画面に戻す」)に任せず、ここで受け止める。
            // 【解説】Handler は入力値を引き継がないため、withInput() で入力したタイトル・本文を残してフォームに戻す。
            // 【解説】with('error', ...) のメッセージは、レイアウトの <x-flash> が右上のトーストとして表示する。
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.announcements.show', $announcement)
            ->with('success', "お知らせを {$announcement->dispatched_count} 件配信しました。");
    }

    // 【解説】配信の詳細(GET /admin/announcements/{announcement})。閲覧のみ。
    public function show(Announcement $announcement, ShowAction $action): View
    {
        $this->authorize('view', $announcement);

        return view('announcement.management.show', [
            'announcement' => $action($announcement),
        ]);
    }
}
