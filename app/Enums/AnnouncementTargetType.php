<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 管理者お知らせの配信対象タイプ。全受講生 / 資格指定 / ユーザー指定 の 3 種類。
 */
// 【解説】backed enum = 各ケースに DB へ保存する文字列('all_students' など)を持たせた Enum。
enum AnnouncementTargetType: string
{
    case AllStudents = 'all_students';
    case Certification = 'certification';
    case User = 'user';

    // 【解説】画面に出す日本語の名前(配信フォームのラジオボタン、履歴のバッジ)。
    public function label(): string
    {
        return match ($this) {
            self::AllStudents => '全受講生',
            self::Certification => '資格指定',
            self::User => 'ユーザー指定',
        };
    }
}
