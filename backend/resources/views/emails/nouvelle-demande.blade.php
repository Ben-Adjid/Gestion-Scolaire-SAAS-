<!doctype html>
<html lang="fr">
<head><meta charset="utf-8"></head>
<body style="font-family: Arial, Helvetica, sans-serif; color:#1f2a28; font-size:15px; line-height:1.5;">
<p><strong>{{ $d->etablissement?->nom ?? 'Une école' }}</strong> vient de soumettre un paiement de renouvellement à valider.</p>
<table cellpadding="6" cellspacing="0" style="font-size:14px; border-collapse:collapse;">
    <tr><td>Formule</td><td><strong>{{ $d->plan }}</strong> — {{ $d->duree_mois }} mois</td></tr>
    <tr><td>Montant</td><td><strong>{{ number_format((float) $d->montant, 0, ',', ' ') }}</strong></td></tr>
    <tr><td>Mode de paiement</td><td>{{ $d->mode_paiement === 'mobile_money' ? 'Mobile money' : 'Virement' }}</td></tr>
    <tr><td>Référence de transaction</td><td>{{ $d->reference }}</td></tr>
    <tr><td>Demandé par</td><td>{{ $d->demandeur?->name ?? '—' }} ({{ $d->demandeur?->email ?? '—' }})</td></tr>
    <tr><td>Reçu joint</td><td>{{ $d->justificatif_path ? 'Oui, consultable dans la plateforme' : 'Non' }}</td></tr>
</table>
@if ($d->message_client)
<p><strong>Message de l’école :</strong></p>
<blockquote style="margin:0; padding:8px 12px; border-left:4px solid #d97706; background:#fffbeb;">{{ $d->message_client }}</blockquote>
@endif
<p><a href="{{ $lien }}">Ouvrir les abonnements pour vérifier le paiement et activer</a></p>
</body>
</html>
