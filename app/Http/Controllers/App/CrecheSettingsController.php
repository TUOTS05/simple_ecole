<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Extra;
use App\Models\School;
use App\Models\SchoolClass;
use App\Services\CrecheLatePickupBilling;
use App\Services\CrecheParentNotifier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Crèche > Paramètres : groupes d'âge proposés, horaires par défaut, contrôle de capacité.
 * Stocké dans schools.settings['creche'] (voir App\Support\SchoolSettings).
 */
class CrecheSettingsController extends Controller
{
    public function edit()
    {
        $school = $this->school();

        return view('app.creche.settings', [
            'school' => $school,
            'levels' => old('levels', implode("\n", $school->crecheLevels())),
            'openingTime' => old('opening_time', $school->setting('creche.opening_time')),
            'closingTime' => old('closing_time', $school->setting('creche.closing_time')),
            'enforceCapacity' => (bool) old('enforce_capacity', $school->setting('creche.enforce_capacity')),
            'activityCategories' => old('activity_categories', implode("\n", (array) $school->setting('creche.activity_categories'))),
            'hygieneTypes' => old('hygiene_types', implode("\n", (array) $school->setting('creche.hygiene_types'))),
            'mealTime' => old('meal_time', $school->setting('creche.meal_time')),
            'snackTime' => old('snack_time', $school->setting('creche.snack_time')),
            'diaperInterval' => old('diaper_interval_hours', $school->setting('creche.diaper_interval_hours')),
            'developmentDomains' => old('development_domains', implode("\n", (array) $school->setting('creche.development_domains'))),
            'incidentsVisibility' => old('incidents_parent_visibility', $school->setting('creche.incidents_parent_visibility')),
            'notifyEvents' => collect(CrecheParentNotifier::EVENTS)->map(fn ($label, $event) => [
                'label' => $label,
                'checked' => (bool) old("notify_{$event}", $school->setting("creche.notify_{$event}")),
            ])->all(),
            'smsEnabled' => (bool) $school->sms_enabled,
            'lateActions' => CrecheLatePickupBilling::ACTIONS,
            'lateAction' => old('late_pickup_action', $school->setting('creche.late_pickup_action')),
            'lateExtraId' => (int) old('late_pickup_extra_id', $school->setting('creche.late_pickup_extra_id')),
            'extras' => Extra::where('school_id', $school->id)->orderBy('name')->get(['id', 'name', 'overage_rate_per_minute']),
            'supplyItems' => old('supply_items', implode("\n", (array) $school->setting('creche.supply_items'))),
            'supplyThreshold' => old('supply_default_threshold', $school->setting('creche.supply_default_threshold')),
            'diaperSupplyItem' => old('diaper_supply_item', $school->setting('creche.diaper_supply_item')),
            'openDays' => array_map('intval', (array) old('open_days', $school->setting('creche.open_days'))),
            'autoSummary' => (bool) old('auto_summary', $school->setting('creche.auto_summary')),
            'summaryTime' => old('summary_time', $school->setting('creche.summary_time')),
            'lateAlertMinutes' => old('late_alert_minutes', $school->setting('creche.late_alert_minutes')),
            'absenceReminderTime' => old('absence_reminder_time', $school->setting('creche.absence_reminder_time')),
            'qrEnabled' => (bool) old('qr_enabled', $school->setting('creche.qr_enabled')),
            'qrValidityDays' => old('qr_validity_days', $school->setting('creche.qr_validity_days')),
            'requireIdentityCheck' => (bool) old('require_identity_check', $school->setting('creche.require_identity_check')),
            // Niveaux encore portés par des groupes : on prévient avant qu'ils disparaissent de la liste.
            'levelsInUse' => SchoolClass::where('school_id', $school->id)->creche()->distinct()->pluck('level')->all(),
        ]);
    }

    public function update(Request $request)
    {
        $school = $this->school();

        $v = $request->validate([
            'levels' => 'required|string|max:2000',
            'opening_time' => 'required|date_format:H:i',
            'closing_time' => 'required|date_format:H:i|after:opening_time',
            'enforce_capacity' => 'nullable|boolean',
            // Journal quotidien (champs absents du formulaire : valeur actuelle conservée)
            'activity_categories' => 'nullable|string|max:2000',
            'hygiene_types' => 'nullable|string|max:2000',
            'meal_time' => 'nullable|date_format:H:i',
            'snack_time' => 'nullable|date_format:H:i',
            'diaper_interval_hours' => 'nullable|integer|min:1|max:8',
            'development_domains' => 'nullable|string|max:2000',
            'incidents_parent_visibility' => 'nullable|in:validated,none',
            'late_pickup_action' => ['nullable', Rule::in(array_keys(CrecheLatePickupBilling::ACTIONS))],
            'late_pickup_extra_id' => ['nullable', 'integer', Rule::exists('extras', 'id')->where('school_id', $school->id)],
            'qr_validity_days' => 'nullable|integer|min:1|max:1095',
            'supply_items' => 'nullable|string|max:2000',
            'supply_default_threshold' => 'nullable|integer|min:0|max:1000',
            'diaper_supply_item' => 'nullable|string|max:50',
            'open_days' => 'nullable|array',
            'open_days.*' => 'integer|between:1,7',
            'summary_time' => 'nullable|date_format:H:i',
            'late_alert_minutes' => 'nullable|integer|min:0|max:240',
            'absence_reminder_time' => 'nullable|date_format:H:i',
        ], [
            'qr_validity_days.max' => 'Un QR de retrait peut être valable 3 ans au plus.',
            'late_pickup_extra_id.exists' => 'Cet extra n\'existe pas dans votre école.',
            'levels.required' => 'Indiquez au moins un groupe d\'âge.',
            'closing_time.after' => 'L\'heure de fermeture doit être après l\'heure d\'ouverture.',
            'diaper_interval_hours.max' => 'Le délai entre deux changes doit être de 8 heures au plus.',
        ]);

        $lists = [
            'levels' => ['Indiquez au moins un groupe d\'âge.', 30, 20],
            'activity_categories' => ['Indiquez au moins une catégorie d\'activité.', 40, 30],
            'hygiene_types' => ['Indiquez au moins un type de soin d\'hygiène.', 40, 30],
            'development_domains' => ['Indiquez au moins un domaine de développement.', 50, 20],
            'supply_items' => ['Indiquez au moins une fourniture.', 50, 30],
        ];
        $parsed = [];
        foreach ($lists as $field => [$emptyMessage, $maxLength, $maxItems]) {
            if (! array_key_exists($field, $v) || $v[$field] === null) {
                $parsed[$field] = (array) $school->setting("creche.{$field}");

                continue;
            }

            $items = $this->lines($v[$field]);
            if ($items->isEmpty()) {
                return back()->withErrors([$field => $emptyMessage])->withInput();
            }
            if ($items->contains(fn ($item) => mb_strlen($item) > $maxLength)) {
                return back()->withErrors([$field => "Chaque ligne doit faire {$maxLength} caractères au maximum."])->withInput();
            }
            $parsed[$field] = $items->take($maxItems)->all();
        }

        $settings = $school->settings ?? [];
        // Fusion : un réglage crèche absent de ce formulaire n'est jamais effacé.
        $settings['creche'] = array_merge($settings['creche'] ?? [], [
            'levels' => $parsed['levels'],
            'opening_time' => $v['opening_time'],
            'closing_time' => $v['closing_time'],
            'enforce_capacity' => $request->boolean('enforce_capacity'),
            'activity_categories' => $parsed['activity_categories'],
            'hygiene_types' => $parsed['hygiene_types'],
            'meal_time' => $v['meal_time'] ?? $school->setting('creche.meal_time'),
            'snack_time' => $v['snack_time'] ?? $school->setting('creche.snack_time'),
            'diaper_interval_hours' => (int) ($v['diaper_interval_hours'] ?? $school->setting('creche.diaper_interval_hours')),
            'development_domains' => $parsed['development_domains'],
            'incidents_parent_visibility' => $v['incidents_parent_visibility'] ?? $school->setting('creche.incidents_parent_visibility'),
            'supply_items' => $parsed['supply_items'],
            'supply_default_threshold' => (int) ($v['supply_default_threshold'] ?? $school->setting('creche.supply_default_threshold')),
            'diaper_supply_item' => array_key_exists('diaper_supply_item', $v) ? trim((string) $v['diaper_supply_item']) : $school->setting('creche.diaper_supply_item'),
        ], $this->notificationSettings($request, $school), $this->latePickupSettings($request, $v), $this->pickupSecuritySettings($request, $v), $this->automationSettings($request, $v));

        if (($settings['creche']['late_pickup_action'] ?? 'flag') !== 'flag' && empty($settings['creche']['late_pickup_extra_id'])) {
            return back()->withErrors(['late_pickup_extra_id' => 'Choisissez l\'extra « garde prolongée » qui porte le tarif du dépassement.'])->withInput();
        }
        $school->settings = $settings;
        $school->save();

        ActivityLog::audit('creche.settings.updated', 'A modifié les paramètres de la crèche', $school);

        return redirect()->route('app.creche.settings.edit')
            ->with('success', '✅ Paramètres de la crèche enregistrés.');
    }

    /** Cases des notifications : prises en compte seulement si la section était dans le formulaire. */
    private function notificationSettings(Request $request, School $school): array
    {
        $settings = [];
        foreach (array_keys(CrecheParentNotifier::EVENTS) as $event) {
            $settings["notify_{$event}"] = $request->has('notifications_form')
                ? $request->boolean("notify_{$event}")
                : (bool) $school->setting("creche.notify_{$event}");
        }

        return $settings;
    }

    /** Garde prolongée : prise en compte seulement si la section était dans le formulaire. */
    private function latePickupSettings(Request $request, array $v): array
    {
        if (! $request->has('late_pickup_form')) {
            return [];
        }

        return [
            'late_pickup_action' => $v['late_pickup_action'] ?? 'flag',
            'late_pickup_extra_id' => isset($v['late_pickup_extra_id']) ? (int) $v['late_pickup_extra_id'] : null,
        ];
    }

    /** Retrait sécurisé (QR, vérification d'identité) : seulement si la section était dans le formulaire. */
    private function pickupSecuritySettings(Request $request, array $v): array
    {
        if (! $request->has('pickup_form')) {
            return [];
        }

        return [
            'qr_enabled' => $request->boolean('qr_enabled'),
            'qr_validity_days' => (int) ($v['qr_validity_days'] ?? 365),
            'require_identity_check' => $request->boolean('require_identity_check'),
        ];
    }

    /** Jours d'ouverture et tâches automatiques : seulement si la section était dans le formulaire. */
    private function automationSettings(Request $request, array $v): array
    {
        if (! $request->has('automation_form')) {
            return [];
        }

        return [
            'open_days' => array_values(array_unique(array_map('intval', $v['open_days'] ?? []))),
            'auto_summary' => $request->boolean('auto_summary'),
            'summary_time' => $v['summary_time'] ?? '17:30',
            'late_alert_minutes' => (int) ($v['late_alert_minutes'] ?? 0),
            // Chaîne vide (et non null) : « jamais ». Un null retomberait sur la valeur par défaut.
            'absence_reminder_time' => $v['absence_reminder_time'] ?? '',
        ];
    }

    /** Une valeur par ligne, sans doublons ni lignes vides. */
    private function lines(string $text)
    {
        return collect(preg_split('/\r\n|\r|\n/', $text))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->unique()
            ->values();
    }

    private function school(): School
    {
        $school = School::findOrFail(session('current_school_id'));
        abort_unless($school->isCreche(), 404);

        return $school;
    }
}
