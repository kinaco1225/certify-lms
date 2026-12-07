<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * 開発用 アイコン画像シーダー。GD で簡単な PNG 画像を生成し、一部のユーザーの avatar_url に設定する。
 *
 * - アイコンあり: student@ / coach@ / student-graduated@ / デモ受講生(受講中)の先頭 3 名
 * - アイコンなし: admin@ / coach2@ / その他(氏名のイニシャル表示を確認する)
 *
 * 画像は public ディスクの avatars/seed-{ユーザーID}.png に保存する(再実行時は上書き)。
 * 依存: UserSeeder(DatabaseSeeder で UserSeeder より後に呼ぶ)。
 */
class AvatarSeeder extends Seeder
{
    // 【解説】画像の背景色の候補([R, G, B])。ユーザーごとに順番に使う。
    private const COLORS = [
        [59, 130, 246],
        [16, 185, 129],
        [245, 158, 11],
        [239, 68, 68],
        [139, 92, 246],
        [236, 72, 153],
    ];

    private const SIZE = 256;

    public function run(): void
    {
        // 【解説】GD(PHP の画像処理機能)が使えない環境では、画像を作らずに終える(Seeder 全体は止めない)。
        if (! function_exists('imagecreatetruecolor')) {
            $this->command?->warn('AvatarSeeder: GD 拡張がないため、アイコン画像の投入をスキップしました。');

            return;
        }

        $fixed = User::query()
            ->whereIn('email', ['student@certify-lms.test', 'coach@certify-lms.test', 'student-graduated@certify-lms.test'])
            ->get();

        $demo = User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value)
            ->where('email', 'not like', '%@certify-lms.test')
            ->orderBy('created_at')
            ->limit(3)
            ->get();

        // 【解説】concat = 2 つのコレクションをつなげる。values() で番号を 0, 1, 2... に振り直す。
        foreach ($fixed->concat($demo)->values() as $index => $user) {
            $path = "avatars/seed-{$user->id}.png";

            // 【解説】Storage::disk('public')->put(パス, 中身) = storage/app/public にファイルを保存する。
            Storage::disk('public')->put($path, $this->makePng(self::COLORS[$index % count(self::COLORS)]));

            // 【解説】url() でブラウザから見える URL にして保存する(アップロードしたときと同じ形)。
            $user->update(['avatar_url' => Storage::disk('public')->url($path)]);
        }
    }

    /**
     * 背景色 + 白い円 + 背景色の小さな円 の簡単なアイコン画像(PNG)を作り、バイナリ文字列で返す。
     *
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private function makePng(array $rgb): string
    {
        // 【解説】imagecreatetruecolor(幅, 高さ) = 新しい画像を作る。
        $image = imagecreatetruecolor(self::SIZE, self::SIZE);

        // 【解説】imagecolorallocate = 画像で使う色を作る。[...$rgb] は配列の中身を引数に展開する書き方。
        $background = imagecolorallocate($image, ...$rgb);
        $white = imagecolorallocate($image, 255, 255, 255);

        // 【解説】背景を塗りつぶし、中央に白い大きな円、その中に背景色の小さな円を描く(人の頭のようなシンプルな模様)。
        imagefilledrectangle($image, 0, 0, self::SIZE, self::SIZE, $background);
        imagefilledellipse($image, self::SIZE / 2, self::SIZE / 2, 180, 180, $white);
        imagefilledellipse($image, self::SIZE / 2, (int) (self::SIZE * 0.42), 70, 70, $background);
        imagefilledellipse($image, self::SIZE / 2, (int) (self::SIZE * 0.72), 120, 70, $background);

        // 【解説】ob_start() 〜 ob_get_clean() = 画面に出力する代わりに、出力された内容(PNG のデータ)を文字列として受け取る。
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        imagedestroy($image);

        return $png;
    }
}
