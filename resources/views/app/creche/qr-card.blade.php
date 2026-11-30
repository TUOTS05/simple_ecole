<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Carte de retrait — {{ $student->first_name }}</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 24px; color: #1f2937; }
        .card { width: 85.6mm; border: 1px solid #d1d5db; border-radius: 10px; padding: 12px; text-align: center; }
        .card h1 { font-size: 14px; margin: 0 0 4px; }
        .card p { font-size: 11px; margin: 2px 0; color: #4b5563; }
        .qr svg { width: 46mm; height: 46mm; }
        .name { font-size: 16px; font-weight: bold; color: #111827; margin-top: 6px; }
        .actions { margin-top: 16px; }
        @media print { .actions { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    {{-- Carte de retrait : uniquement le prénom et le groupe en clair ; le QR ne contient qu'un jeton. --}}
    <div class="card">
        <h1>{{ $school->name }} — Carte de retrait</h1>
        <div class="qr">{!! $svg !!}</div>
        <div class="name">{{ $student->first_name }}</div>
        @if($group)<p>{{ $group->name }}</p>@endif
        <p>Valable jusqu'au {{ $token->expires_at?->format('d/m/Y') ?? '—' }}</p>
        <p>À présenter à l'équipe au moment du départ. En cas de perte, prévenez la crèche.</p>
    </div>
    <div class="actions">
        <button onclick="window.print()">Imprimer</button>
    </div>
</body>
</html>
