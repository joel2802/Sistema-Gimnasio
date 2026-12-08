<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

// ============================================
// FILTROS
// ============================================
$mes_actual  = (int) date('m');
$anio_actual = (int) date('Y');

$mes_filtro  = isset($_GET['mes'])  ? (int) $_GET['mes']  : $mes_actual;
$anio_filtro = isset($_GET['anio']) ? (int) $_GET['anio'] : $anio_actual;
$busqueda    = trim($_GET['buscar'] ?? '');

if ($mes_filtro  < 1  || $mes_filtro  > 12)    $mes_filtro  = $mes_actual;
if ($anio_filtro < 2000 || $anio_filtro > 2100) $anio_filtro = $anio_actual;

$meses_nombres = [
    1 => 'Enero',     2 => 'Febrero',   3 => 'Marzo',
    4 => 'Abril',     5 => 'Mayo',      6 => 'Junio',
    7 => 'Julio',     8 => 'Agosto',    9 => 'Septiembre',
    10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

// ============================================
// RESUMEN
// ============================================
$stmt_res = mysqli_prepare($conexion,
    "SELECT COUNT(*) AS cantidad,
            COALESCE(SUM(monto), 0) AS total,
            COALESCE(SUM(CASE WHEN metodo_pago = 'Efectivo'      THEN monto ELSE 0 END), 0) AS total_efectivo,
            COALESCE(SUM(CASE WHEN metodo_pago = 'Tarjeta'       THEN monto ELSE 0 END), 0) AS total_tarjeta,
            COALESCE(SUM(CASE WHEN metodo_pago = 'Transferencia' THEN monto ELSE 0 END), 0) AS total_transferencia,
            COUNT(DISTINCT id_cliente) AS clientes_unicos
     FROM cobros
     WHERE MONTH(fecha_cobro) = ? AND YEAR(fecha_cobro) = ?");
mysqli_stmt_bind_param($stmt_res, "ii", $mes_filtro, $anio_filtro);
mysqli_stmt_execute($stmt_res);
$resumen = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_res));
mysqli_stmt_close($stmt_res);

// ============================================
// DETALLE (con búsqueda opcional)
// ============================================
$where_busqueda = '';
$params_tipos   = 'ii';
$params_valores = [$mes_filtro, $anio_filtro];

if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $where_busqueda = " AND (CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) LIKE ? OR c.celular LIKE ? OR p.nombre LIKE ?)";
    $params_tipos  .= 'sss';
    $params_valores[] = $like;
    $params_valores[] = $like;
    $params_valores[] = $like;
}

$stmt_det = mysqli_prepare($conexion,
    "SELECT co.*, p.nombre AS nombre_plan,
            CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
            c.celular AS telefono_cliente
     FROM cobros co
     INNER JOIN planes   p ON co.id_plan    = p.id_plan
     INNER JOIN clientes c ON co.id_cliente = c.id_cliente
     INNER JOIN persona  pe ON c.id_persona = pe.id_persona
     WHERE MONTH(co.fecha_cobro) = ? AND YEAR(co.fecha_cobro) = ?
     $where_busqueda
     ORDER BY co.fecha_cobro ASC, co.id_cobro ASC");
mysqli_stmt_bind_param($stmt_det, $params_tipos, ...$params_valores);
mysqli_stmt_execute($stmt_det);
$cobros_detalle = mysqli_fetch_all(mysqli_stmt_get_result($stmt_det), MYSQLI_ASSOC);
mysqli_stmt_close($stmt_det);

// Ranking por plan
$stmt_planes = mysqli_prepare($conexion,
    "SELECT p.nombre AS nombre_plan, COUNT(*) AS cantidad, SUM(co.monto) AS total
     FROM cobros co INNER JOIN planes p ON co.id_plan = p.id_plan
     WHERE MONTH(co.fecha_cobro) = ? AND YEAR(co.fecha_cobro) = ?
     GROUP BY co.id_plan, p.nombre ORDER BY total DESC");
mysqli_stmt_bind_param($stmt_planes, "ii", $mes_filtro, $anio_filtro);
mysqli_stmt_execute($stmt_planes);
$cobros_por_plan = mysqli_fetch_all(mysqli_stmt_get_result($stmt_planes), MYSQLI_ASSOC);
mysqli_stmt_close($stmt_planes);

$etiqueta_mes = $meses_nombres[$mes_filtro] . ' ' . $anio_filtro;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>PDF — Cobros por Mes <?php echo $etiqueta_mes; ?></title>
    <link rel="stylesheet" href="reporte_estilos.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 13px;
            color: #1a1a2e;
            background: #fff;
            padding: 30px 36px;
        }

        /* ── ENCABEZADO ── */
        .pdf-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            border-bottom: 3px solid #e63946;
            padding-bottom: 14px;
            margin-bottom: 20px;
        }

        .pdf-header-logo span {
            font-size: 20px;
            font-weight: 900;
            color: #1a1a2e;
            letter-spacing: 1px;
        }

        .pdf-header-logo p {
            font-size: 12px;
            color: #666;
            margin-top: 3px;
        }

        .pdf-header-titulo {
            text-align: right;
        }

        .pdf-header-titulo h1 {
            font-size: 18px;
            color: #e63946;
            font-weight: 900;
        }

        .pdf-header-titulo p {
            font-size: 12px;
            color: #666;
            margin-top: 3px;
        }

        /* ── TARJETAS RESUMEN ── */
        .pdf-resumen {
            display: flex;
            gap: 12px;
            margin-bottom: 20px;
        }

        .pdf-card {
            flex: 1;
            border-radius: 8px;
            padding: 12px 16px;
            border-left: 4px solid #ddd;
        }

        .pdf-card .label {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .5px;
            color: #888;
            margin-bottom: 4px;
        }

        .pdf-card .valor {
            font-size: 20px;
            font-weight: 900;
        }

        .pdf-card.azul  { border-left-color: #e63946; background: #fdecea; }
        .pdf-card.azul .valor { color: #e63946; }
        .pdf-card.verde { border-left-color: #28a745; background: #e8f5ec; }
        .pdf-card.verde .valor { color: #28a745; }
        .pdf-card.ambar { border-left-color: #f4a800; background: #fff8e1; }
        .pdf-card.ambar .valor { color: #f4a800; }
        .pdf-card.gris  { border-left-color: #6c757d; background: #f5f5f5; }
        .pdf-card.gris  .valor { color: #6c757d; }

        /* ── MÉTODOS ── */
        .pdf-metodos {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .pdf-metodo {
            flex: 1;
            background: #f4f6fb;
            border-radius: 6px;
            padding: 10px 14px;
            font-size: 12px;
            color: #555;
        }

        .pdf-metodo strong {
            display: block;
            font-size: 14px;
            color: #1a1a2e;
            margin-top: 3px;
        }

        /* ── RANKING ── */
        .pdf-ranking {
            margin-bottom: 22px;
        }

        .pdf-ranking h3 {
            font-size: 13px;
            color: #1a1a2e;
            margin-bottom: 8px;
            border-bottom: 1px solid #eee;
            padding-bottom: 4px;
        }

        .pdf-ranking-fila {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 5px 0;
            border-bottom: 1px solid #f5f5f5;
            font-size: 12px;
        }

        .pdf-ranking-fila:last-child { border-bottom: none; }
        .rf-nombre   { flex: 1; font-weight: 700; }
        .rf-cantidad { color: #888; min-width: 65px; }
        .rf-barra    { flex: 2; height: 6px; background: #e8edf8; border-radius: 3px; overflow: hidden; }
        .rf-relleno  { height: 100%; background: #e63946; border-radius: 3px; }
        .rf-total    { font-weight: 900; color: #e63946; min-width: 110px; text-align: right; }

        /* ── TABLA ── */
        .pdf-tabla-titulo {
            font-size: 14px;
            font-weight: 900;
            color: #1a1a2e;
            margin-bottom: 8px;
        }

        .pdf-tabla {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }

        .pdf-tabla thead tr { background: #e63946; color: #fff; }

        .pdf-tabla thead th {
            padding: 9px 10px;
            text-align: left;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .3px;
        }

        .pdf-tabla tbody tr { border-bottom: 1px solid #f0f0f0; }
        .pdf-tabla tbody tr:nth-child(even) { background: #fafbff; }

        .pdf-tabla tbody td {
            padding: 8px 10px;
            vertical-align: middle;
        }

        .pdf-tabla tfoot td {
            padding: 10px;
            font-weight: 900;
            background: #f4f6fb;
            border-top: 2px solid #ddd;
        }

        .badge-plan {
            background: #2f6fed;
            color: #fff;
            padding: 2px 7px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 700;
        }

        .monto { font-weight: 900; color: #28a745; }

        /* ── PIE ── */
        .pdf-footer {
            margin-top: 24px;
            border-top: 1px solid #eee;
            padding-top: 10px;
            font-size: 11px;
            color: #888;
            display: flex;
            justify-content: space-between;
        }

        /* ── IMPRIMIR ── */
        @media print {
            body { padding: 15px 20px; }
            .btn-imprimir-barra { display: none !important; }
            @page { size: A4 landscape; margin: 12mm; }
        }

        /* Barra de acciones (solo pantalla) */
        .btn-imprimir-barra {
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
        }

        .btn-imprimir-barra button,
        .btn-imprimir-barra a {
            padding: 9px 22px;
            border: none;
            border-radius: 7px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-print { background: #e63946; color: #fff; }
        .btn-back  { background: #6c757d; color: #fff; }
    </style>
</head>
<body>

    <!-- BARRA DE ACCIONES (se oculta al imprimir) -->
    <div class="btn-imprimir-barra">
        <button class="btn-print" onclick="window.print()">🖨️ Imprimir / Guardar PDF</button>
        <a class="btn-back"
           href="cobros_mes.php?mes=<?php echo $mes_filtro; ?>&anio=<?php echo $anio_filtro; ?><?php echo $busqueda !== '' ? '&buscar=' . urlencode($busqueda) : ''; ?>">
            ← Volver
        </a>
    </div>

    <!-- ENCABEZADO -->
    <div class="pdf-header">
        <div class="pdf-header-logo">
            <span>MI GIMNASIO</span>
            <p>Sistema de Gestión</p>
        </div>
        <div class="pdf-header-titulo">
            <h1>📊 Reporte de Cobros por Mes</h1>
            <p>Período: <strong><?php echo $etiqueta_mes; ?></strong> &nbsp;·&nbsp;
               Generado: <strong><?php echo date('d/m/Y H:i'); ?></strong> &nbsp;·&nbsp;
               Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong></p>
        </div>
    </div>

    <!-- TARJETAS RESUMEN -->
    <div class="pdf-resumen">
        <div class="pdf-card azul">
            <div class="label">💰 Total cobrado</div>
            <div class="valor">RD$ <?php echo number_format((float) $resumen['total'], 2); ?></div>
        </div>
        <div class="pdf-card verde">
            <div class="label">🧾 Cobros del mes</div>
            <div class="valor"><?php echo (int) $resumen['cantidad']; ?></div>
        </div>
        <div class="pdf-card ambar">
            <div class="label">👥 Clientes cobrados</div>
            <div class="valor"><?php echo (int) $resumen['clientes_unicos']; ?></div>
        </div>
        <div class="pdf-card gris">
            <div class="label">📋 Total registros</div>
            <div class="valor"><?php echo count($cobros_detalle); ?></div>
        </div>
    </div>

    <!-- MÉTODOS DE PAGO -->
    <div class="pdf-metodos">
        <div class="pdf-metodo">💵 Efectivo<strong>RD$ <?php echo number_format((float) $resumen['total_efectivo'], 2); ?></strong></div>
        <div class="pdf-metodo">💳 Tarjeta<strong>RD$ <?php echo number_format((float) $resumen['total_tarjeta'], 2); ?></strong></div>
        <div class="pdf-metodo">🏦 Transferencia<strong>RD$ <?php echo number_format((float) $resumen['total_transferencia'], 2); ?></strong></div>
    </div>

    <!-- RANKING POR PLAN -->
    <?php if (!empty($cobros_por_plan)): ?>
    <?php $max_plan = max(array_column($cobros_por_plan, 'total')); if ($max_plan <= 0) $max_plan = 1; ?>
    <div class="pdf-ranking">
        <h3>Recaudación por plan</h3>
        <?php foreach ($cobros_por_plan as $cp): ?>
        <div class="pdf-ranking-fila">
            <span class="rf-nombre"><?php echo htmlspecialchars($cp['nombre_plan']); ?></span>
            <span class="rf-cantidad"><?php echo (int) $cp['cantidad']; ?> cobro<?php echo ((int)$cp['cantidad'] !== 1) ? 's' : ''; ?></span>
            <div class="rf-barra">
                <div class="rf-relleno" style="width:<?php echo round(($cp['total'] / $max_plan) * 100); ?>%;"></div>
            </div>
            <span class="rf-total">RD$ <?php echo number_format((float) $cp['total'], 2); ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- TABLA DE COBROS -->
    <div class="pdf-tabla-titulo">
        ≡ Listado de Cobros — <?php echo $etiqueta_mes; ?>
        <span style="font-weight:400; font-size:12px; color:#888; margin-left:8px;">
            (<?php echo count($cobros_detalle); ?> registro<?php echo count($cobros_detalle) !== 1 ? 's' : ''; ?>)
        </span>
    </div>

    <?php if (empty($cobros_detalle)): ?>
        <p style="color:#888; text-align:center; padding:20px;">No hay cobros para este período.</p>
    <?php else: ?>
    <table class="pdf-tabla">
        <thead>
            <tr>
                <th>Cliente</th>
                <th>Teléfono</th>
                <th>Plan</th>
                <th>Periodo</th>
                <th>Fecha cobro</th>
                <th>Método</th>
                <th>Monto</th>
                <th>Cajero</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($cobros_detalle as $d): ?>
            <tr>
                <td><strong><?php echo htmlspecialchars($d['nombre_cliente']); ?></strong></td>
                <td><?php echo htmlspecialchars($d['telefono_cliente'] ?? '—'); ?></td>
                <td><span class="badge-plan"><?php echo htmlspecialchars(strtoupper($d['nombre_plan'])); ?></span></td>
                <td style="white-space:nowrap;"><?php echo htmlspecialchars($d['periodo_inicio']); ?> → <?php echo htmlspecialchars($d['periodo_fin']); ?></td>
                <td><?php echo htmlspecialchars($d['fecha_cobro']); ?></td>
                <td><?php echo htmlspecialchars($d['metodo_pago']); ?></td>
                <td class="monto">RD$ <?php echo number_format((float) $d['monto'], 2); ?></td>
                <td><?php echo htmlspecialchars($d['usuario']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" style="text-align:right;">TOTAL DEL MES</td>
                <td class="monto" style="font-size:14px;">RD$ <?php echo number_format((float) $resumen['total'], 2); ?></td>
                <td></td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>

    <!-- PIE DE PÁGINA -->
    <div class="pdf-footer">
        <span>MI GIMNASIO — Sistema de Gestión</span>
        <span>Reporte generado el <?php echo date('d/m/Y \a \l\a\s H:i:s'); ?> por <?php echo htmlspecialchars($_SESSION['usuario']); ?></span>
    </div>

</body>
</html>