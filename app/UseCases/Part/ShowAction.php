<?php

declare(strict_types=1);

namespace App\UseCases\Part;

use App\Models\Part;

/**
 * Part 詳細取得ユースケース。Certification と Chapter を Eager Load する。
 */
final class ShowAction
{
    public function __invoke(Part $part): Part
    {
        return $part->load([
            'certification',
            // 【解説】B-B-02: Chapter 一覧に並べ替えの指定がなかった → ordered()(order の昇順)を追加。
            'chapters' => fn ($q) => $q->ordered()->withCount('sections'),
        ]);
    }
}
