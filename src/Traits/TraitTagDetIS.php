<?php

namespace NFePHP\NFe\Traits;

use NFePHP\Common\DOMImproved;
use stdClass;
use DOMElement;
use DOMException;

/**
 * @method equilizeParameters($std, $possible)
 * @method conditionalNumberFormatting($value, $decimal = 2)
 * @property DOMImproved $dom
 * @property array $aIS
 * @property stdClass $stdIStot
 * @property bool $flagIS
 */
trait TraitTagDetIS
{
    /**
     * Grupo IS (Imposto Seletivo) UB01 pai M01 - NT 2026.013 v1.00
     *
     * Os valores ficam no subgrupo opcional gIS (UB04), criado só quando algum deles é informado.
     * Quem revende bem já tributado manda apenas a classificação (CSTIS 410 / cClassTribIS 410003).
     * @param stdClass $std
     * @return DOMElement
     * @throws DOMException
     */
    public function tagIS(stdClass $std): DOMElement
    {
        $valores = [
            'vBCIS',
            'pAlcool',
            'vTotalAlcoolFornecido',
            'pIS',
            'adRemIS',
            'uTrib',
            'qTrib',
            'pRedAliqIS',
            'pAliqEfetIS',
            'vIS',
            'CSTRegIS',
            'cClassTribRegIS',
            'pAliqEfetRegIS',
            'adRemRegIS',
            'vTribRegIS'
        ];
        $std = $this->equilizeParameters($std, array_merge(['item', 'CSTIS', 'cClassTribIS'], $valores));
        $identificador = "UB01 IS Item: $std->item -";
        //totalizador
        $this->flagIS = true;
        $this->stdIStot->vIS += (float) ($std->vIS ?? 0);
        $is = $this->dom->createElement("IS");
        $this->dom->addChild(
            $is,
            "CSTIS",
            $std->CSTIS,
            true,
            "$identificador Código de Situação Tributária do Imposto Seletivo"
        );
        $this->dom->addChild(
            $is,
            "cClassTribIS",
            (string) $std->cClassTribIS,
            true,
            "$identificador Código de Classificação Tributária do Imposto Seletivo"
        );
        foreach ($valores as $campo) {
            if (isset($std->$campo)) {
                $is->appendChild($this->buildGIS($std, $identificador));
                break;
            }
        }
        $this->aIS[$std->item] = $is;
        return $is;
    }

    /**
     * Grupo de Informações do Imposto Seletivo gIS UB04 pai UB01
     * @throws DOMException
     */
    private function buildGIS(stdClass $std, string $identificador): DOMElement
    {
        $gIS = $this->dom->createElement("gIS");
        $this->dom->addChild(
            $gIS,
            "vBCIS",
            $this->conditionalNumberFormatting($std->vBCIS),
            true,
            "$identificador Valor da Base de Cálculo do Imposto Seletivo (vBCIS)"
        );
        if (isset($std->pAlcool) || isset($std->vTotalAlcoolFornecido)) {
            $gInfAlcool = $this->dom->createElement("gInfAlcool");
            $this->dom->addChild(
                $gInfAlcool,
                "pAlcool",
                $this->conditionalNumberFormatting($std->pAlcool, 1),
                true,
                "$identificador Percentual de teor alcoólico da bebida (pAlcool)"
            );
            $this->dom->addChild(
                $gInfAlcool,
                "vTotalAlcoolFornecido",
                $this->conditionalNumberFormatting($std->vTotalAlcoolFornecido),
                false,
                "$identificador Volume total de álcool fornecido no ano anterior (vTotalAlcoolFornecido)"
            );
            $gIS->appendChild($gInfAlcool);
        }
        $this->dom->addChild(
            $gIS,
            "pIS",
            $this->conditionalNumberFormatting($std->pIS ?? 0, 4),
            true,
            "$identificador Alíquota do Imposto Seletivo (pIS)"
        );
        $this->dom->addChild(
            $gIS,
            "adRemIS",
            $this->conditionalNumberFormatting($std->adRemIS, 4),
            false,
            "$identificador Alíquota específica por unidade de medida apropriada (adRemIS)"
        );
        if (!empty($std->uTrib) && !empty($std->qTrib)) {
            $this->dom->addChild(
                $gIS,
                "uTrib",
                $std->uTrib,
                true,
                "$identificador Unidade de Medida Tributável (uTrib)"
            );
            $this->dom->addChild(
                $gIS,
                "qTrib",
                $this->conditionalNumberFormatting($std->qTrib, 4),
                true,
                "$identificador Quantidade com base no campo uTrib informado (qTrib)"
            );
        }
        if (isset($std->pRedAliqIS) || isset($std->pAliqEfetIS)) {
            $gRed = $this->dom->createElement("gRed");
            $this->dom->addChild(
                $gRed,
                "pRedAliqIS",
                $this->conditionalNumberFormatting($std->pRedAliqIS, 4),
                true,
                "$identificador Percentual da redução de alíquota (pRedAliqIS)"
            );
            $this->dom->addChild(
                $gRed,
                "pAliqEfetIS",
                $this->conditionalNumberFormatting($std->pAliqEfetIS, 4),
                true,
                "$identificador Alíquota efetiva após a redução (pAliqEfetIS)"
            );
            $gIS->appendChild($gRed);
        }
        $this->dom->addChild(
            $gIS,
            "vIS",
            $this->conditionalNumberFormatting($std->vIS),
            true,
            "$identificador Valor do Imposto Seletivo (vIS)"
        );
        if (isset($std->CSTRegIS) || isset($std->cClassTribRegIS) || isset($std->vTribRegIS)) {
            $gTribRegular = $this->dom->createElement("gTribRegular");
            $this->dom->addChild(
                $gTribRegular,
                "CSTRegIS",
                $std->CSTRegIS,
                true,
                "$identificador CST do Imposto Seletivo na tributação regular (CSTRegIS)"
            );
            $this->dom->addChild(
                $gTribRegular,
                "cClassTribRegIS",
                $std->cClassTribRegIS,
                true,
                "$identificador cClassTrib do Imposto Seletivo na tributação regular (cClassTribRegIS)"
            );
            $this->dom->addChild(
                $gTribRegular,
                "pAliqEfetRegIS",
                $this->conditionalNumberFormatting($std->pAliqEfetRegIS, 4),
                true,
                "$identificador Alíquota efetiva na tributação regular (pAliqEfetRegIS)"
            );
            $this->dom->addChild(
                $gTribRegular,
                "adRemRegIS",
                $this->conditionalNumberFormatting($std->adRemRegIS, 4),
                false,
                "$identificador Alíquota específica na tributação regular (adRemRegIS)"
            );
            $this->dom->addChild(
                $gTribRegular,
                "vTribRegIS",
                $this->conditionalNumberFormatting($std->vTribRegIS),
                true,
                "$identificador Valor do Imposto Seletivo na tributação regular (vTribRegIS)"
            );
            $gIS->appendChild($gTribRegular);
        }
        return $gIS;
    }
}
