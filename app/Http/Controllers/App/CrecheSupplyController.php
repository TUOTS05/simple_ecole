<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ChildSupply;
use App\Models\ChildSupplyMovement;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\ChildSupplyService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Crèche > Fournitures : stocks apportés par les parents (couches, lait...), par enfant.
 * Saisie par le personnel qui tient le journal de l'enfant (apport, utilisation, inventaire).
 */
class CrecheSupplyController extends Controller
{
    public function __construct(private ChildSupplyService $supplies) {}

    /** Vue d'ensemble : fournitures à réclamer aux parents, par groupe. */
    public function overview(Request $request)
    {
        $school = $this->school();
        $groupIds = $request->user()->accessibleCrecheClassIds();

        $children = Student::where('school_id', $school->id)->inGroups($groupIds)
            ->with(['classes', 'supplies' => fn ($q) => $q->orderBy('item')])
            ->orderBy('last_name')->orderBy('first_name')->get();

        return view('app.creche.supplies.overview', [
            'children' => $children,
            'low' => $children->flatMap(fn (Student $c) => $c->supplies->filter->isLow()->map(fn ($s) => ['child' => $c, 'supply' => $s])),
            'groups' => SchoolClass::whereIn('id', $groupIds)->orderBy('name')->get(),
        ]);
    }

    public function index(Student $student)
    {
        $school = $this->school();
        Gate::authorize('viewCrecheRecord', $student);

        $supplies = $student->supplies()->orderBy('item')->get();

        return view('app.creche.supplies.index', [
            'student' => $student,
            'supplies' => $supplies,
            'movements' => ChildSupplyMovement::whereIn('child_supply_id', $supplies->pluck('id'))
                ->with(['supply', 'user'])->latest('id')->limit(30)->get(),
            'canWrite' => $student->crecheClass() && Gate::allows('recordCrecheJournal', $student),
            'suggestions' => array_values(array_diff((array) $school->setting('creche.supply_items'), $supplies->pluck('item')->all())),
            'defaultThreshold' => (int) $school->setting('creche.supply_default_threshold'),
        ]);
    }

    public function store(Request $request, Student $student)
    {
        $this->school();
        $this->authorizeWrite($student);

        $data = $request->validate([
            'item' => 'required|string|max:50',
            'unit' => 'nullable|string|max:20',
            'quantity' => 'nullable|integer|min:0|max:10000',
            'alert_threshold' => 'nullable|integer|min:0|max:1000',
            'notes' => 'nullable|string|max:255',
        ], ['item.required' => 'Indiquez la fourniture (ex. Couches).']);
        $data['item'] = trim($data['item']);

        try {
            $this->supplies->create($student, $request->user(), $data);
        } catch (DomainException $e) {
            return back()->withErrors(['item' => $e->getMessage()])->withInput();
        }

        return redirect()->route('app.creche.supplies.index', $student)->with('success', "Fourniture « {$data['item']} » ajoutée.");
    }

    public function move(Request $request, ChildSupply $supply)
    {
        $this->school();
        $student = $this->studentOf($supply);
        $this->authorizeWrite($student);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ChildSupplyMovement::TYPES))],
            'quantity' => 'required|integer|min:0|max:10000',
            'note' => 'nullable|string|max:255',
        ], ['quantity.required' => 'Indiquez la quantité.']);

        if ($data['type'] !== 'adjust' && $data['quantity'] === 0) {
            return back()->withErrors(['quantity' => 'La quantité doit être supérieure à zéro.']);
        }

        $movement = $this->supplies->move($supply, $request->user(), $data['type'], $data['quantity'], $data['note'] ?? null);

        return redirect()->route('app.creche.supplies.index', $student)
            ->with('success', "{$supply->item} : {$movement->quantity_after} {$supply->unit} en stock.");
    }

    public function update(Request $request, ChildSupply $supply)
    {
        $this->school();
        $student = $this->studentOf($supply);
        $this->authorizeWrite($student);

        $data = $request->validate([
            'unit' => 'required|string|max:20',
            'alert_threshold' => 'required|integer|min:0|max:1000',
            'notes' => 'nullable|string|max:255',
        ]);

        $supply->fill($data);
        if (! $supply->isLow()) {
            $supply->low_stock_notified_at = null;
        }
        $supply->save();

        return redirect()->route('app.creche.supplies.index', $student)->with('success', "Seuil d'alerte de « {$supply->item} » mis à jour.");
    }

    private function authorizeWrite(Student $student): void
    {
        Gate::authorize('recordCrecheJournal', $student);
        abort_unless($student->crecheClass(), 403, "Cet enfant n'est plus à la crèche.");
    }

    private function studentOf(ChildSupply $supply): Student
    {
        abort_unless($supply->school_id === session('current_school_id'), 404);

        return Student::findOrFail($supply->student_id);
    }

    private function school(): School
    {
        $school = School::findOrFail(session('current_school_id'));
        abort_unless($school->isCreche(), 404);

        return $school;
    }
}
