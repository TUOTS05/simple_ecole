<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AuthorizedPickup;
use App\Models\CareDocument;
use App\Models\CareDocumentSignature;
use App\Models\CareEvent;
use App\Models\CareStaffAssignment;
use App\Models\ChildCareProfile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Module Crèche — lot 11 : portail parent complet (profil, présence, historique, incidents,
 * documents) et autorisations parentales signées en ligne.
 */
class CrecheParentPortalTest extends TestCase
{
    use RefreshDatabase;

    /** PNG 1×1 valide, comme une signature tracée minuscule. */
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private School $school;

    private User $manager;

    private User $parent;

    private SchoolClass $babies;

    private SchoolClass $toddlers;

    private Student $adam;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Carbon::setTestNow('2026-11-30 16:00:00');

        $this->school = School::create(['name' => 'Les Mirabelles', 'slug' => 'les-mirabelles', 'status' => 'active', 'structures' => ['creche']]);
        SchoolYear::create(['school_id' => $this->school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $this->babies = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Bébés', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']);
        $this->toddlers = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Petits', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche']);
        $this->manager = $this->makeUser('care_manager', 'resp@example.test');

        $this->adam = $this->makeChild('Adam', $this->babies);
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
        $user = new User(['first_name' => 'Fatou', 'last_name' => 'Koné', 'email' => $email, 'password' => bcrypt('password')]);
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

    private function publish(array $data, ?UploadedFile $file = null): CareDocument
    {
        $this->actingAs($this->manager)->post(route('app.creche.documents.store'), array_merge([
            'title' => 'Autorisation photo', 'category' => 'photo', 'body' => 'J\'autorise la crèche à photographier mon enfant.',
            'scope' => 'all', 'requires_signature' => '1',
        ], $data) + ($file ? ['file' => $file] : []))->assertSessionHasNoErrors();

        return CareDocument::latest('id')->firstOrFail();
    }

    private function sign(CareDocument $document, array $data = []): TestResponse
    {
        return $this->actingAs($this->parent)->post(route('parent.creche.document.sign', ['student' => $this->adam->id, 'document' => $document->id]), array_merge([
            'decision' => 'accepted', 'signed_name' => 'Fatou Koné', 'read' => '1', 'signature' => self::PNG,
        ], $data));
    }

    // ------------------------------------------------------------------
    // Portail parent
    // ------------------------------------------------------------------

    public function test_parent_hub_shows_profile_presence_and_history(): void
    {
        $profile = new ChildCareProfile(['allergies' => 'Arachide', 'comforter' => 'Lapin bleu']);
        $profile->school_id = $this->school->id;
        $profile->student_id = $this->adam->id;
        $profile->save();
        $pickup = new AuthorizedPickup(['first_name' => 'Mariam', 'last_name' => 'Koné', 'relationship' => 'Tante', 'status' => 'authorized']);
        $pickup->school_id = $this->school->id;
        $pickup->student_id = $this->adam->id;
        $pickup->save();
        foreach ([['2026-11-27', 'meal', ['appreciation' => 'all']], ['2026-11-30', 'bottle', ['consumed' => 120]], ['2026-11-01', 'meal', ['appreciation' => 'half']]] as [$date, $type, $data]) {
            $event = new CareEvent(['event_type' => $type, 'event_date' => $date, 'start_time' => '11:30', 'quantity' => $type === 'bottle' ? 150 : null, 'data' => $data]);
            $event->school_id = $this->school->id;
            $event->student_id = $this->adam->id;
            $event->school_class_id = $this->babies->id;
            $event->save();
        }

        $this->actingAs($this->parent)->get(route('parent.child.details', $this->adam->id))->assertOk()->assertSee('Adam à la crèche');

        $this->actingAs($this->parent)->get(route('parent.creche.child', $this->adam->id))
            ->assertOk()->assertSee('Arachide')->assertSee('Lapin bleu')->assertSee('Mariam Koné');

        // Historique : repas des 7 derniers jours (pas celui du 1er novembre)
        $this->actingAs($this->parent)->get(route('parent.creche.child', ['student' => $this->adam->id, 'tab' => 'history', 'rubric' => 'meal']))
            ->assertOk()->assertSee('Tout mangé')->assertDontSee('Moitié');
        $this->actingAs($this->parent)->get(route('parent.creche.child', ['student' => $this->adam->id, 'tab' => 'history', 'rubric' => 'meal', 'days' => 30]))
            ->assertOk()->assertSee('Moitié');
        $this->actingAs($this->parent)->get(route('parent.creche.child', ['student' => $this->adam->id, 'tab' => 'history', 'rubric' => 'bottle']))
            ->assertOk()->assertSee('bu 120 ml');

        $this->actingAs($this->parent)->get(route('parent.creche.child', ['student' => $this->adam->id, 'tab' => 'presence']))->assertOk()->assertSee('Aucune présence');
        $this->actingAs($this->parent)->get(route('parent.creche.child', ['student' => $this->adam->id, 'tab' => 'incidents']))->assertOk()->assertSee('Aucun incident');

        // Un autre enfant : introuvable
        $sarah = $this->makeChild('Sarah', $this->babies);
        $this->actingAs($this->parent)->get(route('parent.creche.child', $sarah->id))->assertNotFound();
    }

    public function test_parent_shares_habits_with_the_team(): void
    {
        $this->actingAs($this->parent)->put(route('parent.creche.particularities', $this->adam->id), ['particularities' => 'S\'endort avec une berceuse.'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame('S\'endort avec une berceuse.', $this->adam->fresh()->careProfile->particularities);
        $this->assertSame(1, ActivityLog::where('action', 'creche.profile.parent_updated')->count());
        $this->actingAs($this->manager)->get(route('app.creche.children.show', $this->adam))->assertOk()->assertSee('S&#039;endort avec une berceuse.', false);
    }

    // ------------------------------------------------------------------
    // Documents et autorisations signées
    // ------------------------------------------------------------------

    public function test_parent_signs_an_authorization_once_and_the_crèche_follows_answers(): void
    {
        $sarah = $this->makeChild('Sarah', $this->babies);
        $document = $this->publish([]);

        $this->actingAs($this->parent)->get(route('parent.child.details', $this->adam->id))->assertSee('1 document(s) à signer');
        $this->actingAs($this->parent)->get(route('parent.creche.child', ['student' => $this->adam->id, 'tab' => 'documents']))
            ->assertOk()->assertSee('Autorisation photo')->assertSee('À signer');

        $this->sign($document)->assertRedirect(route('parent.creche.document', ['student' => $this->adam->id, 'document' => $document->id]));

        $signature = CareDocumentSignature::firstOrFail();
        $this->assertSame('accepted', $signature->decision);
        $this->assertSame('Fatou Koné', $signature->signed_name);
        $this->assertSame($document->contentHash(), $signature->content_hash);
        Storage::disk('local')->assertExists($signature->signature_path);
        $this->assertSame(1, ActivityLog::where('action', 'creche.document.signed')->count());

        // Définitive
        $this->sign($document, ['decision' => 'refused'])->assertSessionHasErrors('signature');
        $this->assertSame(1, CareDocumentSignature::count());

        // Suivi côté crèche : Adam a répondu, Sarah est en attente
        $this->actingAs($this->manager)->get(route('app.creche.documents.show', $document))
            ->assertOk()->assertSee('Réponses (1 / 2)')->assertSee('Acceptée')->assertSee('En attente');
        $this->actingAs($this->manager)->get(route('app.creche.documents.signature', $signature))->assertOk();

        // Document modifié après la signature : signalé
        $document->update(['body' => 'Texte changé']);
        $this->actingAs($this->manager)->get(route('app.creche.documents.show', $document))->assertSee('Document modifié depuis la signature');
    }

    public function test_signing_requires_reading_a_name_and_a_valid_drawing(): void
    {
        $document = $this->publish([]);

        $this->sign($document, ['read' => null, 'signed_name' => ''])->assertSessionHasErrors(['read', 'signed_name']);
        $this->sign($document, ['signature' => 'data:image/png;base64,PHN2Zz4='])->assertSessionHasErrors('signature');
        $this->assertSame(0, CareDocumentSignature::count());

        // Sans dessin, le nom tapé suffit
        $this->sign($document, ['signature' => ''])->assertSessionHasNoErrors();
        $this->assertNull(CareDocumentSignature::firstOrFail()->signature_path);

        // Une information ne se signe pas
        $info = $this->publish(['title' => 'Menu de la semaine', 'category' => 'info', 'requires_signature' => '0']);
        $this->sign($info)->assertSessionHasErrors('signature');
    }

    public function test_documents_reach_only_the_targeted_children(): void
    {
        $sarah = $this->makeChild('Sarah', $this->toddlers);
        $groupDoc = $this->publish(['title' => 'Sortie au parc', 'category' => 'outing', 'scope' => 'group', 'school_class_id' => $this->toddlers->id]);
        $childDoc = $this->publish(['title' => 'Autorisation de soins', 'category' => 'care', 'scope' => 'child', 'student_id' => $this->adam->id]);

        $this->actingAs($this->parent)->get(route('parent.creche.child', ['student' => $this->adam->id, 'tab' => 'documents']))
            ->assertOk()->assertSee('Autorisation de soins')->assertDontSee('Sortie au parc');
        $this->actingAs($this->parent)->get(route('parent.creche.document', ['student' => $this->adam->id, 'document' => $groupDoc->id]))->assertNotFound();
        $this->sign($groupDoc)->assertNotFound();

        $this->actingAs($this->manager)->get(route('app.creche.documents.show', $childDoc))->assertSee('Réponses (0 / 1)');
    }

    public function test_pdf_documents_stay_private_and_management_only(): void
    {
        $document = $this->publish(['body' => ''], UploadedFile::fake()->create('reglement.pdf', 100, 'application/pdf'));
        Storage::disk('local')->assertExists($document->file_path);

        $this->actingAs($this->parent)->get(route('parent.creche.document.file', ['student' => $this->adam->id, 'document' => $document->id]))->assertOk();
        $this->actingAs($this->manager)->get(route('app.creche.documents.file', $document))->assertOk();

        $this->actingAs($this->manager)->post(route('app.creche.documents.store'), [
            'title' => 'X', 'category' => 'other', 'scope' => 'all', 'file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
        ])->assertSessionHasErrors('file');

        $auxiliary = $this->makeUser('care_staff', 'aux@example.test');
        CareStaffAssignment::create(['school_id' => $this->school->id, 'school_class_id' => $this->babies->id, 'user_id' => $auxiliary->id]);
        $this->actingAs($auxiliary)->get(route('app.creche.documents.index'))->assertForbidden();

        // Retrait : plus visible des parents, réponses conservées
        $this->actingAs($this->manager)->delete(route('app.creche.documents.destroy', $document))->assertRedirect();
        $this->actingAs($this->parent)->get(route('parent.creche.document', ['student' => $this->adam->id, 'document' => $document->id]))->assertNotFound();
    }
}
