<?php

namespace Tests\Feature;

use App\Models\CareEvent;
use App\Models\CareStaffAssignment;
use App\Models\CrecheAttendance;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Module Crèche — lot 12 : mode hors ligne (page autonome, service worker limité,
 * données du groupe sur l'appareil et synchronisation idempotente de la file d'attente).
 */
class CrecheOfflineTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $auxiliary;

    private SchoolClass $babies;

    private SchoolClass $toddlers;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-27 10:30:00');

        $this->school = School::create(['name' => 'Les Mirabelles', 'slug' => 'les-mirabelles', 'status' => 'active', 'structures' => ['creche']]);
        SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->babies = $this->makeGroup('Bébés');
        $this->toddlers = $this->makeGroup('Moyens');
        $this->auxiliary = new User(['first_name' => 'Awa', 'last_name' => 'Diallo', 'email' => 'aux@example.test', 'password' => bcrypt('password')]);
        $this->auxiliary->role = 'care_staff';
        $this->auxiliary->school_id = $this->school->id;
        $this->auxiliary->save();
        CareStaffAssignment::create(['school_id' => $this->school->id, 'school_class_id' => $this->babies->id, 'user_id' => $this->auxiliary->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeGroup(string $name): SchoolClass
    {
        return SchoolClass::create(['school_id' => $this->school->id, 'name' => $name, 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']);
    }

    private function makeChild(SchoolClass $group, string $firstName): Student
    {
        $student = new Student(['first_name' => $firstName, 'last_name' => 'Koné', 'birth_date' => '2025-06-01', 'gender' => 'M']);
        $student->school_id = $group->school_id;
        $student->save();
        $student->classes()->attach($group->id);

        return $student;
    }

    private function sync(array $items)
    {
        return $this->actingAs($this->auxiliary)->postJson(route('app.creche.offline.sync'), ['device_id' => 'tablette-1', 'items' => $items]);
    }

    private function item(Student $child, string $kind, array $extra = []): array
    {
        return array_merge(['uuid' => (string) Str::uuid(), 'kind' => $kind, 'student_id' => $child->id, 'date' => '2026-11-27'], $extra);
    }

    public function test_page_and_service_worker_are_served(): void
    {
        $this->actingAs($this->auxiliary)->get(route('app.creche.offline'))
            ->assertOk()->assertSee('mode hors ligne')->assertSee(json_encode(route('app.creche.offline.sync')), false)->assertSee('[...new FormData', false)
            ->assertHeader('Cache-Control', 'no-cache, private');

        $sw = $this->actingAs($this->auxiliary)->get(route('app.creche.offline.sw'))->assertOk();
        $this->assertStringContainsString('application/javascript', $sw->headers->get('Content-Type'));
        $this->assertStringContainsString('"\/app\/creche\/offline"', $sw->getContent());
    }

    public function test_data_only_contains_the_staff_groups(): void
    {
        $adam = $this->makeChild($this->babies, 'Adam');
        $this->makeChild($this->toddlers, 'Zoé');

        $data = $this->actingAs($this->auxiliary)->getJson(route('app.creche.offline.data'))->assertOk()->json();

        $this->assertSame([$this->babies->id], array_column($data['groups'], 'id'));
        $this->assertSame([$adam->id], array_column($data['children'], 'id'));
        $this->assertSame($this->babies->id, $data['children'][0]['group_id']);
        $this->assertTrue($data['can_write']);
        $this->assertTrue($data['can_attend']);
        $this->assertArrayHasKey('appreciations', $data['lists']);
    }

    public function test_queue_is_synchronised_once(): void
    {
        $adam = $this->makeChild($this->babies, 'Adam');
        $arrival = $this->item($adam, 'arrival', ['time' => '07:50']);
        $bottle = $this->item($adam, 'event', ['type' => 'bottle', 'fields' => ['start_time' => '08:15', 'quantity' => 150, 'consumed' => 120]]);

        $this->sync([$arrival, $bottle])->assertOk()->assertJson(['results' => [
            ['uuid' => $arrival['uuid'], 'status' => 'synced'],
            ['uuid' => $bottle['uuid'], 'status' => 'synced'],
        ]]);

        $this->assertSame('present', CrecheAttendance::where('student_id', $adam->id)->value('status'));
        $event = CareEvent::firstOrFail();
        $this->assertSame($bottle['uuid'], $event->uuid);
        $this->assertSame('tablette-1', $event->device_id);
        $this->assertSame($this->auxiliary->id, $event->staff_id);

        // Renvoi (réponse perdue) : rien n'est créé deux fois.
        $this->sync([$bottle])->assertJsonPath('results.0.status', 'duplicate');
        $this->assertSame(1, CareEvent::count());

        // Arrivée déjà pointée : conflit, sans bloquer la file.
        $this->sync([$this->item($adam, 'arrival', ['time' => '08:00'])])->assertJsonPath('results.0.status', 'conflict');
    }

    public function test_past_events_keep_their_date_within_seven_days(): void
    {
        $adam = $this->makeChild($this->babies, 'Adam');

        $this->sync([$this->item($adam, 'event', ['date' => '2026-11-25', 'type' => 'observation', 'fields' => ['start_time' => '15:00', 'notes' => 'A bien joué.']])])
            ->assertJsonPath('results.0.status', 'synced');
        $this->assertSame('2026-11-25', CareEvent::firstOrFail()->event_date->toDateString());

        $this->sync([$this->item($adam, 'event', ['date' => '2026-11-10', 'type' => 'observation', 'fields' => ['start_time' => '15:00', 'notes' => 'Trop ancien.']])])
            ->assertJsonPath('results.0.status', 'conflict');
        $this->sync([$this->item($adam, 'arrival', ['date' => '2026-11-26', 'time' => '08:00'])])
            ->assertJsonPath('results.0.status', 'conflict');
        $this->assertSame(1, CareEvent::count());
    }

    public function test_items_are_checked_one_by_one(): void
    {
        $adam = $this->makeChild($this->babies, 'Adam');
        $zoe = $this->makeChild($this->toddlers, 'Zoé');

        $results = $this->sync([
            $this->item($zoe, 'event', ['type' => 'diaper', 'fields' => ['start_time' => '09:00', 'kind' => 'urine']]),
            $this->item($adam, 'event', ['type' => 'bottle', 'fields' => ['start_time' => '09:00', 'quantity' => 100, 'consumed' => 150]]),
            $this->item($adam, 'event', ['type' => 'meal', 'fields' => ['start_time' => '11:45', 'appreciation' => array_key_first(CareEvent::APPRECIATIONS)]]),
            $this->item($adam, 'event', ['type' => 'departure', 'fields' => ['start_time' => '09:00']]),
            $this->item($adam, 'event', ['type' => 'observation', 'fields' => ['start_time' => '09:30', 'notes' => 'Calme.']]),
        ])->assertOk()->json('results');

        $this->assertSame(['conflict', 'invalid', 'invalid', 'invalid', 'synced'], array_column($results, 'status'));
        $this->assertSame(1, CareEvent::count());
    }

    public function test_staff_without_creche_rights_cannot_use_it(): void
    {
        $teacher = new User(['first_name' => 'Jean', 'last_name' => 'Prof', 'email' => 'prof@example.test', 'password' => bcrypt('password')]);
        $teacher->role = 'accountant';
        $teacher->school_id = $this->school->id;
        $teacher->save();

        $this->actingAs($teacher)->get(route('app.creche.offline'))->assertForbidden();
    }
}
