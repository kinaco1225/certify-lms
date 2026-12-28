<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Enrollment;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * B-B-15: コーチの受講登録管理一覧(enrollments.index)には、担当資格の受講生だけが表示されることを検証する。
 *
 * 【解説】画面に渡された一覧(enrollments)の中身を ID で確認する。
 *   assertViewHas('enrollments', fn ...) で、ビューに渡った値を関数で検証できる。
 *   担当資格 / 担当外の資格それぞれに受講登録を作り、コーチの一覧に担当分だけが入っていることを確かめる。
 */
class CoachEnrollmentScopeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $coach;

    private Enrollment $assignedEnrollment;

    private Enrollment $otherEnrollment;

    private Certification $otherCert;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->coach = User::factory()->coach()->create();

        $assignedCert = Certification::factory()->published()->create();
        $this->otherCert = Certification::factory()->published()->create();
        $this->assign($assignedCert, $this->coach);

        $this->assignedEnrollment = Enrollment::factory()->learning()->for($assignedCert)->create();
        $this->otherEnrollment = Enrollment::factory()->learning()->for($this->otherCert)->create();
    }

    public function test_coach_sees_only_enrollments_of_assigned_certifications(): void
    {
        $response = $this->actingAs($this->coach)->get(route('enrollments.index'));

        $response->assertOk();
        $this->assertSame([$this->assignedEnrollment->id], $this->listedIds($response));
    }

    public function test_coach_cannot_see_other_certification_even_with_filter(): void
    {
        // 【解説】URL に担当外の資格 ID を付けて絞り込もうとしても、担当外の受講生は出てこない
        $response = $this->actingAs($this->coach)
            ->get(route('enrollments.index', ['certification_id' => $this->otherCert->id]));

        $response->assertOk();
        $this->assertSame([], $this->listedIds($response));
    }

    public function test_coach_without_assignments_sees_empty_list(): void
    {
        $unassignedCoach = User::factory()->coach()->create();

        $response = $this->actingAs($unassignedCoach)->get(route('enrollments.index'));

        $response->assertOk();
        $this->assertSame([], $this->listedIds($response));
    }

    public function test_admin_still_sees_all_enrollments(): void
    {
        $response = $this->actingAs($this->admin)->get(route('enrollments.index'));

        $response->assertOk();
        $ids = $this->listedIds($response);
        sort($ids);
        $expected = [$this->assignedEnrollment->id, $this->otherEnrollment->id];
        sort($expected);
        $this->assertSame($expected, $ids);
    }

    private function assign(Certification $certification, User $coach): void
    {
        CertificationCoachAssignment::create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $this->admin->id,
            'assigned_at' => now(),
        ]);
    }

    /**
     * 一覧画面に渡された受講登録の ID を配列で返す。
     *
     * @return list<string>
     */
    private function listedIds($response): array
    {
        /** @var LengthAwarePaginator $paginator */
        $paginator = $response->viewData('enrollments');

        return collect($paginator->items())->pluck('id')->values()->all();
    }
}
