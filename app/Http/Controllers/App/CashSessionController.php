<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CashSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Caisse commune de l'école : ouverte par un responsable (droit cash.manage), tous les
 * caissiers y encaissent les paiements de scolarité, puis elle est clôturée avec le comptage.
 */
class CashSessionController extends Controller
{
    public function index()
    {
        $schoolId = (int) session('current_school_id');
        $current = CashSession::openFor($schoolId)?->load('openedBy');

        $history = CashSession::where('school_id', $schoolId)
            ->whereNotNull('closed_at')
            ->with(['openedBy', 'closedBy'])
            ->withSum('payments', 'amount')
            ->withCount('payments')
            ->latest('opened_at')
            ->paginate(15);

        $totals = $current?->totalsByMethod() ?? [];
        $recentPayments = $current
            ? $current->payments()->with('enrollment.student')->latest('id')->limit(20)->get()
            : collect();

        return view('app.cash.index', compact('current', 'history', 'totals', 'recentPayments'));
    }

    public function open(Request $request)
    {
        $schoolId = (int) session('current_school_id');

        $validated = $request->validate([
            'opening_float' => 'nullable|numeric|min:0',
        ], [
            'opening_float.min' => 'Le fond de caisse ne peut pas être négatif.',
        ]);

        // Verrou : deux ouvertures simultanées ne doivent pas créer deux caisses ouvertes.
        $session = DB::transaction(function () use ($schoolId, $validated) {
            if (CashSession::where('school_id', $schoolId)->whereNull('closed_at')->lockForUpdate()->exists()) {
                return null;
            }

            $session = new CashSession(['opening_float' => $validated['opening_float'] ?? 0]);
            $session->school_id = $schoolId;
            $session->opened_by = auth()->id();
            $session->opened_at = now();
            $session->save();

            return $session;
        });

        if (! $session) {
            return redirect()->route('app.cash.index')->with('error', 'La caisse est déjà ouverte.');
        }

        ActivityLog::audit('cash.opened', 'Ouverture de la caisse (fond : '.number_format((float) $session->opening_float, 0, ',', ' ').' FCFA)', $session);

        return redirect()->route('app.cash.index')->with('success', 'Caisse ouverte : les paiements peuvent être encaissés.');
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
        ActivityLog::audit('cash.closed', "Clôture de la caisse : attendu {$fcfa($expected)}, compté {$fcfa($validated['counted_cash'])}, écart {$fcfa($difference)}", $cashSession);

        $message = 'Caisse clôturée. '.($difference == 0
            ? 'Aucun écart.'
            : 'Écart de '.$fcfa($difference).($difference > 0 ? ' (excédent).' : ' (manquant).'));

        return redirect()->route('app.cash.index')->with('success', $message);
    }
}
