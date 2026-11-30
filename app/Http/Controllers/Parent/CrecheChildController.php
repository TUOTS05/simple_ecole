<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CareDocument;
use App\Models\CareDocumentSignature;
use App\Models\CareEvent;
use App\Models\CareIncident;
use App\Models\ChildCareProfile;
use App\Models\CrecheAttendance;
use App\Models\DevelopmentObservation;
use App\Models\Student;
use App\Services\CareDocumentService;
use App\Support\PrivateFiles;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Espace parent > « Mon enfant à la crèche » (§30) : profil et habitudes, présence,
 * historique par rubrique, incidents (selon la politique de l'école), documents à signer.
 * Un parent n'accède qu'à ses propres enfants, en lecture seule sauf :
 *  - les « particularités / habitudes » qu'il communique à l'équipe (§7) ;
 *  - ses réponses aux autorisations (définitives).
 */
class CrecheChildController extends Controller
{
    public const TABS = [
        'profile' => 'Profil',
        'presence' => 'Présence',
        'history' => 'Historique',
        'incidents' => 'Incidents',
        'documents' => 'Documents',
    ];

    /** Rubriques de l'historique (§30 : repas, biberons, sommeil, changes, activités, observations). */
    public const RUBRICS = [
        'meal' => ['meal', 'snack'],
        'bottle' => ['bottle'],
        'sleep' => ['sleep'],
        'diaper' => ['diaper', 'hygiene'],
        'activity' => ['activity'],
        'observation' => ['observation', 'other'],
    ];

    public function show(Request $request, $studentId)
    {
        $student = $this->child($request, $studentId);
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'profile';
        $data = ['student' => $student, 'tab' => $tab, 'tabs' => self::TABS];

        $data += match ($tab) {
            'profile' => [
                'profile' => $student->careProfile ?? new ChildCareProfile,
                'pickups' => $student->authorizedPickups()->orderBy('last_name')->get(),
                'development' => DevelopmentObservation::where('student_id', $student->id)->orderByDesc('observed_on')->get()->unique('domain'),
                'supplies' => $student->supplies()->orderBy('item')->get(),
            ],
            'presence' => [
                'attendances' => CrecheAttendance::where('student_id', $student->id)->orderByDesc('date')->paginate(31)->withQueryString(),
            ],
            'history' => $this->history($request, $student),
            'incidents' => [
                'incidents' => $student->school?->setting('creche.incidents_parent_visibility') === 'validated'
                    ? CareIncident::where('student_id', $student->id)->where('status', 'validated')->orderByDesc('occurred_on')->orderByDesc('occurred_at')->get()
                    : null,
            ],
            'documents' => [
                'documents' => $this->documentsFor($student),
                'signatures' => CareDocumentSignature::where('student_id', $student->id)->get()->keyBy('care_document_id'),
            ],
        };

        return view('parent.creche.child', $data);
    }

    /** Le parent communique les habitudes importantes de son enfant (§7, « Particularités »). */
    public function updateParticularities(Request $request, $studentId)
    {
        $student = $this->child($request, $studentId);
        $data = $request->validate(['particularities' => 'nullable|string|max:2000']);

        $profile = $student->careProfile ?? new ChildCareProfile;
        $before = $profile->particularities;
        $profile->particularities = $data['particularities'] ?? null;
        $profile->school_id = $student->school_id;
        $profile->student_id = $student->id;
        $profile->updated_by = $request->user()->id;
        $profile->save();

        ActivityLog::audit('creche.profile.parent_updated', "Habitudes de {$student->first_name} {$student->last_name} mises à jour par un parent", $student,
            ['fields' => ['particularities'], 'before' => $before]);

        return redirect()->route('parent.creche.child', ['student' => $student->id, 'tab' => 'profile'])
            ->with('success', 'Merci ! L\'équipe de la crèche est informée.');
    }

    public function document(Request $request, $studentId, CareDocument $document)
    {
        $student = $this->child($request, $studentId);
        $this->ensureConcerns($document, $student);

        return view('parent.creche.document', [
            'student' => $student,
            'document' => $document,
            'signature' => CareDocumentSignature::where('care_document_id', $document->id)->where('student_id', $student->id)->first(),
        ]);
    }

    public function documentFile(Request $request, $studentId, CareDocument $document)
    {
        $student = $this->child($request, $studentId);
        $this->ensureConcerns($document, $student);

        return PrivateFiles::response($document->file_path, $document->file_name);
    }

    public function sign(Request $request, $studentId, CareDocument $document, CareDocumentService $documents)
    {
        $student = $this->child($request, $studentId);
        $this->ensureConcerns($document, $student);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'refused'])],
            'signed_name' => 'required|string|max:150',
            'read' => 'accepted',
            'signature' => 'nullable|string|max:300000',
        ], [
            'decision.required' => 'Indiquez si vous acceptez ou refusez.',
            'signed_name.required' => 'Tapez votre nom complet pour signer.',
            'read.accepted' => 'Confirmez avoir lu le document.',
        ]);

        try {
            $documents->sign($document, $student, $request->user(), $data['decision'], trim($data['signed_name']), $data['signature'] ?: null, (string) $request->ip(), $request->userAgent());
        } catch (DomainException $e) {
            return back()->withErrors(['signature' => $e->getMessage()])->withInput();
        }

        return redirect()->route('parent.creche.document', ['student' => $student->id, 'document' => $document->id])
            ->with('success', 'Votre réponse a été enregistrée. Merci !');
    }

    /** Documents publiés qui concernent l'enfant (toute la crèche, son groupe, lui). */
    private function documentsFor(Student $student)
    {
        return CareDocument::where('school_id', $student->school_id)->latest()->get()
            ->filter(fn (CareDocument $d) => $d->concerns($student))->values();
    }

    private function history(Request $request, Student $student): array
    {
        $rubric = array_key_exists($request->query('rubric'), self::RUBRICS) ? $request->query('rubric') : 'meal';
        $days = in_array((int) $request->query('days'), [7, 30, 90], true) ? (int) $request->query('days') : 7;

        return [
            'rubric' => $rubric,
            'days' => $days,
            'events' => CareEvent::where('student_id', $student->id)->whereIn('event_type', self::RUBRICS[$rubric])
                ->whereDate('event_date', '>=', today()->subDays($days - 1))
                ->orderByDesc('event_date')->orderByDesc('start_time')->get()
                ->groupBy(fn (CareEvent $e) => $e->event_date->toDateString()),
        ];
    }

    /** Document destiné à l'enfant, ou déjà signé pour lui (il reste consultable). */
    private function ensureConcerns(CareDocument $document, Student $student): void
    {
        $signed = CareDocumentSignature::where('care_document_id', $document->id)->where('student_id', $student->id)->exists();
        abort_unless($document->school_id === $student->school_id && ($signed || $document->concerns($student)), 404);
    }

    private function child(Request $request, $studentId): Student
    {
        $student = $request->user()->children()->where('students.id', $studentId)->with(['school', 'classes'])->firstOrFail();
        abort_unless($student->crecheClass() || $student->hasCrecheHistory(), 404);

        return $student;
    }
}
