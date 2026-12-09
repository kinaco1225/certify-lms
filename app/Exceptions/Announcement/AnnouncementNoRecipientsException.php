<?php

declare(strict_types=1);

namespace App\Exceptions\Announcement;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * お知らせの配信対象(受講中の受講生)が 0 人のときの例外(HTTP 422)。配信せず、履歴も残さない。
 * AnnouncementController@store で受け止め、入力内容を残したまま配信フォームに戻してフラッシュメッセージを出す。
 */
// 【解説】422 = 「リクエストの形は正しいが、内容的に処理できない」を表すステータス。
final class AnnouncementNoRecipientsException extends UnprocessableEntityHttpException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('配信対象の受講生がいません。', $previous);
    }
}
