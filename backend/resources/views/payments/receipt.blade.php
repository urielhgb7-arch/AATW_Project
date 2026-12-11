<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; }
        th { background: #f5f5f5; }
        .total { margin-top: 16px; font-size: 14px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Reçu de paiement</h1>
    <div class="muted">Numéro : {{ $payment->receipt_number }}</div>
    <div class="muted">Date : {{ optional($payment->paid_at ?? $payment->created_at)->format('d/m/Y H:i') }}</div>

    <p>
        <strong>Élève :</strong>
        {{ $student ? trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? '')) : 'N/A' }}<br>
        <strong>Mode :</strong> {{ $payment->method === 'cash' ? 'Espèces' : $payment->method }}<br>
        <strong>Encaissé par :</strong> {{ $receivedBy?->name ?? 'N/A' }}
    </p>

    <table>
        <thead>
            <tr>
                <th>Frais</th>
                <th>Montant affecté (FCFA)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($allocations as $allocation)
                <tr>
                    <td>{{ $allocation->studentFee?->feeType?->label ?? 'Frais' }}</td>
                    <td>{{ number_format((int) $allocation->amount, 0, ',', ' ') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="total">Total encaissé : {{ number_format((int) $payment->amount, 0, ',', ' ') }} FCFA</p>
</body>
</html>
