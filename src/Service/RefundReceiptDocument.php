<?php

declare(strict_types=1);
namespace App\Service;
use Dompdf\Dompdf;
use Dompdf\Options;

/** Renders only the saved operational receipt snapshot. No remote assets or generated signature. */
final class RefundReceiptDocument
{
    public function render(array $s): string
    {
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#15213a}h1{font-size:21px}table{width:100%;border-collapse:collapse}td{padding:9px;border-bottom:1px solid #ddd}</style></head><body><h1>Reçu de remboursement</h1>';
        $sourceLabels=isset($s['creditId'])?['creditId'=>'Crédit client','sourceReceiptId'=>'Encaissement d’origine']:['cancellationId'=>'Annulation'];
        foreach(['number'=>'Numéro','company'=>'Société','agency'=>'Agence','customer'=>'Client','reservationId'=>'Réservation',...$sourceLabels,'account'=>'Compte de sortie','channel'=>'Canal','amount'=>'Montant (MAD)','refundedAt'=>'Restitution déclarée (UTC)','actorUserId'=>'Utilisateur','reason'=>'Motif'] as $key=>$label)$html.='<table><tr><td>'.$e($label).'</td><td>'.$e($s[$key]).'</td></tr></table>';
        $html.='<p>Restitution des fonds déclarée effectuée par l’utilisateur indiqué. Aucune signature client n’est générée.</p></body></html>';
        $options=new Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('isFontSubsettingEnabled',true);$pdf=new Dompdf($options);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4');$pdf->render();$bytes=$pdf->output();
        if(!str_starts_with($bytes,'%PDF-'))throw new \RuntimeException('Refund receipt generation failed.');return $bytes;
    }
}
