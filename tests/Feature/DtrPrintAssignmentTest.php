<?php

namespace Tests\Feature;

use App\Http\Controllers\DTRController;
use App\Models\User;
use App\Services\DtrPrintAssignmentService;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Designated DTR printers: a user whose tdh_user.user_priv level is "Printer"
 * views/prints the DTRs of everyone in their own section, and the regular
 * employees of that section can no longer print their own DTR.
 *
 * tdh_user tables are MyISAM (no rollback), so fixtures are cleaned explicitly.
 */
class DtrPrintAssignmentTest extends TestCase
{
    private const PRINTER = 9281;       // section A, level "Printer"
    private const EMPLOYEE = 9282;      // section A
    private const OTHER = 9283;         // section B (no printer)
    private const SECTION_HEAD = 9284;  // head of section A
    private const ADMIN = 9285;         // admin level, in section A

    private const SCHEDULER = 9286;     // section A, level "schedule" (seeded per test)

    private int $divisionId;
    private int $sectionAId;
    private int $sectionBId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost']);
        app('url')->forceRootUrl('http://localhost');
        $this->app->forgetInstance(PermissionService::class);
        $this->cleanup();

        $this->divisionId = DB::table('tdh_user.division')->insertGetId([
            'description' => 'DtrPrintTestDivision', 'head' => 0, 'code' => 'DPTDIV',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->sectionAId = DB::table('tdh_user.section')->insertGetId([
            'description' => 'DtrPrintTestSectionA', 'division' => $this->divisionId,
            'head' => self::SECTION_HEAD, 'code' => 'DPTSECA',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->sectionBId = DB::table('tdh_user.section')->insertGetId([
            'description' => 'DtrPrintTestSectionB', 'division' => $this->divisionId,
            'head' => 0, 'code' => 'DPTSECB',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->seedUser(self::PRINTER, $this->sectionAId, 'Printer');
        $this->seedUser(self::EMPLOYEE, $this->sectionAId, 'standard');
        $this->seedUser(self::OTHER, $this->sectionBId, 'standard');
        $this->seedUser(self::SECTION_HEAD, $this->sectionAId, 'standard');
        $this->seedUser(self::ADMIN, $this->sectionAId, 'admin');
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function ids(): array
    {
        return [self::PRINTER, self::EMPLOYEE, self::OTHER, self::SECTION_HEAD, self::ADMIN, self::SCHEDULER];
    }

    private function cleanup(): void
    {
        DB::table('hris.schedule_user_sections')->whereIn('user_id', $this->ids())->delete();
        DB::table('hris.user_permissions')->whereIn('user_id', $this->ids())->delete();
        DB::table('hris.permission_audit_logs')->whereIn('target_user_id', $this->ids())->delete();
        DB::table('tdh_user.user_priv')->whereIn('user_id', $this->ids())->delete();
        DB::table('tdh_user.users')->whereIn('id', $this->ids())->delete();
        DB::table('tdh_user.section')->where('description', 'like', 'DtrPrintTestSection%')->delete();
        DB::table('tdh_user.division')->where('description', 'DtrPrintTestDivision')->delete();
    }

    private function seedUser(int $id, int $sectionId, string $level): void
    {
        DB::table('tdh_user.users')->insert([
            'id' => $id, 'fname' => 'Dpt' . $id, 'lname' => 'Tester', 'mname' => '',
            'username' => 'dpt_' . $id, 'password' => 'x',
            'division' => $this->divisionId, 'section' => $sectionId, 'designation' => 0,
        ]);
        DB::table('tdh_user.user_priv')->insert(['user_id' => $id, 'syscode' => 'hris', 'level' => $level]);
    }

    private function actAs(int $id, string $accessRights = 'standard', array $session = []): void
    {
        $this->actingAs(User::find($id));
        session(array_merge(['access_rights' => $accessRights, 'is_section_head' => false, 'is_division_head' => false], $session));
    }

    private function callPrivate(object $object, string $method, array $args = [])
    {
        $ref = new \ReflectionMethod($object, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }

    private function scopedEmployeeIds(?int $division = null, ?int $section = null): ?array
    {
        $query = DB::table('tdh_user.users as u')->whereIn('u.id', $this->ids());
        $ok = $this->callPrivate(app(DTRController::class), 'applyEmployeeDtrScope', [$query, $division, $section]);
        return $ok ? $query->pluck('u.id')->map(fn($id) => (int) $id)->sort()->values()->all() : null;
    }

    /** @test */
    public function printer_level_user_prints_for_their_own_section(): void
    {
        $service = app(DtrPrintAssignmentService::class);

        $this->assertSame([$this->sectionAId], $service->printSectionIds(self::PRINTER));
        $this->assertSame([], $service->printSectionIds(self::EMPLOYEE));
    }

    /** @test */
    public function printer_can_view_employees_in_own_section_only(): void
    {
        $this->actAs(self::PRINTER, 'printer');
        $controller = app(DTRController::class);

        $this->assertTrue($this->callPrivate($controller, 'canViewEmployeeDtrForUser', [self::EMPLOYEE]));
        $this->assertFalse($this->callPrivate($controller, 'canViewEmployeeDtrForUser', [self::OTHER]));
    }

    /** @test */
    public function printer_employee_list_is_scoped_to_own_section(): void
    {
        $this->actAs(self::PRINTER, 'printer');

        $this->assertSame([self::PRINTER, self::EMPLOYEE, self::SECTION_HEAD, self::ADMIN], $this->scopedEmployeeIds());
        $this->assertSame([], $this->scopedEmployeeIds(null, $this->sectionBId));
    }

    /** @test */
    public function standard_user_still_has_no_employee_list(): void
    {
        $this->actAs(self::OTHER);
        $this->assertNull($this->scopedEmployeeIds());
    }

    /** @test */
    public function employee_in_section_with_a_printer_cannot_self_print(): void
    {
        $service = app(DtrPrintAssignmentService::class);

        $this->assertTrue($service->isSelfPrintBlocked(self::EMPLOYEE));
        $this->assertFalse($service->isSelfPrintBlocked(self::OTHER), 'section B has no printer');
    }

    /** @test */
    public function heads_admins_and_the_printer_themselves_are_not_blocked(): void
    {
        $service = app(DtrPrintAssignmentService::class);

        $this->assertFalse($service->isSelfPrintBlocked(self::SECTION_HEAD));
        $this->assertFalse($service->isSelfPrintBlocked(self::ADMIN));
        $this->assertFalse($service->isSelfPrintBlocked(self::PRINTER));
    }

    /** @test */
    public function blocked_employee_gets_403_when_printing_own_dtr(): void
    {
        $this->actAs(self::EMPLOYEE);

        $response = $this->withoutMiddleware()->get('/print_dtr?month=11&year=2026&cutoff=full');

        $response->assertStatus(403);
        $this->assertStringContainsString('designated', $response->json('error'));
    }

    /** @test */
    public function printer_names_for_user_lists_the_printers_of_their_section(): void
    {
        $names = app(DtrPrintAssignmentService::class)->printerNamesForUser(self::EMPLOYEE);

        $this->assertSame(['Dpt' . self::PRINTER . ' Tester'], $names);
    }

    /** @test */
    public function own_dtr_page_replaces_print_button_with_printer_note_when_blocked(): void
    {
        app(PermissionService::class)->setUserPermission(self::ADMIN, self::EMPLOYEE, 'dtr.print', 'grant');

        $this->actAs(self::EMPLOYEE);
        $blocked = $this->withoutMiddleware()->get('/dtr');
        $blocked->assertOk();
        $blocked->assertSee('designated DTR printer');
        $blocked->assertSee('Dpt' . self::PRINTER . ' Tester');
        $blocked->assertDontSee('PRINT DTR');
    }

    /** @test */
    public function own_dtr_page_keeps_print_button_when_section_has_no_printer(): void
    {
        app(PermissionService::class)->setUserPermission(self::ADMIN, self::OTHER, 'dtr.print', 'grant');

        $this->actAs(self::OTHER);
        $page = $this->withoutMiddleware()->get('/dtr');
        $page->assertOk();
        $page->assertSee('PRINT DTR');
    }

    /** @test */
    public function employee_dtr_page_opens_for_the_printer_with_their_section_in_the_filter(): void
    {
        $this->actAs(self::PRINTER, 'printer');

        $page = $this->withoutMiddleware()->get('/employee_dtr');
        $page->assertOk();
        $page->assertDontSee('You are not authorized to access this page.');
        $page->assertSee('DtrPrintTestSectionA');
    }

    private function assignSchedule(int $userId, int $sectionId): void
    {
        DB::table('hris.schedule_user_sections')->insert(['user_id' => $userId, 'section_id' => $sectionId]);
    }

    /** @test */
    public function schedule_user_assigned_to_a_section_blocks_self_print_there_and_can_print_it(): void
    {
        $this->seedUser(self::SCHEDULER, $this->sectionAId, 'Schedule');
        $this->assignSchedule(self::SCHEDULER, $this->sectionBId);
        $service = app(DtrPrintAssignmentService::class);

        $this->assertTrue($service->isSelfPrintBlocked(self::OTHER));
        $this->assertSame(['Dpt' . self::SCHEDULER . ' Tester'], $service->printerNamesForUser(self::OTHER));
        // Own section A is not assigned to them, so they are not listed as its printer.
        $this->assertSame(['Dpt' . self::PRINTER . ' Tester'], $service->printerNamesForUser(self::EMPLOYEE));

        $this->actAs(self::SCHEDULER, 'schedule');
        $this->assertTrue($this->callPrivate(app(DTRController::class), 'canViewEmployeeDtrForUser', [self::OTHER]));
    }

    /** @test */
    public function schedule_user_is_not_blocked_in_a_section_they_handle(): void
    {
        $this->seedUser(self::SCHEDULER, $this->sectionBId, 'schedule');
        $this->assignSchedule(self::SCHEDULER, $this->sectionBId);

        $this->assertFalse(app(DtrPrintAssignmentService::class)->isSelfPrintBlocked(self::SCHEDULER));
    }

    /** @test */
    public function schedule_level_without_assignment_or_assignment_without_level_does_not_block(): void
    {
        $this->seedUser(self::SCHEDULER, $this->sectionBId, 'schedule');
        $this->assignSchedule(self::SECTION_HEAD, $this->sectionBId); // standard level

        $this->assertFalse(app(DtrPrintAssignmentService::class)->isSelfPrintBlocked(self::OTHER));
    }
}
