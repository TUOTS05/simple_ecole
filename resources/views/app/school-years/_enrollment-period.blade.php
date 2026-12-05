{{-- Période officielle d'inscription (create / edit). $schoolYear facultatif. --}}
<div class="border-t border-gray-200 pt-6">
    <h3 class="text-md font-semibold text-gray-800 mb-1">Période d'inscription</h3>
    <p class="text-sm text-gray-500 mb-4">
        En dehors de ces dates, aucune inscription n'est possible, y compris pour le directeur.
        Laissez vide pour ne pas limiter les inscriptions.
    </p>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label for="enrollment_start_date" class="block text-sm font-medium text-gray-700 mb-2">Ouverture des inscriptions</label>
            <input type="date" name="enrollment_start_date" id="enrollment_start_date"
                   value="{{ old('enrollment_start_date', isset($schoolYear) ? $schoolYear->enrollment_start_date?->format('Y-m-d') : '') }}"
                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent @error('enrollment_start_date') border-red-500 @enderror">
            @error('enrollment_start_date')
                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="enrollment_end_date" class="block text-sm font-medium text-gray-700 mb-2">Clôture des inscriptions</label>
            <input type="date" name="enrollment_end_date" id="enrollment_end_date"
                   value="{{ old('enrollment_end_date', isset($schoolYear) ? $schoolYear->enrollment_end_date?->format('Y-m-d') : '') }}"
                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent @error('enrollment_end_date') border-red-500 @enderror">
            @error('enrollment_end_date')
                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
    </div>
</div>
