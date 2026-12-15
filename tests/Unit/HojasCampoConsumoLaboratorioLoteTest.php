<?php

declare(strict_types=1);

namespace Tests\Unit;

use Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo;
use Cycsa\Modulos\Operaciones\Modelos\OperacionModelo;
use Cycsa\Nucleo\Conexion;
use PDO;
use PHPUnit\Framework\TestCase;

class HojasCampoConsumoLaboratorioLoteTest extends TestCase
{
    private PDO $db;
    private array $cleanupTalonarios = [];
    private array $cleanupTecnicos = [];
    private array $cleanupUsuarios = [];
    private array $cleanupMuestras = [];
    private array $cleanupHojas = [];

    protected function setUp(): void
    {
        $this->db = Conexion::obtenerInstancia();
    }

    protected function tearDown(): void
    {
        $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");
        foreach ($this->cleanupMuestras as $mid) {
            $this->db->exec("DELETE FROM especimenes WHERE muestra_id = " . (int)$mid);
            $this->db->exec("DELETE FROM recepcion_muestras WHERE id = " . (int)$mid);
        }
        foreach ($this->cleanupHojas as $hid) {
            $this->db->exec("DELETE FROM hojas_solicitud WHERE id = " . (int)$hid);
        }
        foreach ($this->cleanupTalonarios as $tid) {
            $this->db->exec("DELETE m FROM hojas_campo_movimientos m JOIN hojas_campo h ON h.id = m.id_hoja_campo WHERE h.id_talonario = " . (int)$tid);
            $this->db->exec("DELETE FROM hojas_campo WHERE id_talonario = " . (int)$tid);
            $this->db->exec("DELETE FROM hojas_campo_talonarios WHERE id = " . (int)$tid);
        }
        foreach ($this->cleanupTecnicos as $tcId) {
            $this->db->exec("DELETE FROM tecnicos WHERE id = " . (int)$tcId);
        }
        foreach ($this->cleanupUsuarios as $uid) {
            $this->db->exec("DELETE FROM usuarios WHERE id = " . (int)$uid);
        }
        $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    public function testSincronizaTecnicosRealesConRolTecnicoYSinDemos(): void
    {
        $emailUniq = 'juan.tec.' . uniqid() . '@cycsa.test';
        $stU = $this->db->prepare("INSERT INTO usuarios (id_rol, nombre, email, password, activo) VALUES (6, 'Juan Tecnico Real Test', :em, 'hash', 1)");
        $stU->execute(['em' => $emailUniq]);
        $uid = (int)$this->db->lastInsertId();
        $this->cleanupUsuarios[] = $uid;

        $opModelo = new OperacionModelo();
        $tecnicos = $opModelo->obtenerTecnicosActivos();
        $nombres = array_map(static fn(array $t): string => (string)$t['nombre'], $tecnicos);

        $this->assertContains('Juan Tecnico Real Test', $nombres, 'Debe incluir usuarios reales activos con rol Técnico/Laboratorio.');
        foreach ($nombres as $nom) {
            $this->assertStringNotContainsString('(Demo)', $nom, 'No debe incluir registros ficticios (Demo).');
        }

        // Registrar técnico creado para limpieza
        $idTec = (int)$this->db->query("SELECT id FROM tecnicos WHERE id_usuario = {$uid} LIMIT 1")->fetchColumn();
        $this->assertGreaterThan(0, $idTec);
        $this->cleanupTecnicos[] = $idTec;
    }

    public function testConsumoUnaHojaPorLoteCompletadoDe5MuestrasY1MuestraConIdempotencia(): void
    {
        // 1. Crear usuario real con rol Técnico (rol 6) y sincronizarlo en tecnicos
        $emailUniq = 'juan.lotes.' . uniqid() . '@cycsa.test';
        $this->db->prepare("INSERT INTO usuarios (id_rol, nombre, email, password, activo) VALUES (6, 'Juan Lote Test', :em, 'hash', 1)")
            ->execute(['em' => $emailUniq]);
        $uid = (int)$this->db->lastInsertId();
        $this->cleanupUsuarios[] = $uid;

        HojasCampoModelo::sincronizarTecnicosRealesDesdeUsuarios($this->db);
        $idTec = (int)$this->db->query("SELECT id FROM tecnicos WHERE id_usuario = {$uid} LIMIT 1")->fetchColumn();
        $this->assertGreaterThan(0, $idTec);
        $this->cleanupTecnicos[] = $idTec;

        // 2. Crear talonario de 50 hojas (1..50) y asignar 15 hojas (1..15) a Juan
        $modelo = new HojasCampoModelo();
        $fmt = strtoupper('TEST-LAB-' . substr(uniqid(), -4));
        $tal = $modelo->ingresarTalonario($fmt, 1, 50, null, 'Hoja Lab Test', 'Talonario 50', 1);
        $this->cleanupTalonarios[] = (int)$tal['id_talonario'];
        $this->assertSame(50, $tal['cantidad']);

        $asignadas = $modelo->asignarRangoATecnico($fmt, 1, 15, $idTec, null, null, 'Entrega a Juan', 1);
        $this->assertSame(15, $asignadas);

        // 3. Verificar saldo visible en Laboratorio para Juan
        $resumenIni = HojasCampoModelo::obtenerResumenHojasTecnico($this->db, $uid, 'Juan Lote Test');
        $this->assertSame($idTec, $resumenIni['id_tecnico']);
        $this->assertSame(15, $resumenIni['disponibles']);
        $this->assertSame(0, $resumenIni['utilizadas']);
        $this->assertSame(1, (int)$resumenIni['proxima_hoja']['numero']);

        // 4. Crear Hoja RT-FM-13 temporal con Lote 1 (5 muestras) y Lote 2 (1 muestra)
        $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");
        $this->db->exec("INSERT INTO hojas_solicitud (id_os, numero_registro, nombre_persona_toma_muestra) VALUES (0, 'TST-HC-1', 'Juan Lote Test')");
        $idHoja = (int)$this->db->lastInsertId();
        $this->cleanupHojas[] = $idHoja;

        $crearEsp = function (string $cod, string $estado) use ($idHoja): int {
            $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");
            $stM = $this->db->prepare("INSERT INTO recepcion_muestras (id_os, id_hoja, codigo_muestra, codigo_campo, fecha_recepcion, recibido_por, estado) VALUES (0, :hid, :cod1, :cod2, NOW(), 1, 'Registrado')");
            $stM->execute(['hid' => $idHoja, 'cod1' => $cod, 'cod2' => $cod]);
            $mid = (int)$this->db->lastInsertId();
            $this->cleanupMuestras[] = $mid;
            $stE = $this->db->prepare("INSERT INTO especimenes (muestra_id, codigo_lab, estado) VALUES (:mid, :cod, :est)");
            $stE->execute(['mid' => $mid, 'cod' => $cod, 'est' => $estado]);
            $eid = (int)$this->db->lastInsertId();
            $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
            return $eid;
        };
        $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");

        $lote1Esps = [
            $crearEsp('MC-T1-01', 'ensayado'),
            $crearEsp('MC-T1-02', 'ensayado'),
            $crearEsp('MC-T1-03', 'en_curado'),
            $crearEsp('MC-T1-04', 'en_curado'),
            $crearEsp('MC-T1-05', 'en_curado'),
        ];

        // Lote 1 incompleto (2/5 ensayadas) -> NO descuenta hoja todavía
        $resParcial = HojasCampoModelo::evaluarYDebitarHojaAlTerminarLote($this->db, [
            'id_hoja' => $idHoja,
            'fecha_lote' => '2026-12-22',
            'especimenes_ids_lote' => $lote1Esps,
            'usuario_id' => $uid,
            'usuario_nombre' => 'Juan Lote Test',
        ]);
        $this->assertFalse($resParcial['descontada']);
        $this->assertFalse($resParcial['lote_completo']);
        $this->assertSame(3, $resParcial['pendientes']);

        // Completar las 3 probetas restantes de Lote 1 (5/5 ensayadas) -> descuenta EXACTAMENTE 1 hoja (#1)
        $this->db->exec("UPDATE especimenes SET estado = 'ensayado' WHERE id IN (" . implode(',', $lote1Esps) . ")");
        $resLote1 = HojasCampoModelo::evaluarYDebitarHojaAlTerminarLote($this->db, [
            'id_hoja' => $idHoja,
            'fecha_lote' => '2026-12-22',
            'especimenes_ids_lote' => $lote1Esps,
            'usuario_id' => $uid,
            'usuario_nombre' => 'Juan Lote Test',
        ]);
        $this->assertTrue($resLote1['descontada']);
        $this->assertSame(1, (int)$resLote1['hoja']['numero']);
        $this->assertSame(14, $resLote1['restantes']);

        // Re-ejecutar sobre el mismo Lote 1 -> idempotente (NO descuenta doble)
        $resIdemp = HojasCampoModelo::evaluarYDebitarHojaAlTerminarLote($this->db, [
            'id_hoja' => $idHoja,
            'fecha_lote' => '2026-12-22',
            'especimenes_ids_lote' => $lote1Esps,
            'usuario_id' => $uid,
            'usuario_nombre' => 'Juan Lote Test',
        ]);
        $this->assertFalse($resIdemp['descontada']);
        $this->assertTrue($resIdemp['ya_descontada']);

        // 5. Lote 2 con 1 sola muestra -> al ensayarla descuenta 1 hoja (#2), quedando 13 disponibles
        $lote2Esp = $crearEsp('MC-T2-01', 'ensayado');
        $resLote2 = HojasCampoModelo::evaluarYDebitarHojaAlTerminarLote($this->db, [
            'id_hoja' => $idHoja,
            'fecha_lote' => '2026-12-29',
            'especimenes_ids_lote' => [$lote2Esp],
            'usuario_id' => $uid,
            'usuario_nombre' => 'Juan Lote Test',
        ]);
        $this->assertTrue($resLote2['descontada']);
        $this->assertSame(2, (int)$resLote2['hoja']['numero']);
        $this->assertSame(13, $resLote2['restantes']);

        // 6. Verificar saldo final visible en Laboratorio para Juan: 13 disponibles, 2 utilizadas, próxima #3
        $resumenFin = HojasCampoModelo::obtenerResumenHojasTecnico($this->db, $uid, 'Juan Lote Test');
        $this->assertSame(13, $resumenFin['disponibles']);
        $this->assertSame(2, $resumenFin['utilizadas']);
        $this->assertSame(3, (int)$resumenFin['proxima_hoja']['numero']);
    }
}
