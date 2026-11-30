<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AuthorizedPickup;
use App\Models\CareStaffAssignment;
use App\Models\CrecheAttendance;
use App\Models\Extra;
use App\Models\ExtraAttendance;
use App\Models\ExtraCategory;
use App\Models\ExtraInstallment;
use App\Models\ExtraSubscription;
use App\Models\GouterRate;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Module Crèche — lot 6 : tableau de bord, garde prolongée facturée via les Extras, goûter
 * ouvert à la crèche, passage crèche → maternelle sans perte d'historique.
 */
class CrecheOperationsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private SchoolYear $year;

    private User $admin;

    private User $manager;

    private User $auxiliary;

    private SchoolClass $babies;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 09:00:00');

        $this->school = School::create(['name' => 'Les Mirabelles', 'slug' => 'les-mirabelles', 'status' => 'active', 'structures' => ['creche', 'maternelle']]);
        $this->year = SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->babies = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Bébés', 'level' => 'Grands (2-3 ans)', 'cycle' => 'creche', 'capacity' => 4]);
        $this->admin = $this->makeUser('school_admin', 'dir@example.test');
        $this->manager = $this->makeUser('care_manager', 'resp@example.test');
        $this->auxiliary = $this->makeUser('care_staff', 'aux@example.test');
        CareStaffAssignment::create(['school_id' => $this->school->id, 'school_class_id' => $this->babies->id, 'user_id' => $this->auxiliary->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role, string $email): User
    {
        $user = new User(['first_name' => 'Awa', 'last_name' => $role, 'email' => $email, 'password' => bcrypt('password')]);
        $user->role = $role;
        $user->school_id = $this->school->id;
        $user->save();

        return $user;
    }

    private function makeChild(string $firstName, ?SchoolClass $group = null): Student
    {
        $student = new Student(['first_name' => $firstName, 'last_name' => 'Koné', 'birth_date' => '2024-01-01', 'gender' => 'M']);
        $student->school_id = $this->school->id;
        $student->save();
        $student->classes()->attach(($group ?? $this->babies)->id);

        return $student;
    }

    private function makePickup(Student $child): AuthorizedPickup
    {
        $pickup = new AuthorizedPickup(['first_name' => 'Fatou', 'last_name' => 'Koné', 'relationship' => 'Mère', 'status' => 'authorized']);
        $pickup->school_id = $this->school->id;
        $pickup->student_id = $child->id;
        $pickup->save();

        return $pickup;
    }

    private function arrive(Student $child, string $time = '08:00'): void
    {
        $this->actingAs($this->auxiliary)->post(route('app.creche.arrival', $child), ['time' => $time])->assertSessionHasNoErrors();
    }

    // ------------------------------------------------------------------
    // Tableau de bord
    // ------------------------------------------------------------------

    public function test_manager_dashboard_shows_the_day_and_children_still_present(): void
    {
        $adam = $this->makeChild('Adam');
        $sarah = $this->makeChild('Sarah');
        $lina = $this->makeChild('Lina');
        $this->makeChild('Moussa');

        $this->arrive($adam, '07:42');
        $this->arrive($sarah, '08:05');
        $this->actingAs($this->auxiliary)->post(route('app.creche.absence', $lina), ['justified' => '1']);
        $this->actingAs($this->auxiliary)->post(route('app.creche.journal.store'), [
            'event_type' => 'bottle', 'group' => $this->babies->id, 'student_ids' => [$adam->id], 'start_time' => '08:30', 'quantity' => 150,
        ]);
        $this->actingAs($this->auxiliary)->post(route('app.creche.incidents.store'), [
            'student_id' => $adam->id, 'occurred_on' => '2026-11-30', 'occurred_at' => '08:45', 'type' => 'fall', 'description' => 'Chute.',
        ]);

        $page = $this->actingAs($this->manager)->get(route('app.creche.dashboard'));
        $page->assertOk()->assertSee('ENCORE PRÉSENTS (2)')->assertSeeInOrder(['Adam', 'Sarah'])
            ->assertSee('1 incident(s) à valider');

        $counts = $page->viewData('counts');
        $this->assertSame(4, $counts['enrolled']);
        $this->assertSame(2, $counts['present']);
        $this->assertSame(1, $counts['absent']);
        $this->assertSame(1, $counts['expected']);
        $this->assertSame(50.0, (float) $page->viewData('occupancyRate'));
        $this->assertSame(1, $page->viewData('events')['bottle']);

        // Après la fermeture, les enfants encore là sont en alerte ; un enfant récupéré disparaît de la liste
        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $sarah), ['pickup_id' => (string) $this->makePickup($sarah)->id]);
        Carbon::setTestNow('2026-11-30 18:15:00');
        $this->actingAs($this->manager)->get(route('app.creche.dashboard'))
            ->assertOk()->assertSee('ENCORE PRÉSENTS (1)')->assertSee('1 enfant(s) encore présent(s) après la fermeture');

        // Écran d'accueil selon le rôle ; l'auxiliaire n'y a pas accès. (Le tableau de bord de la
        // direction utilise DATE_FORMAT, propre à MySQL : son encart crèche n'est pas testable ici.)
        $this->assertSame('app.creche.dashboard', $this->manager->dashboardRouteName());
        $this->assertSame('app.creche.journal', $this->auxiliary->dashboardRouteName());
        $this->actingAs($this->auxiliary)->get(route('app.creche.dashboard'))->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Garde prolongée
    // ------------------------------------------------------------------

    private function lateCareExtra(Student $child): Extra
    {
        $category = ExtraCategory::create(['school_id' => $this->school->id, 'name' => 'Garderie']);
        $extra = Extra::create([
            'school_id' => $this->school->id, 'extra_category_id' => $category->id, 'code' => 'GP', 'name' => 'Garde prolongée',
            'status' => 'active', 'billing_type' => 'recurring', 'overage_rate_per_minute' => 100,
        ]);
        $tarifId = DB::table('extra_tarifs')->insertGetId([
            'extra_id' => $extra->id, 'school_year_id' => $this->year->id, 'amount' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        ExtraSubscription::create([
            'school_id' => $this->school->id, 'student_id' => $child->id, 'extra_id' => $extra->id, 'extra_tarif_id' => $tarifId,
            'school_year_id' => $this->year->id, 'total_amount' => 0, 'paid_amount' => 0, 'remaining_amount' => 0, 'status' => 'active',
        ]);

        return $extra;
    }

    private function settings(array $creche): void
    {
        $this->school->update(['settings' => ['creche' => $creche]]);
    }

    public function test_late_pickup_is_billed_through_the_extras_module(): void
    {
        $adam = $this->makeChild('Adam');
        $extra = $this->lateCareExtra($adam);
        $this->settings(['late_pickup_action' => 'bill', 'late_pickup_extra_id' => $extra->id]);

        $this->arrive($adam);
        Carbon::setTestNow('2026-11-30 18:20:00'); // fermeture par défaut : 18:00
        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $adam), ['pickup_id' => (string) $this->makePickup($adam)->id]);

        $this->assertTrue(CrecheAttendance::firstOrFail()->late_pickup);
        $overage = ExtraAttendance::firstOrFail();
        $this->assertSame(20, (int) $overage->overage_minutes);
        $this->assertSame(2000.0, (float) $overage->overage_amount);
        $this->assertNotNull($overage->overage_billed_at);

        $installment = ExtraInstallment::firstOrFail();
        $this->assertSame(2000.0, (float) $installment->amount);
        $this->assertSame('depassement-2026-11-30', $installment->period);
        $this->assertSame(2000.0, (float) ExtraSubscription::firstOrFail()->total_amount);
        $this->assertSame(1, ActivityLog::where('action', 'creche.late_pickup.billed')->count());
    }

    public function test_late_pickup_can_be_only_recorded_or_only_flagged(): void
    {
        $adam = $this->makeChild('Adam');
        $sarah = $this->makeChild('Sarah');
        $extra = $this->lateCareExtra($adam);

        // « Noter » : dépassement visible dans Extras, pas encore facturé
        $this->settings(['late_pickup_action' => 'record', 'late_pickup_extra_id' => $extra->id]);
        $this->arrive($adam);
        $this->arrive($sarah); // Sarah n'est pas abonnée à la garde prolongée
        Carbon::setTestNow('2026-11-30 18:10:00');
        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $adam), ['pickup_id' => (string) $this->makePickup($adam)->id]);
        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $sarah), ['pickup_id' => (string) $this->makePickup($sarah)->id]);

        $this->assertSame(1, ExtraAttendance::count());
        $this->assertNull(ExtraAttendance::first()->overage_billed_at);
        $this->assertSame(0, ExtraInstallment::count());
        $this->assertTrue(CrecheAttendance::where('student_id', $sarah->id)->first()->late_pickup, 'Le retard reste signalé sans abonnement.');

        // Réglage : la facturation exige de choisir l'extra
        $this->actingAs($this->manager)->put(route('app.creche.settings.update'), [
            'levels' => 'Grands (2-3 ans)', 'opening_time' => '07:00', 'closing_time' => '18:00',
            'late_pickup_form' => '1', 'late_pickup_action' => 'bill', 'late_pickup_extra_id' => '',
        ])->assertSessionHasErrors('late_pickup_extra_id');
    }

    // ------------------------------------------------------------------
    // Goûter
    // ------------------------------------------------------------------

    public function test_gouter_is_open_to_creche_groups(): void
    {
        $this->actingAs($this->admin)->get(route('gouter.rates.create'))->assertOk()->assertSee('Bébés');

        $this->actingAs($this->admin)->post(route('gouter.rates.store'), [
            'school_year_id' => $this->year->id, 'school_class_id' => $this->babies->id, 'total_amount' => 20000, 'payment_modality' => 'mensuel',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, GouterRate::where('school_class_id', $this->babies->id)->count());

        // Une école sans crèche garde un goûter réservé à la maternelle
        $this->assertSame(['maternelle'], School::create(['name' => 'B', 'slug' => 'b', 'status' => 'active', 'school_type' => 'both'])->gouterCycles());
    }

    // ------------------------------------------------------------------
    // Passage crèche → maternelle
    // ------------------------------------------------------------------

    public function test_child_moves_from_creche_to_maternelle_and_keeps_their_history(): void
    {
        $ps = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'PS A', 'level' => 'PS', 'cycle' => 'maternelle']);
        $adam = $this->makeChild('Adam');
        $this->arrive($adam, '07:45');
        $this->actingAs($this->auxiliary)->post(route('app.creche.journal.store'), [
            'event_type' => 'observation', 'group' => $this->babies->id, 'student_ids' => [$adam->id], 'start_time' => '08:30', 'notes' => 'Premier mot.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->put(route('app.creche.children.update', $adam), ['allergies' => 'Arachide'])->assertSessionHasNoErrors();

        // Le dernier groupe d'âge de la crèche mène à la maternelle
        $this->assertSame('PS', $this->babies->fresh()->getNextLevel());
        $this->assertSame($ps->id, $this->babies->fresh()->getNextClassForSchoolYear($this->year->id)?->id);

        // Fin d'année : décision puis migration
        $this->actingAs($this->admin)->post(route('app.end-of-year.update-decision', $adam), ['decision' => 'admis', 'next_school_class_id' => $ps->id])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('app.end-of-year.migrate', $this->babies))->assertSessionHas('success');

        // Tant que la nouvelle année n'est pas active, Adam reste à la crèche
        $this->actingAs($this->auxiliary)->get(route('app.creche.journal'))->assertOk()->assertSee('Adam');

        // Activation de la nouvelle année
        $this->year->update(['is_active' => false]);
        SchoolYear::where('name', '2027-2028')->firstOrFail()->update(['is_active' => true]);
        Carbon::setTestNow('2027-09-06 09:00:00');

        $this->actingAs($this->auxiliary)->get(route('app.creche.today'))->assertOk()->assertDontSee('Adam');
        $this->actingAs($this->auxiliary)->get(route('app.creche.children.show', $adam))->assertForbidden();
        $this->actingAs($this->auxiliary)->post(route('app.creche.arrival', $adam))->assertForbidden();

        // Même fiche élève, désormais en PS ; historique crèche consultable par la responsable, en lecture seule
        $this->assertSame(1, Student::count());
        $this->assertNotNull($adam->fresh()->classes->firstWhere('id', $ps->id));
        $this->actingAs($this->manager)->get(route('app.creche.children.show', $adam))
            ->assertOk()->assertSee('n\'est plus inscrit(e) dans un groupe de crèche', false)->assertSee('Arachide')->assertDontSee('Modifier le dossier');
        $this->actingAs($this->manager)->get(route('app.creche.journal.child', ['student' => $adam, 'date' => '2026-11-30']))
            ->assertOk()->assertSee('Premier mot.');
        $this->actingAs($this->manager)->put(route('app.creche.children.update', $adam), ['allergies' => 'x'])->assertForbidden();
    }
}
