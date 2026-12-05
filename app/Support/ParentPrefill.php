<?php

namespace App\Support;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Pré-remplissage du formulaire d'admission à partir d'un parent déjà enregistré (fratries) :
 * le compte parent fournit le tuteur, le dernier enfant inscrit fournit père, mère et adresses.
 */
class ParentPrefill
{
    /** Comptes parents de l'école correspondant à un nom, un téléphone ou un email. */
    public static function search(int $schoolId, string $term, int $limit = 10): Collection
    {
        $query = User::where('school_id', $schoolId)->where('role', 'parent');

        // Chaque mot doit se retrouver dans le prénom, le nom, l'email ou le téléphone
        // (« Kouassi Marie » comme « Marie Kouassi »).
        foreach (preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        return $query->orderBy('last_name')->orderBy('first_name')->limit($limit)->get();
    }

    /** Parent de l'école (rôle parent) ou null. */
    public static function findParent(int $schoolId, int $parentId): ?User
    {
        return User::where('school_id', $schoolId)->where('role', 'parent')->whereKey($parentId)->first();
    }

    /** Enfants rattachés à ce parent dans l'école, du plus récent au plus ancien. */
    public static function children(User $parent, int $schoolId): Collection
    {
        return Student::where('school_id', $schoolId)
            ->whereHas('parents', fn ($q) => $q->where('users.id', $parent->id))
            ->orderByDesc('id')
            ->get();
    }

    /** Valeurs des champs du formulaire d'admission (mêmes clés que les champs). */
    public static function details(User $parent, int $schoolId): array
    {
        $child = self::children($parent, $schoolId)->first();

        return [
            'parent_id' => $parent->id,
            'guardian_type' => $child?->guardian_type ?? 'other',
            'guardian_first_name' => $parent->first_name,
            'guardian_last_name' => $parent->last_name,
            'guardian_email' => $parent->email,
            'guardian_phone' => $parent->phone ?: $child?->guardian_phone,
            'guardian_relation' => $child?->guardian_relation,
            'guardian_occupation' => $child?->guardian_occupation,
            'guardian_address' => $child?->guardian_address,
            'father_name' => $child?->father_name,
            'father_phone' => $child?->father_phone,
            'father_occupation' => $child?->father_occupation,
            'mother_name' => $child?->mother_name,
            'mother_phone' => $child?->mother_phone,
            'mother_occupation' => $child?->mother_occupation,
            'current_address' => $child?->current_address,
            'permanent_address' => $child?->permanent_address,
        ];
    }
}
