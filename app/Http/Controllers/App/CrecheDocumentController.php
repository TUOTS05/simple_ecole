<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CareDocument;
use App\Models\CareDocumentSignature;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\CareDocumentService;
use App\Support\PrivateFiles;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Crèche > Documents : autorisations parentales et documents publiés aux parents, avec le
 * suivi des réponses enfant par enfant. Réservé à la gestion de la crèche.
 */
class CrecheDocumentController extends Controller
{
    public function __construct(private CareDocumentService $documents) {}

    public function index()
    {
        $school = $this->school();
        $documents = CareDocument::where('school_id', $school->id)->with(['schoolClass', 'student'])->withCount('signatures')->latest()->paginate(20);

        return view('app.creche.documents.index', [
            'documents' => $documents,
            'expected' => $documents->mapWithKeys(fn (CareDocument $d) => [$d->id => $this->documents->children($d)->count()]),
        ]);
    }

    public function create()
    {
        $school = $this->school();

        return view('app.creche.documents.create', [
            'groups' => SchoolClass::where('school_id', $school->id)->creche()->orderBy('name')->get(),
            'children' => Student::where('school_id', $school->id)
                ->inGroups(SchoolClass::where('school_id', $school->id)->creche()->pluck('id')->all())
                ->orderBy('last_name')->orderBy('first_name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $school = $this->school();

        $data = $request->validate([
            'title' => 'required|string|max:150',
            'category' => ['required', Rule::in(array_keys(CareDocument::CATEGORIES))],
            'body' => 'nullable|required_without:file|string|max:10000',
            'file' => 'nullable|file|mimes:pdf|max:5120',
            'scope' => ['required', Rule::in(array_keys(CareDocument::SCOPES))],
            'school_class_id' => ['nullable', 'required_if:scope,group', Rule::exists('school_classes', 'id')->where('school_id', $school->id)->where('cycle', 'creche')],
            'student_id' => ['nullable', 'required_if:scope,child', Rule::exists('students', 'id')->where('school_id', $school->id)],
            'requires_signature' => 'nullable|boolean',
        ], [
            'body.required_without' => 'Écrivez le texte du document ou joignez un PDF.',
            'file.mimes' => 'Le fichier joint doit être un PDF.',
            'school_class_id.required_if' => 'Choisissez le groupe.',
            'student_id.required_if' => 'Choisissez l\'enfant.',
        ]);
        $data['requires_signature'] = $request->boolean('requires_signature');

        $document = $this->documents->publish($school, $request->user(), $data, $request->file('file'));

        return redirect()->route('app.creche.documents.show', $document)->with('success', '✅ Document publié aux parents concernés.');
    }

    public function show(CareDocument $document)
    {
        $this->authorizeDocument($document);
        $signatures = $document->signatures()->with('parent')->get()->keyBy('student_id');
        $children = $this->documents->children($document);

        return view('app.creche.documents.show', [
            'document' => $document->load(['schoolClass', 'student', 'author']),
            'children' => $children,
            'signatures' => $signatures,
            // Réponses d'enfants qui ne sont plus concernés (sortis du groupe, passés en maternelle)
            'otherSignatures' => $signatures->except($children->pluck('id')->all()),
            'currentHash' => $document->contentHash(),
        ]);
    }

    public function file(CareDocument $document)
    {
        $this->authorizeDocument($document);

        return PrivateFiles::response($document->file_path, $document->file_name);
    }

    public function signatureImage(CareDocumentSignature $signature)
    {
        $this->school();
        abort_unless($signature->school_id === session('current_school_id'), 404);

        return PrivateFiles::response($signature->signature_path);
    }

    /** Retrait d'un document (archive) : les réponses déjà données restent conservées. */
    public function destroy(CareDocument $document)
    {
        $this->authorizeDocument($document);
        $document->delete();

        ActivityLog::audit('creche.document.archived', "Document retiré : {$document->title}", $document, []);

        return redirect()->route('app.creche.documents.index')->with('success', 'Document retiré : les parents ne le voient plus, les réponses sont conservées.');
    }

    private function authorizeDocument(CareDocument $document): void
    {
        $this->school();
        abort_unless($document->school_id === session('current_school_id'), 404);
    }

    private function school(): School
    {
        $school = School::findOrFail(session('current_school_id'));
        abort_unless($school->isCreche(), 404);

        return $school;
    }
}
