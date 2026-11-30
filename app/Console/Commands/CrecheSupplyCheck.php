<?php

namespace App\Console\Commands;

use App\Models\ChildSupply;
use App\Services\CrecheParentNotifier;
use Illuminate\Console\Command;

/**
 * Vérification quotidienne des stocks (§41) : une fourniture sous son seuil dont les parents
 * n'ont pas encore été prévenus (ex. seuil relevé à la main) déclenche l'alerte.
 */
class CrecheSupplyCheck extends Command
{
    protected $signature = 'creche:supply-check';

    protected $description = 'Prévient les parents des fournitures de crèche bientôt épuisées';

    public function handle(CrecheParentNotifier $notifier): int
    {
        $notifier->immediately();
        $warned = 0;

        ChildSupply::whereNull('low_stock_notified_at')->whereColumn('quantity', '<=', 'alert_threshold')
            ->with('student.school')->chunkById(200, function ($supplies) use ($notifier, &$warned) {
                foreach ($supplies as $supply) {
                    if (! $supply->student?->school?->isCreche() || ! $supply->student->crecheClass()) {
                        continue;
                    }

                    $notifier->lowSupply($supply->student, $supply->item, $supply->quantity);
                    $supply->low_stock_notified_at = now();
                    $supply->save();
                    $warned++;
                }
            });

        $this->info("{$warned} alerte(s) de stock.");

        return self::SUCCESS;
    }
}
