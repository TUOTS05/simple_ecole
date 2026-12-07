<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\CashSession;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Services\PaymentReceiptService;
use App\Services\StudentCardService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $schoolId = session('current_school_id');

        $query = Payment::where('school_id', $schoolId)
            ->with(['enrollment.student', 'receivedBy', 'studentInstallment', 'enrollment.schoolClass']);

        if ($request->filled('school_year_id')) {
            $query->whereHas('enrollment', function ($q) use ($request) {
                $q->where('school_year_id', $request->school_year_id);
            });
        }

        if ($request->filled('payment_type')) {
            $query->where('payment_type', $request->payment_type);
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('payment_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('payment_date', '<=', $request->date_to);
        }

        // ✅ AJOUT DU FILTRE PAR CLASSE
        if ($request->filled('class_id')) {
            $query->whereHas('enrollment', function ($q) use ($request) {
                $q->where('school_class_id', $request->class_id);
            });
        }

        $payments = $query->orderBy('payment_date', 'desc')->paginate(15);
        $payments->appends($request->query());

        // ✅ AJOUT : Récupérer les classes pour le menu déroulant
        $classes = SchoolClass::where('school_id', $schoolId)->orderBy('name')->get();
        $schoolYears = SchoolYear::where('school_id', $schoolId)->orderBy('start_date', 'desc')->get();

        return view('app.payments.index', compact('payments', 'classes', 'schoolYears'));
    }

    /**
     * Formulaire d'encaissement : l'élève est retrouvé par son matricule, lui seul est affiché
     * avec toutes ses échéances impayées, années antérieures comprises.
     */
    public function create(Request $request)
    {
        $schoolId = (int) session('current_school_id');

        // Arrivée depuis un bouton « Payer » (dossier élève, inscriptions, tableau de bord) :
        // l'élève visé est chargé d'office, sans ressaisir son matricule.
        $enrollment = $this->resolvePrefillEnrollment(
            $schoolId, $request->integer('enrollment_id'), $request->integer('student_id'), $request->integer('school_year_id')
        );

        $selectedStudentId = $enrollment?->student_id;
        // Inscription précise demandée (« Payer » d'une inscription) : ses échéances sont cochées d'abord.
        $selectedEnrollmentId = $request->integer('enrollment_id') ? $enrollment?->id : null;
        $selectedPaymentType = $request->get('payment_type');
        $cashBlocked = CashSession::blockedReason($schoolId);

        return view('app.payments.create', compact(
            'selectedStudentId', 'selectedEnrollmentId', 'selectedPaymentType', 'cashBlocked'
        ));
    }

    /**
     * Inscription à pré-sélectionner : par enrollment_id, ou par élève (année demandée, sinon
     * année active, sinon sa dernière inscription). Limitée à l'école courante.
     */
    private function resolvePrefillEnrollment($schoolId, int $enrollmentId, int $studentId, int $yearId = 0): ?Enrollment
    {
        $query = Enrollment::where('school_id', $schoolId)->with('schoolClass');

        if ($enrollmentId) {
            return $query->whereKey($enrollmentId)->first();
        }

        if (! $studentId) {
            return null;
        }

        $query->where('student_id', $studentId);
        $yearId = $yearId ?: SchoolYear::where('school_id', $schoolId)->where('is_active', true)->value('id');

        return (clone $query)->where('school_year_id', $yearId)->first()
            ?? $query->latest('id')->first();
    }

    /**
     * Recherche d'un élève par matricule depuis le formulaire de paiement (ou par identifiant
     * quand on arrive d'un bouton « Payer ») : renvoie sa fiche et toutes ses échéances impayées,
     * toutes années confondues, de la plus ancienne à la plus lointaine.
     */
    public function lookupByMatricule(Request $request)
    {
        $schoolId = (int) session('current_school_id');
        $matricule = trim((string) $request->query('matricule', ''));
        $studentId = $request->integer('student_id');

        if ($matricule === '' && ! $studentId) {
            return response()->json(['message' => 'Saisissez un matricule.'], 422);
        }

        $student = Student::where('school_id', $schoolId)
            ->when($studentId, fn ($q) => $q->whereKey($studentId), fn ($q) => $q->where('matricule', $matricule))
            ->first();
        if (! $student) {
            return response()->json(['message' => $studentId ? 'Élève introuvable.' : "Aucun élève ne porte le matricule « {$matricule} »."], 404);
        }

        $name = trim($student->last_name.' '.$student->first_name);

        $enrollments = Enrollment::where('school_id', $schoolId)->where('student_id', $student->id)
            ->with(['schoolYear', 'schoolClass'])->get()
            ->sortByDesc(fn ($e) => $e->schoolYear?->start_date)->values();
        if ($enrollments->isEmpty()) {
            return response()->json(['message' => $name.' n\'a aucune inscription.'], 404);
        }

        // Inscription de référence : celle de l'année active, sinon la plus récente.
        $current = $enrollments->first(fn ($e) => (bool) $e->schoolYear?->is_active) ?? $enrollments->first();

        // Échéancier jamais généré pour l'année en cours : on le crée à la volée. On ne le fait pas
        // pour les années passées, pour ne pas faire apparaître d'arriérés qui n'ont jamais existé.
        if ($current->schoolYear?->is_active && $current->schoolClass && $current->schoolClass->total_tuition > 0
            && ! StudentInstallment::where('enrollment_id', $current->id)->exists()) {
            StudentInstallment::generateScheduleFor($current, $current->schoolClass, $current->enrollment_date);
        }

        $today = today();
        $byId = $enrollments->keyBy('id');
        $currentStart = $current->schoolYear?->start_date;

        $installments = StudentInstallment::whereIn('enrollment_id', $enrollments->pluck('id'))
            ->where('status', '!=', 'paid')
            ->orderBy('due_date')->orderBy('id')
            ->get()
            ->filter(fn ($inst) => (float) $inst->amount > (float) $inst->paid_amount)
            ->map(function ($inst) use ($byId, $today, $current, $currentStart) {
                $enrollment = $byId[$inst->enrollment_id];
                $yearStart = $enrollment->schoolYear?->start_date;

                return [
                    'id' => $inst->id,
                    'enrollment_id' => $enrollment->id,
                    'year' => $enrollment->schoolYear?->name,
                    'class' => $enrollment->schoolClass?->name,
                    'description' => $inst->description,
                    'type' => $inst->type,
                    'due_date' => $inst->due_date?->format('d/m/Y'),
                    'amount' => (float) $inst->amount,
                    'paid_amount' => (float) $inst->paid_amount,
                    'remaining' => (float) $inst->amount - (float) $inst->paid_amount,
                    // Arriéré d'une année antérieure / échéance déjà exigible / échéance à venir (avance)
                    'prior_year' => $enrollment->id !== $current->id && $yearStart && $currentStart && $yearStart < $currentStart,
                    'due' => ! $inst->due_date || $inst->due_date->lte($today),
                ];
            })->values();

        return response()->json([
            'student' => [
                'id' => $student->id,
                'matricule' => $student->matricule,
                'name' => $name,
                'gender' => $student->gender,
                'birth_date' => $student->birth_date?->format('d/m/Y'),
                'status' => $student->status,
                'photo_url' => $student->photo && $request->user()->can('viewPhoto', $student) ? route('app.students.photo', $student) : null,
                'class' => $current->schoolClass?->name,
                'year' => $current->schoolYear?->name,
                'father_name' => $student->father_name,
                'father_phone' => $student->father_phone,
                'mother_name' => $student->mother_name,
                'mother_phone' => $student->mother_phone,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'address' => $student->current_address,
            ],
            'installments' => $installments,
            'totals' => [
                'remaining' => $installments->sum('remaining'),
                'due' => $installments->where('due', true)->sum('remaining'),
                'prior_years' => $installments->where('prior_year', true)->sum('remaining'),
            ],
        ]);
    }

    /**
     * Encaisse un versement réparti sur les échéances cochées, de la plus ancienne à la plus
     * lointaine. Le montant peut solder une échéance, n'en couvrir qu'une partie (paiement
     * partiel) ou déborder sur les échéances à venir (paiement par avance, partiel ou total).
     * Une ligne de paiement est créée par échéance touchée, toutes sur le même reçu.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'student_id' => 'required|integer',
            'installment_ids' => 'required|array|min:1',
            'installment_ids.*' => 'integer|distinct',
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'required|string|in:'.implode(',', array_keys(CashSession::METHODS)),
            'reference' => 'nullable|string',
            'notes' => 'nullable|string',
        ], [
            'student_id.required' => 'Recherchez d\'abord l\'élève par son matricule.',
            'installment_ids.required' => 'Cochez au moins une échéance à régler.',
        ]);

        // Cloisonnement à l'école courante (StudentPolicy) : un utilisateur ne peut pas soumettre
        // l'identifiant d'un élève d'une autre école ; les échéances doivent être celles de l'élève.
        $student = Student::findOrFail($validated['student_id']);
        abort_unless($request->user()->can('view', $student), 404);
        $school = $student->school;

        // Caisse par journée : aucun encaissement sans caisse du jour ouverte ; le paiement y est rattaché.
        $cashSession = CashSession::openFor((int) $student->school_id);
        if (! $cashSession) {
            return back()->withErrors(['cash' => CashSession::blockedReason((int) $student->school_id)])->withInput();
        }

        $fcfa = fn ($v) => number_format($v, 0, ',', ' ').' FCFA';
        $amount = (float) $validated['amount'];
        $ids = array_map('intval', $validated['installment_ids']);

        $lines = DB::transaction(function () use ($validated, $student, $cashSession, $amount, $ids, $fcfa) {
            $installments = StudentInstallment::whereIn('id', $ids)
                ->whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id)->where('school_id', $student->school_id))
                ->with('enrollment.schoolYear', 'enrollment.schoolClass')
                ->orderBy('due_date')->orderBy('id')
                ->lockForUpdate()
                ->get();
            abort_unless($installments->count() === count($ids), 404);

            $selectedDue = $installments->sum(fn ($inst) => max(0, (float) $inst->amount - (float) $inst->paid_amount));
            if ($amount > $selectedDue) {
                throw ValidationException::withMessages([
                    'amount' => "Le montant saisi ({$fcfa($amount)}) dépasse le reste dû des échéances cochées ({$fcfa($selectedDue)}). "
                        .'Pour un paiement par avance, cochez aussi les échéances à venir.',
                ]);
            }

            $left = $amount;
            $lines = [];
            foreach ($installments as $installment) {
                $remaining = (float) $installment->amount - (float) $installment->paid_amount;
                $paid = min($left, $remaining);
                if ($paid <= 0) {
                    continue;
                }
                $left -= $paid;

                $newPaidAmount = (float) $installment->paid_amount + $paid;
                $settled = $newPaidAmount >= (float) $installment->amount;
                $installment->update(['paid_amount' => $newPaidAmount, 'status' => $settled ? 'paid' : 'partial']);

                $lines[] = [
                    'installment' => $installment,
                    'paid' => $paid,
                    'settled' => $settled,
                    'payment' => Payment::create([
                        'school_id' => $student->school_id,
                        'enrollment_id' => $installment->enrollment_id,
                        'student_installment_id' => $installment->id,
                        'amount' => $paid,
                        // Caisse par journée : un paiement est toujours daté du jour de son
                        // encaissement, la date n'est plus saisie (une date envoyée est ignorée).
                        'payment_date' => today()->toDateString(),
                        'payment_method' => $validated['payment_method'],
                        // Le type découle de l'échéance, il n'est plus fourni par le formulaire.
                        'payment_type' => $installment->type === 'registration' ? 'registration' : 'tuition',
                        'reference' => $validated['reference'] ?? null,
                        'notes' => $validated['notes'] ?? null,
                        'received_by' => auth()->id(),
                        'cash_session_id' => $cashSession->id,
                    ]),
                ];
            }

            // Un seul reçu pour tout le versement : les lignes partagent le même fichier.
            $receiptPath = 'receipts/recu_'.$lines[0]['payment']->id.'_'.time().'.pdf';
            foreach ($lines as $line) {
                $line['payment']->update(['receipt_path' => $receiptPath]);
            }

            return $lines;
        });

        // Paiement des frais d'inscription : l'élève devient actif et sa carte scolaire est générée.
        // QR chiffré (identifiant élève, pas de donnée lisible) et généré localement.
        $cardPath = null;
        foreach ($lines as $line) {
            if ($line['installment']->type === 'registration') {
                $student->update(['status' => 'active']);
                $className = $line['installment']->enrollment->schoolClass->name ?? 'Non assignée';
                $cardPath = app(StudentCardService::class)->generate($student, $school, $className);
            }
        }

        $payments = collect($lines)->pluck('payment');
        $receiptPath = $payments->first()->receipt_path;
        Storage::disk('public')->put($receiptPath, app(PaymentReceiptService::class)->pdf($payments)->output());

        // Message explicite sur l'état de chaque échéance après ce versement.
        $today = today();
        $severalYears = collect($lines)->pluck('installment.enrollment.school_year_id')->unique()->count() > 1;
        $label = fn ($inst) => "« {$inst->description} »".($severalYears && $inst->enrollment->schoolYear ? " ({$inst->enrollment->schoolYear->name})" : '');
        $partial = collect($lines)->contains(fn ($line) => ! $line['settled']);

        if (count($lines) === 1) {
            $inst = $lines[0]['installment'];
            $statusMessage = $lines[0]['settled']
                ? "{$label($inst)} est entièrement réglée ({$fcfa($inst->amount)})."
                : "Paiement partiel : {$fcfa($amount)} versés sur {$label($inst)}. "
                    ."Déjà réglé : {$fcfa($inst->paid_amount)} sur {$fcfa($inst->amount)}. Reste à payer : {$fcfa($inst->amount - $inst->paid_amount)}.";
            if ($inst->due_date && $inst->due_date->gt($today)) {
                $statusMessage .= ' Paiement par avance (échéance du '.$inst->due_date->format('d/m/Y').').';
            }
        } else {
            $parts = collect($lines)->map(function ($line) use ($label, $fcfa, $today) {
                $inst = $line['installment'];
                $advance = $inst->due_date && $inst->due_date->gt($today) ? ' par avance' : '';

                return $line['settled']
                    ? "{$label($inst)} soldée{$advance}"
                    : "{$label($inst)} : paiement partiel{$advance} de {$fcfa($line['paid'])}, reste à payer {$fcfa($inst->amount - $inst->paid_amount)}";
            });
            $statusMessage = "{$fcfa($amount)} répartis sur ".count($lines).' échéances : '.$parts->implode(' ; ').'.';
        }

        return redirect()->route('app.payments.index')
            ->with('payment_success', [
                'receipt_url' => asset('storage/'.$receiptPath),
                'card_url' => $cardPath ? asset('storage/'.$cardPath) : null,
                'partial' => $partial,
                'message' => $statusMessage,
            ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Payment $payment)
    {
        abort_unless(auth()->user()->can('view', $payment), 403);
        $payment->load(['enrollment.student', 'receivedBy', 'studentInstallment']);

        return view('app.payments.show', compact('payment'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Payment $payment)
    {
        abort_unless(auth()->user()->can('view', $payment), 403);

        DB::beginTransaction();
        try {
            // Si le paiement était lié à une échéance, on "rembourse" virtuellement cette échéance
            if ($payment->student_installment_id) {
                $installment = StudentInstallment::find($payment->student_installment_id);
                if ($installment) {
                    $installment->paid_amount -= $payment->amount;

                    if ($installment->paid_amount <= 0) {
                        $installment->paid_amount = 0;
                        $installment->status = 'pending';
                    } else {
                        $installment->status = 'partial';
                    }
                    $installment->save();
                }
            }

            $payment->delete();
            DB::commit();

            return redirect()->route('app.payments.index')
                ->with('success', 'Paiement supprimé et échéance mise à jour !');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'Erreur : '.$e->getMessage()]);
        }
    }

    /**
     * Afficher et télécharger le reçu de paiement en PDF
     */
    public function receipt(Payment $payment)
    {
        abort_unless(auth()->user()->can('view', $payment), 403);

        // Reçu unique pour toutes les échéances réglées lors du même versement.
        $receipts = app(PaymentReceiptService::class);

        return $receipts->pdf($receipts->linesOf($payment))->download($receipts->filename($payment));
    }

    /**
     * Exporter la liste des paiements en format CSV (Compatible Excel)
     */
    public function export(Request $request)
    {
        $schoolId = session('current_school_id');

        // 1. Reproduire la même requête que la méthode index avec les filtres
        $query = Payment::where('school_id', $schoolId)
            ->with(['enrollment.student', 'enrollment.schoolClass', 'studentInstallment', 'receivedBy']);

        if ($request->filled('payment_type')) {
            $query->where('payment_type', $request->payment_type);
        }
        // ✅ AJOUT DU FILTRE PAR CLASSE POUR L'EXPORT DES PAIEMENTS
        if ($request->filled('class_id')) {
            $query->whereHas('enrollment', function ($q) use ($request) {
                $q->where('school_class_id', $request->class_id);
            });
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('payment_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('payment_date', '<=', $request->date_to);
        }

        $payments = $query->orderBy('payment_date', 'desc')->get();

        // 2. Nom du fichier avec la date du jour
        $filename = 'export_paiements_'.date('Y-m-d_His').'.csv';

        // 3. En-têtes HTTP pour forcer le téléchargement
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        // 4. Génération du flux CSV
        $callback = function () use ($payments) {
            $file = fopen('php://output', 'w');

            // ✅ BOM UTF-8 : Indispensable pour qu'Excel lise correctement les accents (é, à, ô)
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // En-têtes des colonnes
            fputcsv($file, [
                'Date du paiement',
                'Nom de l\'élève',
                'Classe',
                'Type',
                'Motif / Échéance',
                'Montant (FCFA)',
                'Méthode',
                'Reçu par',
            ]);

            // Données
            foreach ($payments as $payment) {
                $studentName = trim(($payment->enrollment->student->last_name ?? '').' '.($payment->enrollment->student->first_name ?? ''));
                $className = $payment->enrollment->schoolClass->name ?? 'N/A';
                $type = $payment->payment_type === 'registration' ? 'Inscription' : 'Scolarité';
                $motif = $payment->studentInstallment->description ?? 'Paiement divers';
                $receivedBy = $payment->receivedBy->name ?? ($payment->receivedBy->email ?? 'Système');

                fputcsv($file, [
                    Carbon::parse($payment->payment_date)->format('d/m/Y'),
                    $studentName,
                    $className,
                    $type,
                    $motif,
                    $payment->amount,
                    ucfirst($payment->payment_method ?? 'Espèces'),
                    $receivedBy,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
