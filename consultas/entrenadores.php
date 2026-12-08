<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}
require_once '../config/conexion.php';
/** @var mysqli $conexion */

// ── FILTROS ──────────────────────────────────────────────────────────────────
$filtro_campo = $_GET['campo']  ?? 'nombre';
$filtro_valor = trim($_GET['valor'] ?? '');

$campos_validos = ['nombre' => "CONCAT_WS(' ', pe.nombre, pe.nombre_dos)", 'apellido' => "CONCAT_WS(' ', pe.apellido_p, pe.apellido_m)", 'especialidad' => 'e.especialidad', 'correo' => 'pe.email'];
$campo_sql = $campos_validos[$filtro_campo] ?? "CONCAT_WS(' ', pe.nombre, pe.nombre_dos)";

// ── PAGINACIÓN ────────────────────────────────────────────────────────────────
$por_pagina   = 10;
$pagina_actual = max(1, (int)($_GET['pagina'] ?? 1));

$where = "WHERE e.estado = 'activo'";
$params = [];
$tipos  = '';

if ($filtro_valor !== '') {
    $where   .= " AND {$campo_sql} LIKE ?";
    $params[] = "%{$filtro_valor}%";
    $tipos   .= 's';
}

// Totales para tarjetas
$total_activos   = (int)mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS t FROM entrenadores WHERE estado='activo'"))['t'];
$total_inactivos = (int)mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS t FROM entrenadores WHERE estado='inactivo'"))['t'];

// Count filtrado
$sql_count = "SELECT COUNT(*) AS t FROM entrenadores e INNER JOIN persona pe ON e.id_persona = pe.id_persona $where";
if ($params) {
    $st = mysqli_prepare($conexion, $sql_count);
    mysqli_stmt_bind_param($st, $tipos, ...$params);
    mysqli_stmt_execute($st);
    $total_registros = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($st))['t'];
} else {
    $total_registros = (int)mysqli_fetch_assoc(mysqli_query($conexion, $sql_count))['t'];
}
$total_paginas = max(1, (int)ceil($total_registros / $por_pagina));
$pagina_actual = min($pagina_actual, $total_paginas);
$offset = ($pagina_actual - 1) * $por_pagina;

// Data
$sql = "SELECT e.id_entrenador AS id,
               CONCAT_WS(' ', pe.nombre, pe.nombre_dos) AS nombre,
               CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS apellido,
               e.especialidad, e.celular, pe.email AS correo, e.estado
        FROM entrenadores e INNER JOIN persona pe ON e.id_persona = pe.id_persona $where ORDER BY pe.nombre ASC LIMIT ? OFFSET ?";
$params_data = array_merge($params, [$por_pagina, $offset]);
$tipos_data  = $tipos . 'ii';
$st2 = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($st2, $tipos_data, ...$params_data);
mysqli_stmt_execute($st2);
$resultado = mysqli_stmt_get_result($st2);

$entrenadores = [];
while ($f = mysqli_fetch_assoc($resultado)) $entrenadores[] = $f;

// ── Respuesta AJAX ──────────────────────────────────────────────────────────
if (!empty($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');

    ob_start();
    if (empty($entrenadores)) {
        echo '<tr><td colspan="7" class="empty">No se encontraron registros.</td></tr>';
    } else {
        foreach ($entrenadores as $e) {
            $badge = strtolower($e['estado']);
            echo '<tr>
                <td>' . $e['id'] . '</td>
                <td>' . htmlspecialchars($e['nombre']) . '</td>
                <td>' . htmlspecialchars($e['apellido']) . '</td>
                <td>' . htmlspecialchars($e['especialidad'] ?? '-') . '</td>
                <td>' . htmlspecialchars($e['celular'] ?? '-') . '</td>
                <td>' . htmlspecialchars($e['correo'] ?? '-') . '</td>
                <td><span class="badge ' . $badge . '">' . ucfirst($e['estado']) . '</span></td>
            </tr>';
        }
    }
    $filas_html = ob_get_clean();

    $qs = http_build_query(['campo' => $filtro_campo, 'valor' => $filtro_valor]);
    ob_start();
    if ($pagina_actual > 1) echo "<a href='?{$qs}&pagina=" . ($pagina_actual - 1) . "'>‹ Anterior</a>";
    for ($p = max(1, $pagina_actual - 2); $p <= min($total_paginas, $pagina_actual + 2); $p++) {
        if ($p == $pagina_actual) echo "<span class='activo'>{$p}</span>";
        else echo "<a href='?{$qs}&pagina={$p}'>{$p}</a>";
    }
    if ($pagina_actual < $total_paginas) echo "<a href='?{$qs}&pagina=" . ($pagina_actual + 1) . "'>Siguiente ›</a>";
    $pag_html = ob_get_clean();

    echo json_encode([
        'filas'           => $filas_html,
        'paginacion'      => $pag_html,
        'mostrando'       => count($entrenadores),
        'total_registros' => $total_registros,
        'pagina_actual'   => $pagina_actual,
        'total_paginas'   => $total_paginas,
    ]);
    exit();
}
// ────────────────────────────────────────────────────────────────────────────
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Consulta de Entrenadores</title>
    <link rel="stylesheet" href="../recursos/estilo/style.css">
    <link rel="stylesheet" href="../recursos/estilo/dashboard.css">
    <style>
        body{background:#f0f2f5;}
        .page-header{display:flex;align-items:center;gap:10px;margin-bottom:24px;}
        .page-header h1{font-size:1.6rem;font-weight:700;color:#1a1a2e;margin:0;}
        .tarjetas{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:24px;}
        .card{background:#fff;border-radius:12px;padding:20px 24px;box-shadow:0 2px 8px rgba(0,0,0,.07);}
        .card span{font-size:.78rem;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:#888;display:block;margin-bottom:6px;}
        .card h2{font-size:2rem;font-weight:800;margin:0;}
        .card.verde{border-left:5px solid #28a745;} .card.verde h2{color:#28a745;}
        .card.rojo{border-left:5px solid #dc3545;}  .card.rojo  h2{color:#dc3545;}
        .card.azul{border-left:5px solid #17a2b8;}  .card.azul  h2{color:#17a2b8;}
        .filtros-box{background:#fff;border-radius:12px;padding:20px 24px;box-shadow:0 2px 8px rgba(0,0,0,.07);margin-bottom:24px;}
        .filtros-box .fila{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;row-gap:8px;}
        .filtros-box label{font-size:.82rem;font-weight:600;color:#555;display:block;margin-bottom:4px;}
        .filtros-box select,.filtros-box input[type=text]{border:1px solid #d0d7e2;border-radius:8px;padding:9px 12px;font-size:.9rem;background:#f8f9fc;outline:none;}
        .filtros-box select{min-width:200px;} .filtros-box input[type=text]{flex:1;min-width:320px;width:100%!important;box-sizing:border-box;}
        .btn-buscar{background:#e63946;color:#fff;border:none;border-radius:8px;padding:9px 18px;font-size:.9rem;font-weight:600;cursor:pointer;align-self:flex-end;flex-shrink:0;white-space:nowrap;width:auto;display:inline-block;}
        .btn-buscar:hover{background:#c62a36;}
        .tabla-box{background:#fff;border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,.07);overflow:hidden;}
        .tabla-header{display:flex;align-items:center;gap:10px;padding:18px 24px;border-bottom:1px solid #eee;}
        .tabla-header h2{font-size:1.1rem;font-weight:700;color:#1a1a2e;margin:0;}
        .tabla-header .sub{font-size:.8rem;color:#999;margin-left:auto;}
        table{width:100%;border-collapse:collapse;}
        thead{background:#e63946;}
        thead th{color:#fff;font-size:.78rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;padding:12px 14px;text-align:left;}
        tbody tr{border-bottom:1px solid #f0f2f5;transition:background .15s;}
        tbody tr:hover{background:#fff5f5;}
        tbody td{padding:11px 14px;font-size:.88rem;color:#333;}
        .badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.75rem;font-weight:700;}
        .badge.activo{background:#d4edda;color:#155724;}
        .badge.inactivo{background:#f8d7da;color:#721c24;}
        .paginacion{display:flex;align-items:center;justify-content:space-between;padding:14px 24px;border-top:1px solid #eee;font-size:.83rem;color:#666;}
        .paginacion-btns{display:flex;gap:4px;}
        .paginacion-btns a,.paginacion-btns span{display:inline-block;padding:5px 12px;border-radius:6px;border:1px solid #d0d7e2;text-decoration:none;color:#333;font-size:.82rem;}
        .paginacion-btns span.activo{background:#e63946;color:#fff;border-color:#e63946;font-weight:700;}
        .paginacion-btns a:hover{background:#fdecea;border-color:#e63946;}
        .empty{text-align:center;padding:30px;color:#999;font-size:.9rem;}
    </style>
</head>
<body>
<div class="layout">
    <?php include 'sidebar.php'; ?>
    <main class="contenido">

        <div class="page-header">
            <span style="font-size:1.8rem;">🏋️</span>
            <h1>Consulta de Entrenadores</h1>
        </div>

        <!-- TARJETAS -->
        <div class="tarjetas">
            <div class="card verde">
                <span>🟢 Entrenadores Activos</span>
                <h2><?= $total_activos ?></h2>
            </div>
            <div class="card rojo">
                <span>🔴 Entrenadores Inactivos</span>
                <h2><?= $total_inactivos ?></h2>
            </div>
            <div class="card azul">
                <span>📋 Resultados Filtrados</span>
                <h2><?= $total_registros ?></h2>
            </div>
        </div>

        <!-- FILTROS -->
        <div class="filtros-box">
            <form method="GET" action="" id="filtros-form">
                <div class="fila">
                    <div>
                        <label>Filtrar por:</label>
                        <select name="campo">
                            <option value="nombre"       <?= $filtro_campo==='nombre'       ?'selected':'' ?>>Nombre</option>
                            <option value="apellido"     <?= $filtro_campo==='apellido'     ?'selected':'' ?>>Apellido</option>
                            <option value="especialidad" <?= $filtro_campo==='especialidad' ?'selected':'' ?>>Especialidad</option>
                            <option value="correo"       <?= $filtro_campo==='correo'       ?'selected':'' ?>>Correo</option>
                        </select>
                    </div>
                    <div style="flex:1;">
                        <label>Valor a buscar:</label>
                        <input type="text" id="input-buscar" name="valor" value="<?= htmlspecialchars($filtro_valor) ?>" placeholder="Escribe para buscar...">
                    </div>
                    <button type="submit" class="btn-buscar">🔍 Buscar</button>
                    <?php if($filtro_valor!==''): ?>
                    <a href="entrenadores.php" style="align-self:flex-end;padding:9px 16px;background:#f8f9fc;border:1px solid #d0d7e2;border-radius:8px;text-decoration:none;color:#555;font-size:.88rem;">✖ Limpiar</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- TABLA -->
        <div class="tabla-box">
            <div class="tabla-header">
                <span style="font-size:1.2rem;">☰</span>
                <h2>Listado de Entrenadores</h2>
                <span class="sub" id="contador-registros">Mostrando <?= count($entrenadores) ?> de <?= $total_registros ?> registros</span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>ID</th><th>Nombre</th><th>Apellido</th><th>Especialidad</th>
                        <th>Teléfono</th><th>Correo</th><th>Estado</th>
                    </tr>
                </thead>
                <tbody id="tabla-body">
                <?php if (empty($entrenadores)): ?>
                    <tr><td colspan="7" class="empty">No se encontraron registros.</td></tr>
                <?php else: foreach($entrenadores as $e): ?>
                    <tr>
                        <td><?= $e['id'] ?></td>
                        <td><?= htmlspecialchars($e['nombre']) ?></td>
                        <td><?= htmlspecialchars($e['apellido']) ?></td>
                        <td><?= htmlspecialchars($e['especialidad'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($e['celular'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($e['correo'] ?? '-') ?></td>
                        <td><span class="badge <?= strtolower($e['estado']) ?>"><?= ucfirst($e['estado']) ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
            <!-- PAGINACIÓN -->
            <div class="paginacion">
                <span id="info-pagina">Página <?= $pagina_actual ?> de <?= $total_paginas ?> (<?= $total_registros ?> registros en total)</span>
                <div class="paginacion-btns" id="paginacion-btns">
                    <?php
                    $qs = http_build_query(['campo'=>$filtro_campo,'valor'=>$filtro_valor]);
                    if($pagina_actual>1) echo "<a href='?{$qs}&pagina=".($pagina_actual-1)."'>‹ Anterior</a>";
                    for($p=max(1,$pagina_actual-2);$p<=min($total_paginas,$pagina_actual+2);$p++){
                        if($p==$pagina_actual) echo "<span class='activo'>{$p}</span>";
                        else echo "<a href='?{$qs}&pagina={$p}'>{$p}</a>";
                    }
                    if($pagina_actual<$total_paginas) echo "<a href='?{$qs}&pagina=".($pagina_actual+1)."'>Siguiente ›</a>";
                    ?>
                </div>
            </div>
        </div>

    </main>
</div>
<script src="../recursos/scripts/dashboard.js"></script>
<script>
(function () {
    const form     = document.getElementById('filtros-form');
    const input    = document.getElementById('input-buscar');
    const selCampo = form.querySelector('select[name="campo"]');
    const tbody    = document.getElementById('tabla-body');
    const contador = document.getElementById('contador-registros');
    const infoPag  = document.getElementById('info-pagina');
    const pagBtns  = document.getElementById('paginacion-btns');

    let debounceTimer = null;
    let paginaActual  = <?= $pagina_actual ?>;

    function getParams(pagina) {
        return new URLSearchParams({
            campo:  selCampo ? selCampo.value : 'nombre',
            valor:  input.value,
            pagina: pagina,
            ajax:   '1',
        });
    }

    function actualizarPaginacion(html) {
        pagBtns.innerHTML = html;
        pagBtns.querySelectorAll('a').forEach(function (a) {
            a.addEventListener('click', function (e) {
                e.preventDefault();
                const url   = new URL(a.href, location.href);
                const nueva = parseInt(url.searchParams.get('pagina')) || 1;
                paginaActual = nueva;
                buscar(nueva);
            });
        });
    }

    function buscar(pagina) {
        pagina = pagina || 1;
        const params = getParams(pagina);
        history.replaceState(null, '', '?' + params.toString().replace('&ajax=1', ''));

        fetch('entrenadores.php?' + params.toString())
            .then(function (r) { return r.json(); })
            .then(function (data) {
                tbody.innerHTML      = data.filas;
                contador.textContent = 'Mostrando ' + data.mostrando + ' de ' + data.total_registros + ' registros';
                infoPag.textContent  = 'Página ' + data.pagina_actual + ' de ' + data.total_paginas + ' (' + data.total_registros + ' registros en total)';
                actualizarPaginacion(data.paginacion);
            })
            .catch(function (err) { console.error('Error al filtrar:', err); });
    }

    // Texto: debounce 500ms, mantiene el cursor
    input.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
            paginaActual = 1;
            buscar(1);
        }, 500);
    });

    // Select campo: inmediato
    if (selCampo) {
        selCampo.addEventListener('change', function () {
            clearTimeout(debounceTimer);
            paginaActual = 1;
            buscar(1);
        });
    }

    // Botón buscar: prevenir recarga y usar fetch
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(debounceTimer);
        paginaActual = 1;
        buscar(1);
    });
})();
</script>
</body>
</html>