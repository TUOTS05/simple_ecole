<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CashSession;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Rapport de suggestions de M. B (05/11/2026) : recherche par matricule, frères et sœurs,
 * paiement pré-rempli, paiement partiel, garde-fous d'inscription (frais, période) et caisse.
 */
class SuggestionsMBTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private SchoolYear $year;

    private SchoolClass $cp1;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 10:00:00');
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');

        $this->school = School::create(['name' => 'École M. B', 'slug' => 'ecole-mb', 'status' => 'active']);
        $this->year = SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->cp1 = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'CP1 A', 'level' => 'CP1', 'cycle' => 'primaire', 'total_tuition' => 100000, 'registration_fee' => 20000]);
        $this->admin = $this->makeUser('school_admin', 'directeur@mb.test');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role, string $email, ?School $school = null): User
    {
        $user = new User(['first_name' => 'U', 'last_name' => $role, 'email' => $email, 'password' => bcrypt('password')]);
        $user->role = $role;
        $user->school_id = ($school ?? $this->school)->id;
        $user->save();

        return $user;
    }

    private function admissionPayload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Awa', 'last_name' => 'Traoré', 'gender' => 'F', 'birth_date' => '2019-03-01',
            'class_id' => $this->cp1->id, 'status' => 'active', 'admission_date' => '2026-12-05', 'receipt_number' => 'R-1',
            'guardian_type' => 'father', 'guardian_first_name' => 'Moussa', 'guardian_last_name' => 'Traoré',
            'guardian_phone' => '0707070707', 'guardian_email' => 'moussa@mb.test',
            'father_name' => 'Moussa Traoré', 'father_phone' => '0707070707', 'current_address' => 'Cocody, rue 12',
        ], $overrides);
    }

    /** Inscrit un élève directement en base, avec son échéancier. */
    private function enrolledStudent(string $firstName = 'Ali'): array
    {
        $student = new Student(['first_name' => $firstName, 'last_name' => 'Koné', 'birth_date' => '2019-01-01', 'gender' => 'M', 'status' => 'active']);
        $student->school_id = $this->school->id;
        $student->save();
        $student->classes()->attach($this->cp1->id);
        $enrollment = Enrollment::create(['student_id' => $student->id, 'school_id' => $this->school->id, 'school_year_id' => $this->year->id, 'school_class_id' => $this->cp1->id, 'status' => 'enrolled', 'enrollment_date' => '2026-09-01']);
        StudentInstallment::generateScheduleFor($enrollment, $this->cp1, '2026-09-01');

        return [$student, $enrollment];
    }

    private function openCash(User $by): CashSession
    {
        $this->actingAs($by)->post(route('app.cash.open'), ['opening_float' => 5000])->assertRedirect();

        return CashSession::openFor($this->school->id);
    }

    // ── Points 1 et 2 : matricule ────────────────────────────────────────────

    public function test_student_list_finds_a_student_by_matricule(): void
    {
        [$ali] = $this->enrolledStudent('Ali');
        [$binta] = $this->enrolledStudent('Binta');

        $this->actingAs($this->admin)->get(route('app.students.index', ['search' => '  '.$binta->matricule.' ']))
            ->assertOk()->assertSee('Binta')->assertDontSee('>Ali<', false);
    }

    public function test_matricule_is_kept_when_the_student_moves_to_the_next_year(): void
    {
        $cp2 = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'CP2 A', 'level' => 'CP2']);
        [$student] = $this->enrolledStudent();
        $matricule = $student->matricule;
        $this->assertNotEmpty($matricule);

        $this->actingAs($this->admin)->post(route('app.end-of-year.update-decision', $student), ['decision' => 'admis']);
        $this->actingAs($this->admin)->post(route('app.end-of-year.migrate', $this->cp1))->assertSessionHas('success');

        $this->assertDatabaseHas('student_school_class', ['student_id' => $student->id, 'school_class_id' => $cp2->id]);
        $this->assertSame($matricule, $student->fresh()->matricule);
        $this->assertSame(1, Student::count());
    }

    // ── Points 3 et 4 : frère ou sœur d'un parent existant ───────────────────

    public function test_add_sibling_reopens_the_form_with_the_parent_details(): void
    {
        $response = $this->actingAs($this->admin)->post(route('app.enrollments.store'), $this->admissionPayload(['action' => 'add_sibling']));

        $parent = User::where('email', 'moussa@mb.test')->firstOrFail();
        $response->assertRedirect(route('app.students.create', ['parent_id' => $parent->id]));

        $this->actingAs($this->admin)->get(route('app.students.create', ['parent_id' => $parent->id]))
            ->assertOk()
            ->assertSee('value="Moussa"', false)
            ->assertSee('value="moussa@mb.test"', false)
            ->assertSee('Cocody, rue 12');
    }

    public function test_parent_lookup_finds_parents_of_the_school_only(): void
    {
        $this->actingAs($this->admin)->post(route('app.enrollments.store'), $this->admissionPayload());
        $other = School::create(['name' => 'Autre', 'slug' => 'autre', 'status' => 'active']);
        $stranger = $this->makeUser('parent', 'moussa.autre@mb.test', $other);
        $stranger->update(['first_name' => 'Moussa', 'last_name' => 'Traoré']);

        $json = $this->actingAs($this->admin)->getJson(route('app.students.parent-lookup', ['q' => 'traoré mous']))
            ->assertOk()->json();

        $this->assertCount(1, $json);
        $this->assertSame('moussa@mb.test', $json[0]['email']);
        $this->assertStringContainsString('Traoré Awa', $json[0]['children'][0]);
        $this->assertSame('Cocody, rue 12', $json[0]['details']['current_address']);
    }

    // ── Point 5 : paiement pré-rempli et recherche par matricule ─────────────

    public function test_pay_button_of_the_student_file_preselects_the_student(): void
    {
        [$student, $enrollment] = $this->enrolledStudent();

        $this->actingAs($this->admin)->get(route('app.students.show', $student))
            ->assertSee(route('app.payments.create', ['student_id' => $student->id]), false);

        $response = $this->actingAs($this->admin)->get(route('app.payments.create', ['student_id' => $student->id]))->assertOk();
        $this->assertSame($student->id, $response->viewData('selectedStudentId'));
        $this->assertSame($this->cp1->id, $response->viewData('selectedClassId'));
        $this->assertSame($this->year->id, $response->viewData('selectedYearId'));
    }

    public function test_payment_lookup_by_matricule(): void
    {
        [$student] = $this->enrolledStudent();

        $this->actingAs($this->admin)->getJson(route('app.payments.lookup', ['matricule' => $student->matricule]))
            ->assertOk()
            ->assertJson(['student_id' => $student->id, 'class_id' => $this->cp1->id, 'school_year_id' => $this->year->id]);

        $this->actingAs($this->admin)->getJson(route('app.payments.lookup', ['matricule' => 'INCONNU']))
            ->assertNotFound()->assertJsonFragment(['message' => 'Aucun élève ne porte le matricule « INCONNU ».']);
    }

    // ── Points 6 et 10 : paiement partiel et caisse ──────────────────────────

    public function test_payment_is_refused_while_the_cash_register_is_closed(): void
    {
        [$student, $enrollment] = $this->enrolledStudent();
        $installment = StudentInstallment::where('enrollment_id', $enrollment->id)->firstOrFail();

        $this->actingAs($this->admin)->post(route('app.payments.store'), [
            'student_id' => $student->id, 'enrollment_id' => $enrollment->id, 'student_installment_id' => $installment->id,
            'amount' => 5000, 'payment_date' => '2026-12-05', 'payment_method' => 'cash', 'payment_type' => $installment->type,
        ])->assertSessionHasErrors('cash');

        $this->assertSame(0, Payment::count());
    }

    public function test_partial_payment_is_recorded_on_the_open_cash_with_a_clear_message(): void
    {
        [$student, $enrollment] = $this->enrolledStudent();
        $installment = StudentInstallment::where('enrollment_id', $enrollment->id)->where('amount', '>', 1000)->firstOrFail();
        $cash = $this->openCash($this->admin);

        $this->actingAs($this->admin)->post(route('app.payments.store'), [
            'student_id' => $student->id, 'enrollment_id' => $enrollment->id, 'student_installment_id' => $installment->id,
            'amount' => 1000, 'payment_date' => '2026-12-05', 'payment_method' => 'cash', 'payment_type' => $installment->type,
        ])->assertRedirect(route('app.payments.index'))
            ->assertSessionHas('payment_success', fn ($flash) => $flash['partial'] === true
                && str_contains($flash['message'], 'Paiement partiel')
                && str_contains($flash['message'], 'Reste à payer'));

        $this->assertSame($cash->id, Payment::firstOrFail()->cash_session_id);
    }

    public function test_cash_register_opening_and_closing_reports_the_difference(): void
    {
        [$student, $enrollment] = $this->enrolledStudent();
        $installment = StudentInstallment::where('enrollment_id', $enrollment->id)->firstOrFail();
        $accountant = $this->makeUser('accountant', 'compta@mb.test');
        $cash = $this->openCash($accountant);

        // Une seule caisse ouverte par école
        $this->actingAs($this->admin)->post(route('app.cash.open'), ['opening_float' => 0]);
        $this->assertSame(1, CashSession::whereNull('closed_at')->count());

        $this->actingAs($accountant)->post(route('app.payments.store'), [
            'student_id' => $student->id, 'enrollment_id' => $enrollment->id, 'student_installment_id' => $installment->id,
            'amount' => 1000, 'payment_date' => '2026-12-05', 'payment_method' => 'cash', 'payment_type' => $installment->type,
        ]);

        $this->actingAs($accountant)->post(route('app.cash.close', $cash), ['counted_cash' => 5500])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'manquant'));

        $cash->refresh();
        $this->assertFalse($cash->isOpen());
        $this->assertEquals(6000, $cash->expected_cash);
        $this->assertEquals(-500, $cash->difference());
        $this->assertTrue(ActivityLog::where('action', 'cash.closed')->exists());
    }

    public function test_secretary_cannot_open_the_cash_register_nor_sees_pay_links(): void
    {
        [$student, $enrollment] = $this->enrolledStudent();
        $secretary = $this->makeUser('secretary', 'secretariat@mb.test');

        $this->actingAs($secretary)->post(route('app.cash.open'), ['opening_float' => 0])->assertForbidden();
        $this->actingAs($secretary)->get(route('app.enrollments.index'))
            ->assertOk()->assertDontSee(route('app.payments.create', ['enrollment_id' => $enrollment->id, 'student_id' => $student->id]), false);
        $this->actingAs($secretary)->get(route('app.enrollments.show', $enrollment))
            ->assertOk()->assertDontSee('Actions de paiement');
    }

    // ── Points 8 et 9 : garde-fous d'inscription ─────────────────────────────

    public function test_enrollment_is_blocked_in_a_class_without_fees(): void
    {
        $noFees = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'CE1 A', 'level' => 'CE1']);

        $this->actingAs($this->admin)->post(route('app.enrollments.store'), $this->admissionPayload(['class_id' => $noFees->id]))
            ->assertSessionHasErrors(['class_id' => "Les frais de scolarité de la classe « CE1 A » ne sont pas configurés. Renseignez-les dans Paramètres > Frais avant d'y inscrire un élève."]);

        $this->assertSame(0, Student::count());
    }

    public function test_enrollment_is_blocked_outside_the_period_until_the_director_extends_it(): void
    {
        $this->year->update(['enrollment_start_date' => '2026-08-01', 'enrollment_end_date' => '2026-11-30']);

        $this->actingAs($this->admin)->post(route('app.enrollments.store'), $this->admissionPayload())
            ->assertSessionHasErrors(['class_id' => "Les inscriptions pour l'année 2026-2027 sont closes depuis le 30/11/2026. Le directeur peut prolonger la période dans Paramètres > Années."]);
        $this->assertSame(0, Student::count());

        // La prolongation doit dépasser la clôture actuelle
        $this->actingAs($this->admin)->post(route('app.school-years.extend-enrollment', $this->year), ['enrollment_extended_until' => '2026-11-15'])
            ->assertSessionHasErrors('enrollment_extended_until');

        $this->actingAs($this->admin)->post(route('app.school-years.extend-enrollment', $this->year), ['enrollment_extended_until' => '2026-12-20'])
            ->assertRedirect(route('app.school-years.edit', $this->year));
        $this->assertTrue(ActivityLog::where('action', 'enrollment_period.extended')->exists());

        $this->actingAs($this->admin)->post(route('app.enrollments.store'), $this->admissionPayload())->assertSessionHasNoErrors();
        $this->assertSame(1, Student::count());
    }

    public function test_enrollment_period_extension_is_reserved_to_its_school(): void
    {
        $this->year->update(['enrollment_end_date' => '2026-11-30']);
        $other = School::create(['name' => 'Autre', 'slug' => 'autre', 'status' => 'active']);
        $otherAdmin = $this->makeUser('school_admin', 'admin@autre.test', $other);

        $this->actingAs($otherAdmin)->post(route('app.school-years.extend-enrollment', $this->year), ['enrollment_extended_until' => '2026-12-20'])
            ->assertForbidden();
        $this->assertNull($this->year->fresh()->enrollment_extended_until);
    }
}
