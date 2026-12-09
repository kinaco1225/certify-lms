<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\AnnouncementTargetType;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\AnnouncementRecipientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AnnouncementRecipientService: 配信対象の 3 種類と、受講中の受講生だけに絞り込むこと。
 */
class AnnouncementRecipientServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_students_targets_only_in_progress_students(): void
    {
        $active = User::factory()->count(2)->student()->inProgress()->create();
        // 【解説】卒業・退会・招待中の受講生、コーチ、管理者は対象外。
        User::factory()->student()->graduated()->create();
        User::factory()->student()->withdrawn()->create();
        User::factory()->student()->invited()->create();
        User::factory()->coach()->inProgress()->create();
        User::factory()->admin()->inProgress()->create();

        $ids = app(AnnouncementRecipientService::class)->resolve(AnnouncementTargetType::AllStudents, null, null)->pluck('id');

        $this->assertEqualsCanonicalizing($active->pluck('id')->all(), $ids->all());
    }

    public function test_certification_targets_students_with_any_enrollment_status(): void
    {
        $certification = Certification::factory()->published()->create();
        // 【解説】案 A: 学習中・修了・不合格のどれでも、その資格の受講登録があれば対象。
        $learning = Enrollment::factory()->for(User::factory()->student()->inProgress())->for($certification)->learning()->create();
        $passed = Enrollment::factory()->for(User::factory()->student()->inProgress())->for($certification)->passed()->create();
        $failed = Enrollment::factory()->for(User::factory()->student()->inProgress())->for($certification)->failed()->create();
        // 【解説】削除された受講登録の受講生・ほかの資格の受講生・卒業した受講生は対象外。
        $deleted = Enrollment::factory()->for(User::factory()->student()->inProgress())->for($certification)->create();
        $deleted->delete();
        Enrollment::factory()->for(User::factory()->student()->inProgress())->create();
        Enrollment::factory()->for(User::factory()->student()->graduated())->for($certification)->create();

        $ids = app(AnnouncementRecipientService::class)->resolve(AnnouncementTargetType::Certification, $certification->id, null)->pluck('id');

        $this->assertEqualsCanonicalizing([$learning->user_id, $passed->user_id, $failed->user_id], $ids->all());
    }

    public function test_user_targets_only_in_progress_student(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $graduated = User::factory()->student()->graduated()->create();
        $service = app(AnnouncementRecipientService::class);

        $this->assertSame([$student->id], $service->resolve(AnnouncementTargetType::User, null, $student->id)->pluck('id')->all());
        // 【解説】卒業した受講生を指定しても、対象は 0 人。
        $this->assertCount(0, $service->resolve(AnnouncementTargetType::User, null, $graduated->id));
    }
}
