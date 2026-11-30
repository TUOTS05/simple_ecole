<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\CrecheAttendance;
use App\Models\School;
use App\Services\CrecheParentNotifier;
use Illuminate\Console\Command;

/**
 * Alerte de retard (§40-41) : un enfant encore présent X minutes après la fermeture de son
 * groupe déclenche, une seule fois, un message aux parents (« l'heure de sortie est dépassée »).
 */
class CrecheLatePickupAlerts extends Command
{
    protected $signature = 'creche:late-pickup-alerts';

    protected $description = 'Prévient les parents quand l\'heure de sortie de leur enfant est dépassée';

    public function handle(CrecheParentNotifier $notifier): int
    {
        $notifier->immediately();
        $alerted = 0;

        foreach (School::withCreche() as $school) {
            $delay = (int) $school->setting('creche.late_alert_minutes');
            if ($delay <= 0 || ! $school->crecheOpenOn()) {
                continue;
            }

            $stillPresent = CrecheAttendance::where('school_id', $school->id)->whereDate('date', today())
                ->where('status', 'present')->whereNull('late_alert_sent_at')
                ->with(['student.school', 'student.classes'])->get();

            foreach ($stillPresent as $attendance) {
                $group = $attendance->student?->crecheClass();
                $closing = $group?->effectiveClosingTime();
                if (! $closing || now()->lt(today()->setTimeFromTimeString($closing)->addMinutes($delay))) {
                    continue;
                }

                $student = $attendance->student;
                $notifier->latePickup($student, $closing);
                $attendance->late_alert_sent_at = now();
                $attendance->save();

                ActivityLog::audit('creche.late_pickup.alert', "{$student->first_name} {$student->last_name} toujours présent(e) après la fermeture ({$closing}) : parents prévenus", $student,
                    ['attendance_id' => $attendance->id, 'closing' => $closing]);
                $alerted++;
            }
        }

        $this->info("{$alerted} alerte(s) de retard.");

        return self::SUCCESS;
    }
}
