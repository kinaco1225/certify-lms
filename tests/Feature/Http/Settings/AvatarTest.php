<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Models\User;
use App\UseCases\UserPreference\UpdateAvatarAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * `POST / DELETE /settings/avatar`: アイコン画像のアップロード(差し替え)と削除。形式・サイズの制限。
 */
class AvatarTest extends TestCase
{
    use RefreshDatabase;

    // 【解説】Storage::fake('public') = 本物の storage フォルダではなく、テスト用の仮のフォルダに保存する(テスト後に消える)。
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_upload_avatar(): void
    {
        $user = User::factory()->coach()->inProgress()->create(['avatar_url' => null]);

        // 【解説】UploadedFile::fake()->image(名前, 幅, 高さ) = テスト用の画像ファイルを作る。
        $this->actingAs($user)
            ->post(route('settings.avatar.store'), ['avatar' => UploadedFile::fake()->image('me.png', 200, 200)])
            ->assertRedirect(route('settings.profile.edit'))
            ->assertSessionHas('success', 'アイコン画像を更新しました。');

        $url = $user->fresh()->avatar_url;
        $this->assertNotNull($url);
        // 【解説】avatars/ に保存され、その URL が avatar_url に入っている。
        $path = $this->pathFromUrl($url);
        $this->assertStringStartsWith('avatars/', $path);
        Storage::disk('public')->assertExists($path);

        // 【解説】設定画面のアイコン部分に、その画像が表示される。
        $this->actingAs($user)->get(route('settings.profile.edit'))->assertSee($url);
    }

    public function test_replacing_avatar_deletes_old_file(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $this->actingAs($user)->post(route('settings.avatar.store'), ['avatar' => UploadedFile::fake()->image('old.jpg')]);
        $oldPath = $this->pathFromUrl($user->fresh()->avatar_url);

        $this->actingAs($user)->post(route('settings.avatar.store'), ['avatar' => UploadedFile::fake()->image('new.webp')]);
        $newPath = $this->pathFromUrl($user->fresh()->avatar_url);

        // 【解説】新しい画像に差し替わり、古い画像ファイルは消えている。
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_delete_avatar_returns_to_initial_display(): void
    {
        $user = User::factory()->admin()->inProgress()->create(['name' => '管理者']);
        $this->actingAs($user)->post(route('settings.avatar.store'), ['avatar' => UploadedFile::fake()->image('me.png')]);
        $path = $this->pathFromUrl($user->fresh()->avatar_url);

        $this->actingAs($user)
            ->delete(route('settings.avatar.destroy'))
            ->assertRedirect(route('settings.profile.edit'))
            ->assertSessionHas('success', 'アイコン画像を削除しました。');

        $this->assertNull($user->fresh()->avatar_url);
        Storage::disk('public')->assertMissing($path);
        // 【解説】画像がないので「画像を削除する」ボタンは出ず、氏名のイニシャル表示に戻る。
        $this->actingAs($user)->get(route('settings.profile.edit'))
            ->assertDontSee('画像を削除する')
            ->assertSee('管理者 のアバター');
    }

    public function test_external_avatar_url_is_not_deleted_from_disk(): void
    {
        // 【解説】avatars/ 以外を指す URL のときは、ディスク上のファイルを消そうとしない(安全のため)。
        Storage::disk('public')->put('important.txt', 'keep');
        $user = User::factory()->student()->inProgress()->create(['avatar_url' => Storage::disk('public')->url('important.txt')]);

        $this->actingAs($user)->delete(route('settings.avatar.destroy'))->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->avatar_url);
        Storage::disk('public')->assertExists('important.txt');
    }

    public function test_validation(): void
    {
        $user = User::factory()->student()->graduated()->create(['avatar_url' => null]);

        $cases = [
            [[], 'アップロードする画像を選択してください。'],
            // 【解説】画像ではないファイル(PDF)。
            [['avatar' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], 'アイコン画像は画像ファイルを選択してください。'],
            // 【解説】画像だが許可していない形式(GIF)。
            [['avatar' => UploadedFile::fake()->image('anim.gif')], 'アイコン画像は PNG / JPG / WebP のいずれかを選択してください。'],
            // 【解説】2MB(2048KB)を超える画像。create(名前, KB) でサイズを指定できる。
            [['avatar' => UploadedFile::fake()->create('big.png', 2049, 'image/png')], 'アイコン画像は2MB以内のファイルを選択してください。'],
        ];

        foreach ($cases as [$payload, $message]) {
            $this->actingAs($user)
                ->from(route('settings.profile.edit'))
                ->post(route('settings.avatar.store'), $payload)
                ->assertRedirect(route('settings.profile.edit'))
                ->assertSessionHasErrors(['avatar' => $message]);
        }

        $this->assertNull($user->fresh()->avatar_url);
    }

    public function test_storage_failure_does_not_save_broken_url(): void
    {
        $user = User::factory()->student()->inProgress()->create(['avatar_url' => 'https://example.com/old.png']);

        // 【解説】Mockery::mock = 本物の代わりに動く「にせもの(モック)」を作る。
        // 【解説】ここでは store() が false を返す(= 保存に失敗した)アップロードファイルを用意する。
        $file = \Mockery::mock(UploadedFile::class);
        $file->shouldReceive('store')->once()->andReturn(false);

        try {
            app(UpdateAvatarAction::class)($user, $file);
            $this->fail('例外が投げられるべき');
        } catch (\RuntimeException $e) {
            $this->assertSame('アイコン画像を保存できませんでした。', $e->getMessage());
        }

        // 【解説】壊れた URL(ファイル名なし)は保存されず、元のアイコンのまま。
        $this->assertSame('https://example.com/old.png', $user->fresh()->avatar_url);
    }

    public function test_exactly_2mb_is_accepted(): void
    {
        $user = User::factory()->student()->inProgress()->create();

        $this->actingAs($user)
            ->post(route('settings.avatar.store'), ['avatar' => UploadedFile::fake()->image('ok.png')->size(2048)])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($user->fresh()->avatar_url);
    }

    // 【解説】avatar_url(公開 URL)から、ディスク上のパス(avatars/xxx.png)を取り出す補助メソッド。
    private function pathFromUrl(string $url): string
    {
        return str_replace(Storage::disk('public')->url(''), '', $url);
    }
}
