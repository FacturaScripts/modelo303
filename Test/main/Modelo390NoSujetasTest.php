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
use FacturaScripts\Dinamic\Model\AttachedFileRelation;
use FacturaScripts\Dinamic\Model\Cuenta;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\Impuesto;
use FacturaScripts\Dinamic\Model\RegularizacionImpuesto;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Plugins\Modelo303\Lib\Modelo390;
use FacturaScripts\Plugins\Modelo303\Lib\Modelo390Api;
use FacturaScripts\Test\Traits\RandomDataTrait;

/**
 * Pruebas de la casilla 110 del modelo 390: operaciones no sujetas por reglas de localización
 * (líneas al 0 % con la excepción ES_68_70 de facturas de venta sin operación especial), que van
 * a la 110 y salen de las casillas 700, 99 y 33, sin cambiar el volumen (108) ni el resultado.
 *
 * Trabaja con diferencias antes/después de crear las facturas para no depender de los datos que
 * ya haya en la base de datos.
 *
 * @author Esteban Sánchez Martínez <esteban@factura.city>
 */
final class Modelo390NoSujetasTest extends Modelo303TestCase
{
    use RandomDataTrait;

    /**
     * Una venta no sujeta por reglas de localización, con descuento global, va a la 110 con su
     * base neta, sale de las casillas 700, 99 y 33 y sigue sumando en la 108. El IVA no cambia.
     */
    public function testVentaNoSujetaVaACasilla110(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo390::fromRegularizacion($reg);

        $invoice = $this->createInvoice('', 10.0, [
            [1000.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ]);
        $this->assertNotEmpty($invoice->idasiento);
        $this->assertEqualsWithDelta(900.0, (float)$invoice->neto, 0.001);

        $after = Modelo390::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('110') + 900.0, $after->casilla('110'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('700'), $after->casilla('700'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('99'), $after->casilla('99'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('33'), $after->casilla('33'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('108') + 900.0, $after->casilla('108'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('34'), $after->casilla('34'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('47'), $after->casilla('47'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('64'), $after->casilla('64'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('65'), $after->casilla('65'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('86'), $after->casilla('86'), 0.001);

        // la API devuelve la misma casilla 110 que la pantalla
        $result = Modelo390Api::build(['codejercicio' => $reg->codejercicio]);
        $this->assertSame(200, $result['code']);
        $this->assertEqualsWithDelta($after->casilla('110'), $result['body']['casillas']['110'], 0.001);
    }

    /**
     * En una factura mixta, solo la línea no sujeta va a la 110 y sale de la 700 y la 99; la línea
     * con IVA sigue en el régimen general.
     */
    public function testFacturaMixtaSoloLlevaLasLineasNoSujetas(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo390::fromRegularizacion($reg);

        $this->createInvoice('', 0.0, [
            [300.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
            [200.0, 'IVA21', null],
        ]);

        $after = Modelo390::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('110') + 300.0, $after->casilla('110'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('700'), $after->casilla('700'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('99') + 200.0, $after->casilla('99'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('33') + 200.0, $after->casilla('33'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('108') + 500.0, $after->casilla('108'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('05') + 200.0, $after->casilla('05'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('06') + 42.0, $after->casilla('06'), 0.001);
    }

    /**
     * Las operaciones con casilla propia (103, 104 y 125) no se suman también a la 110.
     */
    public function testOperacionesConCasillaPropiaNoVanACasilla110(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo390::fromRegularizacion($reg);

        $this->createInvoice(InvoiceOperation::INTRA_COMMUNITY, 0.0, [
            [400.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ]);
        $this->createInvoice(InvoiceOperation::INTRA_COMMUNITY_SERVICES, 0.0, [
            [500.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ]);
        $this->createInvoice(InvoiceOperation::EXPORT, 0.0, [
            [600.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ]);
        $this->createInvoice(InvoiceOperation::REVERSE_CHARGE, 0.0, [
            [700.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ]);

        $after = Modelo390::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('110'), $after->casilla('110'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('103') + 900.0, $after->casilla('103'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('104') + 600.0, $after->casilla('104'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('125') + 700.0, $after->casilla('125'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('700'), $after->casilla('700'), 0.001);
    }

    /**
     * Una factura que no entra en el resumen de IVA (sin asiento) sigue sumando a la 110 como
     * información, pero no descuenta de la 700, la 99 ni la 33.
     */
    public function testFacturaFueraDelResumenNoDescuentaDeCasillas(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo390::fromRegularizacion($reg);

        $invoice = $this->createInvoice('', 0.0, [
            [250.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ], false);
        $this->assertEmpty($invoice->idasiento);

        $after = Modelo390::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('110') + 250.0, $after->casilla('110'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('700'), $after->casilla('700'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('99'), $after->casilla('99'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('33'), $after->casilla('33'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('108') + 250.0, $after->casilla('108'), 0.001);
    }

    /**
     * Si la cuenta del impuesto es IVAREX, la base sale de la 105 y no se duplica en el volumen.
     */
    public function testVentaNoSujetaConCuentaIvarexSaleDeCasilla105(): void
    {
        $reg = $this->getRegularizacion();
        $before = Modelo390::fromRegularizacion($reg);

        $account = new Cuenta();
        $account->codcuenta = '9' . random_int(10000, 99999);
        $account->codejercicio = $reg->codejercicio;
        $account->codcuentaesp = 'IVAREX';
        $account->descripcion = 'IVA repercutido exento test';
        $this->assertTrue($account->save());

        $subaccount = new Subcuenta();
        $subaccount->codcuenta = $account->codcuenta;
        $subaccount->codejercicio = $reg->codejercicio;
        $subaccount->codsubcuenta = $account->codcuenta . '.390';
        $subaccount->codcuentaesp = 'IVAREX';
        $subaccount->descripcion = 'IVA repercutido exento test';
        $this->assertTrue($subaccount->save());

        $tax = new Impuesto();
        $tax->codimpuesto = 'NS390' . random_int(10, 99);
        $tax->descripcion = 'No sujeta IVAREX test';
        $tax->iva = 0.0;
        $tax->recargo = 0.0;
        $tax->codsubcuentarep = $subaccount->codsubcuenta;
        $this->assertTrue($tax->save());

        $this->addCleanup(static function () use ($tax, $subaccount, $account) {
            if ($tax->exists()) {
                $tax->delete();
            }
            if ($subaccount->exists()) {
                $subaccount->delete();
            }
            if ($account->exists()) {
                $account->delete();
            }
        });

        $this->createInvoice('', 0.0, [
            [900.0, $tax->codimpuesto, TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ]);

        $after = Modelo390::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('110') + 900.0, $after->casilla('110'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('105'), $after->casilla('105'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('700'), $after->casilla('700'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('99'), $after->casilla('99'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('33'), $after->casilla('33'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('108') + 900.0, $after->casilla('108'), 0.001);
    }

    /**
     * Con asiento, el periodo de la 110 es el del asiento, como en el resumen de IVA.
     */
    public function testVentaNoSujetaUsaLaFechaDelAsiento(): void
    {
        $reg = $this->getRegularizacion();
        $nextReg = clone $reg;
        $nextYear = (int)date('Y') + 1;
        $nextReg->fechainicio = '01-01-' . $nextYear;
        $nextReg->fechafin = '31-12-' . $nextYear;
        $before = Modelo390::fromRegularizacion($reg);
        $nextBefore = Modelo390::fromRegularizacion($nextReg);

        $invoice = $this->createInvoice('', 0.0, [
            [250.0, 'IVA0', TaxExceptions::ES_TAX_EXCEPTION_68_70],
        ]);
        $invoice->fechadevengo = '01-01-' . $nextYear;
        $this->assertTrue($invoice->save());
        $this->assertSame('01-01-' . $nextYear, $invoice->getAccountingEntry()->fecha);

        $after = Modelo390::fromRegularizacion($reg);
        $this->assertEqualsWithDelta($before->casilla('110'), $after->casilla('110'), 0.001);
        $this->assertEqualsWithDelta($before->casilla('108'), $after->casilla('108'), 0.001);

        $nextAfter = Modelo390::fromRegularizacion($nextReg);
        $this->assertEqualsWithDelta($nextBefore->casilla('110') + 250.0, $nextAfter->casilla('110'), 0.001);
        $this->assertEqualsWithDelta($nextBefore->casilla('700'), $nextAfter->casilla('700'), 0.001);
        $this->assertEqualsWithDelta($nextBefore->casilla('99'), $nextAfter->casilla('99'), 0.001);
        $this->assertEqualsWithDelta($nextBefore->casilla('108') + 250.0, $nextAfter->casilla('108'), 0.001);
    }

    /**
     * Crea una factura de venta de hoy con las líneas indicadas, la calcula y la contabiliza si
     * procede, y programa su borrado (y el de su cliente) al acabar el test.
     *
     * @param string $operacion tipo de operación de la factura ('' si no tiene).
     * @param float $dtopor1 descuento global de la factura (%).
     * @param array<int, array{0: float, 1: string, 2: ?string}> $lines precio, impuesto y excepción de IVA.
     * @param bool $contabilizar si se contabiliza la factura.
     * @return FacturaCliente
     */
    private function createInvoice(string $operacion, float $dtopor1, array $lines, bool $contabilizar = true): FacturaCliente
    {
        new AttachedFileRelation();
        $subject = $this->getRandomCustomer('Modelo390NoSujetasTest');
        $this->assertTrue($subject->save());

        $invoice = new FacturaCliente();
        $invoice->setSubject($subject);
        $invoice->setDate(date('d-m-Y'), $invoice->hora);
        $invoice->operacion = $operacion === '' ? null : $operacion;
        $invoice->dtopor1 = $dtopor1;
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
        if (false === $contabilizar) {
            $asiento = $invoice->getAccountingEntry();
            $asiento->editable = true;
            $this->assertTrue($asiento->delete());
        }
        $this->assertTrue($invoice->reload());

        return $invoice;
    }

    /**
     * Regularización anual en memoria (sin guardar) del ejercicio de la empresa por defecto.
     *
     * @return RegularizacionImpuesto
     */
    private function getRegularizacion(): RegularizacionImpuesto
    {
        $exercise = new Ejercicio();
        $exercise->idempresa = (int)Tools::settings('default', 'idempresa');
        $this->assertTrue($exercise->loadFromDate(date('d-m-Y')));
        self::installAccountingPlan();

        $reg = new RegularizacionImpuesto();
        $reg->idempresa = $exercise->idempresa;
        $reg->codejercicio = $exercise->codejercicio;
        $reg->fechainicio = '01-01-' . date('Y');
        $reg->fechafin = '31-12-' . date('Y');
        $reg->periodo = 'Y';
        return $reg;
    }
}
