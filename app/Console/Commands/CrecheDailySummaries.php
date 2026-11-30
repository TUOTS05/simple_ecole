<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\CareDailySummary;
use App\Models\CrecheAttendance;
use App\Models\School;
use App\Services\CareDayReport;
use App\Services\CareSummaryWriter;
use App\Services\CrecheParentNotifier;
use Illuminate\Console\Command;

/**
 * Carnet du jour automatique (§42) : à l'heure choisie par chaque crèche, publie pour chaque
 * enfant venu dans la journée un message rédigé à partir de phrases types, si l'équipe ne l'a
 * pas déjà fait. Sans effet si l'option est désactivée. Sans risque à relancer.
 */
class CrecheDailySummaries extends Command
{
    protected $signature = 'creche:daily-summaries';

    protected $description = 'Publie automatiquement le carnet du jour des enfants de la crèche';

    public function handle(CareDayReport $report, CareSummaryWriter $writer, CrecheParentNotifier $notifier): int
    {
        $notifier->immediately();
        $published = 0;

        foreach (School::withCreche() as $school) {
            if (! $school->setting('creche.auto_summary') || ! $school->crecheOpenOn() || now()->format('H:i') < $school->setting('creche.summary_time')) {
                continue;
            }

            $attendances = CrecheAttendance::where('school_id', $school->id)->whereDate('date', today())
                ->whereIn('status', ['present', 'left'])->with('student.school')->get();

            foreach ($attendances as $attendance) {
                $student = $attendance->student;
                if (! $student || CareDailySummary::where('student_id', $student->id)->whereDate('summary_date', today())->exists()) {
                    continue;
                }

                $message = $writer->write($student, $report->build($student, today()));
                if (! $message) {
                    continue;
                }

                $summary = new CareDailySummary(['summary_date' => today()->toDateString(), 'message' => $message]);
                $summary->school_id = $school->id;
                $summary->student_id = $student->id;
                $summary->is_automatic = true;
                $summary->published_at = now();
                $summary->save();

                ActivityLog::audit('creche.summary.published', "Carnet du jour de {$student->first_name} {$student->last_name} publié automatiquement", $student,
                    ['summary_id' => $summary->id, 'date' => today()->toDateString(), 'automatic' => true]);
                $notifier->summary($student);
                $published++;
            }
        }

        $this->info("{$published} carnet(s) du jour publié(s).");

        return self::SUCCESS;
    }
}
