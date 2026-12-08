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
$campo_filtro   = isset($_GET['campo']) ? $_GET['campo'] : 'Nombre';
$buscar         = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';
$filtro_estado  = isset($_GET['estado']) ? $_GET['estado'] : 'Todos';

$campos_validos = ['Nombre', 'Cédula', 'Teléfono', 'Correo', 'Sexo', 'Estado'];
if (!in_array($campo_filtro, $campos_validos)) $campo_filtro = 'Nombre';

// ── CONSTRUCCIÓN DE FILTROS SQL ──
$where = "WHERE 1=1 AND c.estado <> 'eliminado'";
if ($filtro_estado === 'Activo')   $where .= " AND c.estado = 'Activo'";
if ($filtro_estado === 'Inactivo') $where .= " AND c.estado = 'Inactivo'";

if ($buscar !== '') {
    $b = mysqli_real_escape_string($conexion, "%$buscar%");
    switch ($campo_filtro) {
        case 'Nombre':   $where .= " AND (CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) LIKE '$b' OR CONCAT_WS(' ', pe.apellido_p, pe.apellido_m, pe.nombre, pe.nombre_dos) LIKE '$b')"; break;
        case 'Cédula':   $where .= " AND pe.cedula LIKE '$b'"; break;
        case 'Teléfono': $where .= " AND c.celular LIKE '$b'"; break;
        case 'Correo':   $where .= " AND pe.email LIKE '$b'"; break;
        case 'Sexo':     $where .= " AND pe.sexo LIKE '$b'"; break;
        case 'Estado':   $where .= " AND c.estado LIKE '$b'"; break;
    }
}

// ── CONSULTA DE DATOS UNIFICADA (CUENTAS POR COBRAR Y SERVICIOS) ──
$sql = "SELECT c.id_cliente, c.celular, c.estado,
               CONCAT_WS(' ', pe.nombre, pe.nombre_dos) AS nombre,
               CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS apellido,
               pe.cedula, pe.email AS correo, pe.sexo,
               COALESCE(COUNT(DISTINCT s.id_servicio), 0) AS total_facturas,
               COALESCE(SUM(CASE WHEN cxc.saldo_pendiente > 0 AND cxc.estado != 'Pagada' THEN 1 ELSE 0 END), 0) AS total_pendientes,
               COALESCE(SUM(CASE WHEN cxc.estado != 'Pagada' THEN cxc.saldo_pendiente ELSE 0 END), 0.00) AS saldo_cliente
        FROM clientes c
        INNER JOIN persona pe ON c.id_persona = pe.id_persona
        LEFT JOIN servicios s ON s.id_cliente = c.id_cliente
        LEFT JOIN cuentas_por_cobrar cxc ON cxc.id_servicio = s.id_servicio
        $where
        GROUP BY c.id_cliente, pe.id_persona
        ORDER BY pe.apellido_p ASC, pe.nombre ASC";

$res = mysqli_query($conexion, $sql);

// Fallback en caso de que la tabla cuentas_por_cobrar varíe su estructura
if (!$res) {
    $sql = "SELECT c.id_cliente, c.celular, c.estado,
               CONCAT_WS(' ', pe.nombre, pe.nombre_dos) AS nombre,
               CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS apellido,
               pe.cedula, pe.email AS correo, pe.sexo,
                   COALESCE(COUNT(DISTINCT s.id_servicio), 0) AS total_facturas,
                   0 AS total_pendientes,
                   0.00 AS saldo_cliente
            FROM clientes c
            INNER JOIN persona pe ON c.id_persona = pe.id_persona
            LEFT JOIN servicios s ON s.id_cliente = c.id_cliente
            $where
            GROUP BY c.id_cliente, pe.id_persona
            ORDER BY pe.apellido_p ASC, pe.nombre ASC";
    $res = mysqli_query($conexion, $sql);
}

$rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];

$total_clientes = count($rows);
$saldo_total_pendiente = 0.00;
foreach ($rows as $r) {
    $saldo_total_pendiente += floatval($r['saldo_cliente'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Clientes</title>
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
            max-width: 780px;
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

        .info-tabla td.label {
            width: 20%;
            font-weight: normal;
        }

        .info-tabla td.val {
            width: 30%;
            font-weight: bold;
        }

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

        .tabla-datos td {
            font-size: 11px;
        }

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

        .resumen-tabla td.label {
            font-weight: bold;
            width: 50%;
        }

        .resumen-tabla td.val {
            font-weight: bold;
            text-align: center;
            width: 50%;
        }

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
                size: portrait;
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
        <div class="pdf-titulo">REPORTE DE CLIENTES</div>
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
                <td class="val"><?php echo htmlspecialchars($campo_filtro); ?></td>
                <td class="label">Valor buscado:</td>
                <td class="val"><?php echo htmlspecialchars($buscar === '' ? '—' : $buscar); ?></td>
            </tr>
            <tr>
                <td class="label">Total clientes:</td>
                <td class="val"><?php echo $total_clientes; ?></td>
                <td class="label">Saldo total pendiente:</td>
                <td class="val">RD$ <?php echo number_format($saldo_total_pendiente, 2); ?></td>
            </tr>
        </tbody>
    </table>

    <!-- TABLA 2: DATOS DE CLIENTES -->
    <table class="tabla-datos">
        <thead>
            <tr>
                <th style="width: 22%;">Nombre</th>
                <th style="width: 15%;">Documento</th>
                <th style="width: 25%;">Email</th>
                <th style="width: 14%;">Telefono</th>
                <th style="width: 10%;">Saldo</th>
                <th style="width: 7%;">Facturas</th>
                <th style="width: 7%;">Pendientes</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="7" class="col-center">No se encontraron clientes con el criterio de búsqueda.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): 
                    $saldo = floatval($r['saldo_cliente'] ?? 0);
                    $clase_saldo = $saldo > 0 ? 'txt-rojo' : 'txt-verde';
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['nombre'] . ' ' . $r['apellido']); ?></td>
                    <td class="col-center"><?php echo htmlspecialchars($r['cedula'] ?? '—'); ?></td>
                    <td><?php echo htmlspecialchars($r['correo'] ?? '—'); ?></td>
                    <td class="col-center"><?php echo htmlspecialchars($r['celular'] ?? '—'); ?></td>
                    <td class="col-center <?php echo $clase_saldo; ?>">RD$ <?php echo number_format($saldo, 2); ?></td>
                    <td class="col-center"><?php echo (int)($r['total_facturas'] ?? 0); ?></td>
                    <td class="col-center"><?php echo (int)($r['total_pendientes'] ?? 0); ?></td>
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
                <td class="label">Total Clientes:</td>
                <td class="val"><?php echo $total_clientes; ?></td>
            </tr>
            <tr>
                <td class="label">Saldo Total:</td>
                <td class="val txt-rojo">RD$ <?php echo number_format($saldo_total_pendiente, 2); ?></td>
            </tr>
        </table>
    </div>

    <!-- LÍNEA Y PIE DE PÁGINA -->
    <div class="pdf-footer-line"></div>
    <div class="pdf-footer">
        Reporte generado automáticamente por el Sistema de Ventas
    </div>

</div>

<script>
    window.onload = function() {
        window.print();
    };
</script>
</body>
</html>