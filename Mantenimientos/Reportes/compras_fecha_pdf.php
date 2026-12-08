<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}
require_once __DIR__ . '/../../config/conexion.php';

date_default_timezone_set('America/Santo_Domingo');

$usuario_actual = $_SESSION['usuario'] ?? 'Sistema';
$fecha_desde    = isset($_GET['desde']) ? $_GET['desde'] : date('Y-m-01');
$fecha_hasta    = isset($_GET['hasta']) ? $_GET['hasta'] : date('Y-m-d');

$desde = mysqli_real_escape_string($conexion, $fecha_desde);
$hasta = mysqli_real_escape_string($conexion, $fecha_hasta);

// ── CONSULTA PRINCIPAL ──
$sql = "SELECT c.id_compra AS id, c.fecha, c.total, c.estado,
               pr.nombre_empresa AS proveedor,
               COUNT(dc.id_compra_detalle) AS cant_productos
        FROM compras c
        LEFT JOIN proveedores    pr ON c.id_proveedor = pr.id_proveedor
        LEFT JOIN compra_detalle dc ON dc.id_compra   = c.id_compra
        WHERE c.fecha BETWEEN '$desde' AND '$hasta'
        GROUP BY c.id_compra
        ORDER BY c.fecha DESC";

$res  = mysqli_query($conexion, $sql);
$rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];

$total_registros = count($rows);
$total_monto     = array_sum(array_column($rows, 'total'));
$total_pagadas   = count(array_filter($rows, fn($r) => $r['estado'] === 'Aceptado'));
$total_anul      = count(array_filter($rows, fn($r) => $r['estado'] === 'Anulado'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Compras por Fecha</title>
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

        /* ── ENCABEZADO ── */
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

        /* ── TABLAS GENERALES ── */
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

        /* ── TABLA INFO ── */
        .info-tabla th.info-header {
            background-color: #f2f2f2;
            text-align: center;
            font-size: 12.5px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 6px;
        }

        .info-tabla td.label { width: 20%; font-weight: normal; }
        .info-tabla td.val   { width: 30%; font-weight: bold;   }

        /* ── TABLA DATOS ── */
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

        /* ── BADGES ── */
        .badge-pdf {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .badge-verde  { background: #d4edda; color: #28a745; }
        .badge-rojo   { background: #fdecea; color: #e63946; }

        /* ── VALORES ── */
        .txt-azul  { color: #2f6fed; font-weight: bold; }
        .txt-verde { color: #28a745; font-weight: bold; }
        .txt-rojo  { color: #d9534f; font-weight: bold; }

        /* ── RESUMEN ── */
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
        .resumen-tabla td.val   { font-weight: bold; text-align: center; width: 50%; }

        /* ── FOOTER ── */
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
            <!-- Caja / paquete -->
            <rect x="12" y="28" width="40" height="26" rx="2"
                  stroke="#e63946" stroke-width="3" stroke-linejoin="round"/>
            <polyline points="12,28 32,12 52,28"
                      stroke="#e63946" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            <line x1="32" y1="28" x2="32" y2="54"
                  stroke="#e63946" stroke-width="2" stroke-linecap="round"/>
            <line x1="12" y1="28" x2="52" y2="28"
                  stroke="#e63946" stroke-width="2" stroke-linecap="round"/>
            <!-- Flecha hacia abajo (compra/entrada) -->
            <line x1="44" y1="10" x2="44" y2="22"
                  stroke="#e63946" stroke-width="3" stroke-linecap="round"/>
            <polyline points="40,18 44,22 48,18"
                      stroke="#e63946" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <div class="pdf-titulo">REPORTE DE COMPRAS POR FECHA</div>
    </div>

    <!-- TABLA 1: INFORMACIÓN DEL REPORTE -->
    <table class="info-tabla">
        <thead>
            <tr>
                <th colspan="4" class="info-header">INFORMACIÓN DEL REPORTE</th>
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
                <td class="label">Período desde:</td>
                <td class="val"><?php echo date('d/m/Y', strtotime($fecha_desde)); ?></td>
                <td class="label">Período hasta:</td>
                <td class="val"><?php echo date('d/m/Y', strtotime($fecha_hasta)); ?></td>
            </tr>
            <tr>
                <td class="label">Total Órdenes:</td>
                <td class="val"><?php echo $total_registros; ?></td>
                <td class="label">Monto total compras:</td>
                <td class="val txt-azul">RD$ <?php echo number_format($total_monto, 2); ?></td>
            </tr>
        </tbody>
    </table>

    <!-- TABLA 2: DATOS DE COMPRAS -->
    <table class="tabla-datos">
        <thead>
            <tr>
                <th style="width:8%;">#</th>
                <th style="width:16%;">Fecha</th>
                <th style="width:25%;">Proveedor</th>
                <th style="width:12%;">Productos</th>
                <th style="width:18%;">Total</th>
                <th style="width:11%;">Estado</th>

            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="6" class="col-center">
                        No se encontraron compras en el período seleccionado.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $i => $r):
                    $pagada = $r['estado'] === 'Aceptado';
                ?>
                <tr>
                    <td class="col-center"><?php echo $i + 1; ?></td>
                    <td class="col-center"><?php echo date('d/m/Y', strtotime($r['fecha'])); ?></td>
                    <td><?php echo htmlspecialchars($r['proveedor'] ?? '—'); ?></td>
                    <td class="col-center"><?php echo (int)$r['cant_productos']; ?></td>
                    <td class="col-center txt-azul">RD$ <?php echo number_format($r['total'], 2); ?></td>
                    <td class="col-center">
                        <span class="badge-pdf <?php echo $pagada ? 'badge-verde' : 'badge-rojo'; ?>">
                            <?php echo htmlspecialchars($r['estado']); ?>
                        </span>
                    </td>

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
                <td class="label">Total Órdenes de Compra:</td>
                <td class="val"><?php echo $total_registros; ?></td>
            </tr>
            <tr>
                <td class="label">Órdenes Aceptadas:</td>
                <td class="val txt-verde"><?php echo $total_pagadas; ?></td>
            </tr>
            <tr>
                <td class="label">Órdenes Anuladas:</td>
                <td class="val txt-rojo"><?php echo $total_anul; ?></td>
            </tr>
            <tr>
                <td class="label">Monto Total Compras:</td>
                <td class="val txt-azul">RD$ <?php echo number_format($total_monto, 2); ?></td>
            </tr>
        </table>
    </div>

    <!-- PIE DE PÁGINA -->
    <div class="pdf-footer-line"></div>
    <div class="pdf-footer">
        Reporte generado automáticamente por el Sistema — Módulo de Compras
    </div>

</div>

<script>
    window.onload = function () {
        window.print();
    };
</script>
</body>
</html>