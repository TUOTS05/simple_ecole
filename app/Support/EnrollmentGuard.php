<?php

namespace App\Support;

use App\Models\SchoolClass;
use App\Models\SchoolYear;

/**
 * Conditions préalables à toute inscription, communes aux deux formulaires d'admission
 * (StudentController et EnrollmentController) : année active, période d'inscription ouverte,
 * frais de scolarité de la classe configurés.
 */
class EnrollmentGuard
{
    public static function activeYear(int $schoolId): ?SchoolYear
    {
        return SchoolYear::where('school_id', $schoolId)->where('is_active', true)->first();
    }

    /** Raison qui empêche toute inscription dans l'école aujourd'hui (année ou période), sinon null. */
    public static function schoolBlocker(int $schoolId): ?string
    {
        $year = self::activeYear($schoolId);
        if (! $year) {
            return "Aucune année scolaire active n'est configurée pour votre établissement. Créez-en une (ou activez-en une) avant d'inscrire un élève.";
        }

        return $year->enrollmentClosedReason();
    }

    /** Raison qui empêche l'inscription dans cette classe (frais non configurés), sinon null. */
    public static function classBlocker(SchoolClass $class): ?string
    {
        if ($class->total_tuition === null) {
            return "Les frais de scolarité de la classe « {$class->name} » ne sont pas configurés. "
                ."Renseignez-les dans Paramètres > Frais avant d'y inscrire un élève.";
        }

        return null;
    }
}
