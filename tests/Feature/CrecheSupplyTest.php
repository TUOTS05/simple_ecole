<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CareEvent;
use App\Models\CareStaffAssignment;
use App\Models\ChildSupply;
use App\Models\ChildSupplyMovement;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\SmsLog;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Module Crèche — lot 8 : fournitures apportées par les parents (stock, mouvements, seuil
 * d'alerte, décompte des couches au change, alerte aux parents).
 */
class CrecheSupplyTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $auxiliary;

    private User $parent;

    private SchoolClass $babies;

    private Student $adam;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 10:00:00');

        $this->school = School::create(['name' => 'Les Mirabelles', 'slug' => 'les-mirabelles', 'status' => 'active', 'structures' => ['creche'], 'sms_enabled' => true]);
        SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->babies = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Bébés', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']);
        $this->auxiliary = $this->makeUser('care_staff', 'aux@example.test');
        CareStaffAssignment::create(['school_id' => $this->school->id, 'school_class_id' => $this->babies->id, 'user_id' => $this->auxiliary->id]);

        $this->adam = $this->makeChild('Adam', $this->babies);
        $this->parent = $this->makeUser('parent', 'fatou@example.test', '0707070707');
        $this->adam->parents()->attach($this->parent->id, ['school_id' => $this->school->id]);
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

    private function makeChild(string $firstName, SchoolClass $group): Student
    {
        $student = new Student(['first_name' => $firstName, 'last_name' => 'Koné', 'birth_date' => '2025-06-01', 'gender' => 'M']);
        $student->school_id = $this->school->id;
        $student->save();
        $student->classes()->attach($group->id);

        return $student;
    }

    private function diaper(string $time): void
    {
        $this->actingAs($this->auxiliary)->post(route('app.creche.journal.store'), [
            'event_type' => 'diaper', 'group' => $this->babies->id, 'student_ids' => [$this->adam->id], 'start_time' => $time, 'kind' => 'urine',
        ])->assertSessionHasNoErrors();
    }

    private function couches(): ChildSupply
    {
        return ChildSupply::where('item', 'Couches')->firstOrFail();
    }

    // ------------------------------------------------------------------

    public function test_auxiliary_tracks_a_supply_and_its_movements(): void
    {
        $this->actingAs($this->auxiliary)->get(route('app.creche.supplies.index', $this->adam))->assertOk()->assertSee('Aucune fourniture suivie');

        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.store', $this->adam), [
            'item' => 'Lait', 'unit' => 'boîtes', 'quantity' => 2, 'alert_threshold' => 1,
        ])->assertSessionHasNoErrors();
        $lait = ChildSupply::firstOrFail();
        $this->assertSame(2, $lait->quantity);
        $this->assertSame('boîtes', $lait->unit);

        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.move', $lait), ['type' => 'in', 'quantity' => 3, 'note' => 'Apporté par la mère'])->assertSessionHasNoErrors();
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.move', $lait), ['type' => 'out', 'quantity' => 10])->assertSessionHasNoErrors();
        $this->assertSame(0, $lait->fresh()->quantity, 'Le stock ne descend jamais sous zéro.');
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.move', $lait), ['type' => 'adjust', 'quantity' => 4])->assertSessionHasNoErrors();
        $this->assertSame(4, $lait->fresh()->quantity);
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.move', $lait), ['type' => 'in', 'quantity' => 0])->assertSessionHasErrors('quantity');

        $this->assertSame([2, 3, -5, 4], ChildSupplyMovement::orderBy('id')->pluck('quantity')->all());
        $this->assertSame(4, ActivityLog::where('action', 'like', 'creche.supply.%')->count());

        // Doublon refusé
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.store', $this->adam), ['item' => 'Lait'])->assertSessionHasErrors('item');
        $this->actingAs($this->auxiliary)->get(route('app.creche.supplies.index', $this->adam))->assertOk()->assertSee('Apporté par la mère');
    }

    public function test_diapers_are_counted_and_parents_warned_once_below_threshold(): void
    {
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.store', $this->adam), ['item' => 'Couches', 'quantity' => 5, 'alert_threshold' => 3]);

        $this->diaper('08:00');
        $this->diaper('09:00');
        $this->assertSame(3, $this->couches()->quantity);
        $sms = SmsLog::where('trigger_type', 'creche_supply')->get();
        $this->assertCount(1, $sms);
        $this->assertSame('Le stock de couches de Adam est faible (3 restant(s)). Merci d\'en apporter. Les Mirabelles', $sms->first()->message);

        // Pas de nouvelle alerte tant que le stock n'a pas été réapprovisionné
        $this->diaper('09:30');
        $this->assertSame(1, SmsLog::where('trigger_type', 'creche_supply')->count());

        // Change supprimé : la couche revient au stock
        $last = CareEvent::latest('id')->firstOrFail();
        $this->actingAs($this->auxiliary)->delete(route('app.creche.journal.destroy', $last));
        $this->assertSame(3, $this->couches()->quantity);

        // Réapprovisionnement puis nouvelle baisse : nouvelle alerte
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.move', $this->couches()), ['type' => 'in', 'quantity' => 1]);
        $this->assertNull($this->couches()->low_stock_notified_at);
        $this->diaper('10:00');
        $this->assertSame(2, SmsLog::where('trigger_type', 'creche_supply')->count());
    }

    public function test_low_supplies_show_up_for_staff_and_parents(): void
    {
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.store', $this->adam), ['item' => 'Couches', 'quantity' => 2, 'alert_threshold' => 3]);
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.store', $this->adam), ['item' => 'Lingettes', 'quantity' => 40, 'alert_threshold' => 5]);

        $this->actingAs($this->auxiliary)->get(route('app.creche.journal'))->assertOk()->assertSee('Fournitures à réclamer aux parents')->assertSee('Adam : Couches (2)');
        $this->actingAs($this->auxiliary)->get(route('app.creche.supplies.overview'))->assertOk()->assertSee('À réclamer aux parents (1)');
        $this->actingAs($this->parent)->get(route('parent.creche.day', $this->adam->id))
            ->assertOk()->assertSee('À apporter à la crèche')->assertSee('Couches — il en reste 2')->assertDontSee('Lingettes — il en reste');
    }

    public function test_supplies_respect_groups_schools_and_settings(): void
    {
        $sarah = $this->makeChild('Sarah', SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Petits', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']));
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.store', $sarah), ['item' => 'Couches'])->assertForbidden();

        $other = School::create(['name' => 'Autre', 'slug' => 'autre', 'status' => 'active', 'structures' => ['creche']]);
        $director = new User(['first_name' => 'D', 'last_name' => 'D', 'email' => 'd2@example.test', 'password' => bcrypt('x')]);
        $director->role = 'school_admin';
        $director->school_id = $other->id;
        $director->save();
        $this->actingAs($this->auxiliary)->post(route('app.creche.supplies.store', $this->adam), ['item' => 'Couches', 'quantity' => 4]);
        $this->actingAs($director)->post(route('app.creche.supplies.move', $this->couches()), ['type' => 'adjust', 'quantity' => 99])->assertNotFound();
        $this->assertSame(4, $this->couches()->quantity);

        // Sans fourniture « à décompter », les changes ne touchent pas au stock
        $this->school->update(['settings' => ['creche' => ['diaper_supply_item' => '']]]);
        $this->diaper('09:00');
        $this->assertSame(4, $this->couches()->quantity);
    }
}
