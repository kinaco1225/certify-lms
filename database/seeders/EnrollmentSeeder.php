<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CertificationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\TermType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certificate;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\EnrollmentNote;
use App\Models\EnrollmentStatusLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * 開発用 受講登録シーダー。
 *
 * **設計思想(Seeder 業界標準: 状態網羅 + 固定アカウント、派生・運用系)**:
 *
 * 1. **固定アカウント**(deterministic): 動作確認・スクショ撮影で安定して参照できる「決まったユーザー」の受講登録を生成する。
 *    - `student@certify-lms.test` を CertificationSeeder 投入の published 資格 4 件に learning で登録(ダッシュボードの合格可能性バンド safe / warning / danger / データ不足 を 1 画面で網羅するため)
 *    - 各受講登録に資格ごとに異なる個人目標を投入(達成済 / 未達成を必ず混在。基本情報は期日なし / 期日超過も含む。目標 CRUD・達成マーク UI の即時確認用)
 *    - 担当コーチ(coach@ / coach2@)と admin@ が固定 student の Enrollment にコーチメモを残す(自分 / 他コーチのメモの出し分け・担当外拒否・管理者の越境操作の確認用)
 *
 * 2. **状態網羅 demo データ**(Factory + state + count): 一覧 / フィルタ / 状態遷移ボタン / 認可境界が各 status で動くことを実機確認する。
 *    - learning(基礎ターム)/ learning(実践ターム)/ passed / failed / learning(試験日未設定) の 5 パターンを demo student に循環配分
 *    - passed Enrollment には Certificate(`certificates`)を INSERT し、PDF 実体も生成(修了済み → PDF DL の実機確認用)
 *    - 担当 coach が割り当てられている資格 Enrollment にはコーチメモを 1-2 件散らす(coach 動線の即時確認用)
 *    - demo の受講登録にも個人目標を 1-2 件散らす(coach / admin / 他受講生からの閲覧の認可分岐確認用)
 *
 * 依存順序: `UserSeeder` → `CertificationSeeder`(担当 coach 割当含む)→ 本 Seeder。
 */
final class EnrollmentSeeder extends Seeder
{
    /**
     * 固定受講生の個人目標(資格名 => 目標の一覧)。資格ごとに違う目標を入れ、どの受講登録を開いても内容が重複しないようにする。
     * 1 件目(基本情報)は 達成済 / 未達成 / 期日なし / 期日超過 の 4 パターンを網羅する。
     */
    // 【解説】const の配列 = 変わらないデータの一覧。ここを書き換えるだけで投入する目標を変えられる。
    // 【解説】キーは資格名。days は「今日から何日後か」(マイナスは期日超過、null は期日なし)。
    private const FIXED_GOALS_BY_CERTIFICATION = [
        '基本情報技術者試験' => [
            ['title' => '第 1 章の教材を読み終える', 'description' => '最初の 1 週間で基礎用語を押さえる。', 'days' => -5, 'achieved' => true],
            ['title' => '過去問 3 年分を解く', 'description' => '間違えた問題はノートにまとめる。', 'days' => 14, 'achieved' => false],
            ['title' => '毎日 30 分学習する', 'description' => null, 'days' => null, 'achieved' => false],
            ['title' => '苦手分野の演習問題を 30 問解く', 'description' => '期日を過ぎてしまったので週末に取り組む。', 'days' => -2, 'achieved' => false],
        ],
        '応用情報技術者試験' => [
            ['title' => '午前問題の過去問を 1 回分解く', 'description' => '時間を計って本番と同じ条件で。', 'days' => -3, 'achieved' => true],
            ['title' => '午後問題の記述対策を始める', 'description' => '選択する分野を 3 つに絞る。', 'days' => 21, 'achieved' => false],
        ],
        'TOEIC L&R 800 点コース' => [
            ['title' => '公式問題集を 1 冊解く', 'description' => null, 'days' => -6, 'achieved' => true],
            ['title' => 'リスニング Part 3・4 を毎日 15 分', 'description' => '通勤時間を使う。', 'days' => 30, 'achieved' => false],
        ],
        '日商簿記 2 級' => [
            ['title' => '仕訳の基本問題を 100 問解く', 'description' => null, 'days' => -4, 'achieved' => true],
            ['title' => '工業簿記の模擬試験で 70 点以上', 'description' => '原価計算を重点的に復習する。', 'days' => 18, 'achieved' => false],
        ],
    ];

    /**
     * 資格名が上の一覧にない場合に使う目標(達成済 1 件 + 未達成 1 件)。
     */
    private const FIXED_GOALS_FALLBACK = [
        ['title' => '教材を一周する', 'description' => null, 'days' => -5, 'achieved' => true],
        ['title' => '模試で 70% 以上を取る', 'description' => null, 'days' => 21, 'achieved' => false],
    ];

    /**
     * コーチメモの本文(順番に使い回す)。
     */
    // 【解説】メモは担当コーチ / 管理者の業務記録。受講生には表示されない。
    private const NOTE_BODIES = [
        '最近 chat の応答が遅れている。次回面談で学習時間を確認する。',
        'Q&A で論点の理解に躓いていた。関連する演習問題を案内した。',
        '模試の正答率が上がってきている。この調子で継続するよう声かけ。',
        '次回面談で目標受験日の再設定を相談したい。',
        '教材の読了ペースが安定している。苦手分野の演習を増やす提案をする。',
    ];

    /**
     * 管理者が残すメモの本文。
     */
    private const ADMIN_NOTE_BODY = '【運営】受講状況を確認。担当コーチと連携してフォローを継続する。';

    /**
     * demo 受講生の個人目標(受講生ごとに順番に使い回す。1〜2 件で、内容も変化をつける)。
     */
    private const DEMO_GOAL_SETS = [
        [
            ['title' => '模試で 70% 以上を取る', 'description' => '本番 1 か月前までに。', 'days' => 30, 'achieved' => false],
            ['title' => '教材を一周する', 'description' => null, 'days' => -7, 'achieved' => true],
        ],
        [
            ['title' => '毎週 5 時間学習する', 'description' => null, 'days' => null, 'achieved' => false],
        ],
        [
            ['title' => '弱点分野を 3 つ克服する', 'description' => '演習問題の正答率で判断する。', 'days' => 20, 'achieved' => false],
            ['title' => '演習問題を 100 問解く', 'description' => null, 'days' => -3, 'achieved' => true],
        ],
        [
            ['title' => '試験の申し込みを済ませる', 'description' => null, 'days' => 10, 'achieved' => false],
        ],
    ];

    public function run(): void
    {
        $publishedCertifications = Certification::query()
            ->where('status', CertificationStatus::Published->value)
            ->orderBy('created_at')
            ->get();

        if ($publishedCertifications->isEmpty()) {
            $this->command?->warn('EnrollmentSeeder: 公開済資格がありません。先に CertificationSeeder を実行してください。');

            return;
        }

        $fixedStudent = User::query()->where('email', 'student@certify-lms.test')->first();
        // UserSeeder で投入される in_progress 受講生 demo の件数(8 件)に合わせて取得。
        // 固定 student と面談残数 0 の固定 student は別ハンドリングするので whereNotIn で除外し、残り 8 件を循環パターンに割当てる。
        $demoStudents = User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value)
            ->whereNotIn('email', ['student@certify-lms.test', 'student-noquota@certify-lms.test'])
            ->limit(8)
            ->get();

        if ($fixedStudent === null && $demoStudents->isEmpty()) {
            $this->command?->warn('EnrollmentSeeder: 受講生が存在しません。先に UserSeeder を実行してください。');

            return;
        }

        $admin = User::query()->where('role', UserRole::Admin->value)->orderBy('created_at')->first();

        if ($fixedStudent !== null) {
            $this->enrollFixedStudent($fixedStudent, $publishedCertifications, $admin);
        }

        $this->enrollDemoStudents($demoStudents, $publishedCertifications, $admin);
        $this->enrollNoQuotaStudent($publishedCertifications);
    }

    /**
     * 面談残数 0 の受講生を公開資格 1 件に learning で登録する。
     *
     * 面談予約画面は学習中の受講登録を前提とするため、残数 0 での予約拒否を実機確認できるよう
     * 受講登録を 1 件用意する(面談回数の消化は MentoringSeeder が行う)。
     *
     * @param Collection<int, Certification> $publishedCerts
     */
    private function enrollNoQuotaStudent($publishedCerts): void
    {
        $student = User::query()->where('email', 'student-noquota@certify-lms.test')->first();
        $certification = $publishedCerts->first();

        if ($student === null || $certification === null) {
            return;
        }

        $enrollment = Enrollment::firstOrCreate(
            [
                'user_id' => $student->id,
                'certification_id' => $certification->id,
            ],
            [
                'status' => EnrollmentStatus::Learning->value,
                'current_term' => TermType::BasicLearning->value,
                'exam_date' => now()->addMonths(2)->toDateString(),
                'passed_at' => null,
            ],
        );

        EnrollmentStatusLog::firstOrCreate(
            ['enrollment_id' => $enrollment->id, 'to_status' => EnrollmentStatus::Learning->value],
            [
                'from_status' => null,
                'changed_by_user_id' => $student->id,
                'changed_at' => now()->subDays(20),
                'changed_reason' => '新規登録',
            ],
        );
    }

    /**
     * 固定 student に published 資格 4 件を learning で登録し、1 件目に個人目標 + 各件にコーチメモを添える。
     *
     * 4 件にするのは、ダッシュボードの合格可能性バンド(safe / warning / danger / データ不足)を 1 画面で
     * 網羅させるため(各 Enrollment の模試スコアは MockExamSeeder が帯ごとに作り分ける)。
     *
     * @param Collection<int, Certification> $publishedCerts
     */
    private function enrollFixedStudent(User $student, $publishedCerts, ?User $admin): void
    {
        $targets = $publishedCerts->take(4);

        foreach ($targets as $index => $certification) {
            $enrollment = Enrollment::firstOrCreate(
                [
                    'user_id' => $student->id,
                    'certification_id' => $certification->id,
                ],
                [
                    'status' => EnrollmentStatus::Learning->value,
                    'current_term' => TermType::BasicLearning->value,
                    'exam_date' => now()->addMonths(2 + $index)->toDateString(),
                    'passed_at' => null,
                ],
            );

            EnrollmentStatusLog::firstOrCreate(
                ['enrollment_id' => $enrollment->id, 'to_status' => EnrollmentStatus::Learning->value],
                [
                    'from_status' => null,
                    'changed_by_user_id' => $student->id,
                    'changed_at' => now()->subDays(30 - $index * 10),
                    'changed_reason' => '新規登録',
                ],
            );

            // 【解説】資格名に対応する目標を入れる。一覧にない資格なら FIXED_GOALS_FALLBACK を使う(?? は「なければ右側」)。
            $this->seedGoals(
                $enrollment,
                self::FIXED_GOALS_BY_CERTIFICATION[$certification->name] ?? self::FIXED_GOALS_FALLBACK,
            );

            // 【解説】担当コーチ全員が 1 件ずつメモを残し(TOEIC は coach@ と coach2@ の両方)、1 件目の受講登録には管理者のメモも入れる。
            $this->seedNotes($enrollment, coachNotes: 2, admin: $index === 0 ? $admin : null);
        }
    }

    /**
     * demo 受講生に対し各 status を網羅した受講登録を投入する(admin の status フィルタ・状態遷移ボタンの実機確認用)。
     *
     * @param Collection<int, User> $demoStudents
     * @param Collection<int, Certification> $publishedCerts
     */
    private function enrollDemoStudents($demoStudents, $publishedCerts, ?User $admin): void
    {
        $patterns = [
            ['state' => 'learning', 'examDays' => 60],
            ['state' => 'learning', 'examDays' => 14, 'mockPractice' => true],
            ['state' => 'passed', 'examDays' => -10],
            ['state' => 'failed', 'examDays' => -3],
            ['state' => 'learning', 'examDays' => null],
        ];

        foreach ($demoStudents as $i => $student) {
            $pattern = $patterns[$i % count($patterns)];
            $certification = $publishedCerts->get($i % $publishedCerts->count());
            if ($certification === null) {
                continue;
            }

            $factory = Enrollment::factory()->for($student)->for($certification);
            $factory = match ($pattern['state']) {
                'learning' => $factory->learning(),
                'passed' => $factory->passed(),
                'failed' => $factory->failed(),
            };
            if (! empty($pattern['mockPractice'])) {
                $factory = $factory->mockPractice();
            }
            if ($pattern['examDays'] === null) {
                $factory = $factory->withoutExamDate();
            }

            $passedAt = $pattern['state'] === 'passed' ? now()->subDays(7) : null;

            $enrollment = $factory->create([
                'exam_date' => $pattern['examDays'] === null
                    ? null
                    : now()->addDays($pattern['examDays'])->toDateString(),
                'passed_at' => $passedAt,
            ]);

            $this->seedStatusLogs($enrollment, $pattern['state'], $student);

            if ($pattern['state'] === 'passed') {
                $this->issueCertificate($enrollment, $passedAt);
            }

            // 【解説】demo 受講生にも 1〜2 件ずつ目標を散らす。% (割った余り)で 4 種類のセットを順番に使い回す。
            $this->seedGoals($enrollment, self::DEMO_GOAL_SETS[$i % count(self::DEMO_GOAL_SETS)]);

            // 【解説】demo の受講登録にも、担当コーチのメモを散らす(偶数番目は 1 人目のコーチだけ、奇数番目は担当コーチ全員)。
            $this->seedNotes($enrollment, coachNotes: $i % 2 === 0 ? 1 : 2);
        }
    }

    /**
     * 受講登録にコーチメモを投入する。担当コーチが書いた形にする(担当外のコーチは書かない)。
     * すでにメモがある受講登録には追加しない(Seeder の再実行で重複させないため)。
     *
     * @param int $coachNotes 1 = 担当コーチの 1 人目だけ、2 以上 = 担当コーチ全員が 1 件ずつ
     * @param ?User $admin 指定すると管理者のメモも 1 件追加する
     */
    private function seedNotes(Enrollment $enrollment, int $coachNotes, ?User $admin = null): void
    {
        if ($enrollment->notes()->exists()) {
            return;
        }

        // 【解説】資格の担当コーチ(担当を外れた人は含まない)を取り出す。
        $coaches = $enrollment->certification()->first()?->coaches()->orderBy('email')->get() ?? collect();
        $authors = $coachNotes === 1 ? $coaches->take(1) : $coaches;

        // 【解説】values() で番号を振り直し、本文を順番に使う。時刻も少しずつずらして、一覧が時系列に並ぶようにする。
        foreach ($authors->values() as $n => $coach) {
            EnrollmentNote::factory()->for($enrollment)->by($coach)->create([
                'body' => self::NOTE_BODIES[($n + crc32($enrollment->id)) % count(self::NOTE_BODIES)],
                'created_at' => now()->subDays(3 + $n),
                'updated_at' => now()->subDays(3 + $n),
            ]);
        }

        if ($admin !== null) {
            EnrollmentNote::factory()->for($enrollment)->by($admin)->create([
                'body' => self::ADMIN_NOTE_BODY,
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ]);
        }
    }

    /**
     * 受講登録に個人目標を投入する。すでに目標がある受講登録には追加しない(Seeder の再実行で重複させないため)。
     *
     * @param array<int, array{title: string, description: ?string, days: ?int, achieved: bool}> $patterns
     */
    private function seedGoals(Enrollment $enrollment, array $patterns): void
    {
        // 【解説】exists() = 1 件でもあれば true。すでに目標があれば何もしない。
        if ($enrollment->goals()->exists()) {
            return;
        }

        foreach ($patterns as $pattern) {
            EnrollmentGoal::factory()->for($enrollment)->create([
                'title' => $pattern['title'],
                'description' => $pattern['description'],
                // 【解説】days は「今日から何日後か」。マイナスなら期日を過ぎた目標、null なら期日なし。
                'target_date' => $pattern['days'] === null ? null : now()->addDays($pattern['days'])->toDateString(),
                'achieved_at' => $pattern['achieved'] ? now()->subDays(2) : null,
            ]);
        }
    }

    private function seedStatusLogs(Enrollment $enrollment, string $finalState, User $student): void
    {
        EnrollmentStatusLog::factory()->for($enrollment)->create([
            'from_status' => null,
            'to_status' => EnrollmentStatus::Learning->value,
            'changed_by_user_id' => $student->id,
            'changed_at' => $enrollment->created_at,
            'changed_reason' => '新規登録',
        ]);

        if ($finalState === 'passed') {
            EnrollmentStatusLog::factory()->for($enrollment)->create([
                'from_status' => EnrollmentStatus::Learning->value,
                'to_status' => EnrollmentStatus::Passed->value,
                'changed_by_user_id' => $student->id,
                'changed_at' => $enrollment->passed_at ?? now(),
                'changed_reason' => '受講生による修了証受領',
            ]);
        }

        if ($finalState === 'failed') {
            EnrollmentStatusLog::factory()->for($enrollment)->create([
                'from_status' => EnrollmentStatus::Learning->value,
                'to_status' => EnrollmentStatus::Failed->value,
                'changed_by_user_id' => null,
                'changed_at' => now()->subDay(),
                'changed_reason' => '試験日超過による自動失敗',
            ]);
        }
    }

    /**
     * passed Enrollment に対し、修了証(`certificates`)行を INSERT し PDF 実体も生成する。
     *
     * 受講生 enrollments.show の「修了済み → PDF DL リンク」と修了証 DL の実機確認用。
     */
    private function issueCertificate(Enrollment $enrollment, ?Carbon $passedAt): void
    {
        if (Certificate::query()->where('enrollment_id', $enrollment->id)->exists()) {
            return;
        }

        $certificate = Certificate::factory()
            ->forEnrollment($enrollment)
            ->create([
                'issued_at' => $passedAt ?? now(),
            ]);
    }
}
