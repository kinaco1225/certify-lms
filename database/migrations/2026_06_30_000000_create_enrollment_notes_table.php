<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 受講登録(Enrollment)配下のコーチメモ。担当コーチ / 管理者が日常観察を記録する業務記録で、受講生には一切見せない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_notes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // 【解説】どの受講登録のメモか。cascadeOnDelete = 受講登録の行が DB から消えたら、メモも一緒に消える。
            // 【解説】受講登録はふだんソフトデリート(行は残る)なので、その場合メモは残り、Policy で一覧から除外する。
            $table->foreignUlid('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            // 【解説】書いた人(コーチ / 管理者)。nullOnDelete = ユーザーの行が消えたら null にしてメモ自体は残す(画面では「不明」と表示)。
            $table->foreignUlid('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            // 【解説】本文。画面の maxlength="2000" に合わせて、長い文章も入る text 型にする。
            $table->text('body');
            $table->timestamps();

            // 【解説】受講登録ごとの一覧を新しい順に取り出すときに使う索引。
            $table->index(['enrollment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_notes');
    }
};
