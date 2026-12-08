<?php
session_start();
if (!isset($_SESSION['usuario'])) { header("Location: ../../login/login.php"); exit(); }
require_once __DIR__ . '/../../config/conexion.php';

$filtro    = isset($_GET['estado']) ? $_GET['estado'] : 'Todos';
$busqueda  = isset($_GET['busqueda']) ? trim($_GET['busqueda']) : '';
$pagina    = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$por_pagina = 10;
$offset    = ($pagina - 1) * $por_pagina;

// Construcción del WHERE base
$where_base = "WHERE COALESCE(NULLIF(cxc.estado,''),'Pendiente') IN ('Pendiente','Parcial','Vencida') AND cxc.saldo_pendiente > 0";
if ($filtro === 'Pendiente') $where_base .= " AND COALESCE(NULLIF(cxc.estado,''),'Pendiente') IN ('Pendiente','Parcial')";
if ($filtro === 'Vencida')   $where_base .= " AND COALESCE(NULLIF(cxc.estado,''),'Pendiente') = 'Vencida'";

if ($busqueda !== '') {
    $b_esc = mysqli_real_escape_string($conexion, $busqueda);
    $where_base .= " AND (pe.nombre LIKE '%$b_esc%' OR pe.nombre_dos LIKE '%$b_esc%' OR pe.apellido_p LIKE '%$b_esc%' OR pe.apellido_m LIKE '%$b_esc%' OR c.celular LIKE '%$b_esc%' OR p.nombre LIKE '%$b_esc%')";
}

// Petición AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {
    $sql_count = "SELECT COUNT(*) AS total FROM cuentas_por_cobrar cxc INNER JOIN clientes c ON cxc.id_cliente = c.id_cliente INNER JOIN persona pe ON c.id_persona = pe.id_persona INNER JOIN planes p ON cxc.id_plan = p.id_plan $where_base";
    $total_res = mysqli_fetch_assoc(mysqli_query($conexion, $sql_count))['total'];
    $total_paginas = ceil($total_res / $por_pagina) ?: 1;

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
            $where_base
            ORDER BY dias_vencido DESC, cxc.saldo_pendiente DESC
            LIMIT $por_pagina OFFSET $offset";
    $rows = mysqli_fetch_all(mysqli_query($conexion, $sql), MYSQLI_ASSOC);

    $sql_kpi = "SELECT SUM(cxc.saldo_pendiente) AS total_saldo,
                       SUM(CASE WHEN COALESCE(NULLIF(cxc.estado,''),'Pendiente') = 'Vencida' THEN 1 ELSE 0 END) AS total_vencidas,
                       SUM(CASE WHEN COALESCE(NULLIF(cxc.estado,''),'Pendiente') IN ('Pendiente','Parcial') THEN 1 ELSE 0 END) AS total_pendientes
                FROM cuentas_por_cobrar cxc
                INNER JOIN clientes c ON cxc.id_cliente = c.id_cliente
                INNER JOIN persona  pe ON c.id_persona = pe.id_persona
                INNER JOIN planes   p ON cxc.id_plan    = p.id_plan
                $where_base";
    $kpi_data = mysqli_fetch_assoc(mysqli_query($conexion, $sql_kpi));

    $mostrados = count($rows);

    ob_start();
    if(empty($rows)): ?>
        <tr><td colspan="8" style="text-align:center;padding:20px;color:#888;">No hay cargos pendientes encontrados.</td></tr>
    <?php else: foreach($rows as $r):
        $dias_v = (int)$r['dias_vencido'];
        $color  = $r['estado']==='Vencida' ? '#e63946' : ($r['estado']==='Parcial' ? '#e67e22' : '#f39c12');
    ?>
    <tr style="border-bottom: 1px solid #f1f5f9;">
        <td style="padding: 12px 16px;"><strong><?php echo htmlspecialchars($r['nombre'].' '.$r['apellido']); ?></strong></td>
        <td style="padding: 12px 16px;"><?php echo htmlspecialchars($r['celular']??'—'); ?></td>
        <td style="padding: 12px 16px;"><span style="background:#2563eb; color:#fff; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:600;"><?php echo strtoupper(htmlspecialchars($r['plan'])); ?></span></td>
        <td style="padding: 12px 16px;"><?php echo $r['periodo_inicio'].' → '.$r['periodo_fin']; ?></td>
        <td style="padding: 12px 16px;"><strong style="color:#e63946;">RD$ <?php echo number_format($r['saldo_pendiente'],2); ?></strong></td>
        <td style="padding: 12px 16px;"><?php echo $r['vence']; ?></td>
        <td style="padding: 12px 16px; text-align:center;">
            <?php if($dias_v > 0): ?>
                <span style="background:#e63946;color:#fff;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;"><?php echo $dias_v; ?> días</span>
            <?php else: ?>
                <span style="color:#28a745;font-weight:600;">Al día</span>
            <?php endif; ?>
        </td>
        <td style="padding: 12px 16px;"><span style="background:<?php echo $color; ?>;color:#fff;padding:4px 12px;border-radius:20px;font-size:11px;font-weight:600;text-transform:uppercase;"><?php echo $r['estado']; ?></span></td>
    </tr>
    <?php endforeach; endif;
    $html_tbody = ob_get_clean();

    ob_start();
    if ($total_paginas > 1): ?>
        <div style="display:flex; justify-content:center; align-items:center; gap:6px; margin-top:20px;">
            <?php if($pagina > 1): ?>
                <button onclick="cargarDatos(<?php echo $pagina-1; ?>)" style="padding:6px 12px; border:1px solid #ddd; background:#fff; border-radius:6px; cursor:pointer; font-weight:600;">Anterior</button>
            <?php endif; ?>
            <span style="padding:6px 12px; font-size:13px; color:#555; font-weight:600;">Página <?php echo $pagina; ?> de <?php echo $total_paginas; ?></span>
            <?php if($pagina < $total_paginas): ?>
                <button onclick="cargarDatos(<?php echo $pagina+1; ?>)" style="padding:6px 12px; border:1px solid #ddd; background:#fff; border-radius:6px; cursor:pointer; font-weight:600;">Siguiente</button>
            <?php endif; ?>
        </div>
    <?php endif;
    $html_paginacion = ob_get_clean();

    echo json_encode([
        'html_tbody' => $html_tbody,
        'html_paginacion' => $html_paginacion,
        'total_saldo' => number_format($kpi_data['total_saldo'] ?? 0, 2),
        'total_pendientes' => $kpi_data['total_pendientes'] ?? 0,
        'total_vencidas' => $kpi_data['total_vencidas'] ?? 0,
        'total_registros' => $total_res,
        'texto_mostrando' => "Mostrando $mostrados de $total_res registros encontrados"
    ]);
    exit();
}

// Carga inicial
$sql_count = "SELECT COUNT(*) AS total FROM cuentas_por_cobrar cxc INNER JOIN clientes c ON cxc.id_cliente = c.id_cliente INNER JOIN persona pe ON c.id_persona = pe.id_persona INNER JOIN planes p ON cxc.id_plan = p.id_plan $where_base";
$total_res = mysqli_fetch_assoc(mysqli_query($conexion, $sql_count))['total'];
$total_paginas = ceil($total_res / $por_pagina) ?: 1;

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
        $where_base
        ORDER BY dias_vencido DESC, cxc.saldo_pendiente DESC
        LIMIT $por_pagina OFFSET $offset";
$rows = mysqli_fetch_all(mysqli_query($conexion, $sql), MYSQLI_ASSOC);

$sql_kpi = "SELECT SUM(cxc.saldo_pendiente) AS total_saldo,
                   SUM(CASE WHEN COALESCE(NULLIF(cxc.estado,''),'Pendiente') = 'Vencida' THEN 1 ELSE 0 END) AS total_vencidas,
                   SUM(CASE WHEN COALESCE(NULLIF(cxc.estado,''),'Pendiente') IN ('Pendiente','Parcial') THEN 1 ELSE 0 END) AS total_pendientes
            FROM cuentas_por_cobrar cxc
            INNER JOIN clientes c ON cxc.id_cliente = c.id_cliente
            INNER JOIN persona  pe ON c.id_persona = pe.id_persona
            INNER JOIN planes   p ON cxc.id_plan    = p.id_plan
            $where_base";
$kpi_data = mysqli_fetch_assoc(mysqli_query($conexion, $sql_kpi));
$mostrados = count($rows);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Reporte de Cargos Pendientes</title>
<link rel="stylesheet" href="../../recursos/estilo/style.css">
<link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
<?php include __DIR__ . '/reporte_estilos.php'; ?>
<style>
    .tarjeta-kpi {
        background: #fff;
        border-radius: 8px;
        padding: 16px 20px;
        flex: 1;
        min-width: 180px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.04);
        border: 1px solid #e2e8f0;
        position: relative;
        overflow: hidden;
    }
    .tarjeta-kpi::before {
        content: '';
        position: absolute;
        top: 0; left: 0; bottom: 0;
        width: 4px;
    }
    .tarjeta-kpi.b-rojo::before { background: #e63946; }
    .tarjeta-kpi.b-naranja::before { background: #f39c12; }
    .tarjeta-kpi.b-azul::before { background: #00bcd4; }
    .tarjeta-kpi .etq { font-size: 11px; color: #64748b; font-weight: 700; text-transform: uppercase; display: block; margin-bottom: 6px; }
    .tarjeta-kpi .val { font-size: 20px; font-weight: 700; color: #1e293b; }
</style>
</head>
<body>
<div class="layout">
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="contenido">

    <!-- Título Principal -->
    <div style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
        <span style="font-size: 24px;">📋</span>
        <h1 style="font-size: 22px; color: #1e293b; margin: 0; font-weight: 700;">Reporte de Cargos Pendientes</h1>
    </div>

    <!-- Contenedor de Filtros -->
    <div style="background: #fff; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
        <div style="display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap;">
            
            <div style="flex: 1; min-width: 200px;">
                <label style="display: block; font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 6px;">Estado:</label>
                <select id="selectEstado" style="width: 100%; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; background: #fff; height: 38px; box-sizing: border-box; line-height: 38px;" onchange="triggerAjaxSearch()">
                    <option value="Todos"     <?php echo $filtro==='Todos'?'selected':''; ?>>Todos los estados</option>
                    <option value="Pendiente" <?php echo $filtro==='Pendiente'?'selected':''; ?>>Pendientes</option>
                    <option value="Vencida"   <?php echo $filtro==='Vencida'?'selected':''; ?>>Vencidos</option>
                </select>
            </div>

            <div style="flex: 2; min-width: 280px;">
                <label style="display: block; font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 6px;">Valor a buscar:</label>
                <input type="text" id="inputBusqueda" placeholder="Buscar cliente, teléfono o plan..." value="<?php echo htmlspecialchars($busqueda); ?>" style="width: 100%; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; height: 38px; box-sizing: border-box; line-height: 38px;" onkeyup="triggerAjaxSearch()">
            </div>

            <!-- Botones tipo <button> idénticos -->
            <div style="display: flex; gap: 10px; align-items: flex-end; height: 38px;">
                <button type="button" onclick="cargarDatos(1)" style="height: 38px; padding: 0 20px; background: #00bcd4; color: #fff; border: none; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px; box-sizing: border-box; margin: 0; vertical-align: middle;">
                    🔍 Buscar
                </button>
                <button type="button" onclick="imprimirPDF()" style="height: 38px; padding: 0 18px; background: #e63946; color: #fff; border: none; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px; box-sizing: border-box; margin: 0; vertical-align: middle; white-space: nowrap;">
                    🖨️ Imprimir PDF
                </button>
            </div>

        </div>
    </div>

    <!-- Tarjetas KPI -->
    <div style="display:flex; gap:16px; margin-bottom:24px; flex-wrap:wrap;">
        <div class="tarjeta-kpi b-rojo">
            <span class="etq">💰 Total por cobrar</span>
            <span class="val" id="kpiSaldo">RD$ <?php echo number_format($kpi_data['total_saldo'] ?? 0, 2); ?></span>
        </div>
        <div class="tarjeta-kpi b-naranja">
            <span class="etq">⏳ Pendientes</span>
            <span class="val" id="kpiPendientes"><?php echo $kpi_data['total_pendientes'] ?? 0; ?></span>
        </div>
        <div class="tarjeta-kpi b-rojo">
            <span class="etq">🔴 Vencidos</span>
            <span class="val" id="kpiVencidas"><?php echo $kpi_data['total_vencidas'] ?? 0; ?></span>
        </div>
        <div class="tarjeta-kpi b-azul">
            <span class="etq">📋 Total Registros</span>
            <span class="val" id="kpiTotal"><?php echo $total_res; ?></span>
        </div>
    </div>

    <!-- Cabecera de Listado -->
    <div style="margin-bottom: 15px;">
        <h2 style="font-size: 18px; color: #1e293b; display: flex; align-items: center; gap: 8px; margin: 0 0 4px 0;">
            ☰ Listado de Cargos Pendientes
        </h2>
        <p id="textoMostrando" style="font-size: 13px; color: #64748b; margin: 0; font-style: italic;">
            Mostrando <?php echo $mostrados; ?> de <?php echo $total_res; ?> registros encontrados
        </p>
    </div>

    <!-- Tabla Principal -->
    <div style="background: #fff; border-radius: 8px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
        <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
            <thead>
                <tr style="background-color: #e63946 !important;">
                    <th style="background-color: #e63946 !important; color: #ffffff !important; padding: 12px 16px; text-align: left; font-size: 12px; text-transform: uppercase; font-weight: 600;">Cliente</th>
                    <th style="background-color: #e63946 !important; color: #ffffff !important; padding: 12px 16px; text-align: left; font-size: 12px; text-transform: uppercase; font-weight: 600;">Teléfono</th>
                    <th style="background-color: #e63946 !important; color: #ffffff !important; padding: 12px 16px; text-align: left; font-size: 12px; text-transform: uppercase; font-weight: 600;">Plan</th>
                    <th style="background-color: #e63946 !important; color: #ffffff !important; padding: 12px 16px; text-align: left; font-size: 12px; text-transform: uppercase; font-weight: 600;">Periodo</th>
                    <th style="background-color: #e63946 !important; color: #ffffff !important; padding: 12px 16px; text-align: left; font-size: 12px; text-transform: uppercase; font-weight: 600;">Saldo</th>
                    <th style="background-color: #e63946 !important; color: #ffffff !important; padding: 12px 16px; text-align: left; font-size: 12px; text-transform: uppercase; font-weight: 600;">Vence</th>
                    <th style="background-color: #e63946 !important; color: #ffffff !important; padding: 12px 16px; text-align: center; font-size: 12px; text-transform: uppercase; font-weight: 600;">Días vencido</th>
                    <th style="background-color: #e63946 !important; color: #ffffff !important; padding: 12px 16px; text-align: left; font-size: 12px; text-transform: uppercase; font-weight: 600;">Estado</th>
                </tr>
            </thead>
            <tbody id="tablaCuerpo">
            <?php if(empty($rows)): ?>
                <tr><td colspan="8" style="text-align:center;padding:20px;color:#888;">No hay cargos pendientes.</td></tr>
            <?php else: foreach($rows as $r):
                $dias_v = (int)$r['dias_vencido'];
                $color  = $r['estado']==='Vencida' ? '#e63946' : ($r['estado']==='Parcial' ? '#e67e22' : '#f39c12');
            ?>
            <tr style="border-bottom: 1px solid #f1f5f9;">
                <td style="padding: 12px 16px;"><strong><?php echo htmlspecialchars($r['nombre'].' '.$r['apellido']); ?></strong></td>
                <td style="padding: 12px 16px;"><?php echo htmlspecialchars($r['celular']??'—'); ?></td>
                <td style="padding: 12px 16px;"><span style="background:#2563eb; color:#fff; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:600;"><?php echo strtoupper(htmlspecialchars($r['plan'])); ?></span></td>
                <td style="padding: 12px 16px;"><?php echo $r['periodo_inicio'].' → '.$r['periodo_fin']; ?></td>
                <td style="padding: 12px 16px;"><strong style="color:#e63946;">RD$ <?php echo number_format($r['saldo_pendiente'],2); ?></strong></td>
                <td style="padding: 12px 16px;"><?php echo $r['vence']; ?></td>
                <td style="padding: 12px 16px; text-align:center;">
                    <?php if($dias_v > 0): ?>
                        <span style="background:#e63946;color:#fff;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;"><?php echo $dias_v; ?> días</span>
                    <?php else: ?>
                        <span style="color:#28a745;font-weight:600;">Al día</span>
                    <?php endif; ?>
                </td>
                <td style="padding: 12px 16px;"><span style="background:<?php echo $color; ?>;color:#fff;padding:4px 12px;border-radius:20px;font-size:11px;font-weight:600;text-transform:uppercase;"><?php echo $r['estado']; ?></span></td>
            </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Paginación -->
    <div id="contenedorPaginacion">
        <?php if ($total_paginas > 1): ?>
            <div style="display:flex; justify-content:center; align-items:center; gap:6px; margin-top:20px;">
                <?php if($pagina > 1): ?>
                    <button onclick="cargarDatos(<?php echo $pagina-1; ?>)" style="padding:6px 12px; border:1px solid #ddd; background:#fff; border-radius:6px; cursor:pointer; font-weight:600;">Anterior</button>
                <?php endif; ?>
                <span style="padding:6px 12px; font-size:13px; color:#555; font-weight:600;">Página <?php echo $pagina; ?> de <?php echo $total_paginas; ?></span>
                <?php if($pagina < $total_paginas): ?>
                    <button onclick="cargarDatos(<?php echo $pagina+1; ?>)" style="padding:6px 12px; border:1px solid #ddd; background:#fff; border-radius:6px; cursor:pointer; font-weight:600;">Siguiente</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

</main>
</div>

<script>
let timerSearch = null;

function triggerAjaxSearch() {
    clearTimeout(timerSearch);
    timerSearch = setTimeout(() => {
        cargarDatos(1);
    }, 300);
}

function imprimirPDF() {
    const busqueda = document.getElementById('inputBusqueda').value;
    const estado = document.getElementById('selectEstado').value;
    const url = `cargos_pendientes_pdf.php?estado=${encodeURIComponent(estado)}&busqueda=${encodeURIComponent(busqueda)}`;
    window.open(url, '_blank');
}

function cargarDatos(pagina = 1) {
    const busqueda = document.getElementById('inputBusqueda').value;
    const estado = document.getElementById('selectEstado').value;

    const url = `cargos_pendientes.php?ajax=1&pagina=${pagina}&estado=${encodeURIComponent(estado)}&busqueda=${encodeURIComponent(busqueda)}`;

    fetch(url)
        .then(response => response.json())
        .then(data => {
            document.getElementById('tablaCuerpo').innerHTML = data.html_tbody;
            document.getElementById('contenedorPaginacion').innerHTML = data.html_paginacion;
            document.getElementById('kpiSaldo').innerText = 'RD$ ' + data.total_saldo;
            document.getElementById('kpiPendientes').innerText = data.total_pendientes;
            document.getElementById('kpiVencidas').innerText = data.total_vencidas;
            document.getElementById('kpiTotal').innerText = data.total_registros;
            document.getElementById('textoMostrando').innerText = data.texto_mostrando;
        })
        .catch(err => console.error('Error en AJAX:', err));
}
</script>
<script src="../../recursos/scripts/dashboard.js"></script>
</body>
</html>