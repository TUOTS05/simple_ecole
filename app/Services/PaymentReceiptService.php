<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\StudentInstallment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

/**
 * Reçu de paiement de scolarité. Un encaissement peut solder plusieurs échéances d'un coup
 * (arriérés d'années antérieures, paiement par avance) : il crée alors une ligne de paiement par
 * échéance, toutes rattachées au même reçu (même receipt_path). Le reçu les détaille ensemble.
 */
class PaymentReceiptService
{
    /** Lignes encaissées avec ce paiement (lui seul s'il a été encaissé isolément). */
    public function linesOf(Payment $payment): Collection
    {
        if (! $payment->receipt_path) {
            return collect([$payment]);
        }

        return Payment::where('school_id', $payment->school_id)
            ->where('receipt_path', $payment->receipt_path)
            ->orderBy('id')
            ->get();
    }

    /** Données de la vue pdf.receipt pour un ensemble de lignes encaissées ensemble. */
    public function viewData(Collection $payments): array
    {
        $payments = $payments->values();
        $payments->each->loadMissing(['studentInstallment', 'enrollment.student', 'enrollment.schoolClass', 'enrollment.schoolYear', 'school', 'receivedBy']);

        $payment = $payments->first();
        $student = $payment->enrollment->student;

        // Classe affichée : celle de l'inscription la plus récente parmi les lignes réglées.
        $enrollment = $payments->pluck('enrollment')->sortByDesc(fn ($e) => $e->schoolYear?->start_date)->first();

        $cashier = $payment->receivedBy;
        $userName = $cashier
            ? ($cashier->name ?? (trim(($cashier->first_name ?? '').' '.($cashier->last_name ?? '')) ?: $cashier->email))
            : null;

        // Tout ce que l'élève doit encore, toutes années confondues.
        $pendingInstallments = StudentInstallment::whereIn('enrollment_id', Enrollment::where('student_id', $student->id)->select('id'))
            ->where('status', '!=', 'paid')
            ->with('enrollment.schoolYear')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        return [
            'payment' => $payment,
            'payments' => $payments,
            'totalAmount' => (float) $payments->sum('amount'),
            'student' => $student,
            'school' => $payment->school,
            'schoolClass' => $enrollment->schoolClass,
            'schoolYear' => $enrollment->schoolYear,
            'userName' => $userName,
            'pendingInstallments' => $pendingInstallments,
        ];
    }

    public function pdf(Collection $payments)
    {
        return Pdf::loadView('pdf.receipt', $this->viewData($payments));
    }

    public function filename(Payment $payment): string
    {
        return 'Recu_Paiement_'.str_pad($this->linesOf($payment)->first()->id, 6, '0', STR_PAD_LEFT).'.pdf';
    }
}
