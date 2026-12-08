<?php
session_start();
if (!isset($_SESSION['usuario'])) { header("Location: ../../login/login.php"); exit(); }
require_once __DIR__ . '/../../config/conexion.php';

$fecha_desde  = isset($_GET['desde']) ? $_GET['desde'] : date('Y-m-01');
$fecha_hasta  = isset($_GET['hasta']) ? $_GET['hasta'] : date('Y-m-d');
$buscar       = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';

$desde = mysqli_real_escape_string($conexion, $fecha_desde);
$hasta = mysqli_real_escape_string($conexion, $fecha_hasta);

$where_sql = "WHERE co.fecha_cobro BETWEEN '$desde' AND '$hasta'";
if ($buscar !== '') {
    $b = mysqli_real_escape_string($conexion, "%$buscar%");
    $where_sql .= " AND (pe.nombre LIKE '$b' OR pe.nombre_dos LIKE '$b' OR pe.apellido_p LIKE '$b' OR pe.apellido_m LIKE '$b' OR co.usuario LIKE '$b' OR p.nombre LIKE '$b' OR co.metodo_pago LIKE '$b')";
}

$sql = "SELECT co.fecha_cobro, co.metodo_pago, co.monto, co.usuario,
               p.nombre AS plan,
               CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) AS cliente
        FROM cobros co
        INNER JOIN planes   p ON co.id_plan    = p.id_plan
        INNER JOIN clientes c ON co.id_cliente = c.id_cliente
        INNER JOIN persona  pe ON c.id_persona = pe.id_persona
        $where_sql
        ORDER BY co.fecha_cobro DESC, co.id_cobro DESC";

$res  = mysqli_query($conexion, $sql);
if (!$res) die('Error SQL: ' . mysqli_error($conexion));
$rows = mysqli_fetch_all($res, MYSQLI_ASSOC);

$total_cobros = count($rows);
$total_monto  = array_sum(array_column($rows,'monto'));
$efectivo     = array_sum(array_map(fn($r)=>$r['metodo_pago']==='Efectivo'?$r['monto']:0, $rows));
$tarjeta      = array_sum(array_map(fn($r)=>$r['metodo_pago']==='Tarjeta'?$r['monto']:0, $rows));
$transfer     = array_sum(array_map(fn($r)=>$r['metodo_pago']==='Transferencia'?$r['monto']:0, $rows));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Cobros por Fecha</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            color: #222;
            margin: 0;
            padding: 20px;
            font-size: 13px;
            background-color: #fff;
        }

        .contenedor-reporte {
            max-width: 1050px;
            margin: 0 auto;
            border: 1px solid #e0e0e0;
            padding: 25px;
            border-radius: 6px;
            box-sizing: border-box;
        }

        /* ── CABECERA PRINCIPAL ── */
        .header-principal {
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            margin-bottom: 25px;
        }

        .header-principal .icono-carrito {
            position: absolute;
            left: 0;
            font-size: 26px;
            color: #e63946;
        }

        .header-principal h2 {
            margin: 0;
            color: #111;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        /* ── TABLA DE INFORMACIÓN GENERAL ── */
        .tabla-info-reporte {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 25px;
            font-size: 12px;
        }

        .tabla-info-reporte th {
            background-color: #f1f3f5;
            color: #111;
            text-align: center;
            padding: 8px;
            font-size: 11.5px;
            text-transform: uppercase;
            border: 1px solid #ccc;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .tabla-info-reporte td {
            padding: 7px 10px;
            border: 1px solid #ccc;
            color: #333;
        }

        .tabla-info-reporte td:nth-child(odd) {
            font-weight: 600;
            color: #333;
            width: 18%;
        }

        .tabla-info-reporte td:nth-child(even) {
            width: 32%;
        }

        /* ── TABLA DE DATOS PRINCIPAL ── */
        .tabla-datos {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 25px;
            font-size: 12px;
        }

        .tabla-datos thead tr {
            background-color: #e63946;
        }

        .tabla-datos th {
            color: #ffffff;
            padding: 9px 10px;
            font-weight: 700;
            font-size: 11px;
            text-transform: uppercase;
            border: 1px solid #e63946;
            text-align: left;
            letter-spacing: 0.4px;
            white-space: nowrap;
        }

        .tabla-datos td {
            padding: 8px 10px;
            border: 1px solid #ccc;
            color: #111;
            white-space: nowrap;
        }

        .tabla-datos tbody tr:nth-child(even) {
            background-color: #fcfcfc;
        }

        .badge-plan {
            background: #3b82f6;
            color: #fff;
            padding: 3px 8px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: 700;
            display: inline-block;
        }

        /* ── SECCIÓN DE RESUMEN FINAL ── */
        .contenedor-resumen {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
        }

        .resumen-titulo {
            font-size: 14px;
            font-weight: 700;
            color: #111;
            text-transform: uppercase;
            margin: 0;
        }

        .tabla-resumen {
            width: 340px;
            border-collapse: collapse;
            font-size: 12px;
        }

        .tabla-resumen td {
            border: 1px solid #ccc;
            padding: 7px 10px;
        }

        .tabla-resumen td:first-child {
            font-weight: 600;
            color: #111;
            background-color: #f9f9f9;
        }

        .tabla-resumen td:last-child {
            text-align: right;
            font-weight: 700;
            color: #111;
        }

        /* ── PIE DE PÁGINA ── */
        .footer-reporte {
            border-top: 1px solid #e63946;
            padding-top: 12px;
            text-align: center;
            font-size: 11px;
            color: #666;
            font-style: italic;
        }

        @media print {
            body { padding: 0; background: none; }
            .contenedor-reporte { border: none; padding: 0; width: 100%; max-width: 100%; }
            .no-print { display: none; }
        }
    </style>
</head>
<body onload="window.print();">

    <div class="contenedor-reporte">
        
        <!-- CABECERA -->
        <div class="header-principal">
            <span class="icono-carrito">🛒</span>
            <h2>Reporte de Cobros por Fecha</h2>
        </div>

        <!-- TABLA METADATOS -->
        <table class="tabla-info-reporte">
            <thead>
                <tr>
                    <th colspan="4">Informacion del Reporte</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Generado por:</td>
                    <td><strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong></td>
                    <td>Fecha:</td>
                    <td><strong><?php echo date('d/m/Y H:i:s'); ?></strong></td>
                </tr>
                <tr>
                    <td>Rango de fechas:</td>
                    <td><strong><?php echo htmlspecialchars($fecha_desde); ?> al <?php echo htmlspecialchars($fecha_hasta); ?></strong></td>
                    <td>Valor buscado:</td>
                    <td><strong><?php echo $buscar !== '' ? htmlspecialchars($buscar) : 'Ninguno'; ?></strong></td>
                </tr>
                <tr>
                    <td>Total transacciones:</td>
                    <td><strong><?php echo $total_cobros; ?></strong></td>
                    <td>Monto total cobrado:</td>
                    <td><strong style="color: #28a745;">RD$ <?php echo number_format($total_monto, 2); ?></strong></td>
                </tr>
            </tbody>
        </table>

        <!-- TABLA PRINCIPAL -->
        <table class="tabla-datos">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Cliente</th>
                    <th>Plan</th>
                    <th>Método de Pago</th>
                    <th>Monto</th>
                    <th>Cajero</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding: 25px; color: #777;">No se encontraron cobros en este rango de fechas.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo $r['fecha_cobro']; ?></td>
                        <td><strong><?php echo htmlspecialchars($r['cliente']); ?></strong></td>
                        <td><span class="badge-plan"><?php echo strtoupper(htmlspecialchars($r['plan'])); ?></span></td>
                        <td><?php echo htmlspecialchars($r['metodo_pago']); ?></td>
                        <td><strong>RD$ <?php echo number_format($r['monto'], 2); ?></strong></td>
                        <td><?php echo htmlspecialchars($r['usuario']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- RESUMEN FINAL -->
        <div class="contenedor-resumen">
            <h3 class="resumen-titulo">Resumen Final:</h3>
            <table class="tabla-resumen">
                <tr>
                    <td>Total Cobros:</td>
                    <td><?php echo $total_cobros; ?></td>
                </tr>
                <tr>
                    <td>Total Efectivo:</td>
                    <td style="color: #28a745;">RD$ <?php echo number_format($efectivo, 2); ?></td>
                </tr>
                <tr>
                    <td>Total Tarjeta:</td>
                    <td style="color: #28a745;">RD$ <?php echo number_format($tarjeta, 2); ?></td>
                </tr>
                <tr>
                    <td>Total Transferencia:</td>
                    <td style="color: #28a745;">RD$ <?php echo number_format($transfer, 2); ?></td>
                </tr>
                <tr>
                    <td><strong>Monto Total General:</strong></td>
                    <td><strong style="color: #e63946;">RD$ <?php echo number_format($total_monto, 2); ?></strong></td>
                </tr>
            </table>
        </div>

        <!-- PIE DE PÁGINA -->
        <div class="footer-reporte">
            Reporte generado automáticamente por el Sistema de Ventas
        </div>

    </div>

</body>
</html>