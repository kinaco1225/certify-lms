<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Certification;

use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * B-B-11: 資格マスタ一覧の状態フィルタで、指定した状態の資格だけが表示されることを検証する。
 *
 * 【解説】既存の IndexTest は「公開中」を選んだ場合だけを確認している。
 *   バグは「どれを選んでも下書きで絞り込まれる」ことだったので、
 *   公開中 / 下書き / アーカイブ の 3 つすべてと、指定なし(全件)を確認する。
 *   資格名は他の画面文言と重ならないよう、見分けやすい名前にしている。
 */
class StatusFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        Certification::factory()->published()->create(['name' => '状態テスト資格-公開']);
        Certification::factory()->draft()->create(['name' => '状態テスト資格-下書き']);
        Certification::factory()->archived()->create(['name' => '状態テスト資格-アーカイブ']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function statuses(): array
    {
        // [クエリの status 値, 表示されるべき資格名]
        return [
            '公開中' => ['published', '状態テスト資格-公開'],
            '下書き' => ['draft', '状態テスト資格-下書き'],
            'アーカイブ' => ['archived', '状態テスト資格-アーカイブ'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_status_filter_shows_only_selected_status(string $status, string $expectedName): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.certifications.index', ['status' => $status]));

        $response->assertOk();
        $response->assertSee($expectedName);

        // 【解説】選んだ状態以外の資格は表示されないこと
        foreach (self::statuses() as [$otherStatus, $otherName]) {
            if ($otherStatus !== $status) {
                $response->assertDontSee($otherName);
            }
        }
    }

    public function test_without_status_filter_shows_all_statuses(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.certifications.index'));

        $response->assertOk();
        $response->assertSee('状態テスト資格-公開');
        $response->assertSee('状態テスト資格-下書き');
        $response->assertSee('状態テスト資格-アーカイブ');
    }
}
