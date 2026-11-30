<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AuthorizedPickup;
use App\Models\CareStaffAssignment;
use App\Models\CrecheAttendance;
use App\Models\PickupToken;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Module Crèche — lot 7 : QR code de retrait (émission, scan, expiration, révocation,
 * renouvellement, journal) et vérification d'identité obligatoire.
 */
class CrechePickupQrTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $manager;

    private User $auxiliary;

    private User $parent;

    private SchoolClass $babies;

    private Student $adam;

    private AuthorizedPickup $mother;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 17:00:00');

        $this->school = School::create(['name' => 'Les Mirabelles', 'slug' => 'les-mirabelles', 'status' => 'active', 'structures' => ['creche'],
            'settings' => ['creche' => ['qr_enabled' => true, 'qr_validity_days' => 30]]]);
        SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->babies = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Bébés', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']);
        $this->manager = $this->makeUser('care_manager', 'resp@example.test');
        $this->auxiliary = $this->makeUser('care_staff', 'aux@example.test');
        CareStaffAssignment::create(['school_id' => $this->school->id, 'school_class_id' => $this->babies->id, 'user_id' => $this->auxiliary->id]);

        $this->adam = $this->makeChild('Adam', $this->babies);
        $this->mother = $this->makePickup($this->adam, 'Fatou', 'authorized');
        $this->parent = $this->makeUser('parent', 'fatou@example.test');
        $this->adam->parents()->attach($this->parent->id, ['school_id' => $this->school->id]);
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

    private function makeChild(string $firstName, SchoolClass $group): Student
    {
        $student = new Student(['first_name' => $firstName, 'last_name' => 'Traoré', 'birth_date' => '2025-06-01', 'gender' => 'M']);
        $student->school_id = $this->school->id;
        $student->save();
        $student->classes()->attach($group->id);

        return $student;
    }

    private function makePickup(Student $child, string $firstName, string $status): AuthorizedPickup
    {
        $pickup = new AuthorizedPickup(['first_name' => $firstName, 'last_name' => 'Traoré', 'relationship' => 'Mère', 'status' => $status]);
        $pickup->school_id = $this->school->id;
        $pickup->student_id = $child->id;
        $pickup->save();

        return $pickup;
    }

    private function issue(?Student $child = null): PickupToken
    {
        $child ??= $this->adam;
        $this->actingAs($this->manager)->post(route('app.creche.qr.issue', $child))->assertSessionHasNoErrors();

        return PickupToken::where('student_id', $child->id)->latest('id')->firstOrFail();
    }

    private function arrive(Student $child): void
    {
        $this->actingAs($this->auxiliary)->post(route('app.creche.arrival', $child), ['time' => '08:00'])->assertSessionHasNoErrors();
    }

    // ------------------------------------------------------------------

    public function test_manager_issues_a_qr_that_holds_no_personal_data(): void
    {
        $token = $this->issue();

        $this->assertTrue($token->isActive());
        $this->assertSame('2026-12-30', $token->expires_at->toDateString(), 'Durée par défaut : 30 jours (Paramètres).');
        $url = $token->scanUrl();
        $this->assertStringNotContainsString('Adam', $url);
        $this->assertStringNotContainsString('Traoré', $url);
        $this->assertStringNotContainsString('/'.$this->adam->id, parse_url($url, PHP_URL_PATH));
        $this->assertNotSame($token->plainToken(), $token->token_hash, 'Seule une empreinte sert à la recherche.');
        $this->assertSame(1, ActivityLog::where('action', 'creche.qr.issued')->count());

        $this->actingAs($this->manager)->get(route('app.creche.children.show', $this->adam))->assertOk()->assertSee('QR code de retrait')->assertSee('Actif');
        $this->actingAs($this->manager)->get(route('app.creche.qr.image', $this->adam))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->actingAs($this->manager)->get(route('app.creche.qr.card', $this->adam))->assertOk()->assertSee('Adam')->assertDontSee('Traoré');

        // L'auxiliaire ne gère pas les QR
        $this->actingAs($this->auxiliary)->post(route('app.creche.qr.issue', $this->adam))->assertForbidden();
    }

    public function test_parent_sees_the_qr_of_their_own_child_only(): void
    {
        $this->actingAs($this->parent)->get(route('parent.creche.qr', $this->adam->id))->assertOk()->assertSee('Aucun QR de retrait');

        $this->issue();
        $this->actingAs($this->parent)->get(route('parent.creche.qr', $this->adam->id))->assertOk()->assertSee('Valable jusqu\'au 30/12/2026', false);
        $this->actingAs($this->parent)->get(route('parent.creche.qr.image', $this->adam->id))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

        $sarah = $this->makeChild('Sarah', $this->babies);
        $this->issue($sarah);
        $this->actingAs($this->parent)->get(route('parent.creche.qr.image', $sarah->id))->assertNotFound();
    }

    public function test_scanning_a_valid_qr_opens_the_departure_and_marks_it_verified(): void
    {
        $token = $this->issue();
        $this->arrive($this->adam);

        $this->actingAs($this->auxiliary)->get($token->scanUrl())
            ->assertRedirect(route('app.creche.departure.show', $this->adam));
        $this->actingAs($this->auxiliary)->get(route('app.creche.departure.show', $this->adam))
            ->assertOk()->assertSee('QR de retrait valide pour Adam');

        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $this->adam), ['pickup_id' => (string) $this->mother->id]);

        $attendance = CrecheAttendance::firstOrFail();
        $this->assertSame('left', $attendance->status);
        $this->assertSame('qr', $attendance->verification_mode);
        $this->assertSame(1, $token->fresh()->use_count);
        $this->assertSame(1, ActivityLog::where('action', 'creche.qr.scanned')->count());
    }

    public function test_qr_never_replaces_the_authorized_person_check(): void
    {
        $token = $this->issue();
        $neighbour = $this->makePickup($this->adam, 'Ibrahim', 'forbidden');
        $this->arrive($this->adam);

        $this->actingAs($this->auxiliary)->get($token->scanUrl());
        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $this->adam), ['pickup_id' => (string) $neighbour->id]);
        $this->assertSame('present', CrecheAttendance::firstOrFail()->status, 'QR valide mais personne interdite : départ bloqué.');

        // Le scan reste valable pour choisir la bonne personne
        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $this->adam), ['pickup_id' => (string) $this->mother->id]);
        $this->assertSame('qr', CrecheAttendance::firstOrFail()->verification_mode);
    }

    public function test_renewed_revoked_expired_or_unknown_qr_is_refused(): void
    {
        $old = $this->issue();
        $new = $this->issue(); // renouvellement
        $this->assertTrue($old->fresh()->isRevoked());
        $this->assertSame('Renouvellement', $old->fresh()->revoke_reason);
        $this->assertSame(1, ActivityLog::where('action', 'creche.qr.renewed')->count());

        $this->actingAs($this->auxiliary)->get($old->scanUrl())
            ->assertRedirect(route('app.creche.departure.index'))->assertSessionHas('qr_error', fn ($m) => str_starts_with($m, 'QR révoqué'));
        $this->actingAs($this->auxiliary)->get(route('app.creche.departure.qr', str_repeat('x', 48)))
            ->assertSessionHas('qr_error', fn ($m) => str_starts_with($m, 'QR inconnu'));
        $this->actingAs($this->auxiliary)->get(route('app.creche.departure.index'))->assertOk()->assertSee('QR REFUSÉ');

        // Révocation (perte) : motif obligatoire
        $this->actingAs($this->manager)->post(route('app.creche.qr.revoke', $new), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->manager)->post(route('app.creche.qr.revoke', $new), ['reason' => 'Carte perdue'])->assertSessionHasNoErrors();
        $this->assertFalse($new->fresh()->isActive());
        $this->actingAs($this->parent)->get(route('parent.creche.qr', $this->adam->id))->assertSee('Aucun QR de retrait');

        // Expiration
        $expiring = $this->issue();
        Carbon::setTestNow('2027-01-15 09:00:00');
        $this->actingAs($this->auxiliary)->get($expiring->scanUrl())->assertSessionHas('qr_error', fn ($m) => str_starts_with($m, 'QR expiré'));

        $this->assertSame(3, ActivityLog::where('action', 'creche.qr.rejected')->count());
    }

    public function test_qr_scan_is_limited_to_the_staff_groups_and_to_schools_that_enable_it(): void
    {
        $toddlers = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Petits', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']);
        $sarah = $this->makeChild('Sarah', $toddlers);
        $token = $this->issue($sarah);

        $this->actingAs($this->auxiliary)->get($token->scanUrl())->assertForbidden();

        $this->school->update(['settings' => ['creche' => ['qr_enabled' => false]]]);
        $this->actingAs($this->manager)->get($token->scanUrl())->assertNotFound();
        $this->actingAs($this->manager)->post(route('app.creche.qr.issue', $this->adam))->assertNotFound();
        $this->actingAs($this->parent)->get(route('parent.creche.qr', $this->adam->id))->assertNotFound();
    }

    public function test_identity_check_can_be_made_mandatory(): void
    {
        $this->school->update(['settings' => ['creche' => ['qr_enabled' => true, 'require_identity_check' => true]]]);
        $this->arrive($this->adam);

        $this->actingAs($this->auxiliary)->get(route('app.creche.departure.show', $this->adam))->assertOk()->assertSee('— obligatoire');
        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $this->adam), ['pickup_id' => (string) $this->mother->id])
            ->assertSessionHasErrors('identity_checked');
        $this->assertSame('present', CrecheAttendance::firstOrFail()->status);

        $this->actingAs($this->auxiliary)->post(route('app.creche.departure.store', $this->adam), ['pickup_id' => (string) $this->mother->id, 'identity_checked' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('identity', CrecheAttendance::firstOrFail()->verification_mode);
    }

    public function test_settings_page_saves_pickup_security_options(): void
    {
        $this->actingAs($this->manager)->put(route('app.creche.settings.update'), [
            'levels' => 'Bébés (0-1 an)', 'opening_time' => '07:00', 'closing_time' => '18:00',
            'pickup_form' => '1', 'qr_validity_days' => '90', 'require_identity_check' => '1',
        ])->assertSessionHasNoErrors();

        $school = $this->school->fresh();
        $this->assertFalse($school->setting('creche.qr_enabled'));
        $this->assertSame(90, $school->setting('creche.qr_validity_days'));
        $this->assertTrue($school->setting('creche.require_identity_check'));
    }
}
