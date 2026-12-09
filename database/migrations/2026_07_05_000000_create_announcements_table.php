<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 管理者お知らせの配信履歴。配信は不可逆(再配信 / 編集 / 取消なし)で、1 行 = 1 回の配信実績。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // 【解説】画面の maxlength="200" に合わせる。
            $table->string('title', 200);
            $table->text('body');
            // 【解説】配信対象タイプ(AnnouncementTargetType の値: all_students / certification / user)。
            $table->string('target_type', 30);
            // 【解説】資格指定 / ユーザー指定のときだけ入る。nullOnDelete = 資格やユーザーの行が消えても、配信履歴は残す。
            $table->foreignUlid('target_certification_id')->nullable()->constrained('certifications')->nullOnDelete();
            $table->foreignUlid('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            // 【解説】実際に通知を送った人数(受講中の受講生に絞り込んだ後の人数)。
            $table->unsignedInteger('dispatched_count')->default(0);
            $table->timestamp('dispatched_at')->nullable();
            // 【解説】配信した管理者。ユーザーの行が消えても履歴は残す(画面では「—」と表示)。
            $table->foreignUlid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // 【解説】配信履歴を新しい順に並べるときに使う索引。
            $table->index('dispatched_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
