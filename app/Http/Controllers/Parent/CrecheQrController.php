<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\PickupToken;
use App\Models\Student;
use Illuminate\Http\Request;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Espace parent > QR de retrait : le QR de l'enfant à présenter au départ (si la crèche a
 * activé les QR et en a émis un). Un parent ne voit que les QR de ses propres enfants.
 */
class CrecheQrController extends Controller
{
    public function show(Request $request, $studentId)
    {
        $student = $this->child($request, $studentId);

        return view('parent.creche.qr', [
            'student' => $student,
            'token' => PickupToken::where('student_id', $student->id)->active()->latest('id')->first(),
        ]);
    }

    public function image(Request $request, $studentId)
    {
        $student = $this->child($request, $studentId);
        $token = PickupToken::where('student_id', $student->id)->active()->latest('id')->firstOrFail();

        return response(QrCode::size(280)->margin(1)->generate($token->scanUrl()))
            ->header('Content-Type', 'image/svg+xml')
            ->header('Cache-Control', 'private, no-store');
    }

    private function child(Request $request, $studentId): Student
    {
        $student = $request->user()->children()->where('students.id', $studentId)->with('school')->firstOrFail();
        abort_unless($student->school?->setting('creche.qr_enabled') && $student->crecheClass(), 404);

        return $student;
    }
}
