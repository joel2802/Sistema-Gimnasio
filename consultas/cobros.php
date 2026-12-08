<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}
require_once '../config/conexion.php';
/** @var mysqli $conexion */

$filtro_campo  = $_GET['campo']    ?? 'cliente';
$filtro_valor  = trim($_GET['valor'] ?? '');
$filtro_metodo = $_GET['metodo']   ?? 'Todos';
$fecha_ini     = $_GET['fecha_ini'] ?? '';
$fecha_fin     = $_GET['fecha_fin'] ?? '';

$campos_validos = [
    'cliente' => "CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m)",
    'plan'    => 'p.nombre',
    'usuario' => 'co.usuario',
];
$campo_sql = $campos_validos[$filtro_campo] ?? "CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m)";

$res_metodos = mysqli_query($conexion,"SELECT DISTINCT metodo_pago FROM cobros WHERE metodo_pago IS NOT NULL ORDER BY metodo_pago");
$metodos = ['Todos'];
while($m=mysqli_fetch_assoc($res_metodos)) $metodos[]=$m['metodo_pago'];

// Tarjetas
$tot_hoy = mysqli_fetch_assoc(mysqli_query($conexion,"SELECT COALESCE(SUM(monto),0) AS t FROM cobros WHERE fecha_cobro=CURDATE()"))['t'];
$tot_mes = mysqli_fetch_assoc(mysqli_query($conexion,"SELECT COALESCE(SUM(monto),0) AS t FROM cobros WHERE MONTH(fecha_cobro)=MONTH(CURDATE()) AND YEAR(fecha_cobro)=YEAR(CURDATE())"))['t'];
$cant    = (int)mysqli_fetch_assoc(mysqli_query($conexion,"SELECT COUNT(*) AS t FROM cobros"))['t'];

$where_parts=[]; $params=[]; $tipos='';
if($filtro_metodo!=='Todos'){ $where_parts[]="co.metodo_pago=?"; $params[]=$filtro_metodo; $tipos.='s'; }
if($filtro_valor!==''){ $where_parts[]="{$campo_sql} LIKE ?"; $params[]="%{$filtro_valor}%"; $tipos.='s'; }
if($fecha_ini!==''){ $where_parts[]="co.fecha_cobro >= ?"; $params[]=$fecha_ini; $tipos.='s'; }
if($fecha_fin!==''){ $where_parts[]="co.fecha_cobro <= ?"; $params[]=$fecha_fin; $tipos.='s'; }
$where=$where_parts?'WHERE '.implode(' AND ',$where_parts):'';

$por_pagina=10; $pagina_actual=max(1,(int)($_GET['pagina']??1));
$sql_count="SELECT COUNT(*) AS t FROM cobros co
            INNER JOIN clientes c ON co.id_cliente=c.id_cliente
            INNER JOIN persona pe ON c.id_persona=pe.id_persona
            INNER JOIN planes p ON co.id_plan=p.id_plan $where";
if($params){$st=mysqli_prepare($conexion,$sql_count);mysqli_stmt_bind_param($st,$tipos,...$params);mysqli_stmt_execute($st);$total_registros=(int)mysqli_fetch_assoc(mysqli_stmt_get_result($st))['t'];}
else{$total_registros=(int)mysqli_fetch_assoc(mysqli_query($conexion,$sql_count))['t'];}
$total_paginas=max(1,(int)ceil($total_registros/$por_pagina));
$pagina_actual=min($pagina_actual,$total_paginas);
$offset=($pagina_actual-1)*$por_pagina;

$sql="SELECT co.id_cobro AS id, CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) AS cliente, p.nombre AS plan,
             co.monto, co.metodo_pago, co.fecha_cobro, co.usuario
      FROM cobros co
      INNER JOIN clientes c ON co.id_cliente=c.id_cliente
      INNER JOIN persona pe ON c.id_persona=pe.id_persona
      INNER JOIN planes p ON co.id_plan=p.id_plan
      $where ORDER BY co.id_cobro DESC LIMIT ? OFFSET ?";
$p2=array_merge($params,[$por_pagina,$offset]); $t2=$tipos.'ii';
$st2=mysqli_prepare($conexion,$sql);mysqli_stmt_bind_param($st2,$t2,...$p2);mysqli_stmt_execute($st2);
$res=mysqli_stmt_get_result($st2); $cobros=[];
while($f=mysqli_fetch_assoc($res)) $cobros[]=$f;

// ── Respuesta AJAX ──────────────────────────────────────────────────────────
if (!empty($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');

    ob_start();
    if (empty($cobros)) {
        echo '<tr><td colspan="7" class="empty">No se encontraron registros.</td></tr>';
    } else {
        foreach ($cobros as $co) {
            echo '<tr>
                <td>' . $co['id'] . '</td>
                <td>' . htmlspecialchars($co['cliente']) . '</td>
                <td><span class="plan-pill">' . htmlspecialchars($co['plan']) . '</span></td>
                <td>RD$ ' . number_format((float)$co['monto'], 2) . '</td>
                <td><span class="metodo-pill">' . htmlspecialchars($co['metodo_pago'] ?? '-') . '</span></td>
                <td>' . $co['fecha_cobro'] . '</td>
                <td>' . htmlspecialchars($co['usuario'] ?? '-') . '</td>
            </tr>';
        }
    }
    $filas_html = ob_get_clean();

    $qs = http_build_query(['campo' => $filtro_campo, 'valor' => $filtro_valor, 'metodo' => $filtro_metodo, 'fecha_ini' => $fecha_ini, 'fecha_fin' => $fecha_fin]);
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
        'mostrando'       => count($cobros),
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
    <meta charset="UTF-8"><title>Consulta de Cobros</title>
    <link rel="stylesheet" href="../recursos/estilo/style.css">
    <link rel="stylesheet" href="../recursos/estilo/dashboard.css">
    <style>
        body{background:#f0f2f5;}
        .page-header{display:flex;align-items:center;gap:10px;margin-bottom:24px;}
        .page-header h1{font-size:1.6rem;font-weight:700;color:#1a1a2e;margin:0;}
        .tarjetas{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:24px;}
        .card{background:#fff;border-radius:12px;padding:20px 24px;box-shadow:0 2px 8px rgba(0,0,0,.07);}
        .card span{font-size:.78rem;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:#888;display:block;margin-bottom:6px;}
        .card h2{font-size:1.7rem;font-weight:800;margin:0;}
        .card.verde{border-left:5px solid #28a745;} .card.verde h2{color:#28a745;}
        .card.azul{border-left:5px solid #17a2b8;}  .card.azul  h2{color:#17a2b8;}
        .card.morado{border-left:5px solid #6f42c1;} .card.morado h2{color:#6f42c1;}
        .filtros-box{background:#fff;border-radius:12px;padding:20px 24px;box-shadow:0 2px 8px rgba(0,0,0,.07);margin-bottom:24px;}
        .filtros-box .fila{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;}
        .filtros-box label{font-size:.82rem;font-weight:600;color:#555;display:block;margin-bottom:4px;}
        .filtros-box select,.filtros-box input{border:1px solid #d0d7e2;border-radius:8px;padding:9px 12px;font-size:.9rem;background:#f8f9fc;outline:none;}
        .filtros-box select{min-width:160px;} .filtros-box input[type=text]{flex:1;min-width:320px;}
        .btn-buscar{background:#e63946;color:#fff;border:none;border-radius:8px;padding:9px 18px;font-size:.9rem;font-weight:600;cursor:pointer;align-self:flex-end;flex-shrink:0;white-space:nowrap;width:auto;}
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
        .metodo-pill{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.75rem;font-weight:700;background:#e2f0fb;color:#0056b3;}
        .plan-pill{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.75rem;font-weight:700;background:#cce5ff;color:#004085;}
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
        <div class="page-header"><span style="font-size:1.8rem;">💳</span><h1>Consulta de Cobros</h1></div>
        <div class="tarjetas">
            <div class="card verde"><span>💰 Cobrado Hoy</span><h2>RD$ <?=number_format((float)$tot_hoy,2)?></h2></div>
            <div class="card azul"><span>📅 Cobrado este Mes</span><h2>RD$ <?=number_format((float)$tot_mes,2)?></h2></div>
            <div class="card morado"><span>📋 Total de Cobros</span><h2><?=number_format($cant)?></h2></div>
        </div>
        <div class="filtros-box">
            <form method="GET" action="" id="filtros-form">
                <div class="fila">
                    <div>
                        <label>Filtrar por:</label>
                        <select name="campo">
                            <option value="cliente" <?=$filtro_campo==='cliente'?'selected':''?>>Cliente</option>
                            <option value="plan"    <?=$filtro_campo==='plan'   ?'selected':''?>>Plan</option>
                            <option value="usuario" <?=$filtro_campo==='usuario'?'selected':''?>>Usuario</option>
                        </select>
                    </div>
                    <div style="flex:1;"><label>Valor a buscar:</label><input type="text" id="input-buscar" name="valor" value="<?=htmlspecialchars($filtro_valor)?>" placeholder="Escribe para buscar..."></div>
                    <div>
                        <label>Método de pago:</label>
                        <select name="metodo">
                            <?php foreach($metodos as $m): ?><option value="<?=$m?>" <?=$filtro_metodo===$m?'selected':''?>><?=$m?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div><label>Fecha desde:</label><input type="date" name="fecha_ini" value="<?=htmlspecialchars($fecha_ini)?>"></div>
                    <div><label>Fecha hasta:</label><input type="date" name="fecha_fin" value="<?=htmlspecialchars($fecha_fin)?>"></div>
                    <button type="submit" class="btn-buscar">🔍 Buscar</button>
                    <?php if($filtro_valor!==''||$filtro_metodo!=='Todos'||$fecha_ini||$fecha_fin): ?><a href="cobros.php" style="align-self:flex-end;padding:9px 16px;background:#f8f9fc;border:1px solid #d0d7e2;border-radius:8px;text-decoration:none;color:#555;font-size:.88rem;">✖ Limpiar</a><?php endif; ?>
                </div>
            </form>
        </div>
        <div class="tabla-box">
            <div class="tabla-header"><span style="font-size:1.2rem;">☰</span><h2>Historial de Cobros</h2><span class="sub" id="contador-registros">Mostrando <?=count($cobros)?> de <?=$total_registros?> registros</span></div>
            <table>
                <thead><tr><th>ID</th><th>Cliente</th><th>Plan</th><th>Monto</th><th>Método</th><th>Fecha Cobro</th><th>Usuario</th></tr></thead>
                <tbody id="tabla-body">
                <?php if(empty($cobros)): ?>
                    <tr><td colspan="7" class="empty">No se encontraron registros.</td></tr>
                <?php else: foreach($cobros as $co): ?>
                    <tr>
                        <td><?=$co['id']?></td>
                        <td><?=htmlspecialchars($co['cliente'])?></td>
                        <td><span class="plan-pill"><?=htmlspecialchars($co['plan'])?></span></td>
                        <td>RD$ <?=number_format((float)$co['monto'],2)?></td>
                        <td><span class="metodo-pill"><?=htmlspecialchars($co['metodo_pago']??'-')?></span></td>
                        <td><?=$co['fecha_cobro']?></td>
                        <td><?=htmlspecialchars($co['usuario']??'-')?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
            <div class="paginacion">
                <span id="info-pagina">Página <?=$pagina_actual?> de <?=$total_paginas?> (<?=$total_registros?> registros en total)</span>
                <div class="paginacion-btns" id="paginacion-btns">
                    <?php
                    $qs=http_build_query(['campo'=>$filtro_campo,'valor'=>$filtro_valor,'metodo'=>$filtro_metodo,'fecha_ini'=>$fecha_ini,'fecha_fin'=>$fecha_fin]);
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
    const form      = document.getElementById('filtros-form');
    const input     = document.getElementById('input-buscar');
    const selMetodo = form.querySelector('select[name="metodo"]');
    const selCampo  = form.querySelector('select[name="campo"]');
    const fechaIni  = form.querySelector('input[name="fecha_ini"]');
    const fechaFin  = form.querySelector('input[name="fecha_fin"]');
    const tbody     = document.getElementById('tabla-body');
    const contador  = document.getElementById('contador-registros');
    const infoPag   = document.getElementById('info-pagina');
    const pagBtns   = document.getElementById('paginacion-btns');

    let debounceTimer = null;
    let paginaActual  = <?= $pagina_actual ?>;

    function getParams(pagina) {
        return new URLSearchParams({
            campo:     selCampo  ? selCampo.value  : 'cliente',
            valor:     input.value,
            metodo:    selMetodo ? selMetodo.value : 'Todos',
            fecha_ini: fechaIni  ? fechaIni.value  : '',
            fecha_fin: fechaFin  ? fechaFin.value  : '',
            pagina:    pagina,
            ajax:      '1',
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

        fetch('cobros.php?' + params.toString())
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

    // Selects y fechas: inmediato
    [selMetodo, selCampo, fechaIni, fechaFin].forEach(function (el) {
        if (!el) return;
        el.addEventListener('change', function () {
            clearTimeout(debounceTimer);
            paginaActual = 1;
            buscar(1);
        });
    });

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