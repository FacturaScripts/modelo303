<?php
/**
 * This file is part of Modelo303 plugin for FacturaScripts
 * Copyright (C) 2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Lib\TaxExceptions;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Lib\InvoiceOperation;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\Impuesto;
use FacturaScripts\Dinamic\Model\RegularizacionImpuesto;
use FacturaScripts\Plugins\Modelo303\Lib\Modelo303;
use FacturaScripts\Test\Traits\RandomDataTrait;

/**
 * Pruebas de la casilla 120 del modelo 303: operaciones no sujetas por reglas de localización
 * (líneas al 0 % con la excepción ES_68_70 de facturas de venta sin operación especial), que no
 * deben sumarse también a la casilla 150 ni confundirse con los servicios intracomunitarios (59).
 *
 * Trabaja con diferencias antes/después de crear las facturas para no depender de los datos que
 * ya haya en la base de datos.
 *
 * @author Esteban Sánchez Martínez <esteban@factura.city>
 */
final class Modelo303NoSujetasTest extends Modelo303TestCase
{
    use RandomDataTrait;

    /**
     * En una factura con líneas no sujetas y líneas con IVA, solo las no sujetas van a la 120; las
     * demás siguen en su casilla del régimen general.
     */
    public function testFacturaMixtaSoloLlevaLasLineasNoSujetas(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo303::fromRegularizacion($reg);

        $this->createInvoice('', 0.0, [
            [300.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
            [200.0, 'IVA21', null],
        ]);

        $after = Modelo303::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('120') + 300.0, $after->casilla('120'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('150'), $after->casilla('150'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('07') + 200.0, $after->casilla('07'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('09') + 42.0, $after->casilla('09'), 0.001);
    }

    /**
     * Una prestación de servicios a un cliente de fuera de la UE (art. 69.Uno.1.º LIVA) va a la
     * casilla 120, con el descuento global de la factura, y no suma en la 150.
     */
    public function testServicioExtracomunitarioVaACasilla120(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo303::fromRegularizacion($reg);

        $invoice = $this->createInvoice('', 10.0, [
            [1000.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ]);
        $this->assertNotEmpty($invoice->idasiento);
        $this->assertEqualsWithDelta(900.0, (float)$invoice->neto, 0.001);

        $after = Modelo303::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('120') + 900.0, $after->casilla('120'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('150'), $after->casilla('150'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('59'), $after->casilla('59'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('71'), $after->casilla('71'), 0.001);
    }

    /**
     * Los servicios intracomunitarios llevan la misma excepción ES_68_70, pero van a la casilla 59,
     * no a la 120.
     */
    public function testServicioIntracomunitarioSigueEnCasilla59(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo303::fromRegularizacion($reg);

        $invoice = $this->createInvoice(InvoiceOperation::INTRA_COMMUNITY_SERVICES, 0.0, [
            [500.0, 'IVA21', null],
        ]);
        $this->assertSame(TaxExceptions::ES_TAX_EXCEPTION_68_70, $invoice->getLines()[0]->excepcioniva);

        $after = Modelo303::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('59') + 500.0, $after->casilla('59'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('120'), $after->casilla('120'), 0.001);
    }

    /**
     * Una venta exenta al 0 % sin la excepción de reglas de localización sigue en la casilla 150.
     */
    public function testVentaAlCeroSinExcepcionSigueEnCasilla150(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo303::fromRegularizacion($reg);

        $this->createInvoice('', 0.0, [
            [250.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_20],
        ]);

        $after = Modelo303::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('150') + 250.0, $after->casilla('150'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('120'), $after->casilla('120'), 0.001);
    }

    /**
     * Las bases informativas van al periodo del asiento (fecha de devengo), que es donde están sus
     * partidas de IVA, y no al de la fecha de la factura.
     */
    public function testLasBasesVanAlPeriodoDelDevengo(): void
    {
        // otro día del mismo ejercicio
        $accrual = date('z') === '0' ? date('02-01-Y') : date('01-01-Y');
        $accrualReg = $this->getRegularizacion($accrual);
        $todayReg = $this->getRegularizacion(date('d-m-Y'));
        $accrualBefore = Modelo303::fromRegularizacion($accrualReg);
        $todayBefore = Modelo303::fromRegularizacion($todayReg);

        $service = $this->createInvoice('', 0.0, [
            [1000.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ], $accrual);
        $this->assertSame($accrual, Tools::date($service->getAccountingEntry()->fecha));
        $this->createInvoice(InvoiceOperation::EXPORT, 0.0, [
            [400.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_21],
        ], $accrual);

        $accrualAfter = Modelo303::fromRegularizacion($accrualReg);
        $this->assertEqualsWithDelta($accrualBefore->casilla('120') + 1000.0, $accrualAfter->casilla('120'), 0.001);
        $this->assertEqualsWithDelta($accrualBefore->casilla('150'), $accrualAfter->casilla('150'), 0.001);
        $this->assertEqualsWithDelta($accrualBefore->casilla('60') + 400.0, $accrualAfter->casilla('60'), 0.001);

        $todayAfter = Modelo303::fromRegularizacion($todayReg);
        foreach (['60', '120', '150'] as $box) {
            $this->assertEqualsWithDelta($todayBefore->casilla($box), $todayAfter->casilla($box), 0.001);
        }
    }

    /**
     * Una factura sin asiento se avisa en el periodo de su fecha de devengo, que es el que cambiará
     * al contabilizarla.
     */
    public function testFacturaSinAsientoSeAvisaEnElPeriodoDelDevengo(): void
    {
        $accrual = date('z') === '0' ? date('02-01-Y') : date('01-01-Y');
        $invoice = $this->createInvoice('', 0.0, [[100.0, 'IVA21', null]], $accrual);
        $this->assertTrue($invoice->getAccountingEntry()->delete());

        $ids = fn(string $day): array => array_column(
            Modelo303::invoicesWithoutAccounting($this->getRegularizacion($day))['venta'],
            'idfactura'
        );
        $this->assertContains($invoice->idfactura, $ids($accrual));
        $this->assertNotContains($invoice->idfactura, $ids(date('d-m-Y')));
    }

    /**
     * Crea una factura de venta de hoy con las líneas indicadas, la calcula y la contabiliza, y
     * programa su borrado (y el de su cliente) al acabar el test.
     *
     * @param string $operacion tipo de operación de la factura ('' si no tiene).
     * @param float $dtopor1 descuento global de la factura (%).
     * @param array<int, array{0: float, 1: string, 2: ?string}> $lines precio, impuesto y excepción de IVA.
     * @param ?string $fechadevengo fecha de devengo, si no es la de la factura.
     * @return FacturaCliente
     */
    private function createInvoice(
        string $operacion,
        float $dtopor1,
        array $lines,
        ?string $fechadevengo = null
    ): FacturaCliente {
        $subject = $this->getRandomCustomer('Modelo303NoSujetasTest');
        $this->assertTrue($subject->save());

        $invoice = new FacturaCliente();
        $invoice->setSubject($subject);
        $invoice->setDate(date('d-m-Y'), $invoice->hora);
        $invoice->operacion = $operacion === '' ? null : $operacion;
        $invoice->dtopor1 = $dtopor1;
        $invoice->fechadevengo = $fechadevengo ?? $invoice->fechadevengo;
        $this->assertTrue($invoice->save());

        $this->addCleanup(static function () use ($invoice, $subject) {
            if ($invoice->exists()) {
                $invoice->delete();
            }
            if ($subject->id()) {
                $subject->delete();
            }
        });

        foreach ($lines as [$price, $codimpuesto, $excepcion]) {
            $tax = new Impuesto();
            $this->assertTrue($tax->load($codimpuesto), 'No existe el impuesto ' . $codimpuesto);

            $line = $invoice->getNewLine();
            $line->cantidad = 1;
            $line->pvpunitario = $price;
            $line->codimpuesto = $tax->codimpuesto;
            $line->iva = $tax->iva;
            $line->excepcioniva = $excepcion;
            $this->assertTrue($line->save());
        }

        $invoiceLines = $invoice->getLines();
        $this->assertTrue(Calculator::calculate($invoice, $invoiceLines, true));
        $this->assertTrue($invoice->reload());

        return $invoice;
    }

    /**
     * Regularización en memoria (sin guardar) del trimestre actual del ejercicio de la empresa por
     * defecto, o de un solo día si se indica.
     *
     * @param ?string $day día en formato d-m-Y.
     * @return RegularizacionImpuesto
     */
    private function getRegularizacion(?string $day = null): RegularizacionImpuesto
    {
        $exercise = new Ejercicio();
        $exercise->idempresa = (int)Tools::settings('default', 'idempresa');
        $this->assertTrue($exercise->loadFromDate(date('d-m-Y')));
        self::installAccountingPlan();

        $quarter = (int)ceil(date('n') / 3);
        $start = mktime(0, 0, 0, ($quarter - 1) * 3 + 1, 1, (int)date('Y'));
        $end = mktime(0, 0, 0, $quarter * 3 + 1, 0, (int)date('Y'));

        $reg = new RegularizacionImpuesto();
        $reg->idempresa = $exercise->idempresa;
        $reg->codejercicio = $exercise->codejercicio;
        $reg->fechainicio = $day ?? date('d-m-Y', $start);
        $reg->fechafin = $day ?? date('d-m-Y', $end);
        return $reg;
    }
}
