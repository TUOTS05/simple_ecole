<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\CrecheParentNotifier;
use Illuminate\Console\Command;

/**
 * Rappel des absences (§41) : à l'heure choisie, les parents d'un enfant attendu — ni arrivé,
 * ni signalé absent — reçoivent un message (une fois par jour au plus).
 */
class CrecheAbsenceReminders extends Command
{
    protected $signature = 'creche:absence-reminders';

    protected $description = 'Prévient les parents d\'un enfant attendu qui n\'est pas encore arrivé à la crèche';

    public function handle(CrecheParentNotifier $notifier): int
    {
        $notifier->immediately();
        $reminded = 0;

        foreach (School::withCreche() as $school) {
            $time = $school->setting('creche.absence_reminder_time');
            if (! $time || ! $school->sms_enabled || ! $school->setting('creche.notify_absence') || ! $school->crecheOpenOn() || now()->format('H:i') < $time) {
                continue;
            }

            $groupIds = SchoolClass::where('school_id', $school->id)->creche()->pluck('id')->all();
            $yearId = Student::activeYearIdFor($school->id);
            $expected = Student::withoutGlobalScopes()->where('school_id', $school->id)->whereNull('deleted_at')
                ->whereHas('classes', fn ($q) => $q->whereIn('school_classes.id', $groupIds)->where(fn ($q) => $q
                    ->whereNull('student_school_class.school_year_id')
                    ->when($yearId, fn ($q) => $q->orWhere('student_school_class.school_year_id', $yearId))))
                ->whereDoesntHave('crecheAttendances', fn ($q) => $q->whereDate('date', today()))
                ->with('school')->get();

            foreach ($expected as $student) {
                // Message désactivé (ou SMS coupés) : rien à envoyer ni à journaliser.
                if (! $notifier->isEnabled($student, 'absence') || $notifier->sentToday($student, 'absence')) {
                    continue;
                }

                $notifier->expectedNotArrived($student);
                ActivityLog::audit('creche.absence.reminder', "{$student->first_name} {$student->last_name} attendu(e), pas encore arrivé(e) : parents prévenus", $student, []);
                $reminded++;
            }
        }

        $this->info("{$reminded} rappel(s) d'absence.");

        return self::SUCCESS;
    }
}
