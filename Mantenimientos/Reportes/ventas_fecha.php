<?php
session_start();
if (!isset($_SESSION['usuario'])) { header("Location: ../../login/login.php"); exit(); }
require_once __DIR__ . '/../../config/conexion.php';

// ── CONFIGURACIÓN DE PARÁMETROS Y PAGINACIÓN ──
$por_pagina   = 10;
$pagina       = isset($_GET['p']) ? (int)$_GET['p'] : 1;
if ($pagina < 1) $pagina = 1;

$fecha_desde  = isset($_GET['desde']) ? $_GET['desde'] : date('Y-m-01');
$fecha_hasta  = isset($_GET['hasta']) ? $_GET['hasta'] : date('Y-m-d');
$buscar       = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';

$desde = mysqli_real_escape_string($conexion, $fecha_desde);
$hasta = mysqli_real_escape_string($conexion, $fecha_hasta);

// ── CONSTRUCCIÓN DE CONSULTA CON FILTROS ──
$where_sql = "WHERE v.fecha BETWEEN '$desde' AND '$hasta' AND v.estado = 'Aceptado'";
if ($buscar !== '') {
    $b = mysqli_real_escape_string($conexion, "%$buscar%");
    $where_sql .= " AND (pe.nombre LIKE '$b' OR pe.nombre_dos LIKE '$b' OR pe.apellido_p LIKE '$b' OR pe.apellido_m LIKE '$b' OR v.tipo_pago LIKE '$b')";
}

// 1. Contar total de registros filtrados
$sql_count = "SELECT COUNT(DISTINCT v.id_venta) AS total 
              FROM ventas v
              LEFT JOIN clientes c ON v.id_cliente = c.id_cliente
              LEFT JOIN persona  pe ON c.id_persona = pe.id_persona
              LEFT JOIN venta_detalle dv ON dv.id_venta = v.id_venta
              $where_sql";
$res_count = mysqli_query($conexion, $sql_count);
$row_count = mysqli_fetch_assoc($res_count);
$total_registros = (int)($row_count['total'] ?? 0);

// Cálculo de páginas
$total_paginas = ceil($total_registros / $por_pagina);
if ($total_paginas < 1) $total_paginas = 1;
if ($pagina > $total_paginas) $pagina = $total_paginas;

$offset = ($pagina - 1) * $por_pagina;

// 2. Consulta de registros para la página actual
$sql = "SELECT v.fecha, v.total, v.tipo_pago, v.estado,
               CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) AS cliente,
               COUNT(dv.id_venta_detalle) AS cant_productos
        FROM ventas v
        LEFT JOIN clientes c ON v.id_cliente = c.id_cliente
        LEFT JOIN persona  pe ON c.id_persona = pe.id_persona
        LEFT JOIN venta_detalle dv ON dv.id_venta = v.id_venta
        $where_sql
        GROUP BY v.id_venta
        ORDER BY v.fecha DESC
        LIMIT $offset, $por_pagina";

$res  = mysqli_query($conexion, $sql);
if (!$res) die('<pre style="color:red;padding:20px;">Error SQL: ' . mysqli_error($conexion) . '</pre>');
$rows = mysqli_fetch_all($res, MYSQLI_ASSOC);

// Cálculos globales de totales para KPIs basados en el rango de fechas y búsqueda actual
$sql_kpi = "SELECT 
                SUM(v.total) as total_monto,
                COUNT(v.id_venta) as total_transacciones,
                SUM(CASE WHEN v.tipo_pago = 'Efectivo' THEN v.total ELSE 0 END) as total_efectivo,
                SUM(CASE WHEN v.tipo_pago = 'Tarjeta' THEN v.total ELSE 0 END) as total_tarjeta,
                SUM(CASE WHEN v.tipo_pago = 'Transferencia' THEN v.total ELSE 0 END) as total_transfer
            FROM ventas v
            LEFT JOIN clientes c ON v.id_cliente = c.id_cliente
            LEFT JOIN persona  pe ON c.id_persona = pe.id_persona
            $where_sql";
$res_kpi = mysqli_query($conexion, $sql_kpi);
$dat_kpi = mysqli_fetch_assoc($res_kpi);

$kpi_total        = (float)($dat_kpi['total_monto'] ?? 0);
$kpi_transacciones= (int)($dat_kpi['total_transacciones'] ?? 0);
$kpi_efectivo     = (float)($dat_kpi['total_efectivo'] ?? 0);
$kpi_tarjeta      = (float)($dat_kpi['total_tarjeta'] ?? 0);
$kpi_transfer     = (float)($dat_kpi['total_transfer'] ?? 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ventas por Fecha</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <?php include __DIR__ . '/reporte_estilos.php'; ?>
    <style>
        /* ── ESTRUCTURA GLOBAL EXACTA ── */
        .contenido {
            padding: 20px;
            background-color: #f5f6fa;
        }

        .rep-header-main {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 22px;
            font-weight: 700;
            color: #222;
            margin-bottom: 18px;
        }

        /* ── BARRA DE FILTROS ── */
        .filtro-card {
            background: #ffffff;
            border-radius: 10px;
            padding: 18px 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            margin-bottom: 24px;
            width: 100% !important;
            box-sizing: border-box !important;
        }

        .filtro-form {
            display: flex !important;
            flex-direction: row !important;
            align-items: flex-end !important;
            justify-content: flex-start !important;
            gap: 15px !important;
            width: 100% !important;
            flex-wrap: nowrap !important;
            box-sizing: border-box !important;
        }

        .filtro-grupo {
            display: flex !important;
            flex-direction: column !important;
            gap: 6px !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        .filtro-grupo.col-date {
            flex: 0 0 160px !important;
            max-width: 160px !important;
        }

        .filtro-grupo.col-input {
            flex: 1 1 auto !important;
        }

        .filtro-grupo label {
            font-size: 13px;
            font-weight: 600;
            color: #444;
            display: block;
        }

        .filtro-grupo input[type=date],
        .filtro-grupo input[type=text] {
            width: 100% !important;
            height: 40px !important;
            padding: 0 12px !important;
            border: 1px solid #e0e0e0 !important;
            border-radius: 5px !important;
            font-size: 14px !important;
            color: #000000 !important;
            background: #fafafa !important;
            box-sizing: border-box !important;
            outline: none !important;
            transition: all 0.2s ease;
        }

        .filtro-grupo input[type=date]:focus,
        .filtro-grupo input[type=text]:focus {
            border-color: #00bcd4 !important;
            background: #fff !important;
        }

        .filtro-botones {
            display: flex !important;
            flex-direction: row !important;
            gap: 10px !important;
            align-items: flex-end !important;
            flex: 0 0 auto !important;
        }

        .btn-buscar-principal,
        .btn-pdf-principal {
            height: 40px !important;
            padding: 0 20px !important;
            border: none !important;
            border-radius: 5px !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            color: #fff !important;
            cursor: pointer;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 8px !important;
            white-space: nowrap !important;
            text-decoration: none !important;
            box-sizing: border-box !important;
            transition: opacity 0.2s;
        }

        .btn-buscar-principal { background: #00bcd4 !important; }
        .btn-pdf-principal { background: #e63946 !important; }

        .btn-buscar-principal:hover,
        .btn-pdf-principal:hover { opacity: 0.9; }

        /* ── TARJETAS KPI ── */
        .kpi-row { display: flex; gap: 16px; margin-bottom: 24px; flex-wrap: wrap; }
        .kpi-card { flex: 1; min-width: 150px; background: #ffffff; border-radius: 10px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border-left: 5px solid #00bcd4; display: flex; flex-direction: column; gap: 6px; }
        .kpi-card.verde { border-left-color: #28a745; }
        .kpi-card.azul { border-left-color: #3b82f6; }
        .kpi-card.naranja { border-left-color: #f59e0b; }
        .kpi-card.morado { border-left-color: #8b5cf6; }
        .kpi-card .kpi-etq { font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px; }
        .kpi-card .kpi-val { font-size: 20px; font-weight: 700; color: #111827; }

        /* ── TARJETA Y TABLA ── */
        .tabla-card {
            background: #ffffff;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            width: 100%;
            box-sizing: border-box;
        }

        .tabla-card-header {
            margin-bottom: 16px;
        }

        .tabla-titulo {
            font-size: 20px;
            font-weight: 700;
            color: #111;
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 0 6px 0;
        }

        .tabla-titulo .ico-list {
            color: #00bcd4;
            font-size: 22px;
        }

        .tabla-subtitulo {
            font-size: 13px;
            font-style: italic;
            color: #888;
            margin: 0;
        }

        .rep-tabla-container {
            width: 100%;
            overflow-x: auto;
        }

        .rep-tabla-ref {
            width: 100% !important;
            border-collapse: collapse !important;
            text-align: left;
            font-size: 13px;
        }

        .rep-tabla-ref thead tr {
            background-color: #e63946 !important;
        }

        .rep-tabla-ref th {
            color: #ffffff !important;
            padding: 10px 12px !important;
            font-weight: 700 !important;
            font-size: 11px !important;
            text-transform: uppercase !important;
            letter-spacing: 0.5px;
            white-space: nowrap;
            border: none !important;
        }

        .rep-tabla-ref td {
            padding: 12px 12px !important;
            color: #000000 !important;
            font-weight: 500 !important;
            border-bottom: 1px solid #f0f0f0 !important;
            white-space: nowrap;
        }

        .rep-tabla-ref td strong {
            color: #000000 !important;
            font-weight: 600 !important;
        }

        .rep-tabla-ref tbody tr:hover {
            background-color: #f9fbfd;
        }

        .badge-estado {
            background: #28a745;
            color: #fff;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }

        .rep-vacio {
            text-align: center;
            padding: 30px;
            color: #888;
            font-size: 14px;
        }

        /* ── PAGINACIÓN FUERA DE LA TABLA ── */
        .paginacion-container {
            display: flex !important;
            flex-direction: row !important;
            justify-content: space-between !important;
            align-items: center !important;
            margin-top: 20px !important;
            padding-top: 16px !important;
            border-top: 1px solid #eaeaea !important;
            font-size: 14px !important;
            color: #666 !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }

        .paginacion-info {
            font-size: 13.5px !important;
            color: #666 !important;
            white-space: nowrap !important;
        }

        .paginacion-botones {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            justify-content: flex-end !important;
            gap: 6px !important;
            margin: 0 !important;
            padding: 0 !important;
            width: auto !important;
            flex-wrap: nowrap !important;
        }

        .btn-pag {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            height: 36px !important;
            min-width: 36px !important;
            padding: 0 10px !important;
            margin: 0 !important;
            border: 1px solid #dcdcdc !important;
            background: #ffffff !important;
            color: #555 !important;
            border-radius: 6px !important;
            font-size: 13.5px !important;
            font-weight: 500 !important;
            cursor: pointer !important;
            transition: all 0.2s ease !important;
            outline: none !important;
            box-sizing: border-box !important;
            white-space: nowrap !important;
        }

        .btn-pag:hover:not(.deshabilitado):not(.activo) {
            border-color: #b0b0b0 !important;
            background-color: #f8f9fa !important;
            color: #222 !important;
        }

        .btn-pag.activo {
            border-color: #e63946 !important;
            color: #e63946 !important;
            font-weight: 700 !important;
            background: #ffffff !important;
        }

        .btn-pag.deshabilitado {
            color: #ccc !important;
            border-color: #eee !important;
            background: #fafafa !important;
            cursor: not-allowed !important;
        }
    </style>
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <main class="contenido">

        <!-- TÍTULO PRINCIPAL -->
        <div class="rep-header-main">
            <span>📋</span> Reporte de Ventas por Fecha
        </div>

        <!-- TARJETA 1: FILTROS DE BÚSQUEDA -->
        <div class="filtro-card">
            <form method="GET" id="formFiltro" class="filtro-form">
                <div class="filtro-grupo col-date">
                    <label>Desde:</label>
                    <input type="date" name="desde" id="inputDesde" value="<?php echo htmlspecialchars($fecha_desde); ?>">
                </div>
                <div class="filtro-grupo col-date">
                    <label>Hasta:</label>
                    <input type="date" name="hasta" id="inputHasta" value="<?php echo htmlspecialchars($fecha_hasta); ?>">
                </div>
                <div class="filtro-grupo col-input">
                    <label>Valor a buscar:</label>
                    <input type="text" name="buscar" id="inputBuscar" value="<?php echo htmlspecialchars($buscar); ?>" placeholder="Buscar cliente o tipo de pago..." autocomplete="off">
                </div>
                
                <input type="hidden" name="p" id="inputPagina" value="<?php echo $pagina; ?>">

                <div class="filtro-botones">
                    <button type="submit" class="btn-buscar-principal">
                        🔍 Buscar
                    </button>
                    <a href="ventas_fecha_pdf.php?desde=<?php echo urlencode($fecha_desde); ?>&hasta=<?php echo urlencode($fecha_hasta); ?>&buscar=<?php echo urlencode($buscar); ?>&p=<?php echo $pagina; ?>" id="btnPdf" class="btn-pdf-principal" target="_blank">
                        📄 Imprimir PDF
                    </a>
                </div>
            </form>
        </div>

        <!-- TARJETAS KPI -->
        <div class="kpi-row">
            <div class="kpi-card verde">
                <span class="kpi-etq">💰 Total Ventas</span>
                <span class="kpi-val">RD$ <?php echo number_format($kpi_total, 2); ?></span>
            </div>
            <div class="kpi-card morado">
                <span class="kpi-etq">🧾 Transacciones</span>
                <span class="kpi-val"><?php echo number_format($kpi_transacciones); ?></span>
            </div>
            <div class="kpi-card azul">
                <span class="kpi-etq">💵 Efectivo</span>
                <span class="kpi-val">RD$ <?php echo number_format($kpi_efectivo, 2); ?></span>
            </div>
            <div class="kpi-card naranja">
                <span class="kpi-etq">💳 Tarjeta</span>
                <span class="kpi-val">RD$ <?php echo number_format($kpi_tarjeta, 2); ?></span>
            </div>
            <div class="kpi-card">
                <span class="kpi-etq">🏦 Transferencia</span>
                <span class="kpi-val">RD$ <?php echo number_format($kpi_transfer, 2); ?></span>
            </div>
        </div>

        <!-- TARJETA 2: TABLA Y PAGINACIÓN -->
        <div class="tabla-card" id="tablaCard">
            <div class="tabla-card-header">
                <h2 class="tabla-titulo"><span class="ico-list">☰</span> Listado de Ventas</h2>
                <p class="tabla-subtitulo">
                    Mostrando <?php echo count($rows); ?> de <?php echo $total_registros; ?> registros encontrados
                </p>
            </div>
            
            <div class="rep-tabla-container">
                <table class="rep-tabla-ref">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Cliente</th>
                            <th>Productos</th>
                            <th>Tipo Pago</th>
                            <th>Total</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="6">
                                    <div class="rep-vacio">📭 No hay ventas en el rango o criterio seleccionado.</div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?php echo $r['fecha']; ?></td>
                                <td><strong><?php echo htmlspecialchars($r['cliente'] ?? 'Cliente general'); ?></strong></td>
                                <td style="text-align:center;"><?php echo (int)$r['cant_productos']; ?></td>
                                <td><?php echo htmlspecialchars($r['tipo_pago']); ?></td>
                                <td><strong>RD$ <?php echo number_format($r['total'], 2); ?></strong></td>
                                <td><span class="badge-estado"><?php echo htmlspecialchars($r['estado']); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- BARRA INFERIOR DE PAGINACIÓN -->
            <?php if ($total_registros > 0): ?>
            <div class="paginacion-container">
                <div class="paginacion-info">
                    Página <?php echo $pagina; ?> de <?php echo $total_paginas; ?> (<?php echo $total_registros; ?> registros en total)
                </div>
                <div class="paginacion-botones">
                    <?php if ($pagina > 1): ?>
                        <button type="button" class="btn-pag btn-pag-link" data-page="<?php echo $pagina - 1; ?>">‹ Anterior</button>
                    <?php else: ?>
                        <button type="button" class="btn-pag deshabilitado" disabled>‹ Anterior</button>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                        <button type="button" class="btn-pag btn-pag-link <?php echo $i === $pagina ? 'activo' : ''; ?>" data-page="<?php echo $i; ?>">
                            <?php echo $i; ?>
                        </button>
                    <?php endfor; ?>

                    <?php if ($pagina < $total_paginas): ?>
                        <button type="button" class="btn-pag btn-pag-link" data-page="<?php echo $pagina + 1; ?>">Siguiente ›</button>
                    <?php else: ?>
                        <button type="button" class="btn-pag deshabilitado" disabled>Siguiente ›</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>

    </main>
</div>
<script src="../../recursos/scripts/dashboard.js"></script>
<script>
    (function () {
        const inputBuscar  = document.getElementById('inputBuscar');
        const inputDesde   = document.getElementById('inputDesde');
        const inputHasta   = document.getElementById('inputHasta');
        const form         = document.getElementById('formFiltro');
        const inputPagina  = document.getElementById('inputPagina');
        const tablaCard    = document.getElementById('tablaCard');
        const btnPdf       = document.getElementById('btnPdf');
        let timer = null;

        function filtrarAJAX() {
            const formData = new FormData(form);
            const params = new URLSearchParams(formData).toString();
            const urlConParams = window.location.pathname + '?' + params;

            window.history.replaceState(null, '', urlConParams);

            if (btnPdf) {
                const desde = encodeURIComponent(inputDesde.value);
                const hasta = encodeURIComponent(inputHasta.value);
                const buscar = encodeURIComponent(inputBuscar.value.trim());
                const p = encodeURIComponent(inputPagina.value);
                btnPdf.href = `ventas_fecha_pdf.php?desde=${desde}&hasta=${hasta}&buscar=${buscar}&p=${p}`;
            }

            fetch(urlConParams)
                .then(res => res.text())
                .then(html => {
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');
                    
                    const nuevaTablaCard = doc.getElementById('tablaCard');
                    if (nuevaTablaCard && tablaCard) {
                        tablaCard.innerHTML = nuevaTablaCard.innerHTML;
                    }
                })
                .catch(err => console.error('Error al actualizar datos:', err));
        }

        inputBuscar.addEventListener('input', function () {
            inputPagina.value = 1;
            clearTimeout(timer);
            timer = setTimeout(filtrarAJAX, 300);
        });

        inputDesde.addEventListener('change', function () {
            inputPagina.value = 1;
            filtrarAJAX();
        });

        inputHasta.addEventListener('change', function () {
            inputPagina.value = 1;
            filtrarAJAX();
        });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            inputPagina.value = 1;
            filtrarAJAX();
        });

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-pag-link');
            if (btn) {
                e.preventDefault();
                const pageTarget = btn.getAttribute('data-page');
                if (pageTarget) {
                    inputPagina.value = pageTarget;
                    filtrarAJAX();
                }
            }
        });
    })();
</script>
</body>
</html>