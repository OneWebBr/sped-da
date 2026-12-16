<?php

namespace NFePHP\DA\Tests\CTe;

use NFePHP\DA\CTe\Dacte;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

/**
 * CT-e Simplificado (tpCTe 5/6, NT 2026.004): XML sem remetente/destinatário, com trechos (det).
 */
class DacteSimplificadoTest extends TestCase
{
    private const CHAVE_NFE_TRECHO_2 = '43261298765432000198550010000033331000033330';

    public function testMostraTrechosComValoresENfe()
    {
        $texto = $this->texto($this->xml());

        $this->assertStringContainsString('Simplificado', $texto);
        $this->assertStringContainsString('TRECHOS DA PRESTAÇÃO E DOCUMENTOS ORIGINÁRIOS', $texto);
        $this->assertStringContainsString('TRECHO 1: CANOAS > PORTO ALEGRE', $texto);
        $this->assertStringContainsString('TRECHO 2: CANOAS > SAO LEOPOLDO', $texto);
        $this->assertStringContainsString('VALOR DA PRESTAÇÃO: 300,00', $texto);
        $this->assertStringContainsString('VALOR A RECEBER: 200,00', $texto);
        $this->assertStringContainsString(self::CHAVE_NFE_TRECHO_2, $texto);
        $this->assertStringContainsString('001/000003333', $texto);
    }

    public function testCteSimpProcEhProtocolado()
    {
        $texto = $this->texto($this->xml());

        $this->assertStringNotContainsString('NÃO PROTOCOLADO', $texto);
    }

    public function testTomadorETotaisVemDosGruposDoSimplificado()
    {
        $texto = $this->texto($this->xml());

        $this->assertStringContainsString('DISTRIBUIDORA TOMADORA SA', $texto);
        $this->assertStringContainsString('CANOAS', $texto);
        // total/vTPrest, total/vTRec e a base do ICMS
        $this->assertSame(3, substr_count($texto, '500,00'));
        // FRETE PESO dos dois trechos somados: 250 + 200
        $this->assertStringContainsString('FRETE PESO', $texto);
        $this->assertStringContainsString('450,00', $texto);
        // tpMed 02 (peso bruto) em KG
        $this->assertStringContainsString('1.250,500', $texto);
    }

    public function testInicioComMunicipioUnicoETerminoSoComUf()
    {
        $dacte = $this->dacte($this->xml());

        $this->assertSame('CANOAS - RS', $dacte->local('Ini'));
        $this->assertSame('RS', $dacte->local('Fim'));
    }

    public function testSubstituicaoMostraChaveDoCteSubstituido()
    {
        $chave = '43261112345678000195570010000000991000000990';
        $xml = str_replace(
            ['<tpCTe>5</tpCTe>', '<imp>'],
            ['<tpCTe>6</tpCTe>', '<infCteSub><chCte>' . $chave . '</chCte></infCteSub><imp>'],
            $this->xml()
        );

        $texto = $this->texto($xml);

        $this->assertStringContainsString('Subst. Simplificado', $texto);
        $this->assertStringContainsString('CHAVE DO CT-E SUBSTITUÍDO', $texto);
        $this->assertStringContainsString('4326 1112 3456 7800 0195 5700 1000 0000 9910 0000 0990', $texto);
    }

    public function testMuitasNfeContinuamNaPaginaSeguinte()
    {
        $nfes = '';
        for ($i = 1; $i <= 60; $i++) {
            $nfes .= '<infNFe><chNFe>4326129876543200019855001' . str_pad((string) $i, 9, '0', STR_PAD_LEFT)
                . '1000000000</chNFe></infNFe>';
        }
        $xml = str_replace(
            '<infNFe><chNFe>' . self::CHAVE_NFE_TRECHO_2 . '</chNFe></infNFe>',
            $nfes,
            $this->xml()
        );

        $pdf = (new Parser())->parseContent((new Dacte($xml))->render());
        $texto = $pdf->getText();

        $this->assertCount(2, $pdf->getPages());
        $this->assertStringContainsString('1/2', $texto);
        $this->assertStringContainsString('CONTINUAÇÃO', $texto);
        $this->assertStringContainsString('001/000000060', $texto);
    }

    private function xml()
    {
        return file_get_contents(__DIR__ . '/../fixtures/xml/cte_simplificado_autorizado.xml');
    }

    private function texto($xml)
    {
        $pdf = (new Dacte($xml))->render();
        $this->assertStringStartsWith('%PDF', $pdf);

        return (new Parser())->parseContent($pdf)->getText();
    }

    private function dacte($xml)
    {
        return new class ($xml) extends Dacte {
            public function local($sufixo)
            {
                return $this->localPrestacao($sufixo);
            }
        };
    }
}
