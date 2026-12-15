<?php
/**
 * Migración 053: Facturación Real (F2), Notas de Cobro (F3), Abonos y Cartera CxC (F4).
 * - Crea `facturas` y `factura_detalles` con UNIQUE(serie, numero), exoneración, anulación, copia y base DGI.
 * - Crea `notas_cobro` y `nota_cobro_detalles` (prefacturas sin asiento contable).
 * - Crea `cxc_abonos` y extiende `cuentas_por_cobrar` con `id_factura`, `serie`, `vendedor_id`, `vendedor_nombre`, `plazo_dias`, `exonerada`, `numero_exoneracion`.
 */

if (!function_exists('ejecutarMigracion053')) {
    function ejecutarMigracion053(PDO $db): void
    {
        // 1. Tabla `facturas`
        $db->exec("
            CREATE TABLE IF NOT EXISTS `facturas` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `serie` VARCHAR(16) NOT NULL DEFAULT 'A',
                `numero` BIGINT UNSIGNED NOT NULL,
                `codigo_completo` VARCHAR(40) NOT NULL,
                `id_os` INT NULL DEFAULT NULL,
                `id_cotizacion` INT NULL DEFAULT NULL,
                `id_nota_cobro` INT NULL DEFAULT NULL,
                `id_cliente` INT NOT NULL,
                `vendedor_id` INT NULL DEFAULT NULL,
                `vendedor_nombre` VARCHAR(150) NULL DEFAULT NULL,
                `fecha_emision` DATE NOT NULL,
                `fecha_vencimiento` DATE NULL DEFAULT NULL,
                `plazo_dias` INT NOT NULL DEFAULT 0,
                `tipo_pago` ENUM('contado','credito') NOT NULL DEFAULT 'contado',
                `moneda` VARCHAR(10) NOT NULL DEFAULT 'C$',
                `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `descuento` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `iva` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `exonerada` TINYINT(1) NOT NULL DEFAULT 0,
                `numero_exoneracion` VARCHAR(100) NULL DEFAULT NULL,
                `estado` ENUM('emitida','parcial','pagada','anulada') NOT NULL DEFAULT 'emitida',
                `motivo_anulacion` TEXT NULL,
                `anulada_por` INT NULL DEFAULT NULL,
                `fecha_anulacion` DATETIME NULL DEFAULT NULL,
                `es_copia` TINYINT(1) NOT NULL DEFAULT 0,
                `veces_impresa` INT NOT NULL DEFAULT 0,
                `dgi_autorizacion` VARCHAR(120) NULL DEFAULT NULL,
                `dgi_rango` VARCHAR(120) NULL DEFAULT NULL,
                `referencia_nota_cobro` VARCHAR(60) NULL DEFAULT NULL,
                `observaciones` TEXT NULL,
                `creado_por` INT NULL DEFAULT NULL,
                `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_facturas_serie_numero` (`serie`, `numero`),
                KEY `idx_facturas_codigo` (`codigo_completo`),
                KEY `idx_facturas_os` (`id_os`),
                KEY `idx_facturas_cliente` (`id_cliente`),
                KEY `idx_facturas_nota` (`id_nota_cobro`),
                KEY `idx_facturas_estado` (`estado`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 2. Tabla `factura_detalles`
        $db->exec("
            CREATE TABLE IF NOT EXISTS `factura_detalles` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `id_factura` INT NOT NULL,
                `id_detalle_cotizacion` INT NULL DEFAULT NULL,
                `id_producto` INT NULL DEFAULT NULL,
                `codigo_servicio` VARCHAR(80) NULL DEFAULT NULL,
                `descripcion` TEXT NOT NULL,
                `unidad_medida` VARCHAR(60) NOT NULL DEFAULT 'Unidad',
                `cantidad` DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                `precio_unitario` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `orden` INT NOT NULL DEFAULT 1,
                PRIMARY KEY (`id`),
                KEY `idx_facdet_factura` (`id_factura`),
                KEY `idx_facdet_cotdet` (`id_detalle_cotizacion`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 3. Tabla `notas_cobro` (sin impacto contable)
        $db->exec("
            CREATE TABLE IF NOT EXISTS `notas_cobro` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `numero` VARCHAR(32) NOT NULL,
                `id_os` INT NULL DEFAULT NULL,
                `id_cotizacion` INT NULL DEFAULT NULL,
                `id_cliente` INT NOT NULL,
                `vendedor_id` INT NULL DEFAULT NULL,
                `vendedor_nombre` VARCHAR(150) NULL DEFAULT NULL,
                `periodo_desde` DATE NULL DEFAULT NULL,
                `periodo_hasta` DATE NULL DEFAULT NULL,
                `fecha_emision` DATE NOT NULL,
                `fecha_limite` DATE NULL DEFAULT NULL,
                `tasa_cambio` DECIMAL(10,4) NOT NULL DEFAULT 36.6243,
                `exonerada` TINYINT(1) NOT NULL DEFAULT 0,
                `numero_exoneracion` VARCHAR(100) NULL DEFAULT NULL,
                `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `iva` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `estado` ENUM('abierta','facturada','anulada') NOT NULL DEFAULT 'abierta',
                `id_factura_generada` INT NULL DEFAULT NULL,
                `motivo_anulacion` TEXT NULL,
                `observaciones` TEXT NULL,
                `creado_por` INT NULL DEFAULT NULL,
                `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_notas_cobro_numero` (`numero`),
                KEY `idx_ndc_os` (`id_os`),
                KEY `idx_ndc_cliente` (`id_cliente`),
                KEY `idx_ndc_estado` (`estado`),
                KEY `idx_ndc_factura` (`id_factura_generada`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 4. Tabla `nota_cobro_detalles`
        $db->exec("
            CREATE TABLE IF NOT EXISTS `nota_cobro_detalles` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `id_nota_cobro` INT NOT NULL,
                `id_detalle_cotizacion` INT NULL DEFAULT NULL,
                `id_hoja_campo` INT NULL DEFAULT NULL,
                `codigo_muestra` VARCHAR(80) NULL DEFAULT NULL,
                `descripcion` TEXT NOT NULL,
                `unidad_medida` VARCHAR(60) NOT NULL DEFAULT 'Unidad',
                `cantidad` DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                `precio_unitario` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                `orden` INT NOT NULL DEFAULT 1,
                PRIMARY KEY (`id`),
                KEY `idx_ndcdet_nota` (`id_nota_cobro`),
                KEY `idx_ndcdet_hojacampo` (`id_hoja_campo`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 5. Tabla `cxc_abonos`
        $db->exec("
            CREATE TABLE IF NOT EXISTS `cxc_abonos` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `id_cxc` INT NOT NULL,
                `id_factura` INT NULL DEFAULT NULL,
                `fecha_abono` DATE NOT NULL,
                `monto` DECIMAL(14,2) NOT NULL,
                `metodo_pago` VARCHAR(40) NOT NULL DEFAULT 'efectivo',
                `id_banco_cuenta` INT NULL DEFAULT NULL,
                `referencia` VARCHAR(120) NULL DEFAULT NULL,
                `notas` TEXT NULL,
                `usuario_id` INT NULL DEFAULT NULL,
                `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_abono_cxc` (`id_cxc`),
                KEY `idx_abono_factura` (`id_factura`),
                KEY `idx_abono_fecha` (`fecha_abono`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 6. Extender `cuentas_por_cobrar` con columnas para relación real a factura y cartera por vendedor
        $colsCxc = [
            'id_factura' => "ALTER TABLE `cuentas_por_cobrar` ADD COLUMN `id_factura` INT NULL DEFAULT NULL AFTER `id_cliente`",
            'serie' => "ALTER TABLE `cuentas_por_cobrar` ADD COLUMN `serie` VARCHAR(16) NULL DEFAULT NULL AFTER `factura_numero`",
            'vendedor_id' => "ALTER TABLE `cuentas_por_cobrar` ADD COLUMN `vendedor_id` INT NULL DEFAULT NULL AFTER `serie`",
            'vendedor_nombre' => "ALTER TABLE `cuentas_por_cobrar` ADD COLUMN `vendedor_nombre` VARCHAR(150) NULL DEFAULT NULL AFTER `vendedor_id`",
            'plazo_dias' => "ALTER TABLE `cuentas_por_cobrar` ADD COLUMN `plazo_dias` INT NOT NULL DEFAULT 0 AFTER `vendedor_nombre`",
            'exonerada' => "ALTER TABLE `cuentas_por_cobrar` ADD COLUMN `exonerada` TINYINT(1) NOT NULL DEFAULT 0 AFTER `plazo_dias`",
            'numero_exoneracion' => "ALTER TABLE `cuentas_por_cobrar` ADD COLUMN `numero_exoneracion` VARCHAR(100) NULL DEFAULT NULL AFTER `exonerada`",
        ];

        $stmtTab = $db->query("SHOW TABLES LIKE 'cuentas_por_cobrar'");
        if ($stmtTab && $stmtTab->fetch(PDO::FETCH_NUM)) {
            $existentes = $db->query("SHOW COLUMNS FROM `cuentas_por_cobrar`")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($colsCxc as $col => $sqlAlter) {
                if (!in_array($col, $existentes, true)) {
                    $db->exec($sqlAlter);
                }
            }
            $idx = $db->query("SHOW INDEX FROM `cuentas_por_cobrar` WHERE Key_name = 'idx_cxc_id_factura'")->fetch(PDO::FETCH_ASSOC);
            if (!$idx) {
                $db->exec("ALTER TABLE `cuentas_por_cobrar` ADD INDEX `idx_cxc_id_factura` (`id_factura`)");
            }
        }
    }
}
