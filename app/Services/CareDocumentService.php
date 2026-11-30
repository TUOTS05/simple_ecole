<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CareDocument;
use App\Models\CareDocumentSignature;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\PrivateFiles;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Documents de la crèche et autorisations parentales signées en ligne. Une réponse est
 * définitive (pas de modification) : elle garde le nom saisi, la signature tracée éventuelle,
 * l'IP, le navigateur, l'heure et l'empreinte du document signé.
 */
class CareDocumentService
{
    /** Taille maximale d'une signature tracée (image PNG encodée). */
    public const MAX_SIGNATURE_BYTES = 200_000;

    public function publish(School $school, User $user, array $data, ?UploadedFile $file): CareDocument
    {
        $document = new CareDocument($data);
        $document->school_id = $school->id;
        $document->created_by = $user->id;
        if ($document->scope !== 'group') {
            $document->school_class_id = null;
        }
        if ($document->scope !== 'child') {
            $document->student_id = null;
        }
        if ($file) {
            $document->file_path = PrivateFiles::store($file, 'creche/documents');
            $document->file_name = mb_substr($file->getClientOriginalName(), 0, 150);
        }
        $document->save();

        ActivityLog::audit('creche.document.published', "Document publié : {$document->title} ({$document->targetLabel()})", $document,
            ['category' => $document->category, 'scope' => $document->scope, 'requires_signature' => $document->requires_signature]);

        return $document;
    }

    /** Enfants concernés aujourd'hui par le document. */
    public function children(CareDocument $document): Collection
    {
        $groupIds = match ($document->scope) {
            'group' => [$document->school_class_id],
            default => SchoolClass::where('school_id', $document->school_id)->creche()->pluck('id')->all(),
        };

        return Student::withoutGlobalScopes()->where('school_id', $document->school_id)->whereNull('deleted_at')
            ->when($document->scope === 'child', fn ($q) => $q->whereKey($document->student_id))
            ->when($document->scope !== 'child', fn ($q) => $q->inGroups($groupIds))
            ->with('classes')->orderBy('last_name')->orderBy('first_name')->get();
    }

    public function sign(CareDocument $document, Student $student, User $parent, string $decision, string $signedName, ?string $signatureDataUrl, string $ip, ?string $userAgent): CareDocumentSignature
    {
        if (! $document->requires_signature) {
            throw new DomainException('Ce document est une information : il n\'y a rien à signer.');
        }
        if (CareDocumentSignature::where('care_document_id', $document->id)->where('student_id', $student->id)->exists()) {
            throw new DomainException('Une réponse a déjà été donnée pour cet enfant : elle est définitive. Contactez la crèche pour la modifier.');
        }

        $signature = new CareDocumentSignature;
        $signature->care_document_id = $document->id;
        $signature->school_id = $document->school_id;
        $signature->student_id = $student->id;
        $signature->parent_id = $parent->id;
        $signature->decision = $decision;
        $signature->signed_name = $signedName;
        $signature->content_hash = $document->contentHash();
        $signature->ip_address = $ip;
        $signature->user_agent = $userAgent ? mb_substr($userAgent, 0, 255) : null;
        $signature->signed_at = now();
        $signature->signature_path = $signatureDataUrl ? $this->storeSignatureImage($signatureDataUrl, $document, $student) : null;
        $signature->save();

        ActivityLog::audit('creche.document.signed',
            ($decision === 'accepted' ? 'Autorisation acceptée' : 'Autorisation refusée')." : {$document->title} pour {$student->first_name} {$student->last_name} (signé « {$signedName} »)",
            $student, ['document_id' => $document->id, 'signature_id' => $signature->id, 'decision' => $decision, 'content_hash' => $signature->content_hash]);

        return $signature;
    }

    /** Signature tracée au doigt : image PNG en base64, contrôlée puis stockée en privé. */
    private function storeSignatureImage(string $dataUrl, CareDocument $document, Student $student): ?string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new DomainException('La signature tracée est illisible. Recommencez ou signez seulement en tapant votre nom.');
        }
        $png = base64_decode($m[1], true);
        if ($png === false || strlen($png) > self::MAX_SIGNATURE_BYTES || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw new DomainException('La signature tracée est trop lourde ou invalide.');
        }

        $path = "creche/signatures/{$document->id}-{$student->id}-".now()->format('YmdHis').'.png';
        Storage::disk(PrivateFiles::DISK)->put($path, $png);

        return $path;
    }
}
