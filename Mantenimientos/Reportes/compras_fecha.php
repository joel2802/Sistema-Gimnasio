<?php
session_start();
if (!isset($_SESSION['usuario'])) { header("Location: ../../login/login.php"); exit(); }
require_once __DIR__ . '/../../config/conexion.php';

// ── CONFIGURACIÓN DE PARÁMETROS Y PAGINACIÓN ──
$por_pagina  = 10;
$pagina      = isset($_GET['p']) ? (int)$_GET['p'] : 1;
if ($pagina < 1) $pagina = 1;

$fecha_desde = isset($_GET['desde']) ? $_GET['desde'] : date('Y-m-01');
$fecha_hasta = isset($_GET['hasta']) ? $_GET['hasta'] : date('Y-m-d');

$desde = mysqli_real_escape_string($conexion, $fecha_desde);
$hasta = mysqli_real_escape_string($conexion, $fecha_hasta);

// ── CONTAR TOTAL DE REGISTROS ──
$sql_count = "SELECT COUNT(*) AS total
              FROM compras c
              WHERE c.fecha BETWEEN '$desde' AND '$hasta'";
$res_count = mysqli_query($conexion, $sql_count);
if (!$res_count) die('<pre style="color:red;padding:20px;">Error SQL count: ' . mysqli_error($conexion) . '</pre>');
$row_count        = mysqli_fetch_assoc($res_count);
$total_registros  = (int)($row_count['total'] ?? 0);

// Cálculo de páginas
$total_paginas = ceil($total_registros / $por_pagina);
if ($total_paginas < 1) $total_paginas = 1;
if ($pagina > $total_paginas) $pagina = $total_paginas;
$offset = ($pagina - 1) * $por_pagina;

// ── CONSULTA PRINCIPAL PAGINADA ──
$sql = "SELECT c.id_compra AS id, c.fecha, c.total, c.estado,
               pr.nombre_empresa AS proveedor,
               COUNT(dc.id_compra_detalle) AS cant_productos
        FROM compras c
        LEFT JOIN proveedores    pr ON c.id_proveedor = pr.id_proveedor
        LEFT JOIN compra_detalle dc ON dc.id_compra   = c.id_compra
        WHERE c.fecha BETWEEN '$desde' AND '$hasta'
        GROUP BY c.id_compra, c.fecha, c.total, c.estado, pr.nombre_empresa
        ORDER BY c.fecha DESC
        LIMIT $offset, $por_pagina";

$res  = mysqli_query($conexion, $sql);
if (!$res) die('<pre style="color:red;padding:20px;">Error SQL: ' . mysqli_error($conexion) . '</pre>');
$rows = mysqli_fetch_all($res, MYSQLI_ASSOC);

// ── TOTALES GLOBALES (KPI) ──
$sql_kpi = "SELECT SUM(c.total)                                                         AS total_gral,
                   COUNT(*)                                                              AS total_ord,
                   SUM(CASE WHEN c.estado = 'Aceptado'    THEN 1 ELSE 0 END)             AS pagadas,
                   SUM(CASE WHEN c.estado = 'Anulado'     THEN 1 ELSE 0 END)             AS anuladas
            FROM compras c
            WHERE c.fecha BETWEEN '$desde' AND '$hasta'";
$res_kpi  = mysqli_query($conexion, $sql_kpi);
if (!$res_kpi) die('<pre style="color:red;padding:20px;">Error SQL kpi: ' . mysqli_error($conexion) . '</pre>');
$kpi      = mysqli_fetch_assoc($res_kpi);
$total_monto    = floatval($kpi['total_gral']   ?? 0);
$total_ordenes  = (int)($kpi['total_ord']       ?? 0);
$total_pagadas  = (int)($kpi['pagadas']         ?? 0);
$total_anul    = (int)($kpi['anuladas']      ?? 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Compras por Fecha</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <?php include __DIR__ . '/reporte_estilos.php'; ?>
    <style>
        /* ── ESTRUCTURA GLOBAL ── */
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
            width: 100%;
            box-sizing: border-box;
        }

        .filtro-form {
            display: flex;
            flex-direction: row;
            align-items: flex-end;
            justify-content: flex-start;
            gap: 15px;
            width: 100%;
            flex-wrap: nowrap;
            box-sizing: border-box;
        }

        .filtro-grupo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin: 0;
            padding: 0;
        }

        .filtro-grupo.col-fecha {
            flex: 0 0 200px;
            max-width: 200px;
        }

        .filtro-grupo label {
            font-size: 13px;
            font-weight: 600;
            color: #444;
            display: block;
        }

        .filtro-grupo input[type=date] {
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

        .filtro-grupo input[type=date]:focus {
            border-color: #00bcd4 !important;
            background: #fff !important;
        }

        .filtro-botones {
            display: flex;
            flex-direction: row;
            gap: 10px;
            align-items: flex-end;
            flex: 0 0 auto;
        }

        .btn-buscar-principal,
        .btn-pdf-principal {
            height: 40px !important;
            padding: 0 20px !important;
            border: none !important;
            border-radius: 5px !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
            text-decoration: none !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 6px !important;
            white-space: nowrap !important;
        }

        .btn-buscar-principal {
            background: #00bcd4 !important;
            color: #fff !important;
        }

        .btn-buscar-principal:hover { background: #0097a7 !important; }

        .btn-pdf-principal {
            background: #e63946 !important;
            color: #fff !important;
        }

        .btn-pdf-principal:hover { background: #c62828 !important; }

        /* ── TARJETAS KPI ── */
        .kpi-row {
            display: flex;
            gap: 16px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }

        .kpi-card {
            flex: 1 1 180px;
            background: #fff;
            border-radius: 10px;
            padding: 16px 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            display: flex;
            flex-direction: column;
            gap: 6px;
            border-left: 5px solid #00bcd4;
        }

        .kpi-card.verde  { border-left-color: #28a745; }
        .kpi-card.naranja{ border-left-color: #f39c12; }
        .kpi-card.azul   { border-left-color: #2f6fed; }
        .kpi-card.rojo   { border-left-color: #e63946; }

        .kpi-etq {
            font-size: 12px;
            font-weight: 600;
            color: #888;
            text-transform: uppercase;
        }

        .kpi-val {
            font-size: 22px;
            font-weight: 800;
            color: #222;
        }

        .kpi-card.verde  .kpi-val { color: #28a745; }
        .kpi-card.naranja .kpi-val{ color: #f39c12; }
        .kpi-card.azul   .kpi-val { color: #2f6fed; }
        .kpi-card.rojo   .kpi-val { color: #e63946; }

        /* ── TABLA CARD ── */
        .tabla-card {
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            overflow: hidden;
        }

        .tabla-card-header {
            padding: 16px 24px;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .tabla-titulo {
            font-size: 16px;
            font-weight: 700;
            color: #222;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tabla-subtitulo {
            font-size: 12px;
            color: #aaa;
        }

        .rep-tabla-container {
            overflow-x: auto;
        }

        .rep-tabla-ref {
            width: 100%;
            border-collapse: collapse;
        }

        .rep-tabla-ref thead tr {
            background: #e63946;
        }

        .rep-tabla-ref th {
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 12px 14px;
            text-align: left;
            white-space: nowrap;
        }

        .rep-tabla-ref td {
            padding: 11px 14px;
            font-size: 13px;
            border-bottom: 1px solid #f5f5f5;
            color: #333;
        }

        .rep-tabla-ref tbody tr:hover { background: #fff5f5; }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .badge-verde   { background: #e8f5e9; color: #28a745; }
        .badge-naranja { background: #fff3e0; color: #f39c12; }
        .badge-azul    { background: #e3f2fd; color: #2f6fed; }
        .badge-rojo    { background: #fdecea; color: #e63946; }

        /* ── PAGINACIÓN ── */
        .paginacion-container {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            justify-content: space-between !important;
            padding: 14px 20px !important;
            border-top: 1px solid #f0f0f0 !important;
            flex-wrap: wrap !important;
            gap: 10px !important;
        }

        .paginacion-info {
            font-size: 12px !important;
            color: #999 !important;
            white-space: nowrap !important;
        }

        .paginacion-botones {
            display: flex !important;
            flex-direction: row !important;
            flex-wrap: wrap !important;
            gap: 6px !important;
            align-items: center !important;
        }

        .paginacion-botones .btn-pag {
            height: 32px !important;
            min-width: 32px !important;
            width: auto !important;
            padding: 0 12px !important;
            border: 1px solid #e0e0e0 !important;
            border-radius: 5px !important;
            background: #fff !important;
            color: #555 !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
            transition: all 0.15s !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            white-space: nowrap !important;
            line-height: 1 !important;
            float: none !important;
            margin: 0 !important;
            box-sizing: border-box !important;
        }

        .paginacion-botones .btn-pag.activo {
            background: #e63946 !important;
            color: #fff !important;
            border-color: #e63946 !important;
        }

        .paginacion-botones .btn-pag:hover:not(.deshabilitado):not(.activo) {
            background: #fdecea !important;
            border-color: #e63946 !important;
            color: #c62828 !important;
        }

        .paginacion-botones .btn-pag.deshabilitado {
            opacity: 0.4 !important;
            cursor: not-allowed !important;
        }

        .rep-vacio {
            text-align: center;
            padding: 40px 20px;
            color: #aaa;
            font-size: 15px;
        }
    </style>
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <main class="contenido">
        <div class="topbar">
            <h1>📦 Compras por Fecha</h1>
            <div class="usuario-info">Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong></div>
        </div>

        <!-- FILTRO -->
        <div class="filtro-card">
            <form method="GET" id="formFiltro">
                <input type="hidden" name="p" id="inputPagina" value="<?php echo $pagina; ?>">
                <div class="filtro-form">

                    <div class="filtro-grupo col-fecha">
                        <label for="inputDesde">📅 Desde</label>
                        <input type="date" id="inputDesde" name="desde"
                               value="<?php echo htmlspecialchars($fecha_desde); ?>">
                    </div>

                    <div class="filtro-grupo col-fecha">
                        <label for="inputHasta">📅 Hasta</label>
                        <input type="date" id="inputHasta" name="hasta"
                               value="<?php echo htmlspecialchars($fecha_hasta); ?>">
                    </div>

                    <div class="filtro-botones">
                        <button type="submit" class="btn-buscar-principal">🔍 Filtrar</button>
                        <a href="compras_fecha_pdf.php?desde=<?php echo urlencode($fecha_desde); ?>&hasta=<?php echo urlencode($fecha_hasta); ?>"
                           id="btnPdf" class="btn-pdf-principal" target="_blank">
                            📄 Imprimir PDF
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- TARJETAS KPI -->
        <div class="kpi-row">
            <div class="kpi-card azul">
                <span class="kpi-etq">🛒 Total en Compras</span>
                <span class="kpi-val">RD$ <?php echo number_format($total_monto, 2); ?></span>
            </div>
            <div class="kpi-card">
                <span class="kpi-etq">📦 Órdenes</span>
                <span class="kpi-val"><?php echo $total_ordenes; ?></span>
            </div>
            <div class="kpi-card verde">
                <span class="kpi-etq">✅ Aceptadas</span>
                <span class="kpi-val"><?php echo $total_pagadas; ?></span>
            </div>
            <div class="kpi-card rojo">
                <span class="kpi-etq">🚫 Anuladas</span>
                <span class="kpi-val"><?php echo $total_anul; ?></span>
            </div>
        </div>

        <!-- TABLA -->
        <div class="tabla-card" id="tablaCard">
            <div class="tabla-card-header">
                <h2 class="tabla-titulo"><span>☰</span> Listado de Compras</h2>
                <p class="tabla-subtitulo" id="tablaSubtitulo">
                    Mostrando <?php echo count($rows); ?> de <?php echo $total_registros; ?> registros
                </p>
            </div>

            <div class="rep-tabla-container" id="tablaContainer">
                <table class="rep-tabla-ref">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Fecha</th>
                            <th>Proveedor</th>
                            <th>Productos</th>
                            <th>Total</th>
                            <th>Estado</th>

                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="6">
                                    <div class="rep-vacio">📭 No hay compras en el rango de fechas seleccionado.</div>
                                </td>
                            </tr>
                        <?php else: foreach ($rows as $i => $r):
                            $pagada = $r['estado'] === 'Aceptado';
                            $badge  = $pagada ? 'badge-verde' : 'badge-rojo';
                        ?>
                        <tr>
                            <td style="color:#aaa;font-size:12px;"><?php echo $offset + $i + 1; ?></td>
                            <td><?php echo date('d/m/Y', strtotime($r['fecha'])); ?></td>
                            <td><strong><?php echo htmlspecialchars($r['proveedor'] ?? '—'); ?></strong></td>
                            <td style="text-align:center;"><?php echo (int)$r['cant_productos']; ?></td>
                            <td><strong>RD$ <?php echo number_format($r['total'], 2); ?></strong></td>
                            <td><span class="badge <?php echo $badge; ?>"><?php echo htmlspecialchars($r['estado']); ?></span></td>

                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>

                <!-- PAGINACIÓN -->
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
        </div>

    </main>
</div>
<script src="../../recursos/scripts/dashboard.js"></script>
<script>
(function () {
    const formFiltro   = document.getElementById('formFiltro');
    const inputDesde   = document.getElementById('inputDesde');
    const inputHasta   = document.getElementById('inputHasta');
    const inputPagina  = document.getElementById('inputPagina');
    const tablaCard    = document.getElementById('tablaCard');
    const btnPdf       = document.getElementById('btnPdf');

    function actualizarPdf() {
        if (btnPdf) {
            const desde = encodeURIComponent(inputDesde.value);
            const hasta = encodeURIComponent(inputHasta.value);
            btnPdf.href = `compras_fecha_pdf.php?desde=${desde}&hasta=${hasta}`;
        }
    }

    function filtrarAJAX() {
        actualizarPdf();
        const formData = new FormData(formFiltro);
        const params   = new URLSearchParams(formData).toString();
        const url      = window.location.pathname + '?' + params;

        window.history.replaceState(null, '', url);

        fetch(url)
            .then(res => res.text())
            .then(html => {
                const parser = new DOMParser();
                const doc    = parser.parseFromString(html, 'text/html');
                const nuevo  = doc.getElementById('tablaCard');
                if (nuevo && tablaCard) tablaCard.innerHTML = nuevo.innerHTML;
            })
            .catch(err => console.error('Error al actualizar datos:', err));
    }

    formFiltro.addEventListener('submit', function (e) {
        e.preventDefault();
        inputPagina.value = 1;
        filtrarAJAX();
    });

    // Evento delegado para paginación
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