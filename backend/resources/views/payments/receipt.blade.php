<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #aaa;padding:6px}th{text-align:left}</style></head><body>
<h1>Reçu de paiement {{ $number }}</h1>
<p>Élève : {{ $receipt['student'] ?? 'Non disponible' }}</p>
<p>Parents liés lors de l'émission : {{ count($receipt['guardians']) ? implode(', ', $receipt['guardians']) : 'Non disponible' }}</p>
<p>Date : {{ $receipt['paid_at'] }} (Porto-Novo)<br>Mode : {{ $receipt['method'] }}<br>Reçu par : {{ $receipt['cashier'] ?? 'Non disponible' }}</p>
<table><thead><tr><th>Frais</th><th>Montant FCFA</th></tr></thead><tbody>
@foreach ($receipt['allocations'] as $line)<tr><td>{{ $line['label'] ?? 'Non disponible' }}</td><td>{{ $line['amount'] }}</td></tr>@endforeach
</tbody></table><p><strong>Total : {{ $receipt['amount'] }} FCFA</strong></p>
</body></html>
