<?php

namespace Tests\Feature;

use App\Models\CareDailySummary;
use App\Models\CareStaffAssignment;
use App\Models\ChildSupply;
use App\Models\CrecheAttendance;
use App\Models\Message;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\SmsLog;
use App\Models\Student;
use App\Models\User;
use App\Services\CareDayReport;
use App\Services\CareSummaryWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Module Crèche — lot 9 : carnet du jour automatique (phrases types, sans IA), alertes de
 * retard, rappels d'absence, vérification des stocks, messages à tous les parents de la crèche.
 */
class CrecheAutomationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $auxiliary;

    private SchoolClass $babies;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 07:30:00'); // lundi

        $this->school = School::create(['name' => 'Les Mirabelles', 'slug' => 'les-mirabelles', 'status' => 'active', 'structures' => ['creche', 'maternelle'], 'sms_enabled' => true]);
        SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->babies = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Bébés', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']);
        $this->auxiliary = $this->makeUser('care_staff', 'aux@example.test');
        CareStaffAssignment::create(['school_id' => $this->school->id, 'school_class_id' => $this->babies->id, 'user_id' => $this->auxiliary->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role, string $email, ?string $phone = null): User
    {
        $user = new User(['first_name' => 'Awa', 'last_name' => $role, 'email' => $email, 'password' => bcrypt('password'), 'phone' => $phone]);
        $user->role = $role;
        $user->school_id = $this->school->id;
        $user->save();

        return $user;
    }

    /** Enfant de la crèche avec un parent joignable par SMS. */
    private function makeChild(string $firstName, string $gender = 'M', ?SchoolClass $group = null): Student
    {
        $student = new Student(['first_name' => $firstName, 'last_name' => 'Koné', 'birth_date' => '2025-06-01', 'gender' => $gender]);
        $student->school_id = $this->school->id;
        $student->save();
        $student->classes()->attach(($group ?? $this->babies)->id);
        $parent = $this->makeUser('parent', strtolower($firstName).'@example.test', '07000000'.random_int(10, 99));
        $student->parents()->attach($parent->id, ['school_id' => $this->school->id]);

        return $student;
    }

    private function settings(array $creche): void
    {
        $this->school->update(['settings' => ['creche' => $creche]]);
    }

    private function arrive(Student $child, string $time = '07:30'): void
    {
        $this->actingAs($this->auxiliary)->post(route('app.creche.arrival', $child), ['time' => $time])->assertSessionHasNoErrors();
    }

    private function record(Student $child, string $type, array $fields): void
    {
        $this->actingAs($this->auxiliary)->post(route('app.creche.journal.store'), array_merge([
            'event_type' => $type, 'group' => $this->babies->id, 'student_ids' => [$child->id],
        ], $fields))->assertSessionHasNoErrors();
    }

    // ------------------------------------------------------------------
    // Carnet du jour automatique
    // ------------------------------------------------------------------

    public function test_summary_is_written_from_the_day_without_any_interpretation(): void
    {
        $lina = $this->makeChild('Lina', 'F');
        $this->arrive($lina);
        Carbon::setTestNow('2026-11-30 16:00:00');
        $this->record($lina, 'bottle', ['start_time' => '08:15', 'quantity' => 150]);
        $this->record($lina, 'bottle', ['start_time' => '14:30', 'quantity' => 120, 'consumed' => 90]);
        $this->record($lina, 'meal', ['start_time' => '11:30', 'appreciation' => 'all']);
        $this->record($lina, 'sleep', ['start_time' => '12:15', 'end_time' => '14:00']);
        $this->record($lina, 'activity', ['start_time' => '10:00', 'category' => 'Comptine']);
        $this->record($lina, 'activity', ['start_time' => '15:00', 'category' => 'Motricité']);

        $text = app(CareSummaryWriter::class)->write($lina, app(CareDayReport::class)->build($lina, today()));
        $this->assertSame(
            'Lina a passé la journée à la crèche avec son groupe. Elle a bien mangé. Elle a bu 2 biberons (240 ml au total). Elle a fait une sieste d\'environ 1h45. Au programme : comptine, motricité.',
            $text
        );

        // Proposé à l'auxiliaire dans le carnet du jour
        $this->actingAs($this->auxiliary)->get(route('app.creche.journal.child', $lina))->assertOk()->assertSee('Proposer un message');
    }

    public function test_daily_summaries_are_published_automatically_at_the_chosen_time(): void
    {
        $adam = $this->makeChild('Adam');
        $sarah = $this->makeChild('Sarah', 'F');
        $moussa = $this->makeChild('Moussa');
        $this->makeChild('Lina', 'F'); // pas venue
        $this->arrive($adam);
        $this->arrive($sarah);
        $this->arrive($moussa);
        Carbon::setTestNow('2026-11-30 11:00:00');
        $this->record($adam, 'meal', ['start_time' => '10:45', 'appreciation' => 'half']);
        // Sarah : carnet déjà publié par l'auxiliaire
        $this->actingAs($this->auxiliary)->post(route('app.creche.journal.summary', $sarah), ['date' => '2026-11-30', 'mood' => 'good', 'message' => 'Écrit à la main.']);

        // Option désactivée : rien
        Carbon::setTestNow('2026-11-30 17:35:00');
        $this->artisan('creche:daily-summaries')->assertSuccessful();
        $this->assertSame(1, CareDailySummary::count());

        // Activée, mais avant l'heure : rien
        $this->settings(['auto_summary' => true, 'summary_time' => '17:45', 'notify_summary' => true]);
        $this->artisan('creche:daily-summaries')->expectsOutputToContain('0 carnet(s)');

        Carbon::setTestNow('2026-11-30 17:50:00');
        $this->artisan('creche:daily-summaries')->expectsOutputToContain('2 carnet(s)');

        $auto = CareDailySummary::where('student_id', $adam->id)->firstOrFail();
        $this->assertTrue($auto->is_automatic);
        $this->assertNull($auto->published_by);
        $this->assertStringContainsString('Il a mangé une partie de ses repas.', $auto->message);
        $this->assertSame('Écrit à la main.', CareDailySummary::where('student_id', $sarah->id)->value('message'));
        $this->assertSame(2, SmsLog::where('trigger_type', 'creche_summary')->whereIn('student_id', [$adam->id, $moussa->id])->count());

        // Sans doublon au passage suivant ; jamais les jours de fermeture
        $this->artisan('creche:daily-summaries')->expectsOutputToContain('0 carnet(s)');
        Carbon::setTestNow('2026-12-05 18:00:00'); // samedi
        $this->artisan('creche:daily-summaries')->expectsOutputToContain('0 carnet(s)');
    }

    // ------------------------------------------------------------------
    // Alertes et rappels
    // ------------------------------------------------------------------

    public function test_parents_are_warned_once_when_pickup_time_is_exceeded(): void
    {
        $this->settings(['late_alert_minutes' => 10, 'notify_late' => true]);
        $adam = $this->makeChild('Adam');
        $sarah = $this->makeChild('Sarah', 'F');
        $this->arrive($adam);
        $this->arrive($sarah);
        CrecheAttendance::where('student_id', $sarah->id)->update(['status' => 'left', 'checked_out_at' => '2026-11-30 17:30:00']);

        Carbon::setTestNow('2026-11-30 18:05:00');
        $this->artisan('creche:late-pickup-alerts')->expectsOutputToContain('0 alerte(s)');

        Carbon::setTestNow('2026-11-30 18:12:00');
        $this->artisan('creche:late-pickup-alerts')->expectsOutputToContain('1 alerte(s)');
        $sms = SmsLog::where('trigger_type', 'creche_late')->firstOrFail();
        $this->assertSame($adam->id, $sms->student_id);
        $this->assertSame('L\'heure de sortie de Adam est dépassée (fermeture à 18h00). Merci de prévenir la crèche si vous avez un empêchement. Les Mirabelles', $sms->message);
        $this->assertNotNull(CrecheAttendance::where('student_id', $adam->id)->value('late_alert_sent_at'));

        Carbon::setTestNow('2026-11-30 18:30:00');
        $this->artisan('creche:late-pickup-alerts')->expectsOutputToContain('0 alerte(s)');
    }

    public function test_parents_of_expected_children_get_a_reminder(): void
    {
        $this->settings(['absence_reminder_time' => '09:30', 'notify_absence' => true]);
        $adam = $this->makeChild('Adam');
        $sarah = $this->makeChild('Sarah', 'F');
        $lina = $this->makeChild('Lina', 'F');
        $this->arrive($adam);
        $this->actingAs($this->auxiliary)->post(route('app.creche.absence', $sarah), ['justified' => '1']);

        Carbon::setTestNow('2026-11-30 09:00:00');
        $this->artisan('creche:absence-reminders')->expectsOutputToContain('0 rappel(s)');

        Carbon::setTestNow('2026-11-30 09:35:00');
        $this->artisan('creche:absence-reminders')->expectsOutputToContain('1 rappel(s)');
        $this->assertSame([$lina->id], SmsLog::where('trigger_type', 'creche_absence')->pluck('student_id')->all());

        $this->artisan('creche:absence-reminders')->expectsOutputToContain('0 rappel(s)');

        // Message désactivé : aucun rappel ; jamais le week-end
        $this->settings(['absence_reminder_time' => '09:30', 'notify_absence' => false]);
        Carbon::setTestNow('2026-12-01 09:40:00');
        $this->artisan('creche:absence-reminders')->expectsOutputToContain('0 rappel(s)');
        $this->settings(['absence_reminder_time' => '09:30', 'notify_absence' => true]);
        Carbon::setTestNow('2026-12-06 09:40:00');
        $this->artisan('creche:absence-reminders')->expectsOutputToContain('0 rappel(s)');
    }

    public function test_daily_stock_check_warns_about_low_supplies_not_yet_reported(): void
    {
        $adam = $this->makeChild('Adam');
        $supply = new ChildSupply(['item' => 'Lait', 'unit' => 'boîtes', 'alert_threshold' => 2]);
        $supply->school_id = $this->school->id;
        $supply->student_id = $adam->id;
        $supply->quantity = 1;
        $supply->save();

        $this->artisan('creche:supply-check')->expectsOutputToContain('1 alerte(s)');
        $this->assertSame(1, SmsLog::where('trigger_type', 'creche_supply')->count());
        $this->artisan('creche:supply-check')->expectsOutputToContain('0 alerte(s)');
    }

    // ------------------------------------------------------------------
    // Messages de groupe
    // ------------------------------------------------------------------

    public function test_director_messages_all_creche_parents(): void
    {
        $admin = $this->makeUser('school_admin', 'dir@example.test');
        $adam = $this->makeChild('Adam');
        $ps = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'PS A', 'level' => 'PS', 'cycle' => 'maternelle']);
        $sami = $this->makeChild('Sami', 'M', $ps);

        $this->actingAs($admin)->get(route('app.messages.broadcast'))->assertOk()->assertSee('Tous les parents de la crèche');
        $this->actingAs($admin)->post(route('app.messages.broadcast.store'), [
            'target_type' => 'creche', 'subject' => 'Fermeture exceptionnelle', 'message' => 'La crèche fermera à 16h vendredi.',
        ])->assertSessionHasNoErrors();

        $message = Message::firstOrFail();
        $this->assertSame('creche', $message->target_cycle);
        $this->assertSame('Tous les parents de la crèche', $message->target_info);

        $crecheParent = $adam->parents()->first();
        $maternelleParent = $sami->parents()->first();
        $this->assertSame(1, Message::visibleToParent($crecheParent)->count());
        $this->assertSame(0, Message::visibleToParent($maternelleParent)->count());

        // Une diffusion à toute l'école reste visible par tous
        $this->actingAs($admin)->post(route('app.messages.broadcast.store'), ['target_type' => 'all', 'subject' => 'Info', 'message' => 'Pour tous.']);
        $this->assertSame(1, Message::visibleToParent($maternelleParent)->count());
    }

    public function test_settings_page_saves_automation_options(): void
    {
        $manager = $this->makeUser('care_manager', 'resp@example.test');
        $this->actingAs($manager)->put(route('app.creche.settings.update'), [
            'levels' => 'Bébés (0-1 an)', 'opening_time' => '07:00', 'closing_time' => '18:00',
            'automation_form' => '1', 'open_days' => ['1', '2', '3', '4', '5', '6'], 'auto_summary' => '1',
            'summary_time' => '17:15', 'late_alert_minutes' => '15', 'absence_reminder_time' => '',
        ])->assertSessionHasNoErrors();

        $school = $this->school->fresh();
        $this->assertSame([1, 2, 3, 4, 5, 6], $school->setting('creche.open_days'));
        $this->assertTrue($school->setting('creche.auto_summary'));
        $this->assertSame('17:15', $school->setting('creche.summary_time'));
        $this->assertSame(15, $school->setting('creche.late_alert_minutes'));
        $this->assertSame('', $school->setting('creche.absence_reminder_time'), 'Laissé vide : rappel désactivé.');
        $this->assertTrue($school->crecheOpenOn(Carbon::parse('2026-12-05')));
    }
}
