<?php

declare(strict_types=1);

namespace App\UseCases\Chapter;

use App\Models\Chapter;

/**
 * Chapter 詳細取得ユースケース。親 Part / Certification と配下 Section を Eager Load する。
 */
final class ShowAction
{
    public function __invoke(Chapter $chapter): Chapter
    {
        return $chapter->load([
            'part.certification',
            // 【解説】B-B-02: Section 一覧に並べ替えの指定がなかった → ordered()(order の昇順)で読み込む。
            // 【解説】'sections' => fn ($q) => ... の形にすると、読み込むときの並び順を指定できる。
            'sections' => fn ($q) => $q->ordered(),
        ]);
    }
}
