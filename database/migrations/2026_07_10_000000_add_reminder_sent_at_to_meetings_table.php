<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 面談リマインダー(前日 / 1 時間前)の送信済み日時。二重配信防止のために使う(null = 未送信)。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            // 【解説】Schema::table = 既存のテーブルにカラムを追加する(Schema::create は新しいテーブルを作る)。
            // 【解説】after('completed_at') = completed_at の後ろに並べる(見やすさのため。動作には関係ない)。
            $table->dateTime('eve_reminder_sent_at')->nullable()->after('completed_at');
            $table->dateTime('one_hour_reminder_sent_at')->nullable()->after('eve_reminder_sent_at');
        });
    }

    public function down(): void
    {
        // 【解説】ロールバック(migrate:rollback)したときに、追加したカラムを削除して元に戻す。
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropColumn(['eve_reminder_sent_at', 'one_hour_reminder_sent_at']);
        });
    }
};
