<?php

namespace NFePHP\DA\Tests;

use NFePHP\DA\NFe\Danfe;
use NFePHP\DA\NFe\DanfeRtc;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

class DanfeRtcTest extends TestCase
{
    public function testRenderDanfeRtc()
    {
        $xml = file_get_contents($this->fixture());
        $pdf = (new DanfeRtc($xml))->render();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
    }

    public function testDanfeAtualContinuaRenderizando()
    {
        $xml = file_get_contents($this->fixture());
        $pdf = (new Danfe($xml))->render();

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    /**
     * Simples Nacional: sem ICMS/IPI/IS no XML, o item mostra só IBS/CBS, com rótulo.
     */
    public function testItemSimplesMostraSoOQueExisteNoXml()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame([
            'bases' => ['IBS/CBS 10,00'],
            'aliquotas' => ['CBS 0,90% / IBS UF 0,10%', 'IBS MUN 0,00%'],
            'valores' => ['CBS 0,09 / IBS UF 0,01', 'IBS MUN 0,00'],
        ], $danfe->tributos(0));
    }

    /**
     * Com gRed a alíquota impressa é a efetiva (NT 2026.010, item 4.3).
     */
    public function testItemComReducaoMostraAliquotaEfetiva()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame(
            ['CBS 0,36% / IBS UF 0,04%', 'IBS MUN 0,00%'],
            $danfe->tributos(4)['aliquotas']
        );
    }

    /**
     * pAliqEfet é 3v2-4: a alíquota efetiva sai com até 4 casas, sem arredondar.
     */
    public function testAliquotaEfetivaComQuatroCasas()
    {
        $danfe = $this->danfe('nfe_rtc_aliquota_quatro_casas.xml');

        $this->assertSame(
            ['CBS 0,3575%', 'IBS UF 0,0423%', 'IBS MUN 0,00%'],
            $danfe->tributos(4)['aliquotas']
        );
    }

    /**
     * O par só divide a linha se couber na coluna em 6 pt: "IBS UF 0,04% / IBS MUN 0,00%" encolheria a fonte.
     */
    public function testParQueNaoCabeNaColunaVaiUmPorLinha()
    {
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $this->assertSame(
            ['ICMS 12,00% / CBS 0,36%', 'IBS UF 0,04%', 'IBS MUN 0,00%'],
            $danfe->tributos(1)['aliquotas']
        );
    }

    /**
     * O modelo da NT não tem a coluna do código, que o MOC não deixa suprimir: vai no início da descrição.
     */
    public function testCodigoDoProdutoNaDescricao()
    {
        $pdf = (new DanfeRtc(file_get_contents($this->fixture('nfe_rtc_itens.xml'))))->render();

        $this->assertStringContainsString('1564 - RTC TESTE CST000', (new Parser())->parseContent($pdf)->getText());
    }

    /**
     * A coluna CST é a do ICMS com a origem (origem 1 + CST 00 = 100), não o CST 000 do IBS/CBS.
     */
    public function testColunaCstMostraOrigemECstDoIcms()
    {
        $xml = file_get_contents($this->fixture('nfe_rtc_completa.xml'));
        $xml = str_replace('<orig>0</orig><CST>00</CST>', '<orig>1</orig><CST>00</CST>', $xml, $trocas);
        $this->assertSame(1, $trocas);

        $danfe = $this->danfeDoXml($xml);

        $this->assertSame(['100', '010', '015'], [$danfe->cst(0), $danfe->cst(1), $danfe->cst(2)]);
        $texto = (new Parser())->parseContent($danfe->render())->getText();
        $this->assertMatchesRegularExpression('/^\s*100\s*$/m', $texto);
    }

    public function testColunaCstMostraOrigemECsosnNoSimplesNacional()
    {
        $this->assertSame('0102', $this->danfe('nfe_rtc_itens.xml')->cst(0));
    }

    /**
     * Item sem grupo ICMS (serviço com ISSQN, nota de débito/crédito): resta o CST do IBS/CBS.
     */
    public function testColunaCstSemIcmsMostraCstDoIbsCbs()
    {
        $xml = file_get_contents($this->fixture('nfe_rtc_itens.xml'));
        $xml = preg_replace('#<ICMS>.*?</ICMS>#s', '', $xml);

        $this->assertSame('000', $this->danfeDoXml($xml)->cst(0));
    }

    /**
     * Imune (CST 410) não tem gIBSCBS: nada impresso e nenhuma linha reservada.
     */
    public function testItemImuneNaoOcupaLinhasDeTributo()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame(['bases' => [], 'aliquotas' => [], 'valores' => []], $danfe->tributos(2));
    }

    /**
     * Seis itens cabem numa folha: a faixa só cresce com o que o item tem.
     */
    public function testNotaDeSeisItensCabeEmUmaFolha()
    {
        $pdf = (new DanfeRtc(file_get_contents($this->fixture('nfe_rtc_itens.xml'))))->render();

        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    /**
     * Regime normal: ICMS e IPI entram nos pares do modelo (ICMS/CBS, IBS UF/IPI, IBS MUN/IS).
     */
    public function testItemRegimeNormalSegueOsParesDoModelo()
    {
        $danfe = $this->danfe('nfe_rtc_regime_normal.xml');

        $this->assertSame([
            'bases' => ['ICMS 10,00', 'IBS/CBS 10,00', 'IPI 10,00'],
            'aliquotas' => ['ICMS 20,00% / CBS 0,90%', 'IBS UF 0,10% / IPI 10,00%', 'IBS MUN 0,00%'],
            'valores' => ['ICMS 2,00 / CBS 0,09', 'IBS UF 0,01 / IPI 1,00', 'IBS MUN 0,00'],
        ], $danfe->tributos(0));
    }

    /**
     * Monofasia ad valorem (CST 620): base, alíquotas e valores vêm de gIBSCBSMono,
     * e os totais vão para o bloco IBS/CBS/IS (NT 2026.010, item 4.1).
     */
    public function testMonofasiaNoItemENoBlocoIbsCbs()
    {
        $danfe = $this->danfe('nfe_rtc_mono.xml');

        $this->assertSame([
            'bases' => ['MONO 620,00'],
            'aliquotas' => ['CBS 0,90% / IBS UF 0,10%', 'IBS MUN 0,00%'],
            'valores' => ['CBS 5,58 / IBS UF 0,62', 'IBS MUN 0,00'],
        ], $danfe->tributos(0));
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '0,62'],
            ['VALOR DA CBS MONOFÁSICA', '5,58'],
        ], $danfe->mono());
        $this->assertSame([], $danfe->icms());
    }

    /**
     * Retido anteriormente: o XML só traz o valor retido, sem base nem alíquota.
     * gMono zerado nos totais não abre a linha da monofasia.
     */
    public function testMonofasiaRetidaAnteriormente()
    {
        $danfe = $this->danfe('nfe_rtc_mono_ret.xml');

        $this->assertSame([
            'bases' => [],
            'aliquotas' => [],
            'valores' => [],
        ], $danfe->tributos(0));
        $this->assertSame([], $danfe->mono());
    }

    /**
     * Monofasia ad rem (combustíveis): base em quantidade e alíquota em R$ por unidade.
     * O par que não cabe na coluna vai um por linha, sem encolher a fonte.
     */
    public function testMonofasiaAdRem()
    {
        $danfe = $this->danfe('nfe_rtc_mono_adrem.xml');

        $this->assertSame([
            'bases' => ['MONO 1.000 L'],
            'aliquotas' => ['CBS R$ 1,0530/L', 'IBS R$ 0,1170/L'],
            'valores' => [
                'CBS 1.053,00 / IBS 117,00',
            ],
        ], $danfe->tributos(0));
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '117,00'],
            ['VALOR DA CBS MONOFÁSICA', '1.053,00'],
            ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO', '58,50'],
            ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO', '526,50'],
        ], $danfe->mono());
    }

    /**
     * Nota com todos os quadros: ICMS ST, FCP, DIFAL, IPI, IS, ISSQN, monofasia de ICMS e
     * de IBS/CBS com retenção, fatura, transporte e volumes, numa folha.
     */
    public function testNotaCompletaPreencheOsCamposCondicionados()
    {
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $this->assertSame([
            ['VALOR DO FCP', '2,40'],
            ['VALOR DO FCP RETIDO POR ST', '3,36'],
            ['VALOR DO DIFAL NA UF DE DESTINO', '42,00'],
            ['VALOR DO FCP NA UF DE DESTINO', '10,50'],
            ['BC DO ICMS MONOFÁSICO', '1.000'],
            ['VALOR DO ICMS MONOFÁSICO', '1.120,00'],
            ['BC DO ICMS MONOFÁSICO POR RETENÇÃO', '500'],
            ['VALOR DO ICMS MONOFÁSICO POR RETENÇÃO', '560,00'],
        ], $danfe->icms());
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '6,00'],
            ['VALOR DA CBS MONOFÁSICA', '54,00'],
            ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO', '3,00'],
            ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO', '27,00'],
        ], $danfe->mono());
        $this->assertSame([
            'bases' => ['ICMS 525,00', 'IBS/CBS 500,00', 'IS 500,00', 'IPI 500,00'],
            'aliquotas' => ['ICMS 12,00% / CBS 0,90%', 'IBS UF 0,10% / IPI 10,00%', 'IBS MUN 0,00% / IS 5,00%'],
            'valores' => ['ICMS 63,00 / CBS 4,50', 'IBS UF 0,50 / IPI 50,00', 'IBS MUN 0,00 / IS 25,00'],
        ], $danfe->tributos(0));
        $this->assertSame([
            'bases' => ['MONO 6.000,00'],
            'aliquotas' => ['CBS 0,90% / IBS UF 0,10%', 'IBS MUN 0,00%'],
            'valores' => ['CBS 54,00 / IBS UF 6,00', 'IBS MUN 0,00'],
        ], $danfe->tributos(2));

        $pdf = (new DanfeRtc(file_get_contents($this->fixture('nfe_rtc_completa.xml'))))->render();
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    /**
     * Paisagem (tpImp=2, leiaute alternativo da NT): os quadros não cabem com os itens na folha 1;
     * a grade vai inteira para a folha 2, sem nada desenhado por cima, e o ISSQN vem antes do transportador.
     */
    public function testPaisagemComTodosOsQuadrosLevaOsItensParaAFolhaSeguinte()
    {
        $pdf = (new DanfeRtc($this->paisagem('nfe_rtc_completa.xml')))->render();
        $folhas = (new Parser())->parseContent($pdf)->getPages();

        $this->assertCount(2, $folhas);
        $folha1 = $folhas[0]->getText();
        $this->assertStringNotContainsString('DADOS DOS PRODUTOS', $folha1);
        $this->assertLessThan(strpos($folha1, 'TRANSPORTADOR'), strpos($folha1, 'CÁLCULO DO ISSQN'));
        $this->assertStringContainsString('SERVICO DE INSTALACAO', $folhas[1]->getText());
    }

    /**
     * Paisagem: a grade da folha 1 desce até os dados adicionais (cinco dos seis itens) e não
     * reserva espaço para as formas de pagamento, que só aparecem com exibirTextoFatura.
     */
    public function testPaisagemAproveitaAFolhaUm()
    {
        $pdf = (new DanfeRtc($this->paisagem('nfe_rtc_itens.xml')))->render();
        $folhas = (new Parser())->parseContent($pdf)->getPages();

        $this->assertCount(2, $folhas);
        $this->assertStringContainsString('RTC TESTE CST515', $folhas[0]->getText());
        $this->assertStringContainsString('RTC TESTE CST830', $folhas[1]->getText());
    }

    /**
     * Mais de 7 duplicatas viram uma linha de aviso, mas a Danfe reserva 12 mm por grupo de 7:
     * a folha 1 usa a altura que sobra de fato, sem mandar o item sozinho para a folha 2.
     */
    public function testPaisagemComDuplicatasUsaAAlturaQueSobra()
    {
        $dups = '';
        for ($i = 1; $i <= 8; $i++) {
            $dups .= "<dup><nDup>00$i</nDup><dVenc>2026-12-0$i</dVenc><vDup>1.00</vDup></dup>";
        }
        $xml = str_replace(
            '<pag>',
            '<cobr><fat><nFat>1</nFat><vOrig>8.00</vOrig><vDesc>0.00</vDesc><vLiq>8.00</vLiq></fat>'
                . $dups . '</cobr><pag>',
            $this->paisagem('nfe_rtc_mono.xml')
        );
        $folhas = (new Parser())->parseContent((new DanfeRtc($xml))->render())->getPages();

        $this->assertCount(1, $folhas);
        $this->assertStringContainsString('RTC TESTE MONO01', $folhas[0]->getText());
    }

    /**
     * infAdProd longo (lista de IMEIs) quebra em linhas mantendo os 5 pt, em vez de encolher
     * a fonte até caber numa linha só.
     */
    public function testInfAdProdLongoQuebraEmLinhas()
    {
        $imeis = [];
        for ($i = 10; $i <= 23; $i++) {
            $imeis[] = '3512345000000' . $i;
        }
        $xml = preg_replace(
            '#<vItem>#',
            '<infAdProd>' . implode('; ', $imeis) . '</infAdProd><vItem>',
            file_get_contents($this->fixture('nfe_rtc_itens.xml')),
            1
        );
        $texto = (new Parser())->parseContent((new DanfeRtc($xml))->render())->getText();

        $linhas = array_values(array_filter(explode("\n", $texto), function ($linha) {
            return strpos($linha, '35123450000') !== false;
        }));
        $this->assertGreaterThan(1, count($linhas));
        $this->assertStringContainsString('351234500000010', $linhas[0]);
        $this->assertStringNotContainsString('351234500000023', $linhas[0]);
    }

    /**
     * vUnCom com até 4 casas, como o layout antigo (vUnComCasasDec); zero
     * além da 2ª casa não aparece (#196792).
     */
    public function testValorUnitarioComAteQuatroCasas()
    {
        $danfe = new class (file_get_contents($this->fixture('nfe_rtc_itens.xml'))) extends DanfeRtc {
            public function unitario($valor)
            {
                $dom = new \DOMDocument();
                $dom->loadXML("<prod><vUnCom>$valor</vUnCom></prod>");

                return $this->textoValorUnitario($dom->documentElement, 'vUnCom');
            }
        };

        $this->assertSame('5,662', $danfe->unitario('5.6620000000'));
        $this->assertSame('10,00', $danfe->unitario('10.0000000000'));
        $this->assertSame('25,50', $danfe->unitario('25.5000000000'));
        $this->assertSame('1.234,5678', $danfe->unitario('1234.5678000000'));
        $this->assertSame('0,1235', $danfe->unitario('0.1234567890'));
        $this->assertSame('', $danfe->unitario(''));
    }

    /**
     * Sem vNFTot, vUnComFinal e vProdFinal, valem vNF, vUnCom e vProd (#197116).
     */
    public function testSemValoresFinaisMantemOsCamposAtuais()
    {
        $danfe = $this->danfeDoXml($this->xmlSemVNFTot());

        $this->assertSame('430,50', $danfe->totalNota());
        $this->assertSame('430,50', $danfe->totalProdutos());
        $this->assertSame(['10,00', '10,00'], $danfe->valoresItem(0));
    }

    /**
     * NT 2026.010, item 4.11: com vNFTot no XML, o total impresso coincide com ele,
     * no quadro de totais e no canhoto, em retrato e paisagem.
     *
     * @dataProvider orientacoes
     */
    public function testTotalDaNotaUsaVNFTot($tpImp)
    {
        $xml = str_replace('<vNFTot>430.50<', '<vNFTot>1434.80<', $this->xmlItens(), $trocas);
        $this->assertSame(1, $trocas);
        $xml = preg_replace('#<tpImp>\d</tpImp>#', "<tpImp>$tpImp</tpImp>", $xml);
        $danfe = $this->danfeDoXml($xml);

        $this->assertSame('1.434,80', $danfe->totalNota());
        $this->assertSame('430,50', $danfe->totalProdutos());
        $texto = $this->textoCorrido($danfe->render());
        $this->assertSame(2, substr_count($texto, '1.434,80'));
        $this->assertStringContainsString('VALOR TOTAL: R$ 1.434,80', $texto);
    }

    public function orientacoes()
    {
        return ['retrato' => [1], 'paisagem' => [2]];
    }

    /**
     * O layout antigo continua com vNF no canhoto.
     */
    public function testDanfeAntigoMantemVNFNoCanhoto()
    {
        $xml = str_replace('<vNFTot>430.50<', '<vNFTot>1434.80<', $this->xmlItens());
        $texto = $this->textoCorrido((new Danfe($xml))->render());

        $this->assertStringContainsString('VALOR TOTAL: R$ 430,50', $texto);
        $this->assertStringNotContainsString('1.434,80', $texto);
    }

    public function testTagVaziaMantemOsCamposAtuais()
    {
        $xml = str_replace('<vNFTot>430.50<', '<vNFTot><', $this->xmlItens());
        $danfe = $this->danfeDoXml($this->comValoresFinais($xml, '', ''));

        $this->assertSame('430,50', $danfe->totalNota());
        $this->assertSame('430,50', $danfe->totalProdutos());
        $this->assertSame(['10,00', '10,00'], $danfe->valoresItem(0));
    }

    /**
     * Com vUnComFinal e vProdFinal em todos os itens, o total dos produtos é a soma dos itens impressos.
     */
    public function testItensUsamOsValoresFinais()
    {
        $danfe = $this->danfeDoXml($this->comValoresFinais($this->xmlItens(), '11.2345000000', '211.23'));

        $this->assertSame(['11,2345', '211,23'], $danfe->valoresItem(0));
        $this->assertSame('1.267,38', $danfe->totalProdutos());
        $texto = $this->textoCorrido($danfe->render());
        $this->assertSame(6, substr_count($texto, '11,2345'));
        $this->assertStringContainsString('1.267,38', $texto);
    }

    /**
     * Item com indTot=0 não compõe o total dos produtos, como no vProd de ICMSTot.
     */
    public function testItemForaDoTotalNaoEntraNaSoma()
    {
        $xml = $this->comValoresFinais($this->xmlItens(), '11.2345000000', '211.23');
        $xml = preg_replace('#<indTot>1</indTot>#', '<indTot>0</indTot>', $xml, 1);

        $this->assertSame('1.056,15', $this->danfeDoXml($xml)->totalProdutos());
    }

    /**
     * Só parte dos itens com vProdFinal: cada item imprime o que tem, mas o total não mistura as bases.
     */
    public function testValorFinalEmParteDosItensMantemOTotalDosProdutos()
    {
        $danfe = $this->danfeDoXml($this->comValoresFinais($this->xmlItens(), '11.2345000000', '211.23', 1));

        $this->assertSame(['11,2345', '211,23'], $danfe->valoresItem(0));
        $this->assertSame(['200,00', '200,00'], $danfe->valoresItem(4));
        $this->assertSame('430,50', $danfe->totalProdutos());
    }

    private function xmlItens()
    {
        return file_get_contents($this->fixture('nfe_rtc_itens.xml'));
    }

    private function xmlSemVNFTot()
    {
        return preg_replace('#<vNFTot>.*?</vNFTot>#', '', $this->xmlItens());
    }

    private function comValoresFinais($xml, $unitario, $total, $limite = -1)
    {
        $campos = "<vUnComFinal>$unitario</vUnComFinal><vProdFinal>$total</vProdFinal>";

        return preg_replace('#</prod>#', $campos . '</prod>', $xml, $limite);
    }

    private function textoCorrido($pdf)
    {
        return preg_replace('/\s+/', ' ', (new Parser())->parseContent($pdf)->getText());
    }

    private function paisagem($nome)
    {
        return preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>2</tpImp>', file_get_contents($this->fixture($nome)));
    }

    private function fixture($nome = 'nfe_rtc_minimo.xml')
    {
        return __DIR__ . '/fixtures/xml/' . $nome;
    }

    private function danfe($nome)
    {
        return $this->danfeDoXml(file_get_contents($this->fixture($nome)));
    }

    private function danfeDoXml($xml)
    {
        return new class ($xml) extends DanfeRtc {
            public function cst($i)
            {
                return $this->cstItem($this->det->item($i));
            }

            public function tributos($i)
            {
                $this->render(); // os pares de tributo são medidos na fonte do PDF
                return $this->tributosItem($this->det->item($i));
            }

            public function totalNota()
            {
                return $this->textoTotalNota();
            }

            public function totalProdutos()
            {
                return $this->textoTotalProdutos();
            }

            public function valoresItem($i)
            {
                $prod = $this->det->item($i)->getElementsByTagName('prod')->item(0);

                return [$this->textoUnitarioItem($prod), $this->textoTotalItem($prod)];
            }

            public function mono()
            {
                return $this->camposMonoOpcionais();
            }

            public function icms()
            {
                return $this->camposIcmsOpcionais();
            }
        };
    }
}
