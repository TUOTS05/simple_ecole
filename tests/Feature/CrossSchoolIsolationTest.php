<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Verrouille le cloisonnement multi-écoles corrigé le 24/08/2026 : un utilisateur
 * authentifié dans l'école A ne doit jamais pouvoir lire ou modifier une ressource
 * (paiement, échéance, élève, classe) appartenant à l'école B en devinant/forgeant
 * un ID dans la requête (IDOR).
 */
class CrossSchoolIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchool(string $slug): School
    {
        return School::create([
            'name' => 'École '.$slug,
            'slug' => $slug,
            'status' => 'active',
        ]);
    }

    private function makeAccountant(School $school): User
    {
        // role/school_id ne sont volontairement plus mass-assignables sur User
        // (durcissement anti élévation de privilège) : affectation directe.
        $user = new User([
            'first_name' => 'Compta',
            'last_name' => $school->slug,
            'email' => 'compta-'.$school->slug.'@example.test',
            'password' => bcrypt('password'),
        ]);
        $user->role = 'accountant';
        $user->school_id = $school->id;
        $user->save();

        return $user;
    }

    private function makeSchoolAdmin(School $school): User
    {
        $user = new User([
            'first_name' => 'Admin',
            'last_name' => $school->slug,
            'email' => 'admin-'.$school->slug.'@example.test',
            'password' => bcrypt('password'),
        ]);
        $user->role = 'school_admin';
        $user->school_id = $school->id;
        $user->save();

        return $user;
    }

    /**
     * Construit une inscription complète (année, classe, élève, inscription, échéance)
     * pour une école donnée, prête à recevoir un paiement.
     */
    private function makeEnrollmentContext(School $school): array
    {
        $year = SchoolYear::create([
            'school_id' => $school->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-07-01',
            'is_active' => true,
        ]);

        $class = SchoolClass::create([
            'school_id' => $school->id,
            'name' => 'CP',
            'level' => 'primaire',
        ]);

        // school_id n'est volontairement pas mass-assignable sur Student (voir
        // App\Models\Traits\BelongsToSchool) : on l'affecte directement.
        $student = new Student([
            'first_name' => 'Eleve',
            'last_name' => $school->slug,
            'birth_date' => '2018-01-01',
            'gender' => 'M',
        ]);
        $student->school_id = $school->id;
        $student->save();

        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'school_id' => $school->id,
            'school_year_id' => $year->id,
            'school_class_id' => $class->id,
            'status' => 'enrolled',
            'enrollment_date' => '2026-09-01',
            'tuition_fee_total' => 100000,
        ]);

        $installment = StudentInstallment::create([
            'school_id' => $school->id,
            'enrollment_id' => $enrollment->id,
            'type' => 'installment',
            'description' => 'Tranche 1',
            'amount' => 50000,
            'due_date' => '2026-10-01',
        ]);

        return compact('year', 'class', 'student', 'enrollment', 'installment');
    }

    public function test_payment_store_rejects_ids_belonging_to_another_school(): void
    {
        Storage::fake('public');

        $schoolA = $this->makeSchool('ecole-a');
        $schoolB = $this->makeSchool('ecole-b');
        $accountantA = $this->makeAccountant($schoolA);
        $victim = $this->makeEnrollmentContext($schoolB);

        $response = $this->actingAs($accountantA)->post(route('app.payments.store'), [
            'student_id' => $victim['student']->id,
            'enrollment_id' => $victim['enrollment']->id,
            'student_installment_id' => $victim['installment']->id,
            'amount' => 10000,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'payment_type' => 'tuition',
        ]);

        $response->assertNotFound();

        $this->assertDatabaseMissing('payments', ['school_id' => $schoolB->id]);
        $victim['installment']->refresh();
        $this->assertSame(0.0, (float) $victim['installment']->paid_amount);
    }

    public function test_payment_store_succeeds_for_own_school_ids(): void
    {
        Storage::fake('public');

        $schoolA = $this->makeSchool('ecole-a');
        $accountantA = $this->makeAccountant($schoolA);
        $ctx = $this->makeEnrollmentContext($schoolA);

        $this->actingAs($accountantA)->post(route('app.cash.open'), ['opening_float' => 0])->assertRedirect();

        $response = $this->actingAs($accountantA)->post(route('app.payments.store'), [
            'student_id' => $ctx['student']->id,
            'enrollment_id' => $ctx['enrollment']->id,
            'student_installment_id' => $ctx['installment']->id,
            'amount' => 10000,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'payment_type' => 'tuition',
        ]);

        $response->assertStatus(302);
        $this->assertDatabaseHas('payments', [
            'school_id' => $schoolA->id,
            'enrollment_id' => $ctx['enrollment']->id,
            'amount' => 10000,
        ]);
    }

    public function test_financial_student_detail_rejects_student_of_another_school(): void
    {
        $schoolA = $this->makeSchool('ecole-a');
        $schoolB = $this->makeSchool('ecole-b');
        $schoolAdminA = $this->makeSchoolAdmin($schoolA);
        $victim = $this->makeEnrollmentContext($schoolB);

        $this->actingAs($schoolAdminA)
            ->get(route('app.financial.student_detail', $victim['student']->id))
            ->assertNotFound();
    }

    public function test_financial_export_student_detail_pdf_rejects_student_of_another_school(): void
    {
        $schoolA = $this->makeSchool('ecole-a');
        $schoolB = $this->makeSchool('ecole-b');
        $schoolAdminA = $this->makeSchoolAdmin($schoolA);
        $victim = $this->makeEnrollmentContext($schoolB);

        $this->actingAs($schoolAdminA)
            ->get(route('app.financial.export.student_detail.pdf', $victim['student']->id))
            ->assertNotFound();
    }

    public function test_financial_export_student_detail_excel_rejects_student_of_another_school(): void
    {
        $schoolA = $this->makeSchool('ecole-a');
        $schoolB = $this->makeSchool('ecole-b');
        $schoolAdminA = $this->makeSchoolAdmin($schoolA);
        $victim = $this->makeEnrollmentContext($schoolB);

        $this->actingAs($schoolAdminA)
            ->get(route('app.financial.export.student_detail.excel', $victim['student']->id))
            ->assertNotFound();
    }

    public function test_financial_export_class_detail_pdf_rejects_class_of_another_school(): void
    {
        $schoolA = $this->makeSchool('ecole-a');
        $schoolB = $this->makeSchool('ecole-b');
        $schoolAdminA = $this->makeSchoolAdmin($schoolA);
        $victim = $this->makeEnrollmentContext($schoolB);

        $this->actingAs($schoolAdminA)
            ->get(route('app.financial.export.class_detail.pdf', $victim['class']->id))
            ->assertNotFound();
    }

    public function test_financial_export_class_detail_excel_rejects_class_of_another_school(): void
    {
        $schoolA = $this->makeSchool('ecole-a');
        $schoolB = $this->makeSchool('ecole-b');
        $schoolAdminA = $this->makeSchoolAdmin($schoolA);
        $victim = $this->makeEnrollmentContext($schoolB);

        $this->actingAs($schoolAdminA)
            ->get(route('app.financial.export.class_detail.excel', $victim['class']->id))
            ->assertNotFound();
    }

    public function test_report_card_create_rejects_class_of_another_school(): void
    {
        $schoolA = $this->makeSchool('ecole-a');
        $schoolB = $this->makeSchool('ecole-b');
        $schoolAdminA = $this->makeSchoolAdmin($schoolA);
        $victim = $this->makeEnrollmentContext($schoolB);

        $this->actingAs($schoolAdminA)
            ->get(route('app.report-cards.create', ['class_id' => $victim['class']->id]))
            ->assertForbidden();
    }

    /**
     * Fin d'année : école avec une classe CP1 (un élève) et une classe CP2, année active donnée.
     */
    private function makeEndOfYearContext(School $school, string $yearName): array
    {
        $year = SchoolYear::create([
            'school_id' => $school->id,
            'name' => $yearName,
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        $cp1 = SchoolClass::create(['school_id' => $school->id, 'name' => 'CP1 A', 'level' => 'CP1']);
        $cp2 = SchoolClass::create(['school_id' => $school->id, 'name' => 'CP2 A', 'level' => 'CP2']);

        $student = new Student([
            'first_name' => 'Eleve',
            'last_name' => $school->slug,
            'birth_date' => '2019-01-01',
            'gender' => 'F',
        ]);
        $student->school_id = $school->id;
        $student->save();
        $student->classes()->attach($cp1->id);

        return compact('year', 'cp1', 'cp2', 'student');
    }

    public function test_end_of_year_uses_the_active_year_of_the_users_own_school(): void
    {
        // L'école A est créée en premier : avant correction, sa propre année active était
        // reprise par la fin d'année de l'école B.
        $schoolA = $this->makeSchool('ecole-a');
        $this->makeEndOfYearContext($schoolA, '2030-2031');
        $schoolB = $this->makeSchool('ecole-b');
        $adminB = $this->makeSchoolAdmin($schoolB);
        $b = $this->makeEndOfYearContext($schoolB, '2026-2027');

        $this->actingAs($adminB)
            ->post(route('app.end-of-year.update-decision', $b['student']), ['decision' => 'admis'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('report_cards', [
            'student_id' => $b['student']->id,
            'school_year_id' => $b['year']->id,
            'end_of_year_decision' => 'admis',
        ]);

        $this->actingAs($adminB)->get(route('app.end-of-year.show', $b['cp1']))->assertOk();
        $this->actingAs($adminB)->post(route('app.end-of-year.migrate', $b['cp1']))->assertSessionHas('success');

        $nextYear = SchoolYear::where('school_id', $schoolB->id)->where('name', '2027-2028')->first();
        $this->assertNotNull($nextYear);
        $this->assertFalse(SchoolYear::where('name', '2031-2032')->exists());
        $this->assertDatabaseHas('student_school_class', [
            'student_id' => $b['student']->id,
            'school_class_id' => $b['cp2']->id,
            'school_year_id' => $nextYear->id,
        ]);
    }

    public function test_end_of_year_rejects_classes_of_another_school(): void
    {
        $schoolA = $this->makeSchool('ecole-a');
        $adminA = $this->makeSchoolAdmin($schoolA);
        $a = $this->makeEndOfYearContext($schoolA, '2026-2027');
        $schoolB = $this->makeSchool('ecole-b');
        $b = $this->makeEndOfYearContext($schoolB, '2026-2027');

        $this->actingAs($adminA)->get(route('app.end-of-year.show', $b['cp1']))->assertForbidden();
        $this->actingAs($adminA)->post(route('app.end-of-year.migrate', $b['cp1']))->assertForbidden();

        $this->actingAs($adminA)
            ->post(route('app.end-of-year.update-decision', $a['student']), [
                'decision' => 'saut_classe',
                'next_school_class_id' => $b['cp2']->id,
            ])
            ->assertSessionHasErrors('next_school_class_id');
    }

    public function test_end_of_year_without_active_year_redirects_instead_of_crashing(): void
    {
        $school = $this->makeSchool('ecole-a');
        $admin = $this->makeSchoolAdmin($school);

        $this->actingAs($admin)->get(route('app.end-of-year.index'))
            ->assertRedirect(route('app.school-years.index'));
    }
}
