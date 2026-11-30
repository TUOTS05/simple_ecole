<?php

namespace App\Services;

use App\Models\CareEvent;
use App\Models\Student;

/**
 * Rédige le message du carnet du jour à partir de phrases types (§42 et §64 du cahier des
 * charges, sans IA) : il ne fait que reformuler ce qui a été saisi — repas, biberons, sieste,
 * activités. Aucune interprétation, aucun avis médical. L'auxiliaire peut le retoucher.
 */
class CareSummaryWriter
{
    /** @param  array  $day  le carnet construit par CareDayReport::build() */
    public function write(Student $student, array $day): ?string
    {
        if (! $day['presence']['arrived_at']) {
            return null; // l'enfant n'est pas venu : rien à raconter
        }

        $name = $student->first_name;
        $pronoun = $student->gender === 'F' ? 'Elle' : 'Il';
        $sentences = ["{$name} a passé la journée à la crèche avec son groupe."];

        // Repas et goûter : on retient l'appréciation la plus fréquente.
        $appreciation = CareEvent::where('student_id', $student->id)->whereDate('event_date', $day['date'])
            ->whereIn('event_type', ['meal', 'snack'])->get()
            ->map(fn (CareEvent $event) => $event->datum('appreciation'))->filter()
            ->countBy()->sortDesc()->keys()->first();
        if ($appreciation) {
            $sentences[] = match ($appreciation) {
                'all', 'almost' => "{$pronoun} a bien mangé.",
                'half' => "{$pronoun} a mangé une partie de ses repas.",
                default => "{$pronoun} a peu mangé aujourd'hui.",
            };
        }

        $bottles = count($day['feeding']['bottles']);
        if ($bottles === 1) {
            $sentences[] = "{$pronoun} a bu un biberon ({$day['feeding']['bottles_total_ml']} ml).";
        } elseif ($bottles > 1) {
            $sentences[] = "{$pronoun} a bu {$bottles} biberons ({$day['feeding']['bottles_total_ml']} ml au total).";
        }

        $naps = count($day['sleep']['naps']);
        if ($naps && $day['sleep']['total_label']) {
            $sentences[] = $naps === 1
                ? "{$pronoun} a fait une sieste d'environ {$day['sleep']['total_label']}."
                : "{$pronoun} a fait {$naps} siestes, environ {$day['sleep']['total_label']} au total.";
        }

        // Activités : la catégorie (premier élément du résumé), sans doublon.
        $activities = collect($day['activities'])
            ->map(fn (array $activity) => explode(' · ', (string) $activity['summary'])[0])
            ->filter()->unique()->values();
        if ($activities->isNotEmpty()) {
            $sentences[] = 'Au programme : '.mb_strtolower($activities->implode(', ')).'.';
        }

        return implode(' ', $sentences);
    }
}
