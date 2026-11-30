<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\CareEvent;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\CareJournalService;
use App\Services\CrecheAttendanceService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Crèche > Mode hors ligne (§56-57) : une page autonome qui garde la liste du groupe sur
 * l'appareil, met les saisies en file d'attente sans réseau, puis les synchronise.
 *
 * La synchronisation repasse par les mêmes règles et les mêmes droits que la saisie en ligne.
 * Chaque saisie porte un identifiant unique (uuid) : renvoyée deux fois, elle n'est créée
 * qu'une fois. Le départ n'est jamais accepté hors ligne : vérifier la personne exige la liste
 * à jour (révocations, QR désactivés).
 */
class CrecheOfflineController extends Controller
{
    /** Types de saisie acceptés hors ligne (le départ en est volontairement exclu). */
    public const EVENT_TYPES = ['bottle', 'meal', 'snack', 'sleep', 'diaper', 'hygiene', 'activity', 'observation'];

    /** Une saisie du journal peut être synchronisée jusqu'à 7 jours après. */
    public const MAX_AGE_DAYS = 7;

    public function __construct(
        private CareJournalService $journal,
        private CrecheAttendanceService $attendances,
    ) {}

    public function page()
    {
        $this->school();

        return response()->view('app.creche.offline')->header('Cache-Control', 'no-cache');
    }

    /**
     * Service worker limité à la page hors ligne : réseau d'abord, copie locale seulement si le
     * réseau est coupé. Il ne touche à aucune autre requête (pas d'affichage périmé ailleurs).
     */
    public function serviceWorker()
    {
        return response()->view('app.creche.offline-sw', ['pageUrl' => route('app.creche.offline', [], false)])
            ->header('Content-Type', 'application/javascript')
            ->header('Cache-Control', 'no-cache');
    }

    /** Données du groupe à garder sur l'appareil (pas de photo, pas de donnée sensible inutile). */
    public function data(Request $request)
    {
        $school = $this->school();
        $groupIds = $request->user()->accessibleCrecheClassIds();
        $groups = SchoolClass::whereIn('id', $groupIds)->orderBy('name')->get();

        $children = Student::where('school_id', $school->id)->inGroups($groupIds)
            ->with(['classes', 'careProfile', 'crecheAttendances' => fn ($q) => $q->whereDate('date', today())])
            ->orderBy('first_name')->get();

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'today' => today()->toDateString(),
            'user' => $request->user()->first_name,
            'groups' => $groups->map(fn (SchoolClass $g) => ['id' => $g->id, 'name' => $g->name])->all(),
            'children' => $children->map(fn (Student $c) => [
                'id' => $c->id,
                'first_name' => $c->first_name,
                'last_name' => $c->last_name,
                'group_id' => $c->crecheClass()?->id,
                'alert' => $c->careProfile?->hasAlerts() ? trim(collect([$c->careProfile->allergies, $c->careProfile->forbidden_foods])->filter()->implode(' / ')) : null,
                'status' => $c->crecheAttendances->first()?->status,
            ])->all(),
            'lists' => [
                'activity_categories' => (array) $school->setting('creche.activity_categories'),
                'hygiene_types' => (array) $school->setting('creche.hygiene_types'),
                'appreciations' => CareEvent::APPRECIATIONS,
                'diaper_kinds' => CareEvent::DIAPER_KINDS,
            ],
            'can_write' => $request->user()->hasPermission('creche.journal') || $request->user()->hasPermission('creche.manage'),
            'can_attend' => $request->user()->hasPermission('creche.attendance') || $request->user()->hasPermission('creche.manage') || $request->user()->hasPermission('attendances.view'),
        ]);
    }

    /**
     * Synchronisation d'une file de saisies. Chaque élément reçoit son propre résultat :
     * synced, duplicate (déjà reçu), conflict (refusé par une règle) ou invalid.
     */
    public function sync(Request $request)
    {
        $this->school();
        $payload = $request->validate([
            'device_id' => 'required|string|max:64',
            'items' => 'required|array|max:200',
            'items.*.uuid' => 'required|uuid',
            'items.*.kind' => 'required|in:arrival,absence,event',
            'items.*.student_id' => 'required|integer',
            'items.*.date' => 'required|date_format:Y-m-d',
        ]);

        $results = [];
        foreach ($request->input('items') as $item) {
            $results[] = ['uuid' => $item['uuid']] + $this->apply($request, $item, $payload['device_id']);
        }

        return response()->json(['results' => $results]);
    }

    private function apply(Request $request, array $item, string $deviceId): array
    {
        if ($item['kind'] === 'event' && CareEvent::withTrashed()->where('uuid', $item['uuid'])->exists()) {
            return ['status' => 'duplicate'];
        }

        $student = Student::find($item['student_id']);
        if (! $student) {
            return ['status' => 'conflict', 'message' => 'Enfant introuvable.'];
        }

        $date = Carbon::parse($item['date'])->startOfDay();
        if ($date->isFuture()) {
            return ['status' => 'invalid', 'message' => 'Date dans le futur.'];
        }

        try {
            return match ($item['kind']) {
                'arrival' => $this->arrival($request, $student, $item, $date),
                'absence' => $this->absence($request, $student, $item, $date),
                'event' => $this->event($request, $student, $item, $date, $deviceId),
            };
        } catch (DomainException $e) {
            return ['status' => 'conflict', 'message' => $e->getMessage()];
        }
    }

    private function arrival(Request $request, Student $student, array $item, Carbon $date): array
    {
        if (! Gate::allows('recordCrecheAttendance', $student)) {
            return ['status' => 'conflict', 'message' => "Vous n'avez pas accès à {$student->first_name}."];
        }
        if (! $date->isToday()) {
            return ['status' => 'conflict', 'message' => 'Arrivée d\'un jour passé : à corriger par la responsable dans l\'historique du pointage.'];
        }
        $time = preg_match('/^\d{2}:\d{2}$/', (string) ($item['time'] ?? '')) ? $item['time'] : null;

        $this->attendances->checkIn($student, $request->user(), ['time' => $time, 'dropped_off_by' => Str::limit((string) ($item['dropped_off_by'] ?? ''), 250, '') ?: null]);

        return ['status' => 'synced'];
    }

    private function absence(Request $request, Student $student, array $item, Carbon $date): array
    {
        if (! Gate::allows('recordCrecheAttendance', $student)) {
            return ['status' => 'conflict', 'message' => "Vous n'avez pas accès à {$student->first_name}."];
        }
        if (! $date->isToday()) {
            return ['status' => 'conflict', 'message' => 'Absence d\'un jour passé : à corriger par la responsable.'];
        }

        $this->attendances->markAbsent($student, $request->user(), (bool) ($item['justified'] ?? false), Str::limit((string) ($item['reason'] ?? ''), 250, '') ?: null);

        return ['status' => 'synced'];
    }

    private function event(Request $request, Student $student, array $item, Carbon $date, string $deviceId): array
    {
        if (! Gate::allows('recordCrecheJournal', $student)) {
            return ['status' => 'conflict', 'message' => "Vous n'avez pas accès au journal de {$student->first_name}."];
        }
        $type = $item['type'] ?? null;
        if (! in_array($type, self::EVENT_TYPES, true)) {
            return ['status' => 'invalid', 'message' => 'Type de saisie inconnu.'];
        }
        if ($date->lt(today()->subDays(self::MAX_AGE_DAYS))) {
            return ['status' => 'conflict', 'message' => 'Saisie de plus de '.self::MAX_AGE_DAYS.' jours : à refaire en ligne par la responsable.'];
        }

        $fields = (array) ($item['fields'] ?? []);
        $validator = Validator::make($fields, $this->journal->rules($type, $student->school), CareJournalService::messages());
        if ($validator->fails()) {
            return ['status' => 'invalid', 'message' => $validator->errors()->first()];
        }
        $input = $validator->validated();
        if ($date->isToday() && (($input['start_time'] ?? '') > now()->format('H:i') || ($input['end_time'] ?? '') > now()->format('H:i'))) {
            return ['status' => 'invalid', 'message' => 'Heure dans le futur.'];
        }

        $this->journal->record($type, collect([$student]), $request->user(), $input + [
            'uuid' => $item['uuid'],
            'device_id' => $deviceId,
            'event_date' => $date->toDateString(),
        ]);

        return ['status' => 'synced'];
    }

    private function school(): School
    {
        $school = School::findOrFail(session('current_school_id'));
        abort_unless($school->isCreche(), 404);

        return $school;
    }
}
