<?php

namespace NFePHP\NFe\Tests;

use DOMDocument;
use NFePHP\Common\Certificate;
use NFePHP\Common\Validator;
use NFePHP\NFe\Exception\InvalidArgumentException;
use NFePHP\NFe\Tests\Common\ToolsFake;
use stdClass;

/**
 * NT 2026.011 (Lote 1): eventos 211122, 211134, 412150, 412154 e roteamento do 110001.
 * Sem rede: SoapFake captura o request. A parte específica (detEvento) é validada contra os XSD do PL_010i v1.02.
 */
class EventosRtcNt2026011Test extends NFeTestCase
{
    private const CHAVE = '35220605730928000145550010000048661583302923';
    private const XSD = __DIR__ . '/fixtures/schemes/PL_010i_v1.02/';

    private function tools(int $tpAmb = 2): ToolsFake
    {
        $config = json_decode($this->configJson, true);
        $config['tpAmb'] = $tpAmb;
        $tools = new ToolsFake(json_encode($config), $this->certificate);
        $tools->model(55);
        $tools->setVerAplic('TestApp_1.0');
        $tools->getSoap()->setReturnValue(
            file_get_contents($this->fixturesPath . 'xml/exemplo_retorno_sucesso_envia_lote.xml')
        );
        return $tools;
    }

    /** Valida a parte específica (detEvento) do request contra o XSD do evento. */
    private function assertDetEventoValido(string $request, string $tpEvento): void
    {
        $dom = new DOMDocument();
        $dom->loadXML($request);
        $det = $dom->getElementsByTagName('detEvento')->item(0);
        $this->assertNotNull($det);
        $frag = new DOMDocument();
        $frag->appendChild($frag->importNode($det, true));
        $this->assertTrue(Validator::isValid($frag->saveXML(), self::XSD . "e{$tpEvento}_v1.00.xsd"));
    }

    private function cOrgao(string $request): string
    {
        $dom = new DOMDocument();
        $dom->loadXML($request);
        return $dom->getElementsByTagName('cOrgao')->item(0)->nodeValue;
    }

    public function test_211122_vai_ao_ambiente_nacional_e_valida_no_xsd(): void
    {
        $t = $this->tools();
        $std = (object) [
            'chNFe' => self::CHAVE,
            'tpAutor' => 1,
            'itens' => [
                (object) ['item' => 1, 'vCredCBS' => 12.3],
                (object) ['item' => 2, 'vCredCBS' => 0],
            ],
        ];
        $t->sefazApropriacaoCreditoCBSDevolucao($std);
        $req = $t->getRequest();
        $this->assertStringContainsString('<tpEvento>211122</tpEvento>', $req);
        $this->assertSame('91', $this->cOrgao($req));
        $this->assertStringContainsString('<tpAmb>2</tpAmb>', $req);
        $this->assertStringContainsString('<gCreditoCBS nItem="1"><vCredCBS>12.30</vCredCBS>', $req);
        $this->assertStringContainsString('<gCreditoCBS nItem="2"><vCredCBS>0.00</vCredCBS>', $req);
        $url = $t->getSoap()->getSendParams()['url'];
        $this->assertStringNotContainsString('svrs', strtolower($url));
        $this->assertStringContainsString('nfe.fazenda.gov.br', $url);
        $this->assertDetEventoValido($req, '211122');
    }

    public function test_xsd_do_PL_010i_realmente_reprova_detEvento_adulterado(): void
    {
        $t = $this->tools();
        $t->sefazAceiteCreditoNotaDebito((object) ['chNFe' => self::CHAVE, 'indAceitacao' => 1]);
        $adulterado = str_replace('<indAceitacao>1<', '<indAceitacao>7<', $t->getRequest());
        $this->expectException(\NFePHP\Common\Exception\ValidatorException::class);
        $this->assertDetEventoValido($adulterado, '211134');
    }

    public function test_211122_rejeita_entradas_invalidas_antes_de_enviar(): void
    {
        $base = ['chNFe' => self::CHAVE, 'tpAutor' => 2, 'itens' => [(object) ['item' => 1, 'vCredCBS' => 1]]];
        $casos = [
            'tpAutor' => ['tpAutor' => 5],
            'sem itens' => ['itens' => []],
            'item duplicado' => ['itens' => [
                (object) ['item' => 1, 'vCredCBS' => 1], (object) ['item' => 1, 'vCredCBS' => 2],
            ]],
            'nItem 991' => ['itens' => [(object) ['item' => 991, 'vCredCBS' => 1]]],
            'valor negativo' => ['itens' => [(object) ['item' => 1, 'vCredCBS' => -1]]],
            'chave NFC-e' => ['chNFe' => '35220605730928000145650010000048661583302923'],
        ];
        foreach ($casos as $nome => $override) {
            $t = $this->tools();
            try {
                $t->sefazApropriacaoCreditoCBSDevolucao((object) array_merge($base, $override));
                $this->fail("não rejeitou: $nome");
            } catch (InvalidArgumentException $e) {
                $this->assertSame([], $t->getSoap()->getSendParams(), "enviou mesmo assim: $nome");
            }
        }
    }

    public function test_211134_vai_a_svrs_e_valida_no_xsd(): void
    {
        foreach ([0, 1] as $ind) {
            $t = $this->tools();
            $t->sefazAceiteCreditoNotaDebito((object) ['chNFe' => self::CHAVE, 'indAceitacao' => $ind]);
            $req = $t->getRequest();
            $this->assertStringContainsString('<tpEvento>211134</tpEvento>', $req);
            $this->assertSame('92', $this->cOrgao($req));
            $this->assertStringContainsString('<tpAutor>2</tpAutor>', $req);
            $this->assertStringContainsString("<indAceitacao>$ind</indAceitacao>", $req);
            $this->assertDetEventoValido($req, '211134');
        }
    }

    public function test_211134_rejeita_indAceitacao_invalido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->tools()->sefazAceiteCreditoNotaDebito((object) ['chNFe' => self::CHAVE, 'indAceitacao' => 2]);
    }

    public function test_412150_e_412154_vao_a_svrs_com_tpAutor_fisco_e_validam_no_xsd(): void
    {
        $casos = [
            '412150' => 'sefazDesembaracoAreaIncentivadaApresentacao',
            '412154' => 'sefazDesembaracoAreaIncentivadaConclusao',
        ];
        foreach ($casos as $tp => $metodo) {
            foreach ([null, 'Obs & "teste" <ok>'] as $xObs) {
                $t = $this->tools();
                $std = (object) ['chNFe' => self::CHAVE];
                if ($xObs !== null) {
                    $std->xObs = $xObs;
                }
                $t->$metodo($std);
                $req = $t->getRequest();
                $this->assertStringContainsString("<tpEvento>$tp</tpEvento>", $req);
                $this->assertSame('92', $this->cOrgao($req));
                $this->assertStringContainsString('<tpAutor>5</tpAutor>', $req);
                $this->assertDetEventoValido($req, $tp);
            }
        }
    }

    public function test_110001_de_211122_vai_ao_AN_e_valida_no_xsd(): void
    {
        $t = $this->tools();
        $t->sefazCancelaEvento((object) [
            'chNFe' => self::CHAVE, 'tpEventoAut' => '211122', 'nProtEvento' => '891260000000001',
        ]);
        $req = $t->getRequest();
        $this->assertSame('91', $this->cOrgao($req));
        $this->assertStringContainsString('<tpEventoAut>211122</tpEventoAut>', $req);
        $this->assertDetEventoValido($req, '110001');
    }

    public function test_110001_dos_demais_eventos_vai_a_svrs(): void
    {
        foreach (['412150', '412154', '112120', '211124', '211130'] as $aut) {
            $t = $this->tools();
            $t->sefazCancelaEvento((object) [
                'chNFe' => self::CHAVE, 'tpEventoAut' => $aut, 'nProtEvento' => '135260000000001',
            ]);
            $req = $t->getRequest();
            $this->assertSame('92', $this->cOrgao($req), "110001 de $aut");
            $this->assertDetEventoValido($req, '110001');
        }
    }

    public function test_tabela_de_roteamento_espelha_os_vetores_NT011(): void
    {
        $r = fn(int $tp, ?int $aut = null) => ToolsFake::ufDestinoEventoRtc($tp, $aut);
        $this->assertSame('AN', $r(211122));
        $this->assertSame('AN', $r(110001, 211122));
        $this->assertSame('SVRS', $r(110001, 412150));
        $this->assertSame('SVRS', $r(110001, 211124));
        foreach ([211134, 412150, 412154, 112110, 211128, 110300] as $tp) {
            $this->assertSame('SVRS', $r($tp), (string) $tp);
        }
    }

    public function test_sefazEvento_recusa_destino_errado_sem_enviar(): void
    {
        $t = $this->tools();
        try {
            $t->sefazEvento('SVRS', self::CHAVE, 211122, 1, '');
            $this->fail('211122 em SVRS deveria falhar (rej. 1355)');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Ambiente Nacional', $e->getMessage());
        }
        foreach ([211134, 412150, 412154] as $tp) {
            try {
                $t->sefazEvento('AN', self::CHAVE, $tp, 1, '');
                $this->fail("$tp em AN deveria falhar");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('SVRS', $e->getMessage());
            }
        }
        $this->assertSame([], $t->getSoap()->getSendParams());
    }

    public function test_ambiente_producao_fica_no_xml_apenas_quando_configurado(): void
    {
        $t = $this->tools(1);
        $t->sefazAceiteCreditoNotaDebito((object) ['chNFe' => self::CHAVE, 'indAceitacao' => 1]);
        $this->assertStringContainsString('<tpAmb>1</tpAmb>', $t->getRequest());
    }
}
