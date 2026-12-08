<?php
session_start();
if (!isset($_SESSION['usuario'])) { 
    header("Location: ../../login/login.php"); 
    exit(); 
}
require_once __DIR__ . '/../../config/conexion.php';

// Configuración de zona horaria
date_default_timezone_set('America/Santo_Domingo');

$usuario_actual = $_SESSION['usuario'] ?? 'Sistema';
$filtro_campo   = isset($_GET['campo']) ? $_GET['campo'] : 'Nombre';
$buscar         = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';

$campos_validos = ['Nombre', 'Cedula', 'Plan'];
if (!in_array($filtro_campo, $campos_validos)) $filtro_campo = 'Nombre';

// ── CONSTRUCCIÓN DE FILTROS SQL ──
$buscar_sql = '';
if ($buscar !== '') {
    $b = mysqli_real_escape_string($conexion, "%$buscar%");
    switch ($filtro_campo) {
        case 'Cedula': $buscar_sql = " AND pe.cedula LIKE '$b'"; break;
        case 'Plan':   $buscar_sql = " AND p.nombre LIKE '$b'"; break;
        default:       $buscar_sql = " AND (pe.nombre LIKE '$b' OR pe.nombre_dos LIKE '$b' OR pe.apellido_p LIKE '$b' OR pe.apellido_m LIKE '$b')"; break;
    }
}

// ── CONSULTA DE DATOS ──
$sql = "SELECT CONCAT_WS(' ', pe.nombre, pe.nombre_dos) AS nombre,
               CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS apellido,
               c.celular, pe.cedula,
               p.nombre AS plan,
               cxc.monto_total, cxc.monto_pagado, cxc.saldo_pendiente,
               COALESCE(NULLIF(cxc.estado,''),'Pendiente') AS estado,
               COALESCE(cxc.fecha_limite, cxc.periodo_fin) AS fecha_limite
        FROM cuentas_por_cobrar cxc
        INNER JOIN clientes c ON cxc.id_cliente = c.id_cliente
        INNER JOIN persona  pe ON c.id_persona = pe.id_persona
        INNER JOIN planes   p ON cxc.id_plan    = p.id_plan
        WHERE COALESCE(NULLIF(cxc.estado,''),'Pendiente') IN ('Pendiente','Parcial','Vencida')
          AND cxc.saldo_pendiente > 0
          $buscar_sql
        ORDER BY cxc.saldo_pendiente DESC, pe.apellido_p ASC";

$res = mysqli_query($conexion, $sql);
$rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];

$total_registros = count($rows);
$saldo_total_pendiente = 0.00;
foreach ($rows as $r) {
    $saldo_total_pendiente += floatval($r['saldo_pendiente']);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Balance Pendiente</title>
    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif;
            margin: 0;
            padding: 0;
        }

        body {
            background-color: #f4f6f8;
            padding: 20px 10px;
            color: #000;
        }

        .pdf-container {
            max-width: 850px;
            margin: 0 auto;
            background: #ffffff;
            padding: 25px 30px;
            border-radius: 6px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }

        .pdf-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            position: relative;
        }

        .pdf-logo {
            width: 50px;
            height: 50px;
        }

        .pdf-titulo {
            font-size: 21px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            width: 100%;
            text-align: center;
            margin-left: -50px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }

        table, th, td {
            border: 1px solid #333333;
        }

        th, td {
            padding: 6px 8px;
            text-align: left;
            font-size: 11.5px;
        }

        .info-tabla th.info-header {
            background-color: #f2f2f2;
            text-align: center;
            font-size: 12.5px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 6px;
        }

        .info-tabla td.label { width: 20%; font-weight: normal; }
        .info-tabla td.val { width: 30%; font-weight: bold; }

        .tabla-datos thead tr {
            background-color: #e63946 !important;
        }

        .tabla-datos th {
            color: #ffffff !important;
            font-weight: bold;
            text-align: center;
            font-size: 12px;
            padding: 7px 5px;
        }

        .tabla-datos td { font-size: 11px; }

        .col-center { text-align: center; }
        .txt-verde { color: #28a745; font-weight: bold; }
        .txt-rojo { color: #d9534f; font-weight: bold; }

        .resumen-container {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-top: 10px;
            margin-bottom: 20px;
        }

        .resumen-titulo {
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .resumen-tabla {
            width: 48%;
            margin-left: auto;
            margin-bottom: 0;
        }

        .resumen-tabla td.label { font-weight: bold; width: 50%; }
        .resumen-tabla td.val { font-weight: bold; text-align: center; width: 50%; }

        .pdf-footer-line {
            border-top: 1px solid #e63946;
            margin-top: 25px;
            margin-bottom: 8px;
        }

        .pdf-footer {
            text-align: center;
            font-size: 10.5px;
            font-style: italic;
            color: #777;
        }

        @media print {
            body {
                background-color: #ffffff;
                padding: 0;
            }
            .pdf-container {
                max-width: 100% !important;
                width: 100% !important;
                padding: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }
            @page {
                margin: 1.2cm;
                size: landscape;
            }
        }
    </style>
</head>
<body>

<div class="pdf-container">

    <!-- ENCABEZADO -->
    <div class="pdf-header">
        <svg class="pdf-logo" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M14 18H54L48 38H20L14 18Z" stroke="#e63946" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M8 10H14L20 38H48" stroke="#e63946" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="22" cy="48" r="4" fill="#e63946"/>
            <circle cx="44" cy="48" r="4" fill="#e63946"/>
            <path d="M30 24L34 20M34 20L38 24M34 20V32" stroke="#e63946" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <div class="pdf-titulo">REPORTE DE BALANCE PENDIENTE</div>
    </div>

    <!-- TABLA 1: INFORMACIÓN DEL REPORTE -->
    <table class="info-tabla">
        <thead>
            <tr>
                <th colspan="4" class="info-header">INFORMACION DEL REPORTE</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="label">Generado por:</td>
                <td class="val"><?php echo htmlspecialchars($usuario_actual); ?></td>
                <td class="label">Fecha:</td>
                <td class="val"><?php echo date('d/m/Y H:i:s'); ?></td>
            </tr>
            <tr>
                <td class="label">Filtro aplicado:</td>
                <td class="val"><?php echo htmlspecialchars($filtro_campo); ?></td>
                <td class="label">Valor buscado:</td>
                <td class="val"><?php echo htmlspecialchars($buscar === '' ? 'Todos' : $buscar); ?></td>
            </tr>
            <tr>
                <td class="label">Total Registros:</td>
                <td class="val"><?php echo $total_registros; ?></td>
                <td class="label">Saldo total pendiente:</td>
                <td class="val txt-rojo">RD$ <?php echo number_format($saldo_total_pendiente, 2); ?></td>
            </tr>
        </tbody>
    </table>

    <!-- TABLA 2: DATOS DE BALANCES -->
    <table class="tabla-datos">
        <thead>
            <tr>
                <th style="width: 23%;">Nombre</th>
                <th style="width: 12%;">Documento</th>
                <th style="width: 12%;">Teléfono</th>
                <th style="width: 15%;">Plan</th>
                <th style="width: 12%;">Vence</th>
                <th style="width: 11%;">Estado</th>
                <th style="width: 15%;">Saldo Pendiente</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="7" class="col-center">No se encontraron balances pendientes con el criterio de búsqueda.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): 
                    $saldo = floatval($r['saldo_pendiente']);
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['nombre'] . ' ' . $r['apellido']); ?></td>
                    <td class="col-center"><?php echo htmlspecialchars($r['cedula'] ?? '—'); ?></td>
                    <td class="col-center"><?php echo htmlspecialchars($r['celular'] ?? '—'); ?></td>
                    <td class="col-center"><?php echo htmlspecialchars($r['plan']); ?></td>
                    <td class="col-center"><?php echo htmlspecialchars($r['fecha_limite']); ?></td>
                    <td class="col-center"><?php echo htmlspecialchars($r['estado']); ?></td>
                    <td class="col-center txt-rojo">RD$ <?php echo number_format($saldo, 2); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- RESUMEN FINAL -->
    <div class="resumen-container">
        <div class="resumen-titulo">RESUMEN FINAL:</div>
        <table class="resumen-tabla">
            <tr>
                <td class="label">Total Clientes con Deuda:</td>
                <td class="val"><?php echo $total_registros; ?></td>
            </tr>
            <tr>
                <td class="label">Saldo Total Pendiente:</td>
                <td class="val txt-rojo">RD$ <?php echo number_format($saldo_total_pendiente, 2); ?></td>
            </tr>
        </table>
    </div>

    <!-- LÍNEA Y PIE DE PÁGINA -->
    <div class="pdf-footer-line"></div>
    <div class="pdf-footer">
        Reporte generado automáticamente por el Sistema - Módulo de Cuentas por Cobrar
    </div>

</div>

<script>
    window.onload = function() {
        window.print();
    };
</script>
</body>
</html>