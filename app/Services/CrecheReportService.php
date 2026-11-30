<?php

namespace App\Services;

use App\Models\AuthorizedPickup;
use App\Models\CareEvent;
use App\Models\CareIncident;
use App\Models\CrecheAttendance;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Rapports de la crèche (§51) et leurs exports (§52). Chaque rapport rend le même tableau
 * — titre, en-têtes, lignes, totaux — affiché à l'écran et exporté en PDF, Excel ou CSV.
 *
 * Les rapports d'activité partent des données enregistrées sur la période (présences,
 * journal, incidents) et non des groupes actuels : un enfant parti depuis y figure toujours.
 */
class CrecheReportService
{
    public const TYPES = [
        'presence' => 'Présence par enfant',
        'occupancy' => 'Occupation par jour',
        'feeding' => 'Alimentation',
        'sleep' => 'Sommeil',
        'incidents' => 'Incidents',
        'children' => 'Liste des enfants',
        'pickups' => 'Personnes autorisées',
    ];

    /** Rapports sur une période (les deux derniers sont des listes à la date du jour). */
    public const PERIOD_TYPES = ['presence', 'occupancy', 'feeding', 'sleep', 'incidents'];

    /**
     * @param  list<int>  $groupIds  groupes autorisés (déjà filtrés selon l'utilisateur)
     * @return array{title: string, headings: list<string>, rows: list<list<string|int|float|null>>, totals: ?list<string|int|float|null>}
     */
    public function build(string $type, School $school, array $groupIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $report = match ($type) {
            'presence' => $this->presence($groupIds, $from, $to),
            'occupancy' => $this->occupancy($school, $groupIds, $from, $to),
            'feeding' => $this->feeding($groupIds, $from, $to),
            'sleep' => $this->sleep($groupIds, $from, $to),
            'incidents' => $this->incidents($school, $groupIds, $from, $to),
            'children' => $this->children($school, $groupIds),
            'pickups' => $this->pickups($school, $groupIds),
        };

        $period = in_array($type, self::PERIOD_TYPES, true)
            ? ' — du '.$from->format('d/m/Y').' au '.$to->format('d/m/Y')
            : ' — au '.now()->format('d/m/Y');

        // array_merge et non « + » : les totaux calculés doivent remplacer la valeur par défaut.
        return array_merge(['totals' => null], $report, ['title' => self::TYPES[$type].$period]);
    }

    private function presence(array $groupIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->attendances($groupIds, $from, $to)->groupBy('student_id')->map(function (Collection $days) {
            $student = $days->first()->student;
            $came = $days->whereIn('status', ['present', 'left']);

            return [
                $this->name($student),
                $days->first()->schoolClass?->name,
                $came->count(),
                $days->where('status', 'absent')->count(),
                $days->where('status', 'absent_justified')->count(),
                $came->where('is_late', true)->count(),
                $came->where('late_pickup', true)->count(),
                $this->averageTime($came->pluck('checked_in_at')),
                $this->averageTime($came->pluck('checked_out_at')),
            ];
        })->sortBy(0)->values()->all();

        return [
            'headings' => ['Enfant', 'Groupe', 'Jours présents', 'Absences', 'Absences justifiées', 'Arrivées tardives', 'Récupérations tardives', 'Arrivée moyenne', 'Départ moyen'],
            'rows' => $rows,
            'totals' => ['Total', '', ...array_map(fn ($i) => array_sum(array_column($rows, $i)), [2, 3, 4, 5, 6]), '', ''],
        ];
    }

    private function occupancy(School $school, array $groupIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $groups = SchoolClass::whereIn('id', $groupIds)->orderBy('name')->get();
        $byDay = $this->attendances($groupIds, $from, $to)->whereIn('status', ['present', 'left'])
            ->groupBy(fn (CrecheAttendance $a) => $a->date->toDateString());
        $capacity = (int) $groups->sum('capacity');

        $rows = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            if (! $school->crecheOpenOn($day)) {
                continue;
            }
            $present = $byDay->get($day->toDateString(), collect());
            $row = [$day->translatedFormat('D d/m/Y')];
            foreach ($groups as $group) {
                $row[] = $present->where('school_class_id', $group->id)->count().'/'.$group->capacity;
            }
            $row[] = $present->count();
            $row[] = $capacity ? round($present->count() / $capacity * 100).' %' : '—';
            $rows[] = $row;
        }

        $average = $rows ? round(array_sum(array_column($rows, count($groups) + 1)) / count($rows), 1) : 0;

        return [
            'headings' => ['Jour', ...$groups->pluck('name')->all(), 'Présents', "Taux d'occupation"],
            'rows' => $rows,
            'totals' => ['Moyenne par jour', ...array_fill(0, $groups->count(), ''), $average, $capacity ? round($average / $capacity * 100).' %' : '—'],
        ];
    }

    private function feeding(array $groupIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->events($groupIds, $from, $to, ['meal', 'snack', 'bottle'])->groupBy('student_id')->map(function (Collection $events) {
            $meals = $events->whereIn('event_type', ['meal', 'snack']);
            $appreciation = fn (array $codes) => $meals->filter(fn (CareEvent $e) => in_array($e->datum('appreciation'), $codes, true))->count();
            $bottles = $events->where('event_type', 'bottle');
            $ml = (int) $bottles->sum(fn (CareEvent $e) => (float) ($e->datum('consumed') ?? $e->quantity ?? 0));

            return [
                $this->name($events->first()->student),
                $events->where('event_type', 'meal')->count(),
                $events->where('event_type', 'snack')->count(),
                $appreciation(['all', 'almost']),
                $appreciation(['half']),
                $appreciation(['little', 'refused']),
                $bottles->count(),
                $ml,
                $bottles->count() ? (int) round($ml / $bottles->count()) : 0,
            ];
        })->sortBy(0)->values()->all();

        return [
            'headings' => ['Enfant', 'Repas', 'Goûters', 'Bien mangé', 'Moitié', 'Peu / refusé', 'Biberons', 'ml bus', 'ml moyen par biberon'],
            'rows' => $rows,
            'totals' => ['Total', ...array_map(fn ($i) => array_sum(array_column($rows, $i)), [1, 2, 3, 4, 5, 6, 7]), ''],
        ];
    }

    private function sleep(array $groupIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->events($groupIds, $from, $to, ['sleep'])->groupBy('student_id')->map(function (Collection $naps) {
            $minutes = (int) $naps->sum(fn (CareEvent $e) => $e->durationMinutes() ?? 0);
            $days = $naps->groupBy(fn (CareEvent $e) => $e->event_date->toDateString())->count();

            return [
                $this->name($naps->first()->student),
                $naps->count(),
                CareEvent::formatDuration($minutes ?: null) ?? '—',
                CareEvent::formatDuration($naps->count() ? (int) round($minutes / $naps->count()) : null) ?? '—',
                CareEvent::formatDuration($days ? (int) round($minutes / $days) : null) ?? '—',
            ];
        })->sortBy(0)->values()->all();

        return [
            'headings' => ['Enfant', 'Siestes', 'Durée totale', 'Durée moyenne par sieste', 'Sommeil moyen par jour'],
            'rows' => $rows,
            'totals' => ['Total', array_sum(array_column($rows, 1)), '', '', ''],
        ];
    }

    private function incidents(School $school, array $groupIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $incidents = CareIncident::where('school_id', $school->id)->whereIn('school_class_id', $groupIds)
            ->whereDate('occurred_on', '>=', $from)->whereDate('occurred_on', '<=', $to)
            ->where('status', '!=', 'cancelled')->with(['student', 'schoolClass'])
            ->orderBy('occurred_on')->orderBy('occurred_at')->get();

        $byType = $incidents->countBy('type')->map(fn ($n, $type) => (CareIncident::TYPES[$type] ?? $type).' : '.$n)->implode(' · ');

        return [
            'headings' => ['Date', 'Heure', 'Enfant', 'Groupe', 'Type', 'Statut', 'Ce qui s\'est passé', 'Mesures prises'],
            'rows' => $incidents->map(fn (CareIncident $i) => [
                $i->occurred_on->format('d/m/Y'), $i->timeLabel(), $this->name($i->student), $i->schoolClass?->name,
                $i->type_label, $i->status_label, $i->description, $i->action_taken,
            ])->all(),
            'totals' => ['Total : '.$incidents->count(), '', '', '', $byType, '', '', ''],
        ];
    }

    private function children(School $school, array $groupIds): array
    {
        $children = Student::where('school_id', $school->id)->inGroups($groupIds)
            ->with(['classes', 'careProfile', 'parents'])->orderBy('last_name')->orderBy('first_name')->get();

        return [
            'headings' => ['Nom', 'Prénom', 'Matricule', 'Né(e) le', 'Âge (mois)', 'Groupe', 'Entrée', 'Allergies / interdits', 'Contacts parents'],
            'rows' => $children->map(fn (Student $c) => [
                $c->last_name, $c->first_name, $c->matricule, $c->birth_date?->format('d/m/Y'),
                $c->birth_date ? (int) $c->birth_date->diffInMonths(now()) : null,
                $c->crecheClass()?->name, $c->careProfile?->entry_date?->format('d/m/Y'),
                collect([$c->careProfile?->allergies, $c->careProfile?->forbidden_foods])->filter()->implode(' / '),
                $c->parents->map(fn ($p) => trim($p->full_name.' '.$p->phone))->implode(', '),
            ])->all(),
            'totals' => ['Total : '.$children->count().' enfant(s)', '', '', '', '', '', '', '', ''],
        ];
    }

    private function pickups(School $school, array $groupIds): array
    {
        $children = Student::where('school_id', $school->id)->inGroups($groupIds)->with('classes')->get()->keyBy('id');
        $pickups = AuthorizedPickup::whereIn('student_id', $children->keys())->get()
            ->sortBy(fn (AuthorizedPickup $p) => $this->name($children[$p->student_id]).' '.$p->last_name);

        return [
            'headings' => ['Enfant', 'Groupe', 'Personne', 'Lien', 'Téléphone', 'Statut', 'Valable du', 'au'],
            'rows' => $pickups->map(fn (AuthorizedPickup $p) => [
                $this->name($children[$p->student_id]), $children[$p->student_id]->crecheClass()?->name,
                $p->full_name, $p->relationship, $p->phone, $p->stateLabel(),
                $p->starts_on?->format('d/m/Y'), $p->ends_on?->format('d/m/Y'),
            ])->values()->all(),
        ];
    }

    private function attendances(array $groupIds, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CrecheAttendance::whereIn('school_class_id', $groupIds)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->with(['student' => fn ($q) => $q->withoutGlobalScopes(), 'schoolClass'])->get();
    }

    private function events(array $groupIds, CarbonInterface $from, CarbonInterface $to, array $types): Collection
    {
        return CareEvent::whereIn('school_class_id', $groupIds)->whereIn('event_type', $types)
            ->whereDate('event_date', '>=', $from)->whereDate('event_date', '<=', $to)
            ->with(['student' => fn ($q) => $q->withoutGlobalScopes()])->get();
    }

    private function name(?Student $student): string
    {
        return $student ? trim("{$student->last_name} {$student->first_name}") : '—';
    }

    /** Heure moyenne (HH:MM) d'une série d'horodatages. */
    private function averageTime(Collection $times): string
    {
        $minutes = $times->filter()->map(fn ($t) => $t->hour * 60 + $t->minute);
        if ($minutes->isEmpty()) {
            return '—';
        }

        $avg = (int) round($minutes->avg());

        return sprintf('%02dh%02d', intdiv($avg, 60), $avg % 60);
    }
}
