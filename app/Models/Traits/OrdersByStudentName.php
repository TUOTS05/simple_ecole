<?php

namespace App\Models\Traits;

use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tri alphabétique d'une liste liée à un élève (colonne student_id) : nom puis prénom.
 * Passe par des sous-requêtes, ce qui évite une jointure et les collisions de colonnes.
 */
trait OrdersByStudentName
{
    public function scopeOrderByStudentName(Builder $query): Builder
    {
        $foreignKey = $this->getTable().'.student_id';

        return $query
            ->orderBy(Student::withoutGlobalScopes()->select('last_name')->whereColumn('students.id', $foreignKey)->limit(1))
            ->orderBy(Student::withoutGlobalScopes()->select('first_name')->whereColumn('students.id', $foreignKey)->limit(1));
    }
}
