<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 受講登録(Enrollment)配下の個人目標。受講生本人が自由入力で CRUD し、達成日時 1 つで達成 / 未達成を管理する。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_goals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // 【解説】どの受講登録の目標か。cascadeOnDelete = 受講登録の行が DB から消えたら、目標も一緒に消える。
            // 【解説】(受講登録はソフトデリートなので、ふだんの受講解除では Enrollment\DestroyAction が目標を消す)
            $table->foreignUlid('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            // 【解説】画面の maxlength="100" に合わせる。
            $table->string('title', 100);
            $table->text('description')->nullable();
            // 【解説】date = 日付だけ(時刻なし)。目標期日は任意なので nullable。
            $table->date('target_date')->nullable();
            // 【解説】達成した日時。null なら未達成。達成 / 解除の履歴は持たず、この 1 カラムだけで状態を表す。
            $table->timestamp('achieved_at')->nullable();
            $table->timestamps();

            // 【解説】受講登録ごとの一覧を、達成状況で並べて取り出すときに使う索引。
            $table->index(['enrollment_id', 'achieved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_goals');
    }
};
