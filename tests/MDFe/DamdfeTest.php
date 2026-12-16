<?php

namespace NFePHP\DA\Tests\MDFe;

use NFePHP\DA\MDFe\Damdfe;
use NFePHP\DA\Tests\Utils;
use PHPUnit\Framework\TestCase;

class DamdfeTest extends TestCase
{
    public function test_imprimir_damdfe(): void
    {
        $pathXml = TEST_FIXTURES . 'xml' . DIRECTORY_SEPARATOR . 'mdfe_modelo_nao_valido.xml';
        $pathPdf = TEST_FIXTURES . 'pdf' . DIRECTORY_SEPARATOR;
        $pdfName = 'mdfe_modelo_nao_valido.pdf';

        if (file_exists($pathPdf . $pdfName)) {
            unlink($pathPdf . $pdfName);
        }

        $xmlFile = file_get_contents($pathXml);

        $damdfe = new Damdfe($xmlFile, 'P', 'A4', '', 'F', $pathPdf);
        $pdfContent = $damdfe->render();

        if ($pdfContent) {
            file_put_contents($pathPdf . $pdfName, $pdfContent);
        }

        $this->assertFileExists($pathPdf . $pdfName);
    }

    /**
     * Os documentos da MDF-e (NF-e, CT-e e outras MDF-e) não devem aparecer quando a MDF-e foi autorizada
     */
    public function test_nao_incluir_documentos(): void
    {
        $damdfe = new Damdfe(file_get_contents(TEST_FIXTURES . 'xml/mdfe.xml'));
        $damdfe->setExibirDocumentosVinculados(false);
        $pdf = $damdfe->render();
        $this->assertFalse(Utils::pdfContemTexto($pdf, '53250509231544000139550010000568821095071500'));
    }

    /**
     * Os documentos da MDF-e (NF-e, CT-e e outras MDF-e) devem aparecer quando a MDF-e foi emitida em contingência
     */
    public function test_incluir_documentos_emitida_em_contingencia(): void
    {
        $damdfe = new Damdfe(file_get_contents(TEST_FIXTURES . 'xml/mdfe_contingencia.xml'));
        $pdf = $damdfe->render();
        $this->assertTrue(Utils::pdfContemTexto($pdf, '53250509231544000139550010000568821095071500'));
    }

    private const CHAVE_CTE_PRESTACAO_PARCIAL = '43261211111111000111570010000001011000000010';
    private const CHAVES_NFE_PRESTACAO_PARCIAL = [
        '43261222222222000122550010000000011000000011',
        '43261222222222000122550010000000021000000027',
        '43261222222222000122550010000000041000000048',
    ];
    private const CHAVE_NFE_DOCUMENTO = '43261233333333000133550010000000031000000032';

    /**
     * CT-e Simplificado com prestação parcial (NT MDF-e 2024.002) entra uma vez em cada município de
     * descarga: a chave dele vai uma vez nas chaves de acesso, e as NF-e de infNFePrestParcial, que não
     * são documentos da MDF-e, não aparecem.
     */
    public function test_prestacao_parcial_lista_o_cte_uma_vez_e_sem_as_nfe_da_prestacao(): void
    {
        $texto = Utils::textoPdf((new Damdfe(file_get_contents(TEST_FIXTURES . 'xml/mdfe_prestacao_parcial.xml')))->render());

        $this->assertSame(1, substr_count($texto, self::CHAVE_CTE_PRESTACAO_PARCIAL));
        foreach (self::CHAVES_NFE_PRESTACAO_PARCIAL as $chaveNfe) {
            $this->assertStringNotContainsString($chaveNfe, $texto);
        }
        $this->assertStringContainsString(self::CHAVE_NFE_DOCUMENTO, $texto, 'a NF-e documento da MDF-e continua listada');
    }

    /**
     * Sem prestação parcial a lista não muda: a chave repetida em dois municípios continua repetida.
     */
    public function test_sem_prestacao_parcial_a_lista_de_chaves_nao_muda(): void
    {
        $xml = file_get_contents(TEST_FIXTURES . 'xml/mdfe_prestacao_parcial.xml');
        $xml = preg_replace('#\s*<indPrestacaoParcial>1</indPrestacaoParcial>|\s*<infNFePrestParcial>.*?</infNFePrestParcial>#s', '', $xml);

        $texto = Utils::textoPdf((new Damdfe($xml))->render());

        $this->assertSame(2, substr_count($texto, self::CHAVE_CTE_PRESTACAO_PARCIAL));
        $this->assertStringContainsString(self::CHAVE_NFE_DOCUMENTO, $texto);
    }
}
