<?php

declare(strict_types=1);

namespace Taiwanleaftea\TltVerifactu\Traits;

use DOMDocument;
use DOMException;
use Taiwanleaftea\TltVerifactu\Classes\LegalPerson;
use Taiwanleaftea\TltVerifactu\Constants\AEAT;
use Taiwanleaftea\TltVerifactu\Exceptions\XmlGenerationException;

trait EnvelopeXml
{
    private const string SIGNED_RECORD_MARKER = 'signed-verifactu-record';

    /**
     * Create Cabecera in accordance with VERIFACTU format
     *
     * @throws DOMException
     */
    public function createEnvelopedXml(LegalPerson $issuer): DOMDocument
    {
        $envelopedDom = $this->buildEnvelopedXml($issuer, false);
        $this->document = $envelopedDom;

        return $envelopedDom;
    }

    /**
     * Serialize the SOAP payload without moving a signed record into another DOM.
     *
     * @throws DOMException
     */
    public function createEnvelopedRequestXml(LegalPerson $issuer, ?string $signedXml = null): string
    {
        $envelopedDom = $signedXml === null
            ? $this->createEnvelopedXml($issuer)
            : $this->buildEnvelopedXml($issuer, true);
        $xml = $envelopedDom->saveXML($envelopedDom->documentElement);

        if ($xml === false) {
            throw new DOMException('Enveloped XML cannot be serialized.');
        }

        if ($signedXml === null) {
            return $xml;
        }

        // Importing the signed node can move namespace declarations and invalidate its signature.
        return str_replace('<!--'.self::SIGNED_RECORD_MARKER.'-->', $signedXml, $xml);
    }

    private function buildEnvelopedXml(LegalPerson $issuer, bool $useSignedRecordMarker): DOMDocument
    {
        if (! $this->generated) {
            throw new XmlGenerationException('XML must be generated first.');
        }

        $envelopedDom = new DOMDocument('1.0', 'UTF-8');
        $envelopedDom->formatOutput = true;

        $root = $envelopedDom->createElementNS(AEAT::SFLR_NAMESPACE, 'sfLR:RegFactuSistemaFacturacion');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:sf', AEAT::SF_NAMESPACE);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ds', AEAT::DS_NAMESPACE);
        $envelopedDom->appendChild($root);

        $cabecera = $envelopedDom->createElementNS(AEAT::SFLR_NAMESPACE, 'sfLR:Cabecera');
        $root->appendChild($cabecera);

        $obligadoEmision = $envelopedDom->createElementNS(AEAT::SF_NAMESPACE, 'sf:ObligadoEmision');
        $cabecera->appendChild($obligadoEmision);

        // Issuer data
        $obligadoEmision->appendChild($envelopedDom->createElementNS(AEAT::SF_NAMESPACE, 'sf:NombreRazon', $issuer->name));
        $obligadoEmision->appendChild($envelopedDom->createElementNS(AEAT::SF_NAMESPACE, 'sf:NIF', $issuer->id));

        $registroFactura = $envelopedDom->createElementNS(AEAT::SFLR_NAMESPACE, 'sfLR:RegistroFactura');
        $root->appendChild($registroFactura);

        $record = $useSignedRecordMarker
            ? $envelopedDom->createComment(self::SIGNED_RECORD_MARKER)
            : $envelopedDom->importNode($this->document->documentElement, true);
        $registroFactura->appendChild($record);

        return $envelopedDom;
    }
}
