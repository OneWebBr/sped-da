<?php

namespace NFePHP\DA\Tests;

use NFePHP\DA\NFe\DanfeRtc;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

class DanfeRtcReducaoTest extends TestCase
{
    public function test_sem_retencao_nao_exibe_bloco(): void
    {
        foreach (['nfe_rtc_itens.xml', 'nfe_rtc_mono.xml'] as $fixture) {
            $danfe = new DanfeRtc(file_get_contents(__DIR__ . '/fixtures/xml/' . $fixture));
            $texto = $this->texto($danfe);
            $this->assertStringNotContainsString('[Retenção:', $texto);
            $this->assertStringNotContainsString('[Retido anteriormente:', $texto);
        }
    }

    public function test_retencoes_ficam_na_descricao_com_e_sem_opcao_de_reducao(): void
    {
        foreach ([false, true] as $exibirReducao) {
            foreach ([6, 8] as $fonte) {
                $danfe = new DanfeRtc($this->xml());
                $danfe->setItemFontSize($fonte)->setExibirPercentualReducao($exibirReducao);
                $texto = $this->texto($danfe);
                $this->assertStringContainsString('[Retenção: Base 3.000,00; Alíquotas CBS 0,90%, IBS 0,10%; Valores CBS 27,00, IBS 3,00]', $texto);
                $this->assertStringNotContainsString('CBS RETEN', $texto);
                $this->assertStringNotContainsString('IBS RETEN', $texto);
            }
        }
    }

    public function test_retencoes_ad_rem_e_retidas_anteriormente_preservam_valores(): void
    {
        $xml = file_get_contents(__DIR__ . '/fixtures/xml/nfe_rtc_mono_adrem.xml');
        $texto = $this->texto(new DanfeRtc($xml));
        $this->assertStringContainsString('[Retenção: Base 500 L; Alíquotas CBS R$ 1,0530/L, IBS R$ 0,1170/L; Valores CBS 526,50, IBS 58,50]', $texto);
        $this->assertStringContainsString('[Retido anteriormente: Valores CBS 90,00, IBS 10,00]', $texto);
        $this->assertStringNotContainsString('RET ANT', $texto);
    }

    public function test_opcao_desligada_e_setter_refazem_pdf(): void
    {
        $danfe = new DanfeRtc($this->xml());
        $this->assertStringNotContainsString('[Red.', $this->texto($danfe));
        $this->assertSame($danfe, $danfe->setExibirPercentualReducao(true));
        $this->assertStringContainsString('[Red. CBS/IBS 100%]', $this->texto($danfe));
        $danfe->setExibirPercentualReducao(false);
        $this->assertStringNotContainsString('[Red.', $this->texto($danfe));
    }

    public function test_percentuais_diferentes_preservam_casas_decimais(): void
    {
        $danfe = new DanfeRtc($this->xml(['100', '60.1234', '0']));
        $danfe->setExibirPercentualReducao(true);
        $this->assertStringContainsString('[Red. CBS 100% IBS UF 60,1234% IBS MUN 0%]', $this->texto($danfe));
    }

    public function test_sem_reducao_nao_inventa_percentuais(): void
    {
        $doc = new \DOMDocument();
        $doc->loadXML($this->xml());
        foreach (iterator_to_array($doc->getElementsByTagName('gRed')) as $grupo) {
            $grupo->parentNode->removeChild($grupo);
        }
        $danfe = new DanfeRtc($doc->saveXML());
        $danfe->setExibirPercentualReducao(true);
        $this->assertStringNotContainsString('[Red.', $this->texto($danfe));
    }

    public function test_reducao_parcial_nao_resume_tributos_ausentes(): void
    {
        $doc = new \DOMDocument();
        $doc->loadXML($this->xml());
        foreach (['gIBSUF', 'gIBSMun'] as $tag) {
            foreach ($doc->getElementsByTagName($tag) as $grupo) {
                $reducao = $grupo->getElementsByTagName('gRed')->item(0);
                if ($reducao) {
                    $grupo->removeChild($reducao);
                }
            }
        }
        $danfe = new DanfeRtc($doc->saveXML());
        $danfe->setExibirPercentualReducao(true);
        $this->assertStringContainsString('[Red. CBS 100%]', $this->texto($danfe));
    }

    private function texto(DanfeRtc $danfe): string
    {
        $texto = (new Parser())->parseContent($danfe->render())->getText();

        return preg_replace('/\s+/', ' ', $texto);
    }

    public function test_varias_paginas_preservam_itens_e_reducoes_com_fontes_seis_e_oito(): void
    {
        foreach ([1, 2] as $modeloIndice) {
            foreach (['1', '2'] as $orientacao) {
                foreach ([6, 8] as $fonte) {
                    $doc = new \DOMDocument();
                    $doc->loadXML($this->xml(['100', '60.1234', '0']));
                    $doc->getElementsByTagName('tpImp')->item(0)->nodeValue = $orientacao;
                    $inf = $doc->getElementsByTagName('infNFe')->item(0);
                    $originais = iterator_to_array($doc->getElementsByTagName('det'));
                    $modelo = $originais[$modeloIndice];
                    $depois = end($originais)->nextSibling;
                    foreach ($originais as $item) {
                        $inf->removeChild($item);
                    }
                    for ($i = 1; $i <= 40; $i++) {
                        $item = $modelo->cloneNode(true);
                        $item->setAttribute('nItem', (string)$i);
                        $item->getElementsByTagName('cProd')->item(0)->nodeValue = sprintf('RED%03d', $i);
                        $info = $doc->createElementNS($item->namespaceURI, 'infAdProd', 'INFORMACAO ADICIONAL LONGA PARA TESTAR QUEBRA DE LINHAS SEM SOBREPOSICAO');
                        $item->insertBefore($info, $item->getElementsByTagName('vItem')->item(0));
                        $inf->insertBefore($item, $depois);
                    }
                    $danfe = new DanfeRtc($doc->saveXML());
                    $danfe->setItemFontSize($fonte)->setExibirPercentualReducao(true);
                    $pdf = (new Parser())->parseContent($danfe->render());
                    $this->assertGreaterThan(1, count($pdf->getPages()));
                    $texto = preg_replace('/\s+/', ' ', $pdf->getText());
                    $esperado = $modeloIndice === 1
                        ? '[Red. CBS 100% IBS UF 60,1234% IBS MUN 0%]'
                        : '[Retenção: Base 3.000,00; Alíquotas CBS 0,90%, IBS 0,10%; Valores CBS 27,00, IBS 3,00]';
                    $this->assertSame(40, substr_count($texto, $esperado));
                    preg_match_all('/RED(\d{3})\s*-/', $texto, $itens);
                    $this->assertSame(array_map(static function ($i) {
                        return sprintf('%03d', $i);
                    }, range(1, 40)), $itens[1]);
                    $itensMedidos = 0;
                    foreach ($pdf->getPages() as $i => $pagina) {
                        $this->assertStringContainsString('Folha ' . ($i + 1) . '/' . count($pdf->getPages()), $pagina->getText());
                        // Coordenadas públicas do PDF: nenhuma linha de texto pode passar da base do item.
                        $conteudo = $pagina->get('Contents')->getContent();
                        preg_match_all('/(\d+\.\d+) (\d+\.\d+) m \1 (\d+\.\d+) l S\n((?:BT [^\n]*\n)+)/', $conteudo, $blocos, PREG_SET_ORDER);
                        $itensMedidos += count($blocos);
                        foreach ($blocos as $bloco) {
                            preg_match_all('/BT [\d.]+ ([\d.]+) Td /', $bloco[4], $linhas);
                            foreach ($linhas[1] as $y) {
                                $this->assertGreaterThan((float)$bloco[3], (float)$y, 'Texto ultrapassou a base do item.');
                            }
                        }
                    }
                    $this->assertSame(40, $itensMedidos);
                }
            }
        }
    }

    private function xml(array $percentuais = ['100', '100.00', '100.0000']): string
    {
        $doc = new \DOMDocument();
        $doc->load(__DIR__ . '/fixtures/xml/nfe_rtc_completa.xml');
        foreach (['gCBS', 'gIBSUF', 'gIBSMun'] as $i => $tag) {
            foreach ($doc->getElementsByTagName($tag) as $grupo) {
                $reducao = $grupo->getElementsByTagName('pRedAliq')->item(0);
                if ($reducao) {
                    $reducao->nodeValue = $percentuais[$i];
                }
            }
        }

        return $doc->saveXML();
    }
}
