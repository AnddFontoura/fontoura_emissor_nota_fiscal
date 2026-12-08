<?php

namespace App\Nfse\Contracts;

use App\Models\Invoice;
use App\Nfse\Certificates\LoadedCertificate;
use App\Nfse\GatewayResult;

/**
 * Driver de comunicação com o órgão emissor. Implementações:
 * - nacional: Sefin Nacional / ADN (Padrão Nacional NFS-e)
 * - fake: simulação local para desenvolvimento e demonstração
 *
 * Para atender municípios fora do Padrão Nacional, crie um novo driver
 * (ABRASF, provedores específicos...) e registre em NfseManager.
 */
interface NfseGateway
{
    /** Envia a DPS assinada e devolve a NFS-e autorizada ou os erros. */
    public function emit(Invoice $invoice, string $signedDpsXml, LoadedCertificate $certificate): GatewayResult;

    /**
     * Consulta se uma DPS já virou NFS-e (recuperação após timeout: evita
     * emitir a mesma nota duas vezes).
     */
    public function findByDps(Invoice $invoice, LoadedCertificate $certificate): GatewayResult;

    /** Registra o evento de cancelamento assinado. */
    public function cancel(Invoice $invoice, string $signedEventXml, LoadedCertificate $certificate): GatewayResult;

    /** PDF do DANFSe (documento auxiliar), quando disponível. */
    public function danfse(Invoice $invoice, LoadedCertificate $certificate): ?string;
}
