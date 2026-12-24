<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CertificationCategory\StoreRequest;
use App\Http\Requests\CertificationCategory\UpdateRequest;
use App\Models\CertificationCategory;
use App\UseCases\CertificationCategory\DestroyAction;
use App\UseCases\CertificationCategory\IndexAction;
use App\UseCases\CertificationCategory\StoreAction;
use App\UseCases\CertificationCategory\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * admin 用の資格分類マスタ管理画面 Controller。モーダル UI からの CRUD を提供する。
 */
class CertificationCategoryController extends Controller
{
    public function index(IndexAction $action): View
    {
        $this->authorize('viewAny', CertificationCategory::class);

        return view('certification-category.management.index', [
            'categories' => $action(),
        ]);
    }

    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $action($request->validated());

        return redirect()
            ->route('admin.certification-categories.index')
            ->with('success', '分類を追加しました。');
    }

    public function update(CertificationCategory $category, UpdateRequest $request, UpdateAction $action): RedirectResponse
    {
        $action($category, $request->validated());

        return redirect()
            ->route('admin.certification-categories.index')
            ->with('success', '分類を更新しました。');
    }

    public function destroy(CertificationCategory $category, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $category);

        $action($category);

        // 【解説】削除が成功したことを伝えるフラッシュメッセージを付けてリダイレクトする。
        //   ->with('success', ...) は「次の 1 回の画面表示だけ」セッションに値を残す仕組みで、
        //   レイアウト側がこの 'success' を読んで画面上部にメッセージを表示する。
        //   追加(store)・更新(update)には付いていたが、削除だけ付いておらず何も表示されなかった(B-B-07)。
        return redirect()
            ->route('admin.certification-categories.index')
            ->with('success', '分類を削除しました。');
    }
}
