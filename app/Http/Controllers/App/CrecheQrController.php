<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\PickupToken;
use App\Models\School;
use App\Models\Student;
use App\Services\PickupQrService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * QR code de retrait d'un enfant, côté crèche : émission / renouvellement, révocation,
 * affichage et carte imprimable. Réservé à qui peut modifier le dossier crèche.
 */
class CrecheQrController extends Controller
{
    public function __construct(private PickupQrService $qr) {}

    public function issue(Request $request, Student $student)
    {
        $school = $this->school();
        Gate::authorize('updateCrecheRecord', $student);
        abort_unless($student->crecheClass(), 403, "Cet enfant n'est plus à la crèche.");

        $data = $request->validate(['expires_on' => 'nullable|date|after:today']);
        $expiresAt = isset($data['expires_on'])
            ? Carbon::parse($data['expires_on'])->endOfDay()
            : now()->addDays((int) $school->setting('creche.qr_validity_days'))->endOfDay();

        $this->qr->issue($student, $request->user(), $expiresAt);

        return redirect()->route('app.creche.children.show', $student)
            ->with('success', "✅ QR de retrait émis pour {$student->first_name} (valable jusqu'au {$expiresAt->format('d/m/Y')}). L'ancien QR, s'il existait, ne fonctionne plus.");
    }

    public function revoke(Request $request, PickupToken $token)
    {
        $this->school();
        abort_unless($token->school_id === session('current_school_id'), 404);
        Gate::authorize('updateCrecheRecord', $token->student);

        $data = $request->validate(['reason' => 'required|string|max:255'], ['reason.required' => 'Indiquez pourquoi le QR est révoqué (perdu, volé...).']);
        abort_unless($token->isActive(), 422);

        $this->qr->revoke($token, $request->user(), $data['reason']);

        return redirect()->route('app.creche.children.show', $token->student)->with('success', 'QR de retrait révoqué : il ne fonctionne plus.');
    }

    /** Image SVG du QR actif de l'enfant. */
    public function image(Student $student)
    {
        $this->school();
        Gate::authorize('updateCrecheRecord', $student);
        $token = PickupToken::where('student_id', $student->id)->active()->latest('id')->firstOrFail();

        return response(QrCode::size(260)->margin(1)->generate($token->scanUrl()))
            ->header('Content-Type', 'image/svg+xml')
            ->header('Cache-Control', 'private, no-store');
    }

    /** Carte imprimable : QR + prénom et groupe (rien d'autre). */
    public function card(Student $student)
    {
        $school = $this->school();
        Gate::authorize('updateCrecheRecord', $student);
        $token = PickupToken::where('student_id', $student->id)->active()->latest('id')->firstOrFail();

        return view('app.creche.qr-card', [
            'student' => $student,
            'group' => $student->crecheClass(),
            'school' => $school,
            'token' => $token,
            'svg' => QrCode::size(220)->margin(1)->generate($token->scanUrl()),
        ]);
    }

    private function school(): School
    {
        $school = School::findOrFail(session('current_school_id'));
        abort_unless($school->isCreche() && $school->setting('creche.qr_enabled'), 404);

        return $school;
    }
}
