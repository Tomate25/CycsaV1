<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <title><?= $titulo ?? 'Cycsa ERP' ?></title>
    <script>
    (function () {
        var meta = document.querySelector('meta[name="csrf-token"]');
        var token = meta ? meta.getAttribute('content') : '';
        if (!token) return;
        window.CYCSA_CSRF_TOKEN = token;

        function asegurarTokenEnFormulario(form) {
            if (!form || !form.tagName || form.tagName.toLowerCase() !== 'form') return;
            var method = (form.getAttribute('method') || 'GET').toUpperCase();
            if (method !== 'POST') return;
            var existente = form.querySelector('input[name="csrf_token"]');
            if (existente) {
                if (!existente.value) existente.value = token;
                return;
            }
            var inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'csrf_token';
            inp.value = token;
            form.appendChild(inp);
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('form').forEach(asegurarTokenEnFormulario);
        });
        document.addEventListener('submit', function (e) {
            asegurarTokenEnFormulario(e.target);
        }, true);

        if (typeof window.fetch === 'function') {
            var origFetch = window.fetch;
            window.fetch = function (input, init) {
                init = init ? Object.assign({}, init) : {};
                var method = (init.method || (input && input.method) || 'GET').toUpperCase();
                if (method === 'POST' || method === 'PUT' || method === 'DELETE' || method === 'PATCH') {
                    var urlStr = typeof input === 'string' ? input : (input && input.url ? input.url : '');
                    var esMismoOrigen = !urlStr || urlStr.startsWith('/') || urlStr.startsWith(window.location.origin);
                    if (esMismoOrigen) {
                        var headers = new Headers(init.headers || (input && input.headers) || {});
                        if (!headers.has('X-CSRF-TOKEN')) {
                            headers.set('X-CSRF-TOKEN', token);
                        }
                        init.headers = headers;
                        if (init.body instanceof FormData && !init.body.has('csrf_token')) {
                            init.body.append('csrf_token', token);
                        }
                    }
                }
                return origFetch.call(this, input, init);
            };
        }

        if (typeof window.XMLHttpRequest === 'function') {
            var origOpen = XMLHttpRequest.prototype.open;
            var origSend = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) {
                this.__cycsaMethod = String(method || 'GET').toUpperCase();
                this.__cycsaUrl = String(url || '');
                return origOpen.apply(this, arguments);
            };
            XMLHttpRequest.prototype.send = function (body) {
                var m = this.__cycsaMethod || 'GET';
                if (m === 'POST' || m === 'PUT' || m === 'DELETE' || m === 'PATCH') {
                    var u = this.__cycsaUrl || '';
                    if (!u || u.startsWith('/') || u.startsWith(window.location.origin)) {
                        try { this.setRequestHeader('X-CSRF-TOKEN', token); } catch (e) {}
                    }
                }
                return origSend.apply(this, arguments);
            };
        }
    })();
    </script>
    
    <link rel="shortcut icon" href="/Cycsa/publico/img/logo.png" type="image/png">
    
    <!-- Google Fonts: Inter & Outfit -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- FontAwesome para íconos -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Bootstrap 5.3.3 CSS (Estandarización UI para todos los módulos) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Estilos de Pantalla Completa para Hoja RT-FM-13 (CYCSA-RT-FM-13) -->
    <link rel="stylesheet" href="/Cycsa/publico/css/rtfm13_fullscreen.css">

    <!-- SweetAlert2 para modales y decisiones interactivas -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <style>
        :root {
            /* Variables de diseño premium y corporativo */
            --cycsa-azul: #103487;
            --cycsa-azul-hover: #1e40af;
            --sidebar-bg: #0f172a; /* Slate 900 */
            --sidebar-hover: rgba(255, 255, 255, 0.04);
            --sidebar-active: rgba(255, 255, 255, 0.07);
            --cycsa-rojo: #ef4444;
            --cycsa-amarillo: #f59e0b;
            --fondo-app: #f8fafc; /* Slate 50 */
            --texto-principal: #1e293b; /* Slate 800 */
            --texto-sidebar: #94a3b8; /* Slate 400 */
            --border-light: #e2e8f0; /* Slate 200 */
        }

        * { 
            box-sizing: border-box; 
            margin: 0; 
            padding: 0; 
        }

        /* TAREA-056: Desactivar flechas / spinners en inputs numéricos */
        input[type=number]::-webkit-outer-spin-button,
        input[type=number]::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        input[type=number] {
            -moz-appearance: textfield;
            appearance: textfield;
        }

        body { 
            font-family: 'Inter', sans-serif; 
            background: var(--fondo-app); 
            display: flex; 
            height: 100vh; 
            overflow: hidden; 
            color: var(--texto-principal);
        }

        /* Normalización y compatibilidad de Bootstrap 5 con el diseño CYCSA */
        a {
            text-decoration: none;
        }
        a:hover {
            text-decoration: none;
        }
        .content-wrapper > .container-fluid {
            padding-left: 0;
            padding-right: 0;
        }
        
        /* BARRA LATERAL (SIDEBAR) */
        .sidebar { 
            width: 260px; 
            background: var(--sidebar-bg); 
            display: flex; 
            flex-direction: column; 
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
            z-index: 10;
            overflow-x: hidden;
            border-right: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .sidebar.oculto-panel {
            display: none !important;
        }
        
        /* Sidebar Colapsado */
        .sidebar.colapsado { width: 70px; }
        .sidebar.colapsado .menu-texto, 
        .sidebar.colapsado .menu-categoria,
        .sidebar.colapsado .logo-texto { display: none; }
        .sidebar.colapsado .sidebar-menu li a { justify-content: center; padding: 14px 0; }
        .sidebar.colapsado .sidebar-menu li a i { margin-right: 0; font-size: 18px; }
        .sidebar.colapsado .logo-img { margin-right: 0; max-height: 32px; }

        /* Cabecera del Sidebar */
        .sidebar-header { 
            height: 70px; 
            display: flex; 
            align-items: center; 
            padding: 0 20px;
            background: rgba(0,0,0,0.15);
            color: white;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }
        .sidebar-header .logo-img { max-height: 38px; margin-right: 12px; object-fit: contain; }
        .sidebar.colapsado .sidebar-header { padding: 0; justify-content: center; }
        
        .logo-texto { 
            font-family: 'Outfit', sans-serif;
            font-size: 20px; 
            font-weight: 800; 
            letter-spacing: 0.5px;
            color: white;
        }

        /* Menú y Categorías */
        .sidebar-menu { list-style: none; padding: 20px 0; flex: 1; overflow-y: auto; }
        
        .menu-categoria {
            font-size: 10px;
            text-transform: uppercase;
            color: #64748b;
            padding: 18px 20px 6px 20px;
            letter-spacing: 1.5px;
            font-weight: 700;
        }

        .sidebar-menu li a { 
            display: flex; 
            align-items: center;
            padding: 11px 20px; 
            color: var(--texto-sidebar); 
            text-decoration: none; 
            font-weight: 500;
            font-size: 14px;
            border-left: 4px solid transparent;
            transition: all 0.2s ease;
            white-space: nowrap; 
        }
        
        .sidebar-menu li a i { width: 28px; font-size: 15px; text-align: center; margin-right: 10px; opacity: 0.8; }
        .sidebar-menu li a:hover { background: var(--sidebar-hover); color: white; }
        
        .sidebar-menu li a.activo { 
            background: var(--sidebar-active); 
            color: white; 
            border-left: 4px solid #38bdf8; /* Azul claro brillante premium */
            font-weight: 600;
        }
        .sidebar-menu li a.activo i { opacity: 1; color: #38bdf8; }

        /* ÁREA PRINCIPAL */
        .main-content { flex: 1; display: flex; flex-direction: column; overflow: hidden; }
        
        .topbar { 
            background: white; 
            height: 70px;
            padding: 0 25px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            border-bottom: 1px solid var(--border-light);
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }

        .toggle-btn {
            background: none;
            border: none;
            font-size: 18px;
            color: #64748b;
            cursor: pointer;
            padding: 10px;
            border-radius: 6px;
            transition: background 0.2s, color 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .toggle-btn:hover { background: #f1f5f9; color: var(--cycsa-azul); }

        .user-info { display: flex; align-items: center; gap: 20px; }
        
        .user-profile-badge {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .user-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--cycsa-azul) 0%, #1e40af 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 14px;
            font-family: 'Outfit', sans-serif;
            box-shadow: 0 2px 8px rgba(16, 52, 135, 0.2);
            border: 2px solid white;
        }

        .user-role { 
            font-size: 11px; 
            background: #f1f5f9; 
            color: #475569; 
            padding: 3px 8px; 
            border-radius: 4px; 
            font-weight: 600; 
            display: inline-block;
            margin-top: 2px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-salir { 
            color: #64748b; 
            font-size: 18px; 
            transition: color 0.2s, transform 0.2s; 
            padding: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-salir:hover { 
            color: var(--cycsa-rojo); 
            transform: scale(1.05);
        }

        .content-wrapper { 
            padding: 20px 24px; 
            overflow-y: auto; 
            flex: 1; 
            background: #f8fafc;
            width: 100%;
            max-width: 100%;
        }

        /* Adaptación global 100% ancho de pantalla para contenedores de módulos */
        .content-wrapper > .container,
        .content-wrapper > .container-fluid,
        .os-modulo-container,
        .cy-op-wrap,
        .cy-ver-wrap,
        .qc-page,
        .qc-detail-page,
        .plantillas-wrap,
        .rep-hub-wrap,
        .rep-view-wrap,
        .ventas-wrap,
        .os-bitacora-wrap {
            width: 100% !important;
            max-width: 100% !important;
            margin-left: 0 !important;
            margin-right: 0 !important;
        }

        /* Clases auxiliares para flexbox responsivo */
        .header-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }
        .actions-flex {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        /* ==========================================================================
           RESPONSIVIDAD Y ADAPTACIÓN A DISPOSITIVOS MÓVILES (TELÉFONOS Y TABLETS)
           ======================================================================        /* ==========================================================================
           SISTEMA DE RESPONSIVIDAD PREMIUM - MULTIPLES BREAKPOINTS (MÓVILES, TABLETS, LAPTOPS)
           ========================================================================== */
        
        /* 📱 1. TELÉFONOS MÓVILES (max-width: 576px) */
        @media (max-width: 576px) {
            .content-wrapper {
                padding: 10px !important;
                padding-bottom: 80px !important;
            }
            /* Ocultar nombre de usuario para ahorrar espacio en la barra superior */
            .user-profile-badge div:last-child {
                display: none !important;
            }
            .user-info {
                gap: 12px !important;
            }
            /* Ajustar tamaño de cabecera/logotipo de la barra superior */
            .topbar a img {
                max-height: 30px !important;
            }
            .topbar a span[style*="font-size: 20px"] {
                font-size: 16px !important;
            }
            .topbar a span[style*="font-size: 12.5px"] {
                font-size: 10px !important;
                padding: 3px 8px !important;
                margin-left: 6px !important;
            }
            /* Formularios colapsados al 100% */
            .form-control, input, select, textarea, button {
                width: 100% !important;
                box-sizing: border-box !important;
            }
            /* Botones de acción principales */
            .actions-flex, .actions-flex form {
                flex-direction: column !important;
                width: 100% !important;
            }
            .btn-action, button, .actions-flex a {
                justify-content: center !important;
                text-align: center !important;
                width: 100% !important;
            }
        }

        /* 📱 2. TABLETAS Y MÓVILES EN GENERAL (max-width: 992px) */
        @media (max-width: 992px) {
            /* 1. COMPORTAMIENTO DE SIDEBAR COMO CAJÓN DESLIZABLE (DRAWER) */
            .sidebar {
                position: fixed;
                left: -260px;
                height: 100%;
                width: 260px;
                z-index: 1000;
                box-shadow: 10px 0 30px rgba(0,0,0,0.2);
                transition: left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
            .sidebar.mostrar-movil {
                left: 0;
            }
            
            /* 2. REORDENAMIENTO DE REJILLAS Y COLUMNAS */
            .info-grid, .grid-form, .form-row, .row, .grid-2 {
                grid-template-columns: 1fr !important;
                display: flex !important;
                flex-direction: column !important;
                gap: 15px !important;
            }
            
            /* Grid de 3 columnas pasa a auto-fit en tabletas */
            .grid-3 {
                display: grid !important;
                grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)) !important;
                gap: 15px !important;
            }
            
            .kpi-container {
                grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)) !important;
                gap: 15px !important;
            }
            
            .content-wrapper {
                padding: 20px;
                padding-bottom: 80px; /* Espacio extra para evitar problemas de scroll en móviles */
            }
            
            .topbar {
                padding: 0 15px !important;
            }
            
            /* 3. ADAPTACIÓN DE FILTROS Y ENCABEZADOS */
            .catalogo-header, .doc-header, .header-flex {
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 15px !important;
                text-align: left !important;
            }
            
            .filtro-barra, .actions-flex {
                max-width: 100% !important;
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 10px !important;
                width: 100% !important;
            }
            
            .filtro-barra .search-input-wrapper, .actions-flex form {
                width: 100% !important;
                display: flex !important;
            }
            
            .actions-flex form input {
                flex: 1 !important;
                width: auto !important;
            }
            
            .filtro-barra .cat-select {
                width: 100% !important;
            }
            
            .filtro-barra .btn-premium-azul, .actions-flex a {
                width: 100% !important;
                margin-left: 0 !important;
                justify-content: center !important;
                text-align: center !important;
            }

            .pildoras-container {
                padding-bottom: 8px !important;
                margin-bottom: 15px !important;
            }

            .modal-premium-content {
                width: 95% !important;
                padding: 20px !important;
                margin: 20px auto !important;
            }

            .modal-search-wrapper {
                flex-direction: column !important;
                gap: 10px !important;
            }

            .modal-search-wrapper .form-control {
                max-width: 100% !important;
            }

            /* Scroll para pestañas de módulos y contabilidad */
            .tabs-container {
                overflow-x: auto !important;
                white-space: nowrap !important;
                display: flex !important;
                flex-direction: row !important;
                gap: 8px !important;
                padding-bottom: 8px !important;
                border-bottom: 1px solid #e2e8f0 !important;
                -webkit-overflow-scrolling: touch;
            }
            .tab-link {
                flex-shrink: 0 !important;
                display: inline-flex !important;
            }
            
            /* 4. PROTECCIÓN DE TABLAS CONTRA DESBORDAMIENTOS (SCROLL HORIZONTAL) */
            .seccion-form, .tabla-container, .table-responsive, .modal-tabla-container, div[style*="overflow-x: auto"] {
                overflow-x: auto !important;
                -webkit-overflow-scrolling: touch;
                width: 100%;
                margin-bottom: 20px;
                border: 1px solid #e2e8f0;
                border-radius: 8px;
            }
            
            .tabla-detalles, .tabla-premium, .tabla-visual, .modal-tabla, .tabla-cycsa {
                min-width: 850px !important; /* Forzar ancho mínimo interno para legibilidad de columnas */
            }

            /* 5. DISEÑO DE TOTALES */
            div[style*="display: flex; justify-content: flex-end;"] {
                justify-content: center !important;
            }
            div[style*="width: 300px;"] {
                width: 100% !important;
            }
        }

        /* 💻 3. PORTÁTILES Y LAPTOPS (min-width: 993px) and (max-width: 1366px) */
        @media (min-width: 993px) and (max-width: 1366px) {
            .content-wrapper {
                padding: 24px;
            }
            .grid-3 {
                grid-template-columns: repeat(3, 1fr) !important;
                gap: 15px !important;
            }
            .kpi-container {
                grid-template-columns: repeat(4, 1fr) !important;
                gap: 15px !important;
            }
        }

        /* Sección 7 Guía Visual Sobria CYCSA: Tipografía mínima legible >= 13px y encabezados sobrios */
        .modal-header-sobrio {
            background: #ffffff !important;
            color: #0f172a !important;
            border-bottom: 1px solid #e2e8f0 !important;
        }
        .badge-etapa-sobria {
            font-size: 12.5px;
            font-weight: 600;
            padding: 3px 10px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
    </style>
</head>
<body>

    <?php 
    $rutaActual = $_SERVER['REQUEST_URI'] ?? ''; 
    $esVistaGeneral = true; // Desactivar la barra lateral (sidebar) de forma global en todo el sistema
    ?>

    <aside class="sidebar <?= $esVistaGeneral ? 'oculto-panel' : '' ?>" id="sidebar">
        <div class="sidebar-header">
            <img src="/Cycsa/publico/img/logo.png" alt="Logo Cycsa" class="logo-img">
            <span class="logo-texto">CYCSA</span>
        </div>
        
        <ul class="sidebar-menu">
            <li class="menu-categoria">Principal</li>
            <li>
                <a href="/Cycsa/publico/panel" class="<?= strpos($rutaActual, '/panel') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-cubes"></i>
                    <span class="menu-texto">Cajón de Aplicaciones</span>
                </a>
            </li>
            
            <li class="menu-categoria">Módulos</li>
            <?php if (tienePermiso('cotizaciones', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/cotizaciones" class="<?= strpos($rutaActual, '/cotizaciones') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span class="menu-texto">Cotizaciones</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('ordenes_servicio', 'ver') || tienePermiso('recepcion', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/ordenes-servicio" class="<?= strpos($rutaActual, '/ordenes-servicio') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-file-contract"></i>
                    <span class="menu-texto">Órdenes de Servicio</span>
                </a>
            </li>
            <li>
                <a href="/Cycsa/publico/remisiones" class="<?= strpos($rutaActual, '/remisiones') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-file-export"></i>
                    <span class="menu-texto">Remisiones / PT-13</span>
                </a>
            </li>
            <?php endif; ?>
            <?php /* Captura Técnica deshabilitada temporalmente: consolidada directamente dentro del módulo Laboratorio */ ?>
            <?php if (tienePermiso('operaciones', 'ver') && !(function_exists('esTecnicoCiegoISO17025') && esTecnicoCiegoISO17025())): ?>
            <li>
                <a href="/Cycsa/publico/operaciones" class="<?= strpos($rutaActual, '/operaciones') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-gears"></i>
                    <span class="menu-texto">Operaciones</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('laboratorio', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/laboratorio" class="<?= strpos($rutaActual, '/laboratorio') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-flask-vial"></i>
                    <span class="menu-texto">Laboratorio</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('control_calidad', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/control-calidad" class="<?= (strpos($rutaActual, '/control-calidad') !== false || strpos($rutaActual, '/equipos-calibracion') !== false) ? 'activo' : '' ?>">
                    <i class="fa-solid fa-code-compare"></i>
                    <span class="menu-texto">Control de Calidad</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('ventas', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/ventas" class="<?= ($rutaActual === '/ventas' || strpos($rutaActual, '/ventas/imprimir') !== false) ? 'activo' : '' ?>">
                    <i class="fa-solid fa-cash-register"></i>
                    <span class="menu-texto">Ventas y Facturación</span>
                </a>
            </li>
            <li>
                <a href="/Cycsa/publico/ventas/notas-cobro" class="<?= strpos($rutaActual, '/ventas/notas-cobro') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-file-invoice"></i>
                    <span class="menu-texto">Notas de Cobro</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('equipos_bodegas', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/equipos-bodegas" class="<?= strpos($rutaActual, '/equipos-bodegas') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-warehouse"></i>
                    <span class="menu-texto">Bodegas y Traslados</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('hojas_campo', 'ver') || tienePermiso('operaciones', 'ver') || tienePermiso('recepcion', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/hojas-campo" class="<?= strpos($rutaActual, '/hojas-campo') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-clipboard-list"></i>
                    <span class="menu-texto">Hojas de Campo</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('compras', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/compras/proveedores" class="<?= strpos($rutaActual, '/compras') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-cart-shopping"></i>
                    <span class="menu-texto">Compras y Proveedores</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('inventario', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/inventario" class="<?= strpos($rutaActual, '/inventario') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    <span class="menu-texto">Inventario y Kárdex</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('contabilidad', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/contabilidad/cuentas" class="<?= (strpos($rutaActual, '/contabilidad') !== false && strpos($rutaActual, '/contabilidad/cartera') === false) ? 'activo' : '' ?>">
                    <i class="fa-solid fa-calculator"></i>
                    <span class="menu-texto">Contabilidad</span>
                </a>
            </li>
            <li>
                <a href="/Cycsa/publico/contabilidad/cartera" class="<?= strpos($rutaActual, '/contabilidad/cartera') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-briefcase"></i>
                    <span class="menu-texto">Informe de Cartera (C$)</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('nomina', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/nomina" class="<?= strpos($rutaActual, '/nomina') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span class="menu-texto">Nómina y RRHH</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('prestamos', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/prestamos" class="<?= strpos($rutaActual, '/prestamos') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-building-columns"></i>
                    <span class="menu-texto">Préstamos Bancarios</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('activos_fijos', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/activos-fijos" class="<?= strpos($rutaActual, '/activos-fijos') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    <span class="menu-texto">Activos Fijos</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('proyectos', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/proyectos" class="<?= strpos($rutaActual, '/proyectos') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-helmet-safety"></i>
                    <span class="menu-texto">Proyectos y Obras</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('reportes', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/reportes" class="<?= strpos($rutaActual, '/reportes') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-chart-pie"></i>
                    <span class="menu-texto">Centro de Reportes</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('productos', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/productos" class="<?= strpos($rutaActual, '/productos') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-flask-vial"></i>
                    <span class="menu-texto">Productos / Ensayos</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (tienePermiso('clientes', 'ver')): ?>
            <li>
                <a href="/Cycsa/publico/clientes" class="<?= strpos($rutaActual, '/clientes') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-address-book"></i>
                    <span class="menu-texto">Clientes</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (($_SESSION['usuario_rol'] ?? 0) == 1): ?>
            <li>
                <a href="/Cycsa/publico/usuarios" class="<?= strpos($rutaActual, '/usuarios') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-users"></i>
                    <span class="menu-texto">Gestión de Usuarios</span>
                </a>
            </li>
            <?php endif; ?>
            

            <?php if (tienePermiso('plantillas', 'ver')): ?>
            <li class="menu-categoria">Plantillas & Calidad</li>
            <li>
                <a href="/Cycsa/publico/configuracion/plantillas-ensayos" class="<?= strpos($rutaActual, '/configuracion/plantillas-ensayos') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-file-pdf"></i>
                    <span class="menu-texto">Formatos e Informes PDF</span>
                </a>
            </li>
            <li>
                <a href="/Cycsa/publico/plantillas" class="<?= (strpos($rutaActual, '/plantillas') !== false && strpos($rutaActual, '/configuracion/plantillas-ensayos') === false) ? 'activo' : '' ?>">
                    <i class="fa-solid fa-shapes"></i>
                    <span class="menu-texto">Plantillas ISO 17025</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (($_SESSION['usuario_rol'] ?? 0) == 1): ?>
            <li class="menu-categoria">Ajustes</li>
            <li>
                <a href="/Cycsa/publico/configuracion" class="<?= strpos($rutaActual, '/configuracion') !== false ? 'activo' : '' ?>">
                    <i class="fa-solid fa-gears"></i>
                    <span class="menu-texto">Condiciones Comerciales</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </aside>

    <main class="main-content">
        <header class="topbar">
            <?php if (!$esVistaGeneral): ?>
            <button class="toggle-btn" id="btn-toggle">
                <i class="fa-solid fa-bars"></i>
            </button>
            <?php else: ?>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <a href="/Cycsa/publico/panel" style="display: flex; align-items: center; gap: 12px; text-decoration: none; transition: transform 0.2s;" onmouseover="this.style.transform='scale(1.015)'" onmouseout="this.style.transform='scale(1)'" title="Regresar al Cajón de Aplicaciones">
                    <img src="/Cycsa/publico/img/logo.png" alt="Logo Cycsa" style="max-height: 38px; object-fit: contain;">
                    <span style="font-family: 'Outfit', sans-serif; font-size: 20px; font-weight: 800; color: var(--cycsa-azul); letter-spacing: 0.5px;">CYCSA ERP</span>
                    <span style="color: #475569; font-size: 12.5px; margin-left: 10px; padding: 5px 12px; border-radius: 20px; background: #e2e8f0; display: flex; align-items: center; gap: 6px; font-weight: 600; font-family: 'Inter', sans-serif; border: 1px solid rgba(203,213,225,0.5);">
                        <i class="fa-solid fa-cubes"></i> Módulos
                    </span>
                </a>
            </div>
            <?php endif; ?>
            
            <div class="user-info">
                <div class="user-profile-badge">
                    <!-- Avatar con la inicial del usuario -->
                    <div class="user-avatar">
                        <?= strtoupper(substr($_SESSION['usuario_nombre'] ?? 'U', 0, 1)) ?>
                    </div>
                    <div style="text-align: left;">
                        <div style="font-weight: 600; font-size: 13.5px; color: #1e293b; line-height: 1.2;">
                            <?= htmlspecialchars($_SESSION['usuario_nombre'] ?? 'Usuario', ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <span class="user-role">
                            <?= ($_SESSION['usuario_rol'] ?? 0) == 1 ? 'Administrador' : 'Vendedor' ?>
                        </span>
                    </div>
                </div>
                
                <div style="height: 24px; width: 1px; background: var(--border-light);"></div>
                
                <a href="/Cycsa/publico/logout" class="btn-salir" title="Cerrar Sesión">
                    <i class="fa-solid fa-right-from-bracket"></i>
                </a>
            </div>
        </header>

        <div class="content-wrapper">
            <?= $contenido ?> 
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const btnToggle = document.getElementById('btn-toggle');
            const sidebar = document.getElementById('sidebar');

            if (btnToggle && sidebar) {
                btnToggle.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (window.innerWidth <= 768) {
                        sidebar.classList.toggle('mostrar-movil');
                    } else {
                        sidebar.classList.toggle('colapsado');
                    }
                });
            }

            // Cerrar el menú deslizante si se da clic fuera de él en dispositivos móviles
            document.addEventListener('click', (e) => {
                if (window.innerWidth <= 768 && sidebar) {
                    if (!sidebar.contains(e.target) && e.target !== btnToggle && (!btnToggle || !btnToggle.contains(e.target))) {
                        sidebar.classList.remove('mostrar-movil');
                    }
                }
            });

            // 🔒 Verificar cada 5 segundos si otra sesión activa cerró la nuestra en segundo plano (con cache-busting y JSON)
            setInterval(() => {
                fetch('<?= obtenerBaseUrl() ?>/verificar-sesion-activa?_t=' + Date.now())
                    .then(res => res.json())
                    .then(data => {
                        if (data && data.status === 'kicked') {
                            window.location.href = '<?= obtenerBaseUrl() ?>/login';
                        }
                    })
                    .catch(err => console.error("Error de conexión al validar sesión única:", err));
            }, 5000);

            // 🛑 Protección universal contra doble clic / doble envío de formularios (Bancos, CXC, Diario, LIMS, etc.)
            document.addEventListener('submit', function(e) {
                const form = e.target;
                if (form.tagName === 'FORM') {
                    if (form.checkValidity && !form.checkValidity()) {
                        return;
                    }
                    setTimeout(() => {
                        if (!e.defaultPrevented) {
                            const btn = form.querySelector('button[type="submit"], input[type="submit"]');
                            if (btn) {
                                btn.disabled = true;
                                if (btn.tagName === 'BUTTON') {
                                    btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Procesando...';
                                } else {
                                    btn.value = 'Procesando...';
                                }
                                btn.style.opacity = '0.7';
                                btn.style.cursor = 'not-allowed';
                            }
                        }
                    }, 10);
                }
            }, true);

            // TAREA-056: Prevenir cambio accidental por scroll de rueda o flechas en inputs numéricos
            document.addEventListener('wheel', function(e) {
                const el = document.activeElement;
                if (el && (el.type === 'number' || el.getAttribute('inputmode') === 'decimal' || el.getAttribute('inputmode') === 'numeric')) {
                    el.blur();
                }
            }, { passive: true });

            document.addEventListener('keydown', function(e) {
                if ((e.key === 'ArrowUp' || e.key === 'ArrowDown') && document.activeElement && document.activeElement.type === 'number') {
                    e.preventDefault();
                }
            });

            // Normalización automática de coma a punto en campos decimales
            document.addEventListener('blur', function(e) {
                const el = e.target;
                if (el && el.getAttribute && el.getAttribute('inputmode') === 'decimal' && typeof el.value === 'string') {
                    el.value = el.value.replace(',', '.').trim();
                }
            }, true);
        });
    </script>

    <!-- Bootstrap 5.3.3 JS Bundle con Popper (Modales, tooltips, tabs y dropdowns interactivos) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
