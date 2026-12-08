<?php
session_start();
if (!isset($_SESSION['usuario'])) { header("Location: ../../login/login.php"); exit(); }
require_once __DIR__ . '/../../config/conexion.php';

$filtro   = isset($_GET['estado']) ? $_GET['estado'] : 'Todos';
$busqueda = isset($_GET['busqueda']) ? trim($_GET['busqueda']) : '';

$where = "WHERE COALESCE(NULLIF(cxc.estado,''),'Pendiente') IN ('Pendiente','Parcial','Vencida') AND cxc.saldo_pendiente > 0";
if ($filtro === 'Pendiente') $where .= " AND COALESCE(NULLIF(cxc.estado,''),'Pendiente') IN ('Pendiente','Parcial')";
if ($filtro === 'Vencida')   $where .= " AND COALESCE(NULLIF(cxc.estado,''),'Pendiente') = 'Vencida'";

if ($busqueda !== '') {
    $b_esc = mysqli_real_escape_string($conexion, $busqueda);
    $where .= " AND (pe.nombre LIKE '%$b_esc%' OR pe.nombre_dos LIKE '%$b_esc%' OR pe.apellido_p LIKE '%$b_esc%' OR pe.apellido_m LIKE '%$b_esc%' OR c.celular LIKE '%$b_esc%' OR p.nombre LIKE '%$b_esc%')";
}

$sql = "SELECT CONCAT_WS(' ', pe.nombre, pe.nombre_dos) AS nombre,
                   CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS apellido,
                   c.celular,
               p.nombre AS plan,
               cxc.periodo_inicio, cxc.periodo_fin,
               cxc.monto_total, cxc.monto_pagado, cxc.saldo_pendiente,
               COALESCE(NULLIF(cxc.estado,''),'Pendiente') AS estado,
               COALESCE(NULLIF(cxc.fecha_limite,''), cxc.periodo_fin) AS vence,
               DATEDIFF(CURDATE(), COALESCE(NULLIF(cxc.fecha_limite,''), cxc.periodo_fin)) AS dias_vencido
        FROM cuentas_por_cobrar cxc
        INNER JOIN clientes c ON cxc.id_cliente = c.id_cliente
        INNER JOIN persona  pe ON c.id_persona = pe.id_persona
        INNER JOIN planes   p ON cxc.id_plan    = p.id_plan
        $where
        ORDER BY dias_vencido DESC, cxc.saldo_pendiente DESC";

$rows = mysqli_fetch_all(mysqli_query($conexion, $sql) ?: (die('<pre style="color:red">Error: '.mysqli_error($conexion).'</pre>')), MYSQLI_ASSOC);

$total_pend   = array_sum(array_column($rows,'saldo_pendiente'));
$vencidas     = count(array_filter($rows, fn($r)=>$r['estado']==='Vencida'));
$pendientes   = count($rows) - $vencidas;
$total_reg    = count($rows);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Cargos Pendientes - PDF</title>
    <style>
        body { 
            font-family: Arial, sans-serif; 
            color: #222; 
            margin: 0; 
            padding: 20px 0;
            font-size: 13px; 
            background-color: #f8fafc;
        }

        .report-wrapper {
            max-width: 900px;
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

        .tabla-principal {
            margin-top: 10px;
            margin-bottom: 20px;
        }

        .tabla-principal th { 
            background-color: #e63946 !important; 
            color: #fff !important; 
            padding: 10px 8px; 
            font-size: 11px; 
            text-transform: uppercase; 
            text-align: left; 
            border: none;
        }

        .tabla-principal td { 
            padding: 9px 8px; 
            border-bottom: 1px solid #e2e8f0; 
            font-size: 11.5px; 
            color: #111; 
        }

        .tabla-principal tr:nth-child(even) { 
            background-color: #f8fafc; 
        }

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

    <div class="header-container">
        <div class="header-title-row">
            📋 REPORTE DE CARGOS PENDIENTES Y VENCIDOS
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
                    <td style="width: 32%; white-space: nowrap;"><?php echo date('d/m/Y H:i:s'); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Filtro estado:</td>
                    <td><?php echo htmlspecialchars($filtro); ?></td>
                    <td style="font-weight: bold;">Búsqueda:</td>
                    <td><?php echo $busqueda !== '' ? htmlspecialchars($busqueda) : 'Ninguna'; ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Total registros:</td>
                    <td><?php echo number_format($total_reg); ?></td>
                    <td style="font-weight: bold;">Monto total por cobrar:</td>
                    <td style="font-weight: bold; color: #e63946;">RD$ <?php echo number_format($total_pend, 2); ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <table class="tabla-principal">
        <thead>
            <tr>
                <th style="width: 16%;">Cliente</th>
                <th style="width: 11%; white-space: nowrap;">Teléfono</th>
                <th style="width: 10%; white-space: nowrap;">Plan</th>
                <th style="width: 22%; white-space: nowrap; text-align: center;">Periodo</th>
                <th style="width: 10%; white-space: nowrap;">Saldo</th>
                <th style="width: 10%; white-space: nowrap;">Vence</th>
                <th style="width: 10%; text-align: center; white-space: nowrap;">Días vencido</th>
                <th style="width: 11%; white-space: nowrap; text-align: center;">Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php if(empty($rows)): ?>
                <tr><td colspan="8" style="text-align:center; padding:20px; color:#888;">No hay cargos pendientes.</td></tr>
            <?php else: foreach($rows as $r):
                $dias_v = (int)$r['dias_vencido'];
                $color_est = $r['estado']==='Vencida' ? '#e63946' : ($r['estado']==='Parcial' ? '#e67e22' : '#f39c12');
            ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($r['nombre'].' '.$r['apellido']); ?></strong></td>
                    <td style="white-space: nowrap;"><?php echo htmlspecialchars($r['celular']??'—'); ?></td>
                    <td style="white-space: nowrap;"><span style="font-weight: bold; color: #555;"><?php echo strtoupper(htmlspecialchars($r['plan'])); ?></span></td>
                    <td style="white-space: nowrap; text-align: center; font-size: 11px;"><?php echo $r['periodo_inicio'].' → '.$r['periodo_fin']; ?></td>
                    <td style="white-space: nowrap;"><strong style="color:#e63946;">RD$ <?php echo number_format($r['saldo_pendiente'], 2); ?></strong></td>
                    <td style="white-space: nowrap;"><?php echo $r['vence']; ?></td>
                    <td style="text-align: center; white-space: nowrap;">
                        <?php if($dias_v > 0): ?>
                            <span style="background:#e63946;color:#fff;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600;"><?php echo $dias_v; ?> días</span>
                        <?php else: ?>
                            <span style="color:#28a745;font-weight:600;">Al día</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align: center; white-space: nowrap;"><span style="background:<?php echo $color_est; ?>;color:#fff;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:600;"><?php echo $r['estado']; ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <div class="bottom-container">
        <div class="bottom-left">
            RESUMEN FINAL:
        </div>
        <div class="bottom-right">
            <table class="resumen-table">
                <tr>
                    <td style="font-weight: bold; color: #333; width: 60%;">Total Registros:</td>
                    <td style="text-align: right; font-weight: bold; width: 40%;"><?php echo number_format($total_reg); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold; color: #333;">Total Pendientes:</td>
                    <td style="text-align: right; font-weight: bold;"><?php echo number_format($pendientes); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold; color: #333;">Total Vencidos:</td>
                    <td style="text-align: right; font-weight: bold; color: #e63946;"><?php echo number_format($vencidas); ?></td>
                </tr>
                <tr>
                    <td style="font-weight: bold; color: #111; background: #f8fafc;">Monto Total por Cobrar:</td>
                    <td style="text-align: right; font-weight: bold; color: #e63946; background: #f8fafc;">RD$ <?php echo number_format($total_pend, 2); ?></td>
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