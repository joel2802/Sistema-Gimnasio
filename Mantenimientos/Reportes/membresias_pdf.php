<?php
session_start();
if (!isset($_SESSION['usuario'])) { header("Location: ../../login/login.php"); exit(); }
require_once __DIR__ . '/../../config/conexion.php';

$buscar        = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';
$filtro_estado = isset($_GET['estado']) ? $_GET['estado'] : 'Todos';

$where_sql = "WHERE 1=1";
if ($filtro_estado === 'Activa')  { $where_sql .= " AND s.estado = 'Activo' AND s.fecha_vencimiento >= CURDATE()"; }
if ($filtro_estado === 'Vencida') { $where_sql .= " AND (s.estado IN ('Inactivo','Vencido') OR s.fecha_vencimiento < CURDATE())"; }

if ($buscar !== '') {
    $b = mysqli_real_escape_string($conexion, "%$buscar%");
    $where_sql .= " AND (pe.nombre LIKE '$b' OR pe.nombre_dos LIKE '$b' OR pe.apellido_p LIKE '$b' OR pe.apellido_m LIKE '$b' OR pe.cedula LIKE '$b' OR p.nombre LIKE '$b')";
}

$sql = "SELECT s.id_servicio, s.fecha_inicio, s.fecha_vencimiento, s.estado AS estado_servicio,
               CONCAT_WS(' ', pe.nombre, pe.nombre_dos) AS nombre,
               CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS apellido,
               c.celular, pe.cedula,
               p.nombre AS plan, p.precio,
               DATEDIFF(s.fecha_vencimiento, CURDATE()) AS dias_restantes
        FROM servicios s
        INNER JOIN clientes c ON s.id_cliente = c.id_cliente
        INNER JOIN persona  pe ON c.id_persona = pe.id_persona
        INNER JOIN planes   p ON s.id_plan = p.id_plan
        $where_sql
        ORDER BY dias_restantes ASC, pe.apellido_p ASC";

$res  = mysqli_query($conexion, $sql);
if (!$res) die('Error SQL: ' . mysqli_error($conexion));
$rows = mysqli_fetch_all($res, MYSQLI_ASSOC);

$total_membresias = count($rows);
$activas_count = 0;
$vencidas_count = 0;

foreach ($rows as $r) {
    $dias = (int)$r['dias_restantes'];
    $es_activa = ($r['estado_servicio'] === 'Activo' && $dias >= 0);
    if ($es_activa) {
        $activas_count++;
    } else {
        $vencidas_count++;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Membresías</title>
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
            max-width: 1050px; /* Ancho ampliado para evitar saltos de línea en fechas */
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
            white-space: nowrap; /* Evita que las fechas o nombres se partan en varias líneas */
        }

        .tabla-datos tbody tr:nth-child(even) {
            background-color: #fcfcfc;
        }

        /* ── BADGES Y ETIQUETAS ── */
        .badge {
            padding: 3px 8px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: 700;
            color: #fff;
            display: inline-block;
            text-align: center;
        }
        .bg-verde { background: #28a745; }
        .bg-rojo { background: #dc3545; }
        .bg-naranja { background: #ea580c; }
        .bg-amarillo { background: #f59e0b; }
        .bg-plan { background: #3b82f6; }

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
            width: 320px;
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
            <h2>Reporte de Membresías</h2>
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
                    <td>Filtro aplicado:</td>
                    <td><strong><?php echo htmlspecialchars($filtro_estado); ?></strong></td>
                    <td>Valor buscado:</td>
                    <td><strong><?php echo $buscar !== '' ? htmlspecialchars($buscar) : 'Ninguno'; ?></strong></td>
                </tr>
                <tr>
                    <td>Total membresías:</td>
                    <td><strong><?php echo $total_membresias; ?></strong></td>
                    <td>Activas / Vencidas:</td>
                    <td><strong><?php echo $activas_count; ?> / <?php echo $vencidas_count; ?></strong></td>
                </tr>
            </tbody>
        </table>

        <!-- TABLA PRINCIPAL -->
        <table class="tabla-datos">
            <thead>
                <tr>
                    <th>Cliente</th>
                    <th>Cédula</th>
                    <th>Teléfono</th>
                    <th>Plan</th>
                    <th>Inicio</th>
                    <th>Vencimiento</th>
                    <th style="text-align:center;">Días Restantes</th>
                    <th style="text-align:center;">Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="8" style="text-align:center; padding: 25px; color: #777;">No se encontraron registros de membresías.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): 
                        $dias = (int)$r['dias_restantes'];
                        if ($dias < 0) {
                            $cls_dias = 'bg-rojo'; $txt_dias = 'Vencida';
                        } elseif ($dias <= 7) {
                            $cls_dias = 'bg-naranja'; $txt_dias = $dias . ' días';
                        } elseif ($dias <= 30) {
                            $cls_dias = 'bg-amarillo'; $txt_dias = $dias . ' días';
                        } else {
                            $cls_dias = 'bg-verde'; $txt_dias = $dias . ' días';
                        }

                        $es_activa = ($r['estado_servicio'] === 'Activo' && $dias >= 0);
                        $cls_estado = $es_activa ? 'bg-verde' : 'bg-rojo';
                        $txt_estado = $es_activa ? 'Activa' : 'Vencida';
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($r['nombre'] . ' ' . $r['apellido']); ?></strong></td>
                        <td><?php echo htmlspecialchars($r['cedula'] ?? '—'); ?></td>
                        <td><?php echo htmlspecialchars($r['celular'] ?? '—'); ?></td>
                        <td><span class="badge bg-plan"><?php echo strtoupper(htmlspecialchars($r['plan'])); ?></span></td>
                        <td><?php echo $r['fecha_inicio']; ?></td>
                        <td><?php echo $r['fecha_vencimiento']; ?></td>
                        <td style="text-align:center;"><span class="badge <?php echo $cls_dias; ?>"><?php echo $txt_dias; ?></span></td>
                        <td style="text-align:center;"><span class="badge <?php echo $cls_estado; ?>"><?php echo $txt_estado; ?></span></td>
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
                    <td>Total Membresías:</td>
                    <td><?php echo $total_membresias; ?></td>
                </tr>
                <tr>
                    <td>Total Activas:</td>
                    <td style="color: #28a745;"><?php echo $activas_count; ?></td>
                </tr>
                <tr>
                    <td>Total Vencidas:</td>
                    <td style="color: #dc3545;"><?php echo $vencidas_count; ?></td>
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