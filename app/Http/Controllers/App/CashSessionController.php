<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CashSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Caisse commune de l'école, tenue par journée : ouverte par un responsable (droit cash.manage),
 * tous les caissiers y encaissent les paiements de scolarité du jour, puis elle est clôturée avec
 * le comptage. Une caisse par jour : la rouvrir le même jour reprend la caisse du jour.
 */
class CashSessionController extends Controller
{
    public function index()
    {
        $schoolId = (int) session('current_school_id');
        // Caisse non clôturée : celle du jour, ou celle d'une journée passée à clôturer d'abord.
        $current = CashSession::unclosedFor($schoolId)?->load('openedBy');
        $closedToday = $current ? null : CashSession::todayFor($schoolId);

        $history = CashSession::where('school_id', $schoolId)
            ->whereNotNull('closed_at')
            ->with(['openedBy', 'closedBy'])
            ->withSum('payments', 'amount')
            ->withCount('payments')
            ->latest('opened_at')
            ->paginate(15);

        // Solde initial proposé à l'ouverture : les espèces comptées à la dernière clôture.
        $previous = $current || $closedToday ? null : CashSession::lastClosedFor($schoolId);

        $totals = $current?->totalsByMethod() ?? [];
        $recentPayments = $current
            ? $current->payments()->with('enrollment.student')->latest('id')->limit(20)->get()
            : collect();

        return view('app.cash.index', compact('current', 'closedToday', 'previous', 'history', 'totals', 'recentPayments'));
    }

    public function open(Request $request)
    {
        $schoolId = (int) session('current_school_id');

        $validated = $request->validate([
            'opening_float' => 'nullable|numeric|min:0',
        ], [
            'opening_float.min' => 'Le solde initial ne peut pas être négatif.',
        ]);

        // Verrou : deux ouvertures simultanées ne doivent pas créer deux caisses ouvertes.
        $unclosed = null;
        $reopened = false;
        $carried = null;
        $session = DB::transaction(function () use ($schoolId, $validated, &$unclosed, &$reopened, &$carried) {
            $unclosed = CashSession::where('school_id', $schoolId)->whereNull('closed_at')->lockForUpdate()->first();
            if ($unclosed) {
                return null;
            }

            // Une seule caisse par jour : si celle du jour a déjà été clôturée, on la rouvre
            // (son fond de caisse et ses encaissements sont conservés, le comptage est à refaire).
            if ($session = CashSession::todayFor($schoolId)) {
                $session->closed_at = null;
                $session->closed_by = null;
                $session->counted_cash = null;
                $session->expected_cash = null;
                $session->save();
                $reopened = true;

                return $session;
            }

            // Solde initial : ce qui est réellement dans le tiroir à l'ouverture. À défaut de saisie,
            // on reprend les espèces comptées à la dernière clôture.
            $previous = CashSession::lastClosedFor($schoolId);
            $carried = $previous ? (float) $previous->counted_cash : null;

            $session = new CashSession(['opening_float' => $validated['opening_float'] ?? $carried ?? 0]);
            $session->school_id = $schoolId;
            $session->opened_by = auth()->id();
            $session->opened_at = now();
            $session->save();

            return $session;
        });

        if (! $session) {
            return redirect()->route('app.cash.index')->with('error', $unclosed->isStale()
                ? 'La caisse du '.$unclosed->opened_at->format('d/m/Y')." n'est pas clôturée : clôturez-la avant d'ouvrir la caisse du jour."
                : 'La caisse du jour est déjà ouverte.');
        }

        $day = $session->opened_at->format('d/m/Y');

        if ($reopened) {
            ActivityLog::audit('cash.reopened', "Réouverture de la caisse du {$day}", $session);

            return redirect()->route('app.cash.index')->with('success', 'Caisse du jour rouverte : les paiements peuvent de nouveau être encaissés.');
        }

        $fcfa = fn ($v) => number_format((float) $v, 0, ',', ' ').' FCFA';
        // Un solde initial différent du dernier comptage (dépôt en banque, retrait…) est tracé.
        $gap = $carried !== null && abs((float) $session->opening_float - $carried) >= 0.01
            ? ", solde de la dernière clôture : {$fcfa($carried)}"
            : '';
        ActivityLog::audit('cash.opened', "Ouverture de la caisse du {$day} (solde initial : {$fcfa($session->opening_float)}{$gap})", $session);

        return redirect()->route('app.cash.index')->with('success', 'Caisse du jour ouverte : les paiements peuvent être encaissés.');
    }

    public function close(Request $request, CashSession $cashSession)
    {
        abort_unless($cashSession->school_id === (int) session('current_school_id'), 404);

        if (! $cashSession->isOpen()) {
            return redirect()->route('app.cash.index')->with('error', 'Cette caisse est déjà clôturée.');
        }

        $validated = $request->validate([
            'counted_cash' => 'required|numeric|min:0',
            'closing_notes' => 'nullable|string|max:1000',
        ], [
            'counted_cash.required' => 'Saisissez le montant en espèces compté dans la caisse.',
        ]);

        $expected = $cashSession->expectedCash();
        $cashSession->closing_notes = $validated['closing_notes'] ?? null;
        $cashSession->counted_cash = $validated['counted_cash'];
        $cashSession->expected_cash = $expected;
        $cashSession->closed_by = auth()->id();
        $cashSession->closed_at = now();
        $cashSession->save();

        $difference = $cashSession->difference();
        $fcfa = fn ($v) => number_format($v, 0, ',', ' ').' FCFA';
        ActivityLog::audit('cash.closed', 'Clôture de la caisse du '.$cashSession->opened_at->format('d/m/Y')." : attendu {$fcfa($expected)}, compté {$fcfa($validated['counted_cash'])}, écart {$fcfa($difference)}", $cashSession);

        $message = 'Caisse clôturée. '.($difference == 0
            ? 'Aucun écart.'
            : 'Écart de '.$fcfa($difference).($difference > 0 ? ' (excédent).' : ' (manquant).'));

        return redirect()->route('app.cash.index')->with('success', $message);
    }
}
