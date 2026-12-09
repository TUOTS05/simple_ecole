<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Support\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Affichage des listes : noms colorés selon le sexe (couleur des garçons choisie par l'école),
 * ordre alphabétique et pagination.
 */
class ListDisplayTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private SchoolYear $year;

    private SchoolClass $class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create(['name' => 'La pépite', 'slug' => 'la-pepite', 'status' => 'active', 'school_type' => 'both']);
        $this->year = SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->class = SchoolClass::create([
            'school_id' => $this->school->id, 'name' => 'CP1', 'level' => 'CP1', 'cycle' => 'primaire',
            'total_tuition' => 300000, 'registration_fee' => 50000, 'payment_modality' => 'mensuel',
            'number_of_installments' => 4, 'installment_amount' => 62500,
        ]);

        $this->admin = new User(['first_name' => 'Dir', 'last_name' => 'Ecteur', 'email' => 'dir@example.test', 'password' => bcrypt('password')]);
        $this->admin->role = 'school_admin';
        $this->admin->school_id = $this->school->id;
        $this->admin->save();
    }

    private function enroll(string $lastName, string $firstName, string $gender, string $date = '2026-09-05'): Enrollment
    {
        $student = new Student(['first_name' => $firstName, 'last_name' => $lastName, 'birth_date' => '2019-01-01', 'gender' => $gender]);
        $student->school_id = $this->school->id;
        $student->save();

        return Enrollment::create([
            'student_id' => $student->id, 'school_id' => $this->school->id, 'school_year_id' => $this->year->id,
            'school_class_id' => $this->class->id, 'status' => 'enrolled', 'enrollment_date' => $date,
        ]);
    }

    public function test_gender_class_follows_the_student_sex(): void
    {
        $this->assertSame('gender-f', (new Student(['gender' => 'F']))->gender_class);
        $this->assertSame('gender-m', (new Student(['gender' => 'm']))->gender_class);
        $this->assertSame('', (new Student)->gender_class);
    }

    public function test_girls_are_red_and_boys_use_the_colour_chosen_by_the_school(): void
    {
        $this->enroll('Koné', 'Awa', 'F');
        $this->enroll('Traoré', 'Ali', 'M');

        $this->actingAs($this->admin)->get(route('app.enrollments.index'))
            ->assertOk()
            ->assertSee('.gender-f { color: '.SchoolSettings::GIRL_COLOR, false)
            ->assertSee('.gender-m { color: #1D4ED8', false)
            ->assertSee('<span class="gender-f">Koné Awa</span>', false)
            ->assertSee('<span class="gender-m">Traoré Ali</span>', false);

        $this->school->settings = SchoolSettings::merge($this->school, ['identity' => ['boy_color' => 'black']]);
        $this->school->save();

        $this->actingAs($this->admin)->get(route('app.enrollments.index'))
            ->assertOk()
            ->assertSee('.gender-m { color: #111827', false);
    }

    public function test_enrollments_are_listed_alphabetically_and_paginated(): void
    {
        // Inscrits dans le désordre, et plus récemment pour les derniers de l'alphabet.
        $this->enroll('Zadi', 'Marc', 'M', '2026-09-20');
        $this->enroll('Bamba', 'Inès', 'F', '2026-09-01');
        $this->enroll('Bamba', 'Abel', 'M', '2026-09-10');

        $this->actingAs($this->admin)->get(route('app.enrollments.index'))
            ->assertOk()
            ->assertSeeInOrder(['Bamba Abel', 'Bamba Inès', 'Zadi Marc']);

        foreach (range(1, 16) as $i) {
            $this->enroll('Yao', sprintf('Élève %02d', $i), 'M');
        }

        $this->actingAs($this->admin)->get(route('app.enrollments.index'))
            ->assertOk()
            ->assertDontSee('Zadi Marc')
            ->assertSee('page=2', false);
        $this->actingAs($this->admin)->get(route('app.enrollments.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Zadi Marc');
    }
}
