<?php

declare(strict_types=1);

namespace NFePHP\NFe\Tests;

use DOMDocument;
use DOMElement;
use NFePHP\NFe\Make;
use PHPUnit\Framework\TestCase;

/**
 * Grupo IS da NT 2026.013 v1.00 (campos UB01 a UB11f; regras W31-10, W31-20 e W33-10).
 *
 * O pacote de schemas da NT 2026.013 ainda não foi publicado (conferido em 22/12/2026). Por isso só o
 * grupo de classificação do revendedor é validado contra XSD oficial (PL_010i v1.03, onde os valores do
 * IS já são opcionais). A estrutura do gIS é conferida contra a tabela de leiaute da NT.
 */
class ISNt2026013Test extends TestCase
{
    private const XSD = __DIR__ . '/fixtures/schemes/PL_010i_v1.03/IS_isolado.xsd';

    private const REVENDA = ['item' => 1, 'CSTIS' => '410', 'cClassTribIS' => '410003'];

    /** @return string[] mensagens do libxml; vazio = válido */
    private function errosXsd(DOMElement $node): array
    {
        $dom = new DOMDocument();
        $dom->loadXML($node->ownerDocument->saveXML($node));
        $anterior = libxml_use_internal_errors(true);
        $dom->schemaValidate(self::XSD);
        $erros = array_map(static function ($e) {
            return trim($e->message);
        }, libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        return $erros;
    }

    /** @return string[] */
    private function filhos(DOMElement $node): array
    {
        $nomes = [];
        foreach ($node->childNodes as $filho) {
            $nomes[] = $filho->nodeName;
        }
        return $nomes;
    }

    private function grupo(DOMElement $is, string $nome): DOMElement
    {
        $node = $is->getElementsByTagName($nome)->item(0);
        $this->assertInstanceOf(DOMElement::class, $node, "grupo {$nome} ausente");
        return $node;
    }

    public function testRevendedorSaiSoComClassificacao(): void
    {
        $make = new Make('PL_010_V1.30');
        $is = $make->tagIS((object) self::REVENDA);

        $this->assertSame(
            '<IS><CSTIS>410</CSTIS><cClassTribIS>410003</cClassTribIS></IS>',
            $is->ownerDocument->saveXML($is)
        );
        $this->assertSame([], $this->errosXsd($is));
        $this->assertSame([], $make->dom->errors, 'campo não informado não pode virar erro de preenchimento');
    }

    public function testGIsCompletoSegueAOrdemDaNt(): void
    {
        $make = new Make('PL_010_V1.30');
        $is = $make->tagIS((object) [
            'item' => 1, 'CSTIS' => '000', 'cClassTribIS' => '000001',
            'vBCIS' => 100, 'pAlcool' => 13, 'vTotalAlcoolFornecido' => 5000,
            'pIS' => 10, 'adRemIS' => 1.5, 'uTrib' => '20UN', 'qTrib' => 20,
            'pRedAliqIS' => 40, 'pAliqEfetIS' => 6, 'vIS' => 36,
            'CSTRegIS' => '000', 'cClassTribRegIS' => '000001', 'pAliqEfetRegIS' => 10,
            'adRemRegIS' => 1.5, 'vTribRegIS' => 40,
        ]);

        $this->assertSame(['CSTIS', 'cClassTribIS', 'gIS'], $this->filhos($is));
        $gIS = $this->grupo($is, 'gIS');
        $this->assertSame(
            ['vBCIS', 'gInfAlcool', 'pIS', 'adRemIS', 'uTrib', 'qTrib', 'gRed', 'vIS', 'gTribRegular'],
            $this->filhos($gIS)
        );
        $this->assertSame(['pAlcool', 'vTotalAlcoolFornecido'], $this->filhos($this->grupo($is, 'gInfAlcool')));
        $this->assertSame(['pRedAliqIS', 'pAliqEfetIS'], $this->filhos($this->grupo($is, 'gRed')));
        $this->assertSame(
            ['CSTRegIS', 'cClassTribRegIS', 'pAliqEfetRegIS', 'adRemRegIS', 'vTribRegIS'],
            $this->filhos($this->grupo($is, 'gTribRegular'))
        );
        $this->assertSame('13.0', $this->grupo($is, 'pAlcool')->nodeValue);
        $this->assertSame('6.0000', $this->grupo($is, 'pAliqEfetIS')->nodeValue);
        $this->assertSame([], $make->dom->errors);
    }

    public function testGIsMinimoNaoTrazGruposOpcionais(): void
    {
        $make = new Make('PL_010_V1.30');
        $is = $make->tagIS((object) [
            'item' => 1, 'CSTIS' => '000', 'cClassTribIS' => '000001', 'vBCIS' => 100, 'pIS' => 10, 'vIS' => 10,
        ]);

        $this->assertSame(['vBCIS', 'pIS', 'vIS'], $this->filhos($this->grupo($is, 'gIS')));
        $this->assertSame([], $make->dom->errors);
    }

    public function testValorSemBaseDeCalculoAcusaErro(): void
    {
        $make = new Make('PL_010_V1.30');
        $make->tagIS((object) (self::REVENDA + ['vIS' => 3]));

        $this->assertStringContainsString('[vBCIS]', implode("\n", $make->dom->errors));
    }

    public function testISTotComZeroEValido(): void
    {
        $make = new Make('PL_010_V1.30');
        $tot = $make->tagISTot((object) ['vIS' => 0]);

        $this->assertInstanceOf(DOMElement::class, $tot);
        $this->assertSame('<ISTot><vIS>0.00</vIS></ISTot>', $tot->ownerDocument->saveXML($tot));
        $this->assertSame([], $this->errosXsd($tot));
    }
}
