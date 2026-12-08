<?php
session_start();
if (!isset($_SESSION['usuario'])) { header("Location: ../../login/login.php"); exit(); }
require_once __DIR__ . '/../../config/conexion.php';

$fecha_desde  = isset($_GET['desde']) ? $_GET['desde'] : date('Y-m-01');
$fecha_hasta  = isset($_GET['hasta']) ? $_GET['hasta'] : date('Y-m-d');
$buscar       = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';

$desde = mysqli_real_escape_string($conexion, $fecha_desde);
$hasta = mysqli_real_escape_string($conexion, $fecha_hasta);

$where_sql = "WHERE v.fecha BETWEEN '$desde' AND '$hasta' AND v.estado = 'Aceptado'";
if ($buscar !== '') {
    $b = mysqli_real_escape_string($conexion, "%$buscar%");
    $where_sql .= " AND (pe.nombre LIKE '$b' OR pe.nombre_dos LIKE '$b' OR pe.apellido_p LIKE '$b' OR pe.apellido_m LIKE '$b' OR v.tipo_pago LIKE '$b')";
}

// Obtener todos los registros filtrados para el reporte PDF completo
$sql = "SELECT v.fecha, v.total, v.tipo_pago, v.estado,
               CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) AS cliente,
               COUNT(dv.id_venta_detalle) AS cant_productos
        FROM ventas v
        LEFT JOIN clientes c ON v.id_cliente = c.id_cliente
        LEFT JOIN persona  pe ON c.id_persona = pe.id_persona
        LEFT JOIN venta_detalle dv ON dv.id_venta = v.id_venta
        $where_sql
        GROUP BY v.id_venta
        ORDER BY v.fecha DESC";

$res  = mysqli_query($conexion, $sql);
$rows = mysqli_fetch_all($res, MYSQLI_ASSOC);

$total_transacciones = count($rows);
$total_monto         = array_sum(array_column($rows,'total'));
$efectivo            = array_sum(array_map(fn($r)=>$r['tipo_pago']==='Efectivo'?$r['total']:0, $rows));
$tarjeta             = array_sum(array_map(fn($r)=>$r['tipo_pago']==='Tarjeta'?$r['total']:0, $rows));
$transfer            = array_sum(array_map(fn($r)=>$r['tipo_pago']==='Transferencia'?$r['total']:0, $rows));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Ventas por Fecha - PDF</title>
    <style>
        body { 
            font-family: Arial, sans-serif; 
            color: #222; 
            margin: 0; 
            padding: 20px 0;
            font-size: 13px; 
            background-color: #f8fafc;
        }

        /* ── CONTENEDOR PRINCIPAL LIMITADO EN ANCHO ── */
        .report-wrapper {
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            padding: 25px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.02);
        }
        
        .header-container {
            border: 1px solid #dcdcdc;
            border-radius: 4px;
            margin-bottom: 20px;
            background: #fff;
        }

        .header-title-row {
            text-align: center;
            padding: 15px 10px 10px 10px;
            font-size: 18px;
            font-weight: bold;
            color: #111;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .info-table, .tabla-principal, .resumen-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table th {
            background-color: #e9ecef;
            color: #333;
            font-size: 11px;
            text-transform: uppercase;
            text-align: center;
            padding: 6px;
            border: 1px solid #dcdcdc;
            letter-spacing: 0.5px;
        }

        .info-table td {
            padding: 6px 10px;
            border: 1px solid #dcdcdc;
            font-size: 12px;
            color: #333;
        }

        /* Tabla Principal de Datos */
        .tabla-principal {
            margin-top: 10px;
            margin-bottom: 20px;
        }

        .tabla-principal th { 
            background-color: #e63946 !important; 
            color: #fff !important; 
            padding: 10px 12px; 
            font-size: 11px; 
            text-transform: uppercase; 
            text-align: left; 
            border: none;
        }

        .tabla-principal td { 
            padding: 9px 12px; 
            border-bottom: 1px solid #e2e8f0; 
            font-size: 12px; 
            color: #111; 
        }

        .tabla-principal tr:nth-child(even) { 
            background-color: #f8fafc; 
        }

        .badge-estado {
            background: #28a745;
            color: #fff;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }

        /* Contenedor inferior para alinear Resumen Final a la derecha */
        .bottom-container {
            width: 100%;
            margin-top: 20px;
            display: table;
        }

        .bottom-left {
            display: table-cell;
            vertical-align: top;
            font-weight: bold;
            font-size: 14px;
            color: #111;
            width: 50%;
        }

        .bottom-right {
            display: table-cell;
            vertical-align: top;
            width: 50%;
        }

        .resumen-table {
            border: 1px solid #dcdcdc;
        }

        .resumen-table td {
            padding: 7px 12px;
            border: 1px solid #dcdcdc;
            font-size: 12px;
        }

        .footer-line {
            margin-top: 30px;
            border-top: 1px solid #e63946;
            padding-top: 8px;
            text-align: center;
            font-size: 11px;
            color: #666;
            font-style: italic;
        }

        @media print {
            body { background: #fff; padding: 0; }
            .report-wrapper { border: none; box-shadow: none; padding: 0; max-width: 100%; }
            .no-print { display: none; }
        }
    </style>
</head>
<body onload="window.print();">

<div class="report-wrapper">

    <!-- CAJA DE CABECERA E INFORMACIÓN -->
    <div class="header-container">
        <div class="header-title-row">
            🛒 REPORTE DE VENTAS POR FECHA
        </div>
        <table class="info-table">
            <thead>
                <tr>
                    <th colspan="4">Información del Reporte</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="width: 18%; font-weight: bold;">Generado por:</td>
                    <td style="width: 32%;"><?php echo htmlspecialchars($_SESSION['usuario']); ?></td>
                    <td style="width: 18%; font-weight: bold;">Fecha:</td>
                    <td style="width: 32%;"><?php echo date('d/m/Y H:i:s'); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Rango de fechas:</td>
                    <td><?php echo htmlspecialchars($fecha_desde); ?> al <?php echo htmlspecialchars($fecha_hasta); ?></td>
                    <td style="font-weight: bold;">Valor buscado:</td>
                    <td><?php echo $buscar !== '' ? htmlspecialchars($buscar) : '<em>Ninguno</em>'; ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Total transacciones:</td>
                    <td><?php echo number_format($total_transacciones); ?></td>
                    <td style="font-weight: bold;">Monto total vendido:</td>
                    <td style="font-weight: bold; color: #28a745;">RD$ <?php echo number_format($total_monto, 2); ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- TABLA PRINCIPAL DE REGISTROS -->
    <table class="tabla-principal">
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Cliente</th>
                <th style="text-align:center;">Productos</th>
                <th>Tipo Pago</th>
                <th>Total</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php if(empty($rows)): ?>
                <tr><td colspan="6" style="text-align:center; padding:20px; color:#888;">No hay ventas registradas en este período.</td></tr>
            <?php else: foreach($rows as $r): ?>
                <tr>
                    <td><?php echo $r['fecha']; ?></td>
                    <td><strong><?php echo htmlspecialchars($r['cliente'] ?? 'Cliente general'); ?></strong></td>
                    <td style="text-align:center;"><?php echo (int)$r['cant_productos']; ?></td>
                    <td><?php echo htmlspecialchars($r['tipo_pago']); ?></td>
                    <td><strong>RD$ <?php echo number_format($r['total'], 2); ?></strong></td>
                    <td><span class="badge-estado"><?php echo htmlspecialchars($r['estado']); ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <!-- SECCIÓN INFERIOR: RESUMEN FINAL -->
    <div class="bottom-container">
        <div class="bottom-left">
            RESUMEN FINAL:
        </div>
        <div class="bottom-right">
            <table class="resumen-table">
                <tr>
                    <td style="font-weight: bold; color: #333; width: 60%;">Total Ventas:</td>
                    <td style="text-align: right; font-weight: bold; width: 40%;"><?php echo number_format($total_transacciones); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold; color: #333;">Total Efectivo:</td>
                    <td style="text-align: right; color: #28a745; font-weight: bold;">RD$ <?php echo number_format($efectivo, 2); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold; color: #333;">Total Tarjeta:</td>
                    <td style="text-align: right; color: #28a745; font-weight: bold;">RD$ <?php echo number_format($tarjeta, 2); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold; color: #333;">Total Transferencia:</td>
                    <td style="text-align: right; color: #28a745; font-weight: bold;">RD$ <?php echo number_format($transfer, 2); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold; color: #111; background: #f8fafc;">Monto Total General:</td>
                    <td style="text-align: right; font-weight: bold; color: #dc2626; background: #f8fafc;">RD$ <?php echo number_format($total_monto, 2); ?></td>
                </tr>
            </table>
        </div>
    </div>

    <div class="footer-line">
        Reporte generado automáticamente por el Sistema de Ventas
    </div>

</div>

</body>
</html>