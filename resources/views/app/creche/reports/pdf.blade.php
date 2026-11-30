<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $report['title'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 13px; margin: 0 0 2px; }
        .meta { color: #6b7280; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f3f4f6; text-align: left; padding: 4px; border: 1px solid #d1d5db; }
        td { padding: 4px; border: 1px solid #e5e7eb; vertical-align: top; }
        tfoot td { font-weight: bold; background: #f9fafb; }
    </style>
</head>
<body>
    <h1>{{ $school->name }} — {{ $report['title'] }}</h1>
    <p class="meta">Édité le {{ now()->format('d/m/Y à H:i') }} — document confidentiel (données d'enfants)</p>
    <table>
        <thead><tr>@foreach($report['headings'] as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($report['rows'] as $row)
            <tr>@foreach($row as $cell)<td>{{ $cell ?? '—' }}</td>@endforeach</tr>
            @empty
            <tr><td colspan="{{ count($report['headings']) }}">Aucune donnée pour ces critères.</td></tr>
            @endforelse
        </tbody>
        @if($report['totals'] && $report['rows'])
        <tfoot><tr>@foreach($report['totals'] as $cell)<td>{{ $cell }}</td>@endforeach</tr></tfoot>
        @endif
    </table>
</body>
</html>
