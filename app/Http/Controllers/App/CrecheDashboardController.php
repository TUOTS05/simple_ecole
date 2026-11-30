<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\CareEvent;
use App\Models\CareIncident;
use App\Models\CrecheAttendance;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentInstallment;

/**
 * Crèche > Tableau de bord (responsable, direction) : « CRÈCHE — AUJOURD'HUI ».
 * Inscrits, présents, absents, attendus, départs, occupation par groupe, retards, incidents,
 * activité du journal, impayés et la liste des enfants ENCORE PRÉSENTS (mise à jour régulière).
 */
class CrecheDashboardController extends Controller
{
    public function index()
    {
        $school = School::findOrFail(session('current_school_id'));
        abort_unless($school->isCreche(), 404);

        $groups = SchoolClass::where('school_id', $school->id)->creche()->orderBy('name')->get();
        $groupIds = $groups->pluck('id')->all();

        $children = Student::where('school_id', $school->id)->inGroups($groupIds)
            ->with(['classes', 'crecheAttendances' => fn ($q) => $q->whereDate('date', today())->with('checkedInBy')])
            ->get();
        $today = fn (Student $child): ?CrecheAttendance => $child->crecheAttendances->first();

        $counts = [
            'enrolled' => $children->count(),
            'present' => $children->filter(fn ($c) => $today($c)?->status === 'present')->count(),
            'left' => $children->filter(fn ($c) => $today($c)?->status === 'left')->count(),
            'absent' => $children->filter(fn ($c) => $today($c)?->isAbsent())->count(),
            'late_arrivals' => $children->filter(fn ($c) => $today($c)?->is_late)->count(),
            'late_pickups' => $children->filter(fn ($c) => $today($c)?->late_pickup)->count(),
        ];
        $counts['expected'] = $counts['enrolled'] - $counts['present'] - $counts['left'] - $counts['absent'];

        // Occupation par groupe : présents maintenant / capacité, et inscrits / capacité.
        $occupancy = $groups->map(function (SchoolClass $group) use ($children, $today) {
            $members = $children->filter(fn (Student $c) => $c->crecheClass()?->id === $group->id);

            return [
                'group' => $group,
                'enrolled' => $members->count(),
                'present' => $members->filter(fn ($c) => $today($c)?->status === 'present')->count(),
                'capacity' => $group->capacity,
            ];
        });

        // ENCORE PRÉSENTS : arrivés et pas encore repartis (au-delà de la fermeture : en alerte).
        $now = now()->format('H:i');
        $stillPresent = $children->filter(fn ($c) => $today($c)?->status === 'present')
            ->map(fn (Student $c) => [
                'child' => $c,
                'group' => $c->crecheClass(),
                'attendance' => $today($c),
                'overdue' => ($closing = $c->crecheClass()?->effectiveClosingTime()) && $now > $closing,
            ])
            ->sortBy(fn ($row) => $row['attendance']->checked_in_at)
            ->values();

        $events = CareEvent::where('school_id', $school->id)->whereDate('event_date', today())
            ->selectRaw('event_type, count(*) as total')->groupBy('event_type')->pluck('total', 'event_type');

        $incidents = [
            'today' => CareIncident::where('school_id', $school->id)->whereDate('occurred_on', today())->where('status', '!=', 'cancelled')->count(),
            'pending' => CareIncident::where('school_id', $school->id)->where('status', 'declared')->count(),
        ];

        // Impayés : enfants de la crèche ayant au moins une échéance de scolarité en retard.
        $unpaidChildren = StudentInstallment::query()
            ->join('enrollments', 'enrollments.id', '=', 'student_installments.enrollment_id')
            ->where('student_installments.school_id', $school->id)
            ->where('student_installments.status', '!=', 'paid')
            ->whereDate('student_installments.due_date', '<', today())
            ->whereNull('enrollments.deleted_at')
            ->whereIn('enrollments.student_id', $children->pluck('id'))
            ->distinct()
            ->count('enrollments.student_id');

        $capacity = (int) $groups->sum('capacity');

        return view('app.creche.dashboard', [
            'counts' => $counts,
            'occupancy' => $occupancy,
            'occupancyRate' => $capacity ? round($counts['present'] / $capacity * 100) : null,
            'stillPresent' => $stillPresent,
            'events' => $events,
            'incidents' => $incidents,
            'unpaidChildren' => $unpaidChildren,
            'hasGroups' => $groups->isNotEmpty(),
        ]);
    }
}
