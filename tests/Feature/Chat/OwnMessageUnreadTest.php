<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Models\ChatMember;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\ChatUnreadCountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-B-14: チャットの未読件数に、自分が送ったメッセージを数えないことを検証する。
 *
 * 【解説】チケットの再現手順と同じ状態を作る。
 *   「自分の最終既読時刻(last_read_at)より後に、自分の発言だけがある」ルームを用意し、
 *   未読件数の 3 つの数え方(1 ルーム / ルームごと / 未読ルーム数)すべてで 0 になることを確認する。
 *   画面操作ではこの状態を作れない(送信時・閲覧時に last_read_at が更新される)ため、テストでは直接データを作っている。
 */
class OwnMessageUnreadTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $coach;

    private ChatUnreadCountService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->inProgress()->create();
        $this->coach = User::factory()->coach()->inProgress()->create();
        $this->service = app(ChatUnreadCountService::class);
    }

    public function test_room_with_only_own_messages_after_last_read_has_zero_unread(): void
    {
        $room = $this->roomWithLastRead(now()->subHour());
        $this->message($room, $this->student, now()->subMinutes(30));
        $this->message($room, $this->student, now()->subMinutes(10));

        $this->assertSame(0, $this->service->messageCountInRoom($room, $this->student));
        $this->assertSame([$room->id => 0], $this->service->messageCountsByRoomForUser([$room], $this->student));
        // 【解説】サイドバーのチャットバッジはこの値(未読があるルームの数)をそのまま表示する
        $this->assertSame(0, $this->service->roomCountForUser($this->student));
    }

    public function test_only_messages_from_others_are_counted_when_mixed(): void
    {
        $room = $this->roomWithLastRead(now()->subHour());
        $this->message($room, $this->coach, now()->subMinutes(40));
        $this->message($room, $this->student, now()->subMinutes(30));
        $this->message($room, $this->coach, now()->subMinutes(20));
        $this->message($room, $this->student, now()->subMinutes(10));

        // 【解説】自分の 2 件は除き、相手(コーチ)の 2 件だけが未読
        $this->assertSame(2, $this->service->messageCountInRoom($room, $this->student));
        $this->assertSame([$room->id => 2], $this->service->messageCountsByRoomForUser([$room], $this->student));
        $this->assertSame(1, $this->service->roomCountForUser($this->student));
    }

    public function test_chat_room_list_badge_does_not_count_own_messages(): void
    {
        // 【解説】チケットの手順「別のルームを開いた状態で、ルーム一覧の当該ルームの件数を確認する」を画面で再現する
        $ownOnlyRoom = $this->roomWithLastRead(now()->subHour());
        $this->message($ownOnlyRoom, $this->student, now()->subMinutes(10));

        $openedRoom = $this->roomWithLastRead(now());

        $response = $this->actingAs($this->student)->get(route('chat.show', $openedRoom));

        $response->assertOk();
        $response->assertViewHas('navRoomUnreadCounts', fn (array $counts) => ($counts[$ownOnlyRoom->id] ?? null) === 0);
    }

    /**
     * 受講生の受講登録に紐づくチャットルームを作り、受講生の最終既読時刻を設定する。
     */
    private function roomWithLastRead(\DateTimeInterface $lastReadAt): ChatRoom
    {
        $enrollment = Enrollment::factory()->for($this->student)->create();
        $room = ChatRoom::factory()->for($enrollment)->create();
        ChatMember::factory()->create([
            'chat_room_id' => $room->id,
            'user_id' => $this->student->id,
            'last_read_at' => $lastReadAt,
        ]);

        return $room;
    }

    private function message(ChatRoom $room, User $sender, \DateTimeInterface $at): void
    {
        ChatMessage::factory()->create([
            'chat_room_id' => $room->id,
            'sender_user_id' => $sender->id,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }
}
