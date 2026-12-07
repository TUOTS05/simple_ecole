@extends('layouts.app')

@section('title', 'Modifier l\'Année Scolaire')
@section('page_title', 'Modifier l\'Année Scolaire')

@section('content')
    
    <div class="max-w-2xl mx-auto">
        @if(session('success'))
            <div class="bg-accent text-white px-6 py-4 rounded-lg mb-6">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="bg-danger text-white px-6 py-4 rounded-lg mb-6">{{ session('error') }}</div>
        @endif
        <div class="bg-white rounded-lg shadow p-6">
            
            <form action="{{ route('app.school-years.update', $schoolYear) }}" method="POST">
                @csrf
                @method('PUT')
                
                <div class="space-y-6">
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Nom *</label>
                        <input type="text" name="name" value="{{ old('name', $schoolYear->name) }}" required
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent @error('name') border-red-500 @enderror">
                        @error('name')
                            <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Date de début *</label>
                            <input type="date" name="start_date" value="{{ old('start_date', $schoolYear->start_date->format('Y-m-d')) }}" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent @error('start_date') border-red-500 @enderror">
                            @error('start_date')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Date de fin *</label>
                            <input type="date" name="end_date" value="{{ old('end_date', $schoolYear->end_date->format('Y-m-d')) }}" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent @error('end_date') border-red-500 @enderror">
                            @error('end_date')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    
                    <div>
                        <label class="flex items-center">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $schoolYear->is_active) ? 'checked' : '' }}
                                   class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary">
                            <span class="ml-2 text-sm text-gray-700">Année active</span>
                        </label>
                    </div>

                    @include('app.school-years._enrollment-period', ['schoolYear' => $schoolYear])

                </div>
                
                <div class="mt-8 flex flex-wrap gap-4">
                    <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-6 py-3 rounded-lg font-semibold transition">
                        Mettre à jour
                    </button>
                    <a href="{{ route('app.school-years.index') }}" class="bg-gray-300 hover:bg-gray-400 text-gray-800 px-6 py-3 rounded-lg font-semibold transition">
                        Annuler
                    </a>
                </div>
                
            </form>

        </div>

        {{-- Prolongation : garde la clôture initiale et trace chaque report --}}
        @if($schoolYear->enrollment_end_date)
        <div class="bg-white rounded-lg shadow p-6 mt-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-2">Prolonger les inscriptions</h3>
            <p class="text-sm text-gray-600 mb-4">
                Clôture initiale : <strong>{{ $schoolYear->enrollment_end_date->format('d/m/Y') }}</strong>
                @if($schoolYear->enrollment_extended_until)
                    · prolongée jusqu'au <strong class="text-primary">{{ $schoolYear->enrollment_extended_until->format('d/m/Y') }}</strong>
                @endif
            </p>
            <form action="{{ route('app.school-years.extend-enrollment', $schoolYear) }}" method="POST" class="flex flex-col sm:flex-row sm:items-end gap-4">
                @csrf
                <div class="flex-1">
                    <label for="enrollment_extended_until" class="block text-sm font-medium text-gray-700 mb-2">Nouvelle date de clôture</label>
                    <input type="date" name="enrollment_extended_until" id="enrollment_extended_until" required
                           value="{{ old('enrollment_extended_until') }}"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent @error('enrollment_extended_until') border-red-500 @enderror">
                    @error('enrollment_extended_until')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-6 py-2.5 rounded-lg font-semibold transition">
                    Prolonger
                </button>
            </form>
        </div>
        @endif
    </div>
    
@endsection