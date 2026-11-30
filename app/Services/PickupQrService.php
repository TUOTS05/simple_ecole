<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\PickupToken;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * QR code de retrait (§10 du cahier des charges) : émission, renouvellement (l'ancien QR est
 * révoqué), révocation, et contrôle au scan (serveur → validation → affichage). Le QR ne
 * remplace pas le choix de la personne au départ : il ajoute une vérification.
 */
class PickupQrService
{
    /** Session : enfants dont le QR a été validé au scan (identifiant de l'enfant → jeton, heure). */
    public const SESSION_KEY = 'creche_qr_scans';

    /** Durée pendant laquelle un scan valide sert au départ qui suit. */
    public const SCAN_VALIDITY_MINUTES = 10;

    /** Émet un nouveau QR pour l'enfant ; un QR encore actif est révoqué (renouvellement). */
    public function issue(Student $student, User $user, ?CarbonInterface $expiresAt): PickupToken
    {
        $previous = PickupToken::where('student_id', $student->id)->active()->get();
        foreach ($previous as $old) {
            $this->markRevoked($old, $user, 'Renouvellement');
        }

        $plain = Str::random(48);
        $token = new PickupToken;
        $token->school_id = $student->school_id;
        $token->student_id = $student->id;
        $token->token_hash = PickupToken::hash($plain);
        $token->token_encrypted = Crypt::encryptString($plain);
        $token->issued_by = $user->id;
        $token->expires_at = $expiresAt;
        $token->save();

        ActivityLog::audit(
            $previous->isNotEmpty() ? 'creche.qr.renewed' : 'creche.qr.issued',
            ($previous->isNotEmpty() ? 'QR de retrait renouvelé' : 'QR de retrait émis')." pour {$student->first_name} {$student->last_name}"
                .($expiresAt ? " (valable jusqu'au {$expiresAt->format('d/m/Y')})" : ''),
            $student,
            ['token_id' => $token->id, 'revoked_ids' => $previous->pluck('id')->all(), 'expires_at' => $expiresAt?->toDateString()]
        );

        return $token;
    }

    public function revoke(PickupToken $token, User $user, string $reason): void
    {
        $this->markRevoked($token, $user, $reason);

        ActivityLog::audit(
            'creche.qr.revoked',
            "QR de retrait révoqué pour {$token->student->first_name} {$token->student->last_name} : {$reason}",
            $token->student,
            ['token_id' => $token->id, 'reason' => $reason]
        );
    }

    /**
     * Contrôle d'un QR scanné (le texte lu : l'adresse de scan ou le jeton seul).
     *
     * @return array{status: 'valid'|'unknown'|'revoked'|'expired', token: ?PickupToken}
     */
    public function check(string $scanned, int $schoolId): array
    {
        $plain = trim(Str::afterLast(trim($scanned), '/'));
        $token = $plain === '' ? null : PickupToken::where('school_id', $schoolId)->where('token_hash', PickupToken::hash($plain))->first();

        $status = match (true) {
            ! $token => 'unknown',
            $token->isRevoked() => 'revoked',
            $token->isExpired() => 'expired',
            default => 'valid',
        };

        $student = $token?->student;
        ActivityLog::audit(
            $status === 'valid' ? 'creche.qr.scanned' : 'creche.qr.rejected',
            $status === 'valid'
                ? "QR de retrait scanné pour {$student->first_name} {$student->last_name}"
                : 'QR de retrait refusé ('.self::statusLabel($status).')'.($student ? " pour {$student->first_name} {$student->last_name}" : ''),
            $student,
            ['token_id' => $token?->id, 'status' => $status]
        );

        return ['status' => $status, 'token' => $token];
    }

    /** Mémorise en session un scan valide, pour qualifier le départ qui suit de « vérifié par QR ». */
    public function rememberScan(PickupToken $token): void
    {
        $scans = session(self::SESSION_KEY, []);
        $scans[$token->student_id] = ['token_id' => $token->id, 'at' => now()->timestamp];
        session([self::SESSION_KEY => $scans]);
    }

    /** Jeton validé récemment pour cet enfant (et toujours actif), consommé par le départ. */
    public function consumeScan(Student $student): ?PickupToken
    {
        $scans = session(self::SESSION_KEY, []);
        $scan = $scans[$student->id] ?? null;
        unset($scans[$student->id]);
        session([self::SESSION_KEY => $scans]);

        if (! $scan || now()->timestamp - $scan['at'] > self::SCAN_VALIDITY_MINUTES * 60) {
            return null;
        }

        $token = PickupToken::where('student_id', $student->id)->find($scan['token_id']);

        return $token?->isActive() ? $token : null;
    }

    public function hasRecentScan(Student $student): bool
    {
        $scan = session(self::SESSION_KEY, [])[$student->id] ?? null;

        return $scan && now()->timestamp - $scan['at'] <= self::SCAN_VALIDITY_MINUTES * 60;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'valid' => 'QR valide',
            'revoked' => 'QR révoqué',
            'expired' => 'QR expiré',
            default => 'QR inconnu',
        };
    }

    private function markRevoked(PickupToken $token, User $user, string $reason): void
    {
        $token->revoked_at = now();
        $token->revoked_by = $user->id;
        $token->revoke_reason = $reason;
        $token->save();
    }
}
