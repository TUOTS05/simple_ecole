<?php

namespace Tests\Feature;

use App\Exports\CrecheReportExport;
use App\Models\ActivityLog;
use App\Models\AuthorizedPickup;
use App\Models\CareEvent;
use App\Models\CareIncident;
use App\Models\CareStaffAssignment;
use App\Models\CrecheAttendance;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Module Crèche — lot 10 : rapports (présence, occupation, alimentation, sommeil, incidents,
 * listes) et exports PDF / Excel / CSV respectant les droits.
 */
class CrecheReportTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $manager;

    private SchoolClass $babies;

    private SchoolClass $toddlers;

    private Student $adam;

    private Student $sarah;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 19:00:00'); // lundi

        $this->school = School::create(['name' => 'Les Mirabelles', 'slug' => 'les-mirabelles', 'status' => 'active', 'structures' => ['creche']]);
        SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->babies = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Bébés', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche', 'capacity' => 4]);
        $this->toddlers = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Petits', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche', 'capacity' => 6]);
        $this->manager = $this->makeUser('care_manager', 'resp@example.test');

        $this->adam = $this->makeChild('Adam', $this->babies);
        $this->sarah = $this->makeChild('Sarah', $this->toddlers);

        // Vendredi 27 et lundi 30 novembre
        $this->attendance($this->adam, '2026-11-27', 'left', '07:30', '17:30');
        $this->attendance($this->adam, '2026-11-30', 'left', '08:30', '18:20', isLate: true, latePickup: true);
        $this->attendance($this->sarah, '2026-11-27', 'absent_justified');
        $this->attendance($this->sarah, '2026-11-30', 'left', '08:00', '17:00');

        $this->event($this->adam, '2026-11-27', 'meal', ['data' => ['appreciation' => 'all']]);
        $this->event($this->adam, '2026-11-30', 'meal', ['data' => ['appreciation' => 'refused']]);
        $this->event($this->adam, '2026-11-30', 'bottle', ['quantity' => 150, 'data' => ['consumed' => 120]]);
        $this->event($this->adam, '2026-11-30', 'bottle', ['quantity' => 150]);
        $this->event($this->adam, '2026-11-27', 'sleep', ['start_time' => '12:00', 'end_time' => '13:30']);
        $this->event($this->adam, '2026-11-30', 'sleep', ['start_time' => '12:00', 'end_time' => '14:00']);
        $this->event($this->adam, '2026-11-30', 'sleep', ['start_time' => '16:00', 'end_time' => '16:30']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role, string $email): User
    {
        $user = new User(['first_name' => 'Awa', 'last_name' => $role, 'email' => $email, 'password' => bcrypt('password'), 'phone' => '0707070707']);
        $user->role = $role;
        $user->school_id = $this->school->id;
        $user->save();

        return $user;
    }

    private function makeChild(string $firstName, SchoolClass $group): Student
    {
        $student = new Student(['first_name' => $firstName, 'last_name' => 'Koné', 'birth_date' => '2025-06-01', 'gender' => 'M']);
        $student->school_id = $this->school->id;
        $student->save();
        $student->classes()->attach($group->id);

        return $student;
    }

    private function attendance(Student $child, string $date, string $status, ?string $in = null, ?string $out = null, bool $isLate = false, bool $latePickup = false): void
    {
        CrecheAttendance::create([
            'school_id' => $this->school->id, 'student_id' => $child->id, 'school_class_id' => $child->classes->first()->id,
            'date' => $date, 'status' => $status, 'is_late' => $isLate, 'late_pickup' => $latePickup,
            'checked_in_at' => $in ? "{$date} {$in}" : null, 'checked_out_at' => $out ? "{$date} {$out}" : null,
        ]);
    }

    private function event(Student $child, string $date, string $type, array $attributes): void
    {
        $event = new CareEvent(array_merge(['event_type' => $type, 'event_date' => $date, 'start_time' => '10:00'], $attributes));
        $event->school_id = $this->school->id;
        $event->student_id = $child->id;
        $event->school_class_id = $child->classes->first()->id;
        $event->save();
    }

    private function report(string $type, array $query = []): array
    {
        return $this->actingAs($this->manager)
            ->get(route('app.creche.reports.index', array_merge(['type' => $type, 'from' => '2026-11-27', 'to' => '2026-11-30'], $query)))
            ->assertOk()->viewData('report');
    }

    // ------------------------------------------------------------------

    public function test_presence_and_occupancy_reports(): void
    {
        $presence = $this->report('presence');
        $this->assertSame(['Koné Adam', 'Bébés', 2, 0, 0, 1, 1, '08h00', '17h55'], $presence['rows'][0]);
        $this->assertSame(['Koné Sarah', 'Petits', 1, 0, 1, 0, 0, '08h00', '17h00'], $presence['rows'][1]);
        $this->assertSame(['Total', '', 3, 0, 1, 1, 1, '', ''], $presence['totals']);

        // Occupation : vendredi et lundi seulement (samedi et dimanche fermés)
        $occupancy = $this->report('occupancy');
        $this->assertSame(['Jour', 'Bébés', 'Petits', 'Présents', "Taux d'occupation"], $occupancy['headings']);
        $this->assertCount(2, $occupancy['rows']);
        $this->assertSame(['1/4', '0/6', 1, '10 %'], array_slice($occupancy['rows'][0], 1));
        $this->assertSame(['1/4', '1/6', 2, '20 %'], array_slice($occupancy['rows'][1], 1));

        // Filtre par groupe
        $this->assertCount(1, $this->report('presence', ['group' => $this->toddlers->id])['rows']);
    }

    public function test_feeding_and_sleep_reports(): void
    {
        $feeding = $this->report('feeding');
        $this->assertSame(['Koné Adam', 2, 0, 1, 0, 1, 2, 270, 135], $feeding['rows'][0]);

        $sleep = $this->report('sleep');
        $this->assertSame(['Koné Adam', 3, '4h00', '1h20', '2h00'], $sleep['rows'][0]);
    }

    public function test_incident_children_and_pickup_lists(): void
    {
        foreach (['declared' => 'fall', 'validated' => 'injury', 'cancelled' => 'other'] as $status => $type) {
            $incident = new CareIncident(['occurred_on' => '2026-11-30', 'occurred_at' => '10:00', 'type' => $type, 'description' => "Incident {$status}"]);
            $incident->school_id = $this->school->id;
            $incident->student_id = $this->adam->id;
            $incident->school_class_id = $this->babies->id;
            $incident->status = $status;
            $incident->save();
        }
        $incidents = $this->report('incidents');
        $this->assertCount(2, $incidents['rows'], 'Les déclarations annulées sont exclues.');
        $this->assertStringContainsString('Chute : 1', $incidents['totals'][4]);

        $pickup = new AuthorizedPickup(['first_name' => 'Fatou', 'last_name' => 'Koné', 'relationship' => 'Mère', 'status' => 'authorized', 'phone' => '0101010101']);
        $pickup->school_id = $this->school->id;
        $pickup->student_id = $this->adam->id;
        $pickup->save();
        $this->assertSame(['Koné Adam', 'Bébés', 'Fatou Koné', 'Mère', '0101010101', 'Autorisée', null, null], $this->report('pickups')['rows'][0]);

        $children = $this->report('children');
        $this->assertSame(['Koné', 'Adam'], array_slice($children['rows'][0], 0, 2));
        $this->assertSame('Total : 2 enfant(s)', $children['totals'][0]);
    }

    public function test_exports_follow_the_same_filters_and_are_audited(): void
    {
        Excel::fake();
        $query = ['type' => 'presence', 'from' => '2026-11-27', 'to' => '2026-11-30', 'group' => $this->babies->id];

        $this->actingAs($this->manager)->get(route('app.creche.reports.export', $query + ['format' => 'xlsx']))->assertOk();
        Excel::assertDownloaded('creche-presence-par-enfant-2026-11-30.xlsx', function (CrecheReportExport $export) {
            return count($export->array()) === 2 && $export->array()[0][0] === 'Koné Adam';
        });

        $csv = $this->actingAs($this->manager)->get(route('app.creche.reports.export', $query + ['format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Enfant;Groupe;"Jours présents"', $csv);
        $this->assertStringContainsString('"Koné Adam";Bébés;2', $csv);
        $this->assertStringNotContainsString('Sarah', $csv);

        $pdf = $this->actingAs($this->manager)->get(route('app.creche.reports.export', $query + ['format' => 'pdf']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame(3, ActivityLog::where('action', 'creche.report.exported')->count());
        $this->actingAs($this->manager)->get(route('app.creche.reports.export', $query + ['format' => 'docx']))->assertNotFound();
    }

    public function test_reports_are_reserved_to_creche_management(): void
    {
        $auxiliary = $this->makeUser('care_staff', 'aux@example.test');
        CareStaffAssignment::create(['school_id' => $this->school->id, 'school_class_id' => $this->babies->id, 'user_id' => $auxiliary->id]);
        $this->actingAs($auxiliary)->get(route('app.creche.reports.index'))->assertForbidden();
        $this->actingAs($auxiliary)->get(route('app.creche.reports.export', ['format' => 'csv']))->assertForbidden();

        // Groupe d'une autre école : introuvable
        $other = School::create(['name' => 'Autre', 'slug' => 'autre', 'status' => 'active', 'structures' => ['creche']]);
        $foreign = SchoolClass::create(['school_id' => $other->id, 'name' => 'Ailleurs', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']);
        $this->actingAs($this->manager)->get(route('app.creche.reports.index', ['group' => $foreign->id]))->assertNotFound();
    }
}
