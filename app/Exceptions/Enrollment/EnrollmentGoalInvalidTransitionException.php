<?php

declare(strict_types=1);

namespace App\Exceptions\Enrollment;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * 個人目標の達成マーク / 達成解除が、すでにその状態の目標に対して呼ばれた際の例外(HTTP 409)。
 * 別タブで先に操作した場合などに発生する(画面は状態に応じてボタンを出し分けている)。
 */
// 【解説】409 の例外は、app/Exceptions/Handler.php が「元の画面に戻して error メッセージを表示」に変換する。
final class EnrollmentGoalInvalidTransitionException extends ConflictHttpException
{
    public static function forMarkAchieved(): self
    {
        return new self('すでに達成済みの目標です。');
    }

    public static function forUnmarkAchieved(): self
    {
        return new self('未達成の目標です。');
    }

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, $previous);
    }
}
