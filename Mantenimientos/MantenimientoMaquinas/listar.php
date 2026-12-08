<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

// Necesario para que los acentos y la ñ se lean y se guarden bien
mysqli_set_charset($conexion, 'utf8mb4');

function h(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES);
}

// Devuelve todas las filas de una consulta (o un arreglo vacío si falla)
$errores_sql = [];
function filas(mysqli $conexion, string $sql): array
{
    global $errores_sql;
    $filas = [];
    mysqli_report(MYSQLI_REPORT_OFF);
    $res = mysqli_query($conexion, $sql);
    if (!$res) {
        $errores_sql[] = mysqli_error($conexion);
        error_log('listar mantenimiento: ' . mysqli_error($conexion));
    }
    if ($res) {
        while ($fila = mysqli_fetch_assoc($res)) {
            $filas[] = $fila;
        }
    }
    return $filas;
}

// Máquinas activas con la cantidad de mantenimientos abiertos
$maquinas = filas($conexion, "SELECT mq.id_maquina AS id, mq.codigo, mq.nombre, mq.ubicacion, mq.estado_operativo,
                                     (SELECT COUNT(*) FROM mantenimientos m
                                       WHERE m.id_maquina = mq.id_maquina
                                         AND m.estado IN ('Pendiente','En_Proceso')) AS abiertos
                              FROM maquinas mq
                              WHERE mq.estado = 'activo'
                              ORDER BY mq.nombre");
foreach ($maquinas as &$mq) {
    $mq['id']       = (int) $mq['id'];
    $mq['abiertos'] = (int) $mq['abiertos'];
}
unset($mq);

// Órdenes de mantenimiento (las abiertas primero, y dentro de ellas las más prioritarias)
$ordenes = filas($conexion, "SELECT m.id_mantenimiento AS id, m.codigo, m.tipo, m.prioridad, m.estado, m.fecha_solicitud,
                                    LEFT(m.descripcion_problema, 90) AS problema,
                                    mq.codigo AS maquina_codigo, mq.nombre AS maquina,
                                    NULLIF(TRIM(COALESCE(NULLIF(TRIM(m.tecnico_nombre), ''),
                                        CONCAT_WS(' ', pt.nombre, pt.apellido_p, pt.apellido_m))), '') AS tecnico,
                                    d.fecha_inicio, d.fecha_finalizacion, d.resultado_prueba,
                                    (COALESCE(d.costo_mano_obra, 0)
                                      + COALESCE((SELECT SUM(r.cantidad * r.costo_unitario)
                                                  FROM mantenimiento_repuestos r
                                                  WHERE r.id_mantenimiento = m.id_mantenimiento), 0)) AS costo_total
                             FROM mantenimientos m
                             JOIN maquinas mq ON mq.id_maquina = m.id_maquina
                             LEFT JOIN persona pt ON pt.id_persona = m.id_persona_tecnico
                             LEFT JOIN detalle_mantenimiento d ON d.id_mantenimiento = m.id_mantenimiento
                             ORDER BY FIELD(m.estado, 'En_Proceso', 'Pendiente', 'Finalizado', 'Cancelado'),
                                      FIELD(m.prioridad, 'Urgente', 'Alta', 'Media', 'Baja'),
                                      m.id_mantenimiento DESC
                             LIMIT 500");
foreach ($ordenes as &$o) {
    $o['id']                 = (int) $o['id'];
    $o['costo_total']        = (float) $o['costo_total'];
}
unset($o);

// Nombres de técnicos ya escritos antes: solo sirven de sugerencia al teclear (el campo sigue siendo libre)
$tecnicos = array_column(filas($conexion, "SELECT DISTINCT TRIM(tecnico_nombre) AS nombre
                                           FROM mantenimientos
                                           WHERE tecnico_nombre IS NOT NULL AND TRIM(tecnico_nombre) <> ''
                                           ORDER BY nombre
                                           LIMIT 200"), 'nombre');

// Costo acumulado por máquina (solo mantenimientos finalizados)
$costos = filas($conexion, "SELECT mq.codigo, mq.nombre,
                                   COUNT(m.id_mantenimiento) AS total,
                                   COALESCE(SUM(m.tipo = 'Preventivo'), 0) AS preventivos,
                                   COALESCE(SUM(m.tipo = 'Correctivo'), 0) AS correctivos,
                                   COALESCE(SUM(d.costo_mano_obra), 0) AS mano_obra,
                                   COALESCE(SUM(rp.total), 0) AS repuestos
                            FROM maquinas mq
                            JOIN mantenimientos m ON m.id_maquina = mq.id_maquina AND m.estado = 'Finalizado'
                            LEFT JOIN detalle_mantenimiento d ON d.id_mantenimiento = m.id_mantenimiento
                            LEFT JOIN (SELECT id_mantenimiento, SUM(cantidad * costo_unitario) AS total
                                       FROM mantenimiento_repuestos
                                       GROUP BY id_mantenimiento) rp ON rp.id_mantenimiento = m.id_mantenimiento
                            GROUP BY mq.id_maquina, mq.codigo, mq.nombre
                            ORDER BY (COALESCE(SUM(d.costo_mano_obra), 0) + COALESCE(SUM(rp.total), 0)) DESC");

// Órdenes terminadas con su costo (detalle de lo que suma la tabla de costos)
$terminadas = filas($conexion, "SELECT m.codigo, m.tipo, m.fecha_solicitud, mq.codigo AS maquina_codigo, mq.nombre AS maquina,
                                       NULLIF(TRIM(COALESCE(NULLIF(TRIM(m.tecnico_nombre), ''),
                                           CONCAT_WS(' ', pt.nombre, pt.apellido_p, pt.apellido_m))), '') AS tecnico,
                                       d.fecha_finalizacion, COALESCE(d.costo_mano_obra, 0) AS mano_obra,
                                       COALESCE((SELECT SUM(r.cantidad * r.costo_unitario) FROM mantenimiento_repuestos r
                                                 WHERE r.id_mantenimiento = m.id_mantenimiento), 0) AS repuestos
                                FROM mantenimientos m
                                JOIN maquinas mq ON mq.id_maquina = m.id_maquina
                                LEFT JOIN persona pt ON pt.id_persona = m.id_persona_tecnico
                                LEFT JOIN detalle_mantenimiento d ON d.id_mantenimiento = m.id_mantenimiento
                                WHERE m.estado = 'Finalizado'
                                ORDER BY m.id_mantenimiento DESC
                                LIMIT 300");

$toast_mensaje = null;
$toast_tipo    = null;

if (isset($_GET['exito'])) {
    $toast_tipo = 'exito';
    switch ($_GET['exito']) {
        case 'solicitado':           $toast_mensaje = 'Solicitud registrada. El siguiente paso es asignar un técnico'; break;
        case 'diagnosticado':        $toast_mensaje = 'Diagnóstico guardado'; break;
        case 'asignado':             $toast_mensaje = 'Técnico asignado. Ya se puede empezar el trabajo'; break;
        case 'repuesto_agregado':    $toast_mensaje = 'Material agregado'; break;
        case 'repuesto_eliminado':   $toast_mensaje = 'Material quitado'; break;
        case 'ejecucion_iniciada':   $toast_mensaje = 'Trabajo iniciado. La máquina queda En mantenimiento'; break;
        case 'avance_registrado':    $toast_mensaje = 'Avance anotado'; break;
        case 'ejecucion_finalizada': $toast_mensaje = 'Trabajo terminado. Ahora hay que probar la máquina'; break;
        case 'prueba_registrada':    $toast_mensaje = 'Prueba registrada'; break;
        case 'cerrado':              $toast_mensaje = 'Orden cerrada. La máquina quedó operativa'; break;
        case 'cancelado':            $toast_mensaje = 'Orden cancelada'; break;
        default:                     $toast_mensaje = 'Operación realizada correctamente';
    }
} elseif (isset($_GET['error'])) {
    $toast_tipo = 'error';
    switch ($_GET['error']) {
        case 'maquina_invalida':       $toast_mensaje = 'La máquina no existe o no está activa'; break;
        case 'mantenimiento_abierto':  $toast_mensaje = 'Esa máquina ya tiene una orden abierta de ese tipo'; break;
        case 'mantenimiento_invalido': $toast_mensaje = 'La orden no existe'; break;
        case 'mantenimiento_cerrado':  $toast_mensaje = 'La orden ya está terminada o cancelada'; break;
        case 'etapa_invalida':         $toast_mensaje = 'Ese paso no corresponde a la etapa actual de la orden'; break;
        case 'sin_tecnico':            $toast_mensaje = 'Primero debe asignar un técnico'; break;
        case 'tecnico_vacio':          $toast_mensaje = 'Escriba el nombre del técnico'; break;
        case 'falta_diagnostico':      $toast_mensaje = 'Para una reparación escriba qué se va a revisar o reparar'; break;
        case 'ya_iniciado':            $toast_mensaje = 'El trabajo ya fue iniciado'; break;
        case 'sin_aprobar':            $toast_mensaje = 'Para cerrar, el trabajo debe estar terminado y la prueba aprobada'; break;
        case 'repuesto_invalido':      $toast_mensaje = 'Ese material no pertenece a esta orden'; break;
        case 'datos_incompletos':      $toast_mensaje = 'Complete los campos obligatorios'; break;
        case 'monto_invalido':         $toast_mensaje = 'Revise las cantidades y los montos (no pueden ser negativos)'; break;
        case 'usuario_invalido':       $toast_mensaje = 'No se pudo identificar al usuario de la sesión'; break;
        case 'accion_invalida':        $toast_mensaje = 'Acción no válida'; break;
        default:                       $toast_mensaje = 'Ocurrió un error al procesar la solicitud';
    }
    // Causa técnica real del fallo (viene de MySQL/PHP) para poder corregirlo rápido
    if ($_GET['error'] === 'guardar' && !empty($_GET['detalle'])) {
        $toast_mensaje .= ' — Detalle: ' . mb_substr((string) $_GET['detalle'], 0, 250);
    }
}

$tab_activa = isset($_GET['tab']) ? (int) $_GET['tab'] : 1;
if ($tab_activa < 1 || $tab_activa > 3) {
    $tab_activa = 1;
}
$ver_mant = isset($_GET['ver']) ? (int) $_GET['ver'] : 0;
if ($ver_mant > 0) {
    $tab_activa = 1;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reparación de Equipos - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* Solo estilos propios de esta pantalla */
        .mt-tabs{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:20px}
        .mt-tab{width:100%;height:auto;margin:0;padding:12px 16px;border:2px solid #e2e8f0;border-radius:12px;background:#fff;cursor:pointer;text-align:center;font:inherit;font-weight:600;color:#475569}
        .mt-tab:hover{border-color:#cbd5e1}
        .mt-tab.activo{border-color:#e63946;background:#fff5f5;color:#1f2937}
        .panel{display:none}.panel.activo{display:block}

        /* Guía rápida */
        .guia{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 16px;margin-bottom:16px}
        .guia summary{cursor:pointer;font-weight:700;color:#1f2937;font-size:14px}
        .guia-pasos{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:12px}
        .guia-pasos div{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:13px;color:#475569}
        .guia-pasos b{display:block;color:#1f2937;margin-bottom:2px}
        .guia-pasos i{display:inline-flex;width:20px;height:20px;border-radius:50%;background:#e63946;color:#fff;align-items:center;justify-content:center;font-size:12px;font-style:normal;margin-right:6px}

        .mt-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px}
        .mt-kpis button{width:100%;height:auto;margin:0;text-align:left;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 14px;cursor:pointer;font:inherit}
        .mt-kpis button:hover{border-color:#cbd5e1;background:#fff}
        .mt-kpis span{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#94a3b8;font-weight:700}
        .mt-kpis b{font-size:22px;color:#1f2937}

        .mt-filtros{display:flex;flex-direction:row;gap:10px;margin:0 0 14px;flex-wrap:wrap;align-items:center;width:100%}
        .mt-filtros input[type=text]{width:auto;flex:0 1 300px;margin:0;box-sizing:border-box;height:40px;padding:0 12px;border:1px solid #d1d5db;border-radius:8px;font:inherit;background:#fff;min-width:240px}
        .mt-chips{display:flex;flex-direction:row;gap:6px;flex-wrap:wrap;align-items:center;width:auto;margin:0}
        .mt-chip{width:auto;height:auto;min-height:0;margin:0;flex:0 0 auto;line-height:1.2;border:1px solid #d1d5db;background:#fff;color:#475569;border-radius:20px;padding:7px 14px;font:inherit;font-size:13px;font-weight:600;cursor:pointer}
        .mt-chip.activo{background:#e63946;border-color:#e63946;color:#fff}
        .fila-clic{cursor:pointer}
        .fila-clic:hover{background:#f8fafc}
        .sub{display:block;font-size:12px;color:#94a3b8}
        .sig{font-weight:600;color:#1f2937}

        /* Combobox con buscador (igual que el de clientes) */
        .combo{position:relative}
        .combo input.combo-in{width:100%;box-sizing:border-box;height:46px;min-height:0;margin:0;padding:0 14px;border:1px solid #d1d5db;border-radius:8px;font:inherit;font-size:15px;line-height:1.2;background:#fff;color:#1f2937;outline:none}
        .combo input.combo-in:focus{border-color:#e63946;box-shadow:0 0 0 3px rgba(230,57,70,.12)}
        .combo-lista{display:none;position:absolute;left:0;right:0;top:100%;margin-top:4px;background:#fff;border:1px solid #cbd5e1;border-radius:8px;box-shadow:0 8px 20px rgba(0,0,0,.12);max-height:220px;overflow-y:auto;z-index:60}
        .combo.abierto .combo-lista{display:block}
        .combo-item{padding:8px 12px;cursor:pointer;font-size:14px;color:#1f2937}
        .combo-item:hover,.combo-item.sel{background:#fff5f5}
        .combo-item small{display:block;color:#94a3b8;font-size:12px}
        .combo-nuevo{color:#2563eb;font-weight:600;border-top:1px solid #f1f5f9}
        .combo-vacio{padding:10px 12px;font-size:13px;color:#94a3b8}
        .combo.elegido input.combo-in{border-color:#28a745;background:#f0fdf4}

        /* Detalle guiado */
        #mDet .modal-caja{max-width:860px;width:96%;max-height:92vh;overflow-y:auto}
        .det-cab{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
        .det-cab strong{font-size:17px;color:#1f2937}
        .det-maq{font-size:14px;color:#475569;margin:4px 0 0}
        .pasos{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin:14px 0}
        .paso{text-align:center;font-size:13px;font-weight:600;color:#94a3b8;padding:9px 4px;border-radius:8px;background:#f1f5f9;border:1px solid #e2e8f0}
        .paso.hecho{background:#ecfdf5;border-color:#34d399;color:#065f46}
        .paso.actual{background:#e63946;border-color:#e63946;color:#fff}
        .ahora{border:2px solid #e63946;border-radius:14px;padding:16px 18px;background:#fff;margin-bottom:14px}
        .ahora.ok{border-color:#34d399;background:#ecfdf5}
        .ahora.no{border-color:#f87171;background:#fef2f2}
        .ahora h3{margin:0 0 4px;font-size:17px;color:#1f2937}
        .ahora .ayuda{margin:0 0 12px;font-size:14px;color:#64748b}
        .aviso{background:#fffbeb;border:1px solid #fcd34d;color:#92400e;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:14px}
        .sec{border:1px solid #e2e8f0;border-radius:12px;padding:12px 16px;background:#fff;margin-bottom:12px}
        .sec h4{margin:0 0 8px;font-size:14px;color:#1f2937}
        details.sec>summary{cursor:pointer;font-weight:700;font-size:14px;color:#1f2937}
        details.sec[open]>summary{margin-bottom:8px}
        .campo-d label,.ahora label,.sec label{display:block;font-size:13px;font-weight:600;color:#475569;margin:10px 0 4px}
        .ahora input[type=text],.ahora input[type=number],.ahora select,.ahora textarea,
        .sec input[type=text],.sec input[type=number],.sec select,.sec textarea{width:100%;box-sizing:border-box;padding:9px 12px;border:1px solid #d1d5db;border-radius:8px;font:inherit;font-size:14px;background:#fff;color:#1f2937}
        textarea{min-height:72px;resize:vertical}
        .fila2{display:grid;grid-template-columns:1fr 1fr;gap:10px}
        .fila4{display:grid;grid-template-columns:110px 2fr 90px 110px;gap:10px}
        .txt{white-space:pre-wrap;font-size:14px;color:#334155;margin:0}
        .meta{font-size:12px;color:#94a3b8;margin-top:6px}
        .vacio{font-size:13px;color:#94a3b8;margin:0}
        .btn-p{box-sizing:border-box;min-height:42px;padding:0 20px;border:none;border-radius:8px;background:#28a745;color:#fff;font:inherit;font-weight:600;cursor:pointer;margin-top:12px}
        .btn-p:hover{filter:brightness(.92)}
        .btn-p.azul{background:#2563eb}
        .btn-p.rojo{background:#d9435e}
        .btn-p.gris{background:#fff;color:#374151;border:1px solid #cbd5e1}
        .btn-grande{display:block;width:100%;min-height:50px;font-size:16px}
        .dos-botones{display:grid;grid-template-columns:1fr 1fr;gap:10px}
        .btn-x{border:none;background:none;color:#d9435e;cursor:pointer;font-size:18px;line-height:1}
        .totales{display:flex;flex-wrap:wrap;gap:18px;font-size:14px;color:#334155}
        .totales b{color:#1f2937}
        .mini-tabla{width:100%;border-collapse:collapse;font-size:13px;margin:6px 0}
        .mini-tabla th{text-align:left;color:#94a3b8;font-size:11px;text-transform:uppercase;padding:4px 6px}
        .mini-tabla td{padding:6px;border-top:1px solid #f1f5f9;color:#334155}
        .caja-oculta{display:none;margin-top:10px}

        /* Nueva solicitud */
        #mNueva .modal-caja{max-width:600px;width:96%;padding:30px 34px}
        #mNueva .modal-header{margin-bottom:22px;padding-bottom:16px}
        a.btn-nuevo,a.btn-nuevo:hover,a.btn-nuevo:focus,a.btn-nuevo:visited{text-decoration:none}
        #mNueva label.t{display:block;font-size:14px;font-weight:700;color:#1f2937;margin:26px 0 10px}
        #mNueva label.t:first-of-type{margin-top:6px}
        #mNueva input[type=text],#mNueva textarea{width:100%;box-sizing:border-box;padding:12px 14px;min-height:110px;border:1px solid #d1d5db;border-radius:8px;font:inherit;font-size:15px;background:#fff;color:#1f2937}
        .opciones-grandes{display:grid;grid-template-columns:1fr 1fr;gap:16px}
        .opciones-grandes label,.pildoras label{cursor:pointer}
        .opciones-grandes input,.pildoras input{display:none}
        .opciones-grandes span{display:block;border:2px solid #e2e8f0;border-radius:12px;padding:16px 18px;line-height:1.5;font-size:14px;color:#475569}
        .opciones-grandes b{display:block;color:#1f2937;font-size:15px}
        .opciones-grandes input:checked + span{border-color:#e63946;background:#fff5f5}
        .pildoras{display:flex;gap:12px;flex-wrap:wrap}
        .pildoras span{display:inline-block;border:2px solid #e2e8f0;border-radius:20px;padding:7px 16px;font-size:14px;font-weight:600;color:#475569}
        .pildoras input:checked + span{border-color:#e63946;background:#e63946;color:#fff}
        #mNueva .acciones{display:flex;justify-content:flex-end;gap:14px;margin-top:32px}
        @media(max-width:900px){.mt-tabs,.mt-kpis,.guia-pasos,.fila2,.fila4,.dos-botones,.opciones-grandes{grid-template-columns:1fr}.pasos{grid-template-columns:repeat(2,1fr)}}
            /* Campo de máquina compacto (se fuerza por si una hoja global le da más altura) */
        #mNueva .combo{height:auto!important;min-height:0!important;padding:0!important;border:0!important;background:transparent!important}
        #mNueva .combo input.combo-in{height:46px!important;min-height:0!important;max-height:46px!important;padding:0 14px!important;line-height:46px!important;box-sizing:border-box!important;width:100%!important;margin:0!important}
        .modal-alerta-caja .alerta-x1,.modal-alerta-caja .alerta-x2{stroke:#d9435e!important}
        .modal-alerta-caja .alerta-mensaje{word-break:break-word}
        #mTer .modal-caja{max-width:1050px;width:96%;max-height:90vh;overflow-y:auto;padding:28px 32px}
        #mTer .modal-header{margin-bottom:18px}
        #mTer .mt-filtros{margin-bottom:12px}
        .fila-maq{cursor:pointer}.fila-maq:hover{background:#f8fafc}
        #mTer{position:fixed!important;top:0!important;left:0!important;right:0!important;bottom:0!important;width:100vw;height:100vh;display:none;align-items:center;justify-content:center;padding:20px;box-sizing:border-box;background:rgba(0,0,0,.5);z-index:1000;overflow-y:auto}
        #mTer.activo{display:flex!important}
        #mTer .modal-caja{position:relative!important;top:auto!important;left:auto!important;right:auto!important;bottom:auto!important;margin:0!important;transform:none!important;width:100%!important;max-width:1050px!important;box-sizing:border-box}
        .pag-barra{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:16px;font-size:14px;color:#64748b}
        .pag-barra:empty{display:none}
        .pag-botones{display:flex;gap:6px;align-items:center}
        .pag-botones button{width:auto;height:auto;min-height:0;margin:0;padding:7px 13px;border:1px solid #d1d5db;border-radius:6px;background:#fff;color:#64748b;font:inherit;font-size:14px;cursor:pointer}
        .pag-botones button:hover:not(:disabled){border-color:#cbd5e1;background:#f8fafc}
        .pag-botones button.activo{background:#d9435e;border-color:#d9435e;color:#fff}
        .pag-botones button:disabled{opacity:.5;cursor:default}
</style>
</head>
<body>

<div class="layout">

        <!-- SIDEBAR -->
        <aside class="sidebar">
            <div class="logo">
                <img src="../../recursos/imagenes/fondoP.jpeg" alt="Logo Gimnasio">
                <span>MI GIMNASIO</span>
            </div>
            <ul class="menu">
                <li><a href="../../Menu/menu.php"><i data-lucide="layout-dashboard"></i> Panel administrativo</a></li>
                <li><a href="../Ventas/listar.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                <li><a href="../Compras/listar.php"><i data-lucide="shopping-bag"></i> Compras</a></li>
                <li><a href="../Cobros/listar.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                <li><a href="../Reservas/listar.php"><i data-lucide="calendar-days"></i> Reservas de Clases</a></li>
                <li><a href="../Entrenamiento/listar.php"><i data-lucide="dumbbell"></i> Entrenamiento Personalizado</a></li>
                <li><a href="../AccesoQR/listar.php"><i data-lucide="scan-qr-code"></i> Acceso con QR</a></li>
                <li><a href="../MantenimientoMaquinas/listar.php" class="activo"><i data-lucide="wrench"></i> Reparación de Equipos</a></li>

                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="folder"></i> Mantenimientos</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../Clientes/listar.php"><i data-lucide="users"></i> Clientes</a></li>
                        <li><a href="../Entrenadores/listar.php"><i data-lucide="user-round"></i> Entrenadores</a></li>
                        <li><a href="../Planes/listar.php"><i data-lucide="clipboard-list"></i> Planes</a></li>
                        <li><a href="../Servicios/listar.php"><i data-lucide="wrench"></i> Servicios</a></li>
                        <li><a href="../Usuarios/listar.php"><i data-lucide="circle-user"></i> Usuarios</a></li>
                        <li><a href="../Productos/listar.php"><i data-lucide="package"></i> Productos</a></li>
                        <li><a href="../Categorias/listar.php"><i data-lucide="layers"></i> Categorías</a></li>
                        <li><a href="../Proveedores/listar.php"><i data-lucide="truck"></i> Proveedores</a></li>
                        <li><a href="../Horarios/listar.php"><i data-lucide="clock"></i> Horarios de Clases</a></li>
                        <li><a href="../Clases/listar.php"><i data-lucide="trophy"></i> Clases y Actividades</a></li>
                        <li><a href="../Maquinas/listar.php"><i data-lucide="cog"></i> Máquinas</a></li>
                    </ul>
                </li>

                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="trending-up"></i> Reportes</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../../Mantenimientos/Reportes/balance_pendiente.php"><i data-lucide="wallet"></i> Balance Pendiente</a></li>
                        <li><a href="../../Mantenimientos/Reportes/clientes.php"><i data-lucide="users"></i> Clientes</a></li>
                        <li><a href="../../Mantenimientos/Reportes/membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cobros_fecha.php"><i data-lucide="credit-card"></i> Cobros por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/ventas_fecha.php"><i data-lucide="shopping-cart"></i> Ventas por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/compras_fecha.php"><i data-lucide="package"></i> Compras por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cargos_pendientes.php"><i data-lucide="circle-alert"></i> Cargos Pendientes</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cobros_mes.php"><i data-lucide="chart-no-axes-combined"></i> Cobros por Mes</a></li>
                    </ul>
                </li>

                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="search"></i> Consultas</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../../consultas/ventas.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                        <li><a href="../../consultas/cobros.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                        <li><a href="../../consultas/compras.php"><i data-lucide="package"></i> Compras</a></li>
                        <li><a href="../../consultas/membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                        <li><a href="../../consultas/entrenadores.php"><i data-lucide="dumbbell"></i> Entrenadores</a></li>
                        <li><a href="../../consultas/productos.php"><i data-lucide="store"></i> Productos</a></li>
                        <li><a href="../../consultas/reservas.php"><i data-lucide="calendar-days"></i> Reservas</a></li>
                        <li><a href="../../consultas/clases.php"><i data-lucide="trophy"></i> Clases</a></li>
                        <li><a href="../../consultas/proveedores.php"><i data-lucide="truck"></i> Proveedores</a></li>
                    </ul>
                </li>

                <li><a href="../../login/login.php"><i data-lucide="log-out"></i> Cerrar sesión</a></li>
            </ul>
        </aside>

<!-- Iconos (librería local, funciona sin internet) -->
    <script src="../../recursos/scripts/lucide.min.js"></script>
    <script>lucide.createIcons();</script>


    <!-- CONTENIDO -->
    <main class="contenido">

        <div class="topbar">
            <h1>Reparación de Equipos</h1>
            <div class="usuario-info">
                Usuario: <strong><?php echo h($_SESSION['usuario']); ?></strong>
            </div>
        </div>

        <?php if ($errores_sql): ?>
        <div style="background:#fef2f2;border:1px solid #f87171;color:#991b1b;border-radius:10px;padding:12px 16px;margin-bottom:14px;font-size:14px;">
            <strong>La base de datos devolvió un error, por eso no se ve información:</strong>
            <?php foreach (array_unique($errores_sql) as $e): ?><div style="margin-top:4px;font-family:monospace;"><?php echo h($e); ?></div><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="tabla-clientes">

            <div class="mt-tabs">
                <button type="button" class="mt-tab <?php echo $tab_activa === 1 ? 'activo' : ''; ?>" data-tab="1">Órdenes</button>
                <button type="button" class="mt-tab <?php echo $tab_activa === 2 ? 'activo' : ''; ?>" data-tab="2">Máquinas</button>
                <button type="button" class="mt-tab <?php echo $tab_activa === 3 ? 'activo' : ''; ?>" data-tab="3">Costos</button>
            </div>

            <!-- ============ TAB 1: ORDENES ============ -->
            <section class="panel <?php echo $tab_activa === 1 ? 'activo' : ''; ?>" id="tab1">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Órdenes de reparación</h2>
                    </div>
                    <a href="#" class="btn-nuevo" onclick="abrirNueva(0);return false;">+ Reportar una falla</a>
                </div>

                <details class="guia" id="guia" open>
                    <summary>¿Cómo funciona? (4 pasos)</summary>
                    <div class="guia-pasos">
                        <div><b><i>1</i>Reportar</b>Se registra la máquina y el problema.</div>
                        <div><b><i>2</i>Asignar técnico</b>Se elige quién se encarga.</div>
                        <div><b><i>3</i>Trabajo</b>El técnico trabaja y anota los materiales usados.</div>
                        <div><b><i>4</i>Prueba y cierre</b>Se prueba la máquina y se cierra la orden.</div>
                    </div>
                    <p style="margin:10px 0 0;font-size:13px;color:#64748b;">Haga clic en cualquier orden: el sistema le indica qué toca hacer ahora.</p>
                </details>

                <div class="mt-kpis">
                    <button type="button" data-f="asignar"><span>Por asignar</span><b id="kAsig">0</b></button>
                    <button type="button" data-f="trabajo"><span>En trabajo</span><b id="kTrab">0</b></button>
                    <button type="button" data-f="prueba"><span>Por probar</span><b id="kPrue">0</b></button>
                    <button type="button" onclick="irATab(2)"><span>Máquinas no operativas</span><b id="kNoOp">0</b></button>
                </div>

                <div class="mt-filtros">
                    <input type="text" id="buscarOrd" placeholder="Buscar máquina, código o técnico">
                    <div class="mt-chips" id="chips">
                        <button type="button" class="mt-chip activo" data-f="abiertas">Abiertas</button>
                        <button type="button" class="mt-chip" data-f="asignar">Por asignar</button>
                        <button type="button" class="mt-chip" data-f="trabajo">En trabajo</button>
                        <button type="button" class="mt-chip" data-f="prueba">Por probar</button>
                        <button type="button" class="mt-chip" data-f="terminadas">Terminadas</button>
                        <button type="button" class="mt-chip" data-f="todas">Todas</button>
                    </div>
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Máquina</th><th>Problema</th><th>Urgencia</th><th>Situación</th><th>Qué sigue</th><th>Técnico</th><th>Fecha</th></tr></thead>
                    <tbody id="tbodyOrd"></tbody>
                </table>
            </section>

            <!-- ============ TAB 2: MAQUINAS ============ -->
            <section class="panel <?php echo $tab_activa === 2 ? 'activo' : ''; ?>" id="tab2">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Estado de las máquinas</h2>
                    </div>
                </div>
                <div class="mt-filtros">
                    <input type="text" id="buscarMaq" placeholder="Buscar código, nombre o ubicación">
                    <div class="mt-chips" id="chipsMaq">
                        <button type="button" class="mt-chip activo" data-o="">Todas</button>
                        <button type="button" class="mt-chip" data-o="Operativa">Operativas</button>
                        <button type="button" class="mt-chip" data-o="En_Mantenimiento">En mantenimiento</button>
                        <button type="button" class="mt-chip" data-o="Fuera_de_Servicio">Fuera de servicio</button>
                    </div>
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Código</th><th>Máquina</th><th>Ubicación</th><th>Estado</th><th>Órdenes abiertas</th><th>Acciones</th></tr></thead>
                    <tbody id="tbodyMaq"></tbody>
                </table>
            </section>

            <!-- ============ TAB 3: COSTOS ============ -->
            <section class="panel <?php echo $tab_activa === 3 ? 'activo' : ''; ?>" id="tab3">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Costos por máquina</h2>
                        <p style="margin:4px 0 0;font-size:13px;color:#94a3b8;">Solo cuenta las órdenes terminadas. Haga clic en una máquina para ver sus órdenes.</p>
                    </div>
                    <a href="#" class="btn-nuevo" id="btnTer" onclick="abrirTerminadas('');return false;">Ver órdenes terminadas</a>
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Código</th><th>Máquina</th><th>Revisiones</th><th>Reparaciones</th><th>Mano de obra</th><th>Materiales</th><th>Total</th></tr></thead>
                    <tbody id="tbodyCos"></tbody>
                    <tfoot id="tfootCos"></tfoot>
                </table>
                <div class="pag-barra" id="pagCos"></div>
            </section>
        </div>

        <!-- MODAL NUEVA SOLICITUD -->
        <div class="modal-overlay" id="mNueva">
            <div class="modal-caja">
                <div class="modal-header"><h2>Reportar una falla o pedir una revisión</h2><span class="modal-cerrar" onclick="cerrarM('mNueva')">&times;</span></div>
                <div id="nuevaCuerpo">
                    <label class="t">1. ¿Qué máquina?</label>
                    <div id="cbMaquina"></div>

                    <label class="t">2. ¿Qué necesita?</label>
                    <div class="opciones-grandes">
                        <label><input type="radio" name="n_tipo" value="Correctivo" checked><span><b>Reparar una falla</b>La máquina tiene un problema.</span></label>
                        <label><input type="radio" name="n_tipo" value="Preventivo"><span><b>Revisión programada</b>Mantenimiento para evitar fallas.</span></label>
                    </div>

                    <label class="t">3. ¿Qué tan urgente es?</label>
                    <div class="pildoras">
                        <label><input type="radio" name="n_prio" value="Baja"><span>Baja</span></label>
                        <label><input type="radio" name="n_prio" value="Media" checked><span>Media</span></label>
                        <label><input type="radio" name="n_prio" value="Alta"><span>Alta</span></label>
                        <label><input type="radio" name="n_prio" value="Urgente"><span>Urgente</span></label>
                    </div>

                    <label class="t">4. Cuente qué pasa</label>
                    <textarea id="n_desc" maxlength="2000" placeholder="Ejemplo: la cinta de correr hace ruido y se detiene sola."></textarea>

                    <div class="acciones">
                        <button type="button" class="btn-p gris" onclick="cerrarM('mNueva')">Cancelar</button>
                        <button type="button" class="btn-p" onclick="accSolicitar()">Enviar solicitud</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL ÓRDENES TERMINADAS -->
        <div class="modal-overlay" id="mTer">
            <div class="modal-caja">
                <div class="modal-header"><h2>Órdenes terminadas</h2><span class="modal-cerrar" onclick="cerrarM('mTer')">&times;</span></div>
                <div class="mt-filtros"><input type="text" id="buscarTer" placeholder="Buscar máquina, código o técnico"></div>
                <div style="overflow-x:auto;">
                <table class="tabla-estilizada">
                    <thead><tr><th>Orden</th><th>Máquina</th><th>Tipo</th><th>Técnico</th><th>Terminada</th><th>Mano de obra</th><th>Materiales</th><th>Total</th></tr></thead>
                    <tbody id="tbodyTer"></tbody>
                    <tfoot id="tfootTer"></tfoot>
                </table></div>
                <div class="pag-barra" id="pagTer"></div>
            </div>
        </div>

        <!-- MODAL DETALLE -->
        <div class="modal-overlay" id="mDet">
            <div class="modal-caja">
                <div class="modal-header"><h2>Orden de reparación</h2><span class="modal-cerrar" onclick="cerrarM('mDet')">&times;</span></div>
                <div id="detCuerpo"></div>
            </div>
        </div>

    </main>
</div>

<script>
    const MONEDA   = 'RD$';   // símbolo que se muestra en los montos
    const RUTA     = '../../procesos/procesar_mantenimiento.php';
    const MAQUINAS = <?php echo json_encode($maquinas); ?>;
    const ORDENES  = <?php echo json_encode($ordenes); ?>;
    const TECNICOS = <?php echo json_encode($tecnicos, JSON_UNESCAPED_UNICODE); ?>;   // solo sugerencias
    const TERMINADAS = <?php echo json_encode($terminadas, JSON_UNESCAPED_UNICODE); ?>;
    const COSTOS   = <?php echo json_encode($costos); ?>;
    const VER_MANT = <?php echo (int) $ver_mant; ?>;

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const badge = (t, col) => `<span style="background:${col};color:#fff;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;white-space:nowrap;">${esc(t)}</span>`;
    const $ = id => document.getElementById(id);
    const val = id => $(id).value;
    const lbl = s => String(s ?? '').replace(/_/g, ' ');
    const fecha = s => s ? esc(String(s).slice(0, 16)) : '—';
    const dinero = n => MONEDA + ' ' + Number(n || 0).toLocaleString('es-DO', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    const COLOR_PRIO = {Baja:'#64748b', Media:'#0ea5e9', Alta:'#f97316', Urgente:'#d9435e'};
    const COLOR_OPER = {Operativa:'#28a745', En_Mantenimiento:'#f59e0b', Fuera_de_Servicio:'#d9435e'};
    const COLOR_ETAPA = {Solicitud:'#64748b', Diagnostico:'#0ea5e9', Asignacion:'#2563eb', Repuestos:'#8b5cf6', Ejecucion:'#f59e0b', Pruebas:'#14b8a6', Cierre:'#28a745', Cancelacion:'#d9435e'};
    const NOMBRE_TIPO = {Correctivo:'Reparación', Preventivo:'Revisión'};

    document.querySelectorAll('.submenu-toggle').forEach(b => b.addEventListener('click', function (e) { e.preventDefault(); this.closest('.menu-item').classList.toggle('abierto'); }));

    // La guía rápida se recuerda cerrada si el usuario ya la conoce
    try {
        if (localStorage.getItem('guiaMantCerrada') === '1') $('guia').open = false;
        $('guia').addEventListener('toggle', () => localStorage.setItem('guiaMantCerrada', $('guia').open ? '0' : '1'));
    } catch (e) {}

    // ===== Pestañas =====
    function irATab(n) {
        document.querySelectorAll('.mt-tab').forEach(x => x.classList.toggle('activo', x.dataset.tab === String(n)));
        document.querySelectorAll('.panel').forEach(x => x.classList.toggle('activo', x.id === 'tab' + n));
    }
    document.querySelectorAll('.mt-tab').forEach(t => t.addEventListener('click', () => irATab(parseInt(t.dataset.tab, 10))));

    function abrirM(id)  { $(id).classList.add('activo'); }
    function cerrarM(id) { $(id).classList.remove('activo'); }

    // ===== Envío de formularios al procesador =====
    function postForm(accion, campos) {
        const f = document.createElement('form'); f.method = 'POST'; f.action = RUTA;
        Object.entries(Object.assign({accion}, campos)).forEach(([n, v]) => {
            const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v ?? ''; f.appendChild(i);
        });
        document.body.appendChild(f); f.submit();
    }
    const enviarForm = (accion, campos) => postForm(accion, Object.assign({id_mantenimiento: DET.mantenimiento.id_mantenimiento}, campos || {}));

    // ===== Combobox con buscador (se usa para la máquina y para el técnico) =====
    // items: [{id, texto, sub}]. El valor elegido se lee con comboValor(idContenedor).
    function crearCombo(idCont, items, opciones) {
        opciones = opciones || {};
        const cont = $(idCont);
        cont.className = 'combo';
        cont.innerHTML = '<input type="text" class="combo-in" autocomplete="off" placeholder="' + esc(opciones.placeholder || 'Escriba para buscar...') + '">'
            + '<input type="hidden" class="combo-val"><div class="combo-lista"></div>';
        const entrada = cont.querySelector('.combo-in'), oculto = cont.querySelector('.combo-val'), lista = cont.querySelector('.combo-lista');
        function pintar() {
            const q = entrada.value.trim().toLowerCase();
            const vistos = items.filter(it => !q || (it.texto + ' ' + (it.sub || '')).toLowerCase().includes(q)).slice(0, 60);
            const html = vistos.map(it => `<div class="combo-item" data-id="${it.id}">${esc(it.texto)}${it.sub ? `<small>${esc(it.sub)}</small>` : ''}</div>`).join('');
            lista.innerHTML = html || '<div class="combo-vacio">No se encontró ninguno</div>';
        }
        function elegir(it) {
            oculto.value = it.id; entrada.value = it.texto;
            cont.classList.add('elegido'); cont.classList.remove('abierto');
        }
        entrada.addEventListener('focus', () => { pintar(); cont.classList.add('abierto'); });
        entrada.addEventListener('input', () => { oculto.value = ''; cont.classList.remove('elegido'); pintar(); cont.classList.add('abierto'); });
        entrada.addEventListener('blur', () => setTimeout(() => cont.classList.remove('abierto'), 150));
        lista.addEventListener('mousedown', e => {
            const el = e.target.closest('.combo-item'); if (!el) return;
            e.preventDefault();
            elegir(items.find(it => String(it.id) === el.dataset.id));
        });
        if (opciones.seleccionado) { const it = items.find(x => String(x.id) === String(opciones.seleccionado)); if (it) elegir(it); }
    }
    const comboValor = idCont => $(idCont).querySelector('.combo-val').value;

    const itemsMaquinas = () => MAQUINAS.map(m => ({id: m.id, texto: m.codigo + ' · ' + m.nombre, sub: (m.ubicacion ? m.ubicacion + ' · ' : '') + lbl(m.estado_operativo)}));

    // ===== En qué parte del proceso está una orden =====
    // n: 2 = por asignar, 3 = trabajo, 4 = prueba y cierre, 5 = terminada, 0 = cancelada
    function fase(o) {
        if (o.estado === 'Cancelado')  return {n: 0, label: 'Cancelada', sig: '', col: '#6c757d'};
        if (o.estado === 'Finalizado') return {n: 5, label: 'Terminada', sig: '', col: '#28a745'};
        if (!o.tecnico)                return {n: 2, label: 'Por asignar', sig: 'Asignar un técnico', col: '#f59e0b'};
        if (!o.fecha_inicio)           return {n: 3, label: 'Por empezar', sig: 'Empezar el trabajo', col: '#0ea5e9'};
        if (!o.fecha_finalizacion)     return {n: 3, label: o.resultado_prueba === 'Rechazada' ? 'A corregir' : 'En trabajo', sig: 'Terminar el trabajo', col: '#2563eb'};
        if (o.resultado_prueba === 'Aprobada') return {n: 4, label: 'Lista para cerrar', sig: 'Cerrar la orden', col: '#14b8a6'};
        return {n: 4, label: 'Por probar', sig: 'Probar la máquina', col: '#14b8a6'};
    }

    // ===== Tarjetas de resumen =====
    function actualizarKpis() {
        const cuenta = n => ORDENES.filter(o => fase(o).n === n).length;
        $('kAsig').textContent = cuenta(2); $('kTrab').textContent = cuenta(3); $('kPrue').textContent = cuenta(4);
        $('kNoOp').textContent = MAQUINAS.filter(m => m.estado_operativo !== 'Operativa').length;
    }

    // ===== Tabla de órdenes =====
    let filtroOrd = 'abiertas';
    function pasaFiltro(o) {
        const n = fase(o).n;
        switch (filtroOrd) {
            case 'abiertas':   return n >= 2 && n <= 4;
            case 'asignar':    return n === 2;
            case 'trabajo':    return n === 3;
            case 'prueba':     return n === 4;
            case 'terminadas': return n === 5 || n === 0;
            default:           return true;
        }
    }
    function setFiltroOrd(f) {
        filtroOrd = f;
        document.querySelectorAll('#chips .mt-chip').forEach(c => c.classList.toggle('activo', c.dataset.f === f));
        renderOrdenes();
    }
    function renderOrdenes() {
        const q = $('buscarOrd').value.toLowerCase();
        const filas = ORDENES.filter(o => pasaFiltro(o) && (!q || ((o.codigo || '') + ' ' + o.maquina + ' ' + o.maquina_codigo + ' ' + (o.tecnico || '')).toLowerCase().includes(q)))
            .map(o => { const f = fase(o); return `<tr class="fila-clic" onclick="verDetalle(${o.id})">
                <td><strong>${esc(o.maquina)}</strong><span class="sub">${esc(o.codigo || '#' + o.id)} · ${esc(o.maquina_codigo)}</span></td>
                <td>${esc(NOMBRE_TIPO[o.tipo] || o.tipo)}<span class="sub">${esc(o.problema)}</span></td>
                <td>${badge(o.prioridad, COLOR_PRIO[o.prioridad] || '#6c757d')}</td>
                <td>${badge(f.label, f.col)}</td>
                <td class="sig">${esc(f.sig || '—')}</td>
                <td>${esc(o.tecnico || '—')}</td>
                <td>${fecha(o.fecha_solicitud)}</td></tr>`; });
        $('tbodyOrd').innerHTML = filas.join('') || '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">No hay órdenes en esta vista</td></tr>';
    }
    document.querySelectorAll('#chips .mt-chip').forEach(c => c.addEventListener('click', () => setFiltroOrd(c.dataset.f)));
    document.querySelectorAll('.mt-kpis button[data-f]').forEach(b => b.addEventListener('click', () => setFiltroOrd(b.dataset.f)));
    $('buscarOrd').addEventListener('input', renderOrdenes);

    // ===== Tabla de máquinas =====
    let filtroOper = '';
    function renderMaquinas() {
        const q = $('buscarMaq').value.toLowerCase();
        const filas = MAQUINAS.filter(m => (!q || (m.codigo + ' ' + m.nombre + ' ' + (m.ubicacion || '')).toLowerCase().includes(q)) && (!filtroOper || m.estado_operativo === filtroOper))
            .map(m => `<tr><td>${esc(m.codigo)}</td><td>${esc(m.nombre)}</td><td>${esc(m.ubicacion || '—')}</td>
                <td>${badge(lbl(m.estado_operativo), COLOR_OPER[m.estado_operativo] || '#6c757d')}</td>
                <td>${m.abiertos}</td>
                <td><a href="#" class="btn-nuevo" style="padding:6px 12px;font-size:13px;" onclick="abrirNueva(${m.id});return false;">Reportar falla</a></td></tr>`);
        $('tbodyMaq').innerHTML = filas.join('') || '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">Sin resultados</td></tr>';
    }
    $('buscarMaq').addEventListener('input', renderMaquinas);
    document.querySelectorAll('#chipsMaq .mt-chip').forEach(c => c.addEventListener('click', () => {
        filtroOper = c.dataset.o;
        document.querySelectorAll('#chipsMaq .mt-chip').forEach(x => x.classList.toggle('activo', x === c));
        renderMaquinas();
    }));

    // ===== Tabla de costos =====
    let pagCos = 1;
    function renderCostos() {
        let tm = 0, tr = 0;
        COSTOS.forEach(c => { tm += Number(c.mano_obra); tr += Number(c.repuestos); });
        const paginas = Math.max(1, Math.ceil(COSTOS.length / 10));
        if (pagCos > paginas) pagCos = paginas;
        const filas = COSTOS.slice((pagCos - 1) * 10, pagCos * 10).map(c => {
            const mo = Number(c.mano_obra), rp = Number(c.repuestos);
            return `<tr class="fila-maq" title="Ver órdenes de esta máquina" onclick="abrirTerminadas('${esc(c.codigo)}')"><td>${esc(c.codigo)}</td><td>${esc(c.nombre)}</td><td>${c.preventivos}</td><td>${c.correctivos}</td>
                <td>${dinero(mo)}</td><td>${dinero(rp)}</td><td><strong>${dinero(mo + rp)}</strong></td></tr>`;
        });
        $('tbodyCos').innerHTML = filas.join('') || '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">Todavía no hay órdenes terminadas</td></tr>';
        $('tfootCos').innerHTML = COSTOS.length ? `<tr><td colspan="4" style="text-align:right;font-weight:700;">Total general</td>
            <td><strong>${dinero(tm)}</strong></td><td><strong>${dinero(tr)}</strong></td><td><strong>${dinero(tm + tr)}</strong></td></tr>` : '';

        // Paginación: siempre visible, 10 máquinas por página
        let ini = Math.max(1, pagCos - 2), fin = Math.min(paginas, ini + 4);
        ini = Math.max(1, fin - 4);
        let nums = '';
        for (let i = ini; i <= fin; i++) nums += `<button type="button" class="${i === pagCos ? 'activo' : ''}" data-p="${i}">${i}</button>`;
        $('pagCos').innerHTML = `<span>Página ${pagCos} de ${paginas} (${COSTOS.length} ${COSTOS.length === 1 ? 'máquina' : 'máquinas'} en total)</span>
            <div class="pag-botones"><button type="button" data-p="${pagCos - 1}" ${pagCos === 1 ? 'disabled' : ''}>‹ Anterior</button>${nums}
            <button type="button" data-p="${pagCos + 1}" ${pagCos === paginas ? 'disabled' : ''}>Siguiente ›</button></div>`;
    }
    $('pagCos').addEventListener('click', e => {
        const b = e.target.closest('button[data-p]'); if (!b || b.disabled) return;
        pagCos = parseInt(b.dataset.p, 10); renderCostos();
    });

    const POR_PAGINA = 10;
    let pagTer = 1;
    function renderTerminadas() {
        const q = $('buscarTer').value.trim().toLowerCase();
        const lista = TERMINADAS.filter(o => !q || ((o.codigo || '') + ' ' + o.maquina + ' ' + o.maquina_codigo + ' ' + (o.tecnico || '')).toLowerCase().includes(q));
        const paginas = Math.max(1, Math.ceil(lista.length / POR_PAGINA));
        if (pagTer > paginas) pagTer = paginas;
        if (pagTer < 1) pagTer = 1;
        let tm = 0, tr = 0;
        lista.forEach(o => { tm += Number(o.mano_obra); tr += Number(o.repuestos); });
        const visibles = lista.slice((pagTer - 1) * POR_PAGINA, pagTer * POR_PAGINA);
        $('tbodyTer').innerHTML = visibles.map(o => { const mo = Number(o.mano_obra), rp = Number(o.repuestos);
            return `<tr><td>${esc(o.codigo || '')}</td><td><strong>${esc(o.maquina)}</strong><span class="sub">${esc(o.maquina_codigo)}</span></td>
                <td>${esc(NOMBRE_TIPO[o.tipo] || o.tipo)}</td><td>${esc(o.tecnico || '—')}</td><td>${fecha(o.fecha_finalizacion)}</td>
                <td>${dinero(mo)}</td><td>${dinero(rp)}</td><td><strong>${dinero(mo + rp)}</strong></td></tr>`; }).join('')
            || '<tr><td colspan="8" style="text-align:center;color:#94a3b8;">No hay órdenes terminadas para esta búsqueda</td></tr>';
        $('tfootTer').innerHTML = lista.length ? `<tr><td colspan="5" style="text-align:right;font-weight:700;">Total (${lista.length} ${lista.length === 1 ? 'orden' : 'órdenes'})</td>
            <td><strong>${dinero(tm)}</strong></td><td><strong>${dinero(tr)}</strong></td><td><strong>${dinero(tm + tr)}</strong></td></tr>` : '';

        // Paginación: siempre visible, 10 órdenes por página
        let ini = Math.max(1, pagTer - 2), fin = Math.min(paginas, ini + 4);
        ini = Math.max(1, fin - 4);
        let nums = '';
        for (let i = ini; i <= fin; i++) nums += `<button type="button" class="${i === pagTer ? 'activo' : ''}" data-p="${i}">${i}</button>`;
        $('pagTer').innerHTML = `<span>Página ${pagTer} de ${paginas} (${lista.length} ${lista.length === 1 ? 'orden' : 'órdenes'} en total)</span>
            <div class="pag-botones"><button type="button" data-p="${pagTer - 1}" ${pagTer === 1 ? 'disabled' : ''}>‹ Anterior</button>${nums}
            <button type="button" data-p="${pagTer + 1}" ${pagTer === paginas ? 'disabled' : ''}>Siguiente ›</button></div>`;
    }
    $('pagTer').addEventListener('click', e => {
        const b = e.target.closest('button[data-p]'); if (!b || b.disabled) return;
        pagTer = parseInt(b.dataset.p, 10); renderTerminadas();
    });
    function abrirTerminadas(filtro) {
        $('buscarTer').value = filtro || '';
        pagTer = 1; renderTerminadas(); abrirM('mTer');
    }
    $('buscarTer').addEventListener('input', () => { pagTer = 1; renderTerminadas(); });
    $('btnTer').textContent = 'Ver órdenes terminadas (' + TERMINADAS.length + ')';

    // ===== Nueva solicitud =====
    function abrirNueva(idMaquina) {
        crearCombo('cbMaquina', itemsMaquinas(), {placeholder: 'Escriba el nombre o código de la máquina', seleccionado: idMaquina});
        $('n_desc').value = '';
        document.querySelector('input[name="n_tipo"][value="Correctivo"]').checked = true;
        document.querySelector('input[name="n_prio"][value="Media"]').checked = true;
        abrirM('mNueva');
    }
    function accSolicitar() {
        if (!comboValor('cbMaquina')) return mostrarAlerta('Elija la máquina de la lista.', 'error');
        if (!val('n_desc').trim()) return mostrarAlerta('Cuente qué pasa con la máquina.', 'error');
        postForm('solicitar', {
            id_maquina: comboValor('cbMaquina'),
            tipo: document.querySelector('input[name="n_tipo"]:checked').value,
            prioridad: document.querySelector('input[name="n_prio"]:checked').value,
            descripcion_problema: val('n_desc')
        });
    }

    // ===== Detalle guiado de una orden (los datos los entrega procesar_mantenimiento.php) =====
    let DET = null;
    async function verDetalle(id) {
        try {
            const fd = new FormData();
            fd.append('accion', 'detalle'); fd.append('id_mantenimiento', id);
            const resp = await fetch(RUTA, {method: 'POST', body: fd});
            const r = await resp.json();
            if (r.error) return mostrarAlerta('No se pudo cargar la orden (' + r.error + ').', 'error');
            DET = r; renderDetalle(); abrirM('mDet');
        } catch (e) {
            mostrarAlerta('No se pudo contactar al servidor.', 'error');
        }
    }

    // Formulario para elegir técnico (se usa al asignar y al cambiar de técnico)
    function formAsignar(d, textoBoton) {
        const esCorrectivo = d.tipo === 'Correctivo';
        const sugerencias = TECNICOS.map(t => `<option value="${esc(t)}">`).join('');
        return `<label>Nombre del técnico (escríbalo)</label>
            <input type="text" id="f_tecnico" maxlength="150" list="listaTecnicos" autocomplete="off" placeholder="Ejemplo: Juan Pérez" value="${esc(d.tecnico || '')}">
            <datalist id="listaTecnicos">${sugerencias}</datalist>
            <div class="meta" style="margin:4px 0 0;">Puede ser una persona o una empresa de servicio. No hace falta registrarlo en ningún lado.</div>
            <label>${esCorrectivo ? '¿Qué se va a revisar o reparar? (obligatorio)' : '¿Qué se va a revisar? (opcional)'}</label>
            <textarea id="f_diag" maxlength="2000" placeholder="Ejemplo: revisar la banda y el motor.">${esc(d.diagnostico || '')}</textarea>
            <label>Costo estimado (opcional)</label><input type="number" id="f_costoest" min="0" step="0.01" value="${esc(d.costo_estimado ?? '')}">
            <button type="button" class="btn-p azul btn-grande" onclick="accAsignar()">${textoBoton}</button>`;
    }

    function renderDetalle() {
        const d = DET.mantenimiento, reps = DET.repuestos, seg = DET.seguimiento;
        const f = fase(d);
        const abierto = f.n >= 2 && f.n <= 4;
        const editable = abierto && !d.fecha_finalizacion;
        const puedeRep = editable && !!d.tecnico;

        // Barra de 4 pasos
        const nombres = ['Reportar', 'Asignar técnico', 'Trabajo', 'Prueba y cierre'];
        const barra = nombres.map((t, i) => {
            const n = i + 1, hecho = n === 1 || f.n > n, actual = f.n === n;
            return `<div class="paso ${hecho ? 'hecho' : (actual ? 'actual' : '')}">${hecho ? '✓ ' : n + '. '}${t}</div>`;
        }).join('');

        // Materiales (lista de solo lectura o editable)
        const filasRep = reps.map(r => `<tr><td>${esc(r.tipo)}</td><td>${esc(r.descripcion)}</td><td>${esc(Number(r.cantidad))}</td><td>${dinero(r.subtotal)}</td>
            <td>${puedeRep ? `<button type="button" class="btn-x" title="Quitar" onclick="accElimRep(${r.id_repuesto})">&times;</button>` : ''}</td></tr>`).join('');
        const tablaRep = reps.length
            ? `<table class="mini-tabla"><thead><tr><th>Tipo</th><th>Descripción</th><th>Cant.</th><th>Subtotal</th><th></th></tr></thead><tbody>${filasRep}</tbody></table>`
            : '<p class="vacio">Todavía no se anotó ningún material.</p>';

        // ---- Tarjeta principal: lo que toca hacer ahora ----
        let ahora = '';
        if (f.n === 0) {
            ahora = `<div class="ahora no"><h3>Orden cancelada</h3><p class="ayuda" style="margin:0;">${esc(d.motivo_cancelacion || '')}</p></div>`;
        } else if (f.n === 5) {
            ahora = `<div class="ahora ok"><h3>✓ Orden terminada</h3><p class="ayuda" style="margin:0;">La máquina quedó operativa. ${d.cierra ? 'Cerrada por ' + esc(d.cierra) + '.' : ''}</p></div>`;
        } else if (f.n === 2) {
            ahora = `<div class="ahora"><h3>Paso 2: Asignar un técnico</h3>
                <p class="ayuda">Elija quién se va a encargar de ${d.tipo === 'Correctivo' ? 'la reparación' : 'la revisión'}.</p>
                ${formAsignar(d, 'Asignar y continuar')}</div>`;
        } else if (f.n === 3 && !d.fecha_inicio) {
            ahora = `<div class="ahora"><h3>Paso 3: Empezar el trabajo</h3>
                <p class="ayuda">Técnico: <strong>${esc(d.tecnico)}</strong>. Al empezar, la máquina pasa a “En mantenimiento”.</p>
                <button type="button" class="btn-p btn-grande" onclick="accIniciar()">Empezar el trabajo</button>
                <details class="sec" style="margin:14px 0 0;"><summary>Cambiar de técnico</summary>${formAsignar(d, 'Guardar cambio')}</details></div>`;
        } else if (f.n === 3) {
            ahora = `<div class="ahora"><h3>Paso 3: Trabajo en curso</h3>
                <p class="ayuda">Técnico: <strong>${esc(d.tecnico)}</strong> · Empezó el ${fecha(d.fecha_inicio)}</p>
                ${d.resultado_prueba === 'Rechazada' ? `<div class="aviso"><strong>La prueba anterior falló:</strong> ${esc(d.detalle_prueba || '')}<br>Corrija el trabajo y vuelva a terminarlo.</div>` : ''}
                <h4 style="margin:6px 0 2px;">Materiales y repuestos usados <span style="font-weight:400;color:#94a3b8;">(opcional)</span></h4>
                ${tablaRep}
                <div class="fila4">
                    <div><label>Tipo</label><select id="f_tipoitem"><option>Repuesto</option><option>Herramienta</option><option>Material</option></select></div>
                    <div><label>¿Qué se usó?</label><input type="text" id="f_descitem" maxlength="150" placeholder="Ejemplo: banda de la cinta"></div>
                    <div><label>Cantidad</label><input type="number" id="f_cant" min="0.01" step="0.01" value="1"></div>
                    <div><label>Costo c/u</label><input type="number" id="f_costou" min="0" step="0.01" value="0"></div>
                </div>
                <button type="button" class="btn-p gris" onclick="accRepuesto()">+ Agregar material</button>

                <details class="sec" style="margin:14px 0 0;"><summary>Anotar un avance (opcional)</summary>
                    <div class="fila2"><div><label>Tipo de trabajo</label><select id="f_tt">
                        <option value="Reparacion">Reparación</option><option value="Sustitucion_de_piezas">Sustitución de piezas</option>
                        <option value="Lubricacion">Lubricación</option><option value="Limpieza">Limpieza</option>
                        <option value="Ajuste">Ajuste</option><option value="Otro">Otro</option></select></div>
                    <div><label>Horas trabajadas</label><input type="number" id="f_horas" min="0" step="0.25"></div></div>
                    <label>¿Qué se hizo?</label><input type="text" id="f_avance" maxlength="255">
                    <button type="button" class="btn-p gris" onclick="accAvance()">Guardar avance</button></details>

                <hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0 4px;">
                <h4 style="margin:6px 0 2px;">Cuando termine</h4>
                <label>Resumen: ¿qué se hizo?</label><textarea id="f_trabajo" maxlength="2000">${esc(d.trabajo_realizado || '')}</textarea>
                <label>Costo de mano de obra (${MONEDA})</label><input type="number" id="f_mano" min="0" step="0.01" value="${esc(d.costo_mano_obra ?? 0)}">
                <button type="button" class="btn-p btn-grande" onclick="accFinalizar()">Terminar el trabajo y pasar a prueba</button></div>`;
        } else if (d.resultado_prueba === 'Aprobada') {
            ahora = `<div class="ahora"><h3>Paso 4: Cerrar la orden</h3><p class="ayuda">La prueba ya fue aprobada.</p>
                <label>Observaciones finales (opcional)</label><textarea id="f_obs" maxlength="2000">${esc(d.observaciones || '')}</textarea>
                <button type="button" class="btn-p btn-grande" onclick="accCerrar()">Cerrar la orden</button></div>`;
        } else {
            ahora = `<div class="ahora"><h3>Paso 4: Probar la máquina</h3>
                <p class="ayuda">El trabajo terminó el ${fecha(d.fecha_finalizacion)}. Pruebe la máquina: ¿funciona bien?</p>
                <label>Observaciones finales (opcional)</label><textarea id="f_obs" maxlength="2000"></textarea>
                <div class="dos-botones">
                    <button type="button" class="btn-p btn-grande" onclick="accAprobar()">Sí, funciona. Cerrar orden</button>
                    <button type="button" class="btn-p rojo btn-grande" onclick="$('cajaFalla').style.display='block';this.style.display='none';">No, hay que corregir</button>
                </div>
                <div class="caja-oculta" id="cajaFalla"><label>¿Qué falló? (obligatorio)</label><textarea id="f_detprueba" maxlength="2000"></textarea>
                    <button type="button" class="btn-p rojo btn-grande" onclick="accRechazar()">Devolver al trabajo</button></div></div>`;
        }

        // ---- Resumen de lo ya hecho ----
        const resumen = [];
        resumen.push(`<div class="sec"><h4>Problema reportado</h4><p class="txt">${esc(d.descripcion_problema)}</p><div class="meta">Reportado por ${esc(d.solicita)} el ${fecha(d.fecha_solicitud)}</div></div>`);
        if (d.tecnico && f.n !== 2) resumen.push(`<div class="sec"><h4>Técnico</h4><p class="txt">${esc(d.tecnico)}</p><div class="meta">Asignado por ${esc(d.asigna || '—')} el ${fecha(d.fecha_asignacion)}</div></div>`);
        if (d.diagnostico && f.n !== 2) resumen.push(`<div class="sec"><h4>Qué se va a reparar o revisar</h4><p class="txt">${esc(d.diagnostico)}</p>${d.costo_estimado !== null ? `<div class="meta">Costo estimado: ${dinero(d.costo_estimado)}</div>` : ''}</div>`);
        if (f.n >= 4 || f.n === 5 || f.n === 0) {
            if (reps.length) resumen.push(`<div class="sec"><h4>Materiales usados</h4>${tablaRep}</div>`);
            if (d.trabajo_realizado) resumen.push(`<div class="sec"><h4>Trabajo realizado</h4><p class="txt">${esc(d.trabajo_realizado)}</p></div>`);
            if (d.fecha_prueba) resumen.push(`<div class="sec"><h4>Prueba: ${esc(d.resultado_prueba)}</h4><p class="txt">${esc(d.detalle_prueba || 'Sin comentarios.')}</p></div>`);
            if (d.observaciones) resumen.push(`<div class="sec"><h4>Observaciones</h4><p class="txt">${esc(d.observaciones)}</p></div>`);
        }
        resumen.push(`<div class="sec"><h4>Costos</h4><div class="totales"><span>Mano de obra: <b>${dinero(d.costo_mano_obra)}</b></span>
            <span>Materiales: <b>${dinero(DET.costo_repuestos)}</b></span><span>Total: <b>${dinero(DET.costo_total)}</b></span></div></div>`);

        // ---- Historial y cancelación (secundarios) ----
        const filasSeg = seg.map(s => `<tr><td>${fecha(s.fecha_hora)}</td><td>${badge(s.etapa, COLOR_ETAPA[s.etapa] || '#6c757d')}</td>
            <td>${esc(s.detalle)}${s.horas_trabajadas !== null ? ' (' + esc(Number(s.horas_trabajadas)) + ' h)' : ''}</td><td>${esc(s.usuario)}</td></tr>`).join('');
        const historial = `<details class="sec"><summary>Historial de la orden (${seg.length})</summary>
            <table class="mini-tabla"><thead><tr><th>Fecha</th><th>Etapa</th><th>Detalle</th><th>Usuario</th></tr></thead><tbody>${filasSeg}</tbody></table></details>`;
        const cancelar = abierto ? `<details class="sec"><summary style="color:#d9435e;">Cancelar esta orden</summary>
            <label>¿Por qué se cancela?</label><input type="text" id="f_motivo" maxlength="255">
            <button type="button" class="btn-p rojo" onclick="accCancelar()">Cancelar la orden</button></details>` : '';

        $('detCuerpo').innerHTML = `
            <div class="det-cab"><strong>${esc(d.codigo || '#' + d.id_mantenimiento)}</strong>
                ${badge(f.label, f.col)} ${badge(NOMBRE_TIPO[d.tipo] || d.tipo, '#475569')} ${badge('Urgencia ' + d.prioridad, COLOR_PRIO[d.prioridad] || '#6c757d')}</div>
            <p class="det-maq">${esc(d.maquina)} <span style="color:#94a3b8;">(${esc(d.maquina_codigo)})</span> · ${badge(lbl(d.estado_operativo), COLOR_OPER[d.estado_operativo] || '#6c757d')}</p>
            <div class="pasos">${barra}</div>
            ${ahora}${resumen.join('')}${historial}${cancelar}`;

    }

    // ===== Acciones del proceso (las ejecuta procesar_mantenimiento.php, que vuelve a verificar todo) =====
    function accAsignar() {
        if (!val('f_tecnico').trim()) return mostrarAlerta('Escriba el nombre del técnico.', 'error');
        if (DET.mantenimiento.tipo === 'Correctivo' && !val('f_diag').trim()) return mostrarAlerta('Escriba qué se va a revisar o reparar.', 'error');
        enviarForm('asignar', {tecnico_nombre: val('f_tecnico'), diagnostico: val('f_diag'), costo_estimado: val('f_costoest')});
    }
    function accRepuesto() {
        if (!val('f_descitem').trim()) return mostrarAlerta('Escriba qué se usó.', 'error');
        if (!(parseFloat(val('f_cant')) > 0)) return mostrarAlerta('La cantidad debe ser mayor que cero.', 'error');
        enviarForm('agregar_repuesto', {tipo_item: val('f_tipoitem'), descripcion_item: val('f_descitem'), cantidad: val('f_cant'), costo_unitario: val('f_costou')});
    }
    function accElimRep(id) {
        const r = DET.repuestos.find(x => x.id_repuesto == id); if (!r) return;
        confirmarAccion('Quitar material', '¿Quitar <strong>' + esc(r.descripcion) + '</strong> de esta orden?', 'Sí, quitar', () => enviarForm('eliminar_repuesto', {id_repuesto: id}));
    }
    function accIniciar() {
        confirmarAccion('Empezar el trabajo', 'La máquina pasará a <strong>En mantenimiento</strong>.', 'Sí, empezar', () => enviarForm('iniciar_ejecucion'));
    }
    function accAvance() {
        if (!val('f_avance').trim()) return mostrarAlerta('Escriba qué se hizo.', 'error');
        enviarForm('registrar_avance', {tipo_trabajo: val('f_tt'), horas_trabajadas: val('f_horas'), detalle: val('f_avance')});
    }
    function accFinalizar() {
        if (!val('f_trabajo').trim()) return mostrarAlerta('Escriba el resumen de lo que se hizo.', 'error');
        const datos = {trabajo_realizado: val('f_trabajo'), costo_mano_obra: val('f_mano')};
        confirmarAccion('Terminar el trabajo', 'Después solo queda probar la máquina.', 'Sí, terminar', () => enviarForm('finalizar_ejecucion', datos));
    }
    function accAprobar() {
        const datos = {resultado_prueba: 'Aprobada', cerrar: '1', observaciones: val('f_obs')};
        confirmarAccion('Cerrar la orden', 'La máquina quedará <strong>Operativa</strong> y la orden no se podrá modificar.', 'Sí, cerrar', () => enviarForm('registrar_prueba', datos));
    }
    function accRechazar() {
        if (!val('f_detprueba').trim()) return mostrarAlerta('Explique qué falló.', 'error');
        enviarForm('registrar_prueba', {resultado_prueba: 'Rechazada', detalle_prueba: val('f_detprueba')});
    }
    function accCerrar() {
        const datos = {observaciones: val('f_obs')};
        confirmarAccion('Cerrar la orden', 'La máquina quedará <strong>Operativa</strong>.', 'Sí, cerrar', () => enviarForm('cerrar', datos));
    }
    function accCancelar() {
        const motivo = val('f_motivo').trim();
        if (!motivo) return mostrarAlerta('Escriba por qué se cancela.', 'error');
        confirmarAccion('Cancelar la orden', 'No se podrá reabrir.', 'Sí, cancelar', () => enviarForm('cancelar', {motivo_cancelacion: motivo}));
    }

    // ===== Confirmación y alerta (mismo estilo que las demás pantallas) =====
    function confirmarAccion(titulo, texto, textoBoton, callback) {
        const ov = document.createElement('div');
        ov.className = 'modal-overlay'; ov.id = 'modalConfirm';
        ov.innerHTML = `<div class="modal-caja modal-alerta-caja">
            <div class="alerta-icono-contenedor"><svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
              <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="#d9435e"/>
              <path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round" stroke="#d9435e" d="M22 22l22 22"/>
              <path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round" stroke="#d9435e" d="M44 22l-22 22"/></svg></div>
            <h2 class="alerta-titulo">${titulo}</h2><p class="alerta-mensaje">${texto}</p>
            <div class="modal-acciones modal-acciones-centradas">
              <button type="button" class="btn-cancelar" id="cfNo">Cancelar</button>
              <button type="button" class="btn-desactivar" id="cfSi">${textoBoton}</button></div></div>`;
        document.body.appendChild(ov);
        ov.querySelector('#cfNo').onclick = () => ov.remove();
        ov.onclick = e => { if (e.target === ov) ov.remove(); };
        ov.querySelector('#cfSi').onclick = () => { ov.remove(); callback(); };
        requestAnimationFrame(() => ov.classList.add('activo'));
    }
    function mostrarAlerta(mensaje, tipo) {
        const ex = $('modalAlerta'); if (ex) ex.remove();
        const ok = (tipo === 'exito'), col = ok ? '#28a745' : '#d9435e';
        const icono = ok
            ? `<path class="alerta-check" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" stroke="${col}" d="M18 34l10 10 20-20"/>`
            : `<path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round" stroke="${col}" d="M22 22l22 22"/><path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round" stroke="${col}" d="M44 22l-22 22"/>`;
        const ov = document.createElement('div');
        ov.className = 'modal-overlay'; ov.id = 'modalAlerta';
        ov.innerHTML = `<div class="modal-caja modal-alerta-caja">
            <div class="alerta-icono-contenedor"><svg class="alerta-icono-svg animar" viewBox="0 0 66 66"><circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${col}"/>${icono}</svg></div>
            <h2 class="alerta-titulo">${ok ? '¡Listo!' : 'Ups, algo salió mal'}</h2><p class="alerta-mensaje">${esc(mensaje)}</p>
            <button type="button" class="btn-continuar-alerta ${ok ? 'btn-continuar-exito' : 'btn-continuar-error'}">Continuar</button></div>`;
        document.body.appendChild(ov);
        ov.querySelector('button').onclick = () => ov.remove();
        ov.onclick = e => { if (e.target === ov) ov.remove(); };
        requestAnimationFrame(() => ov.classList.add('activo'));
    }

    document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.remove('activo'); }));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('.modal-overlay.activo').forEach(m => m.classList.remove('activo')); });

    // El modal se cuelga del body para que quede centrado respecto a toda la ventana
    document.body.appendChild($('mTer'));

    // ===== Inicio =====
    actualizarKpis(); renderOrdenes(); renderMaquinas(); renderCostos();
    if (VER_MANT) verDetalle(VER_MANT);

    <?php if ($toast_mensaje): ?>
    mostrarAlerta(<?php echo json_encode($toast_mensaje); ?>, <?php echo json_encode($toast_tipo); ?>);
    <?php endif; ?>
    (function () {
        const u = new URL(window.location);
        ['exito', 'error', 'detalle', 'ver', 'tab'].forEach(p => u.searchParams.delete(p));
        window.history.replaceState({}, '', u);
    })();
</script>

<!-- Modal Cerrar Sesión -->
<div id="modalCerrarSesion" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; justify-content:center; align-items:center;">
    <div style="background:#fff; border-radius:12px; padding:40px 30px; max-width:400px; width:90%; text-align:center; box-shadow:0 10px 30px rgba(0,0,0,0.2);">
        <div style="width:70px; height:70px; border-radius:50%; border:3px solid #2563eb; display:flex; align-items:center; justify-content:center; margin:0 auto 20px;">
            <span style="font-size:32px; color:#2563eb; font-weight:bold;">✕</span>
        </div>
        <h2 style="margin:0 0 10px; font-size:1.4rem; color:#1e293b;">Cerrar sesión</h2>
        <p style="color:#64748b; margin:0 0 30px;">¿Estás seguro de que deseas cerrar sesión del sistema?</p>
        <div style="display:flex; gap:12px; justify-content:center; align-items:center;">
            <a href="#" onclick="cerrarModalSesion(); return false;" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#e2e8f0; color:#1e293b; font-size:0.95rem; font-weight:600; text-decoration:none; display:inline-block;">Cancelar</a>
            <a href="../../login/login.php" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#2563eb; color:#fff; font-size:0.95rem; font-weight:600; text-decoration:none; display:inline-block;">Sí, cerrar sesión</a>
        </div>
    </div>
</div>
<script>
    document.querySelector('.menu a[href="../../login/login.php"]').addEventListener('click', function (e) {
        e.preventDefault(); document.getElementById('modalCerrarSesion').style.display = 'flex';
    });
    function cerrarModalSesion() { document.getElementById('modalCerrarSesion').style.display = 'none'; }
    document.getElementById('modalCerrarSesion').addEventListener('click', function (e) { if (e.target === this) cerrarModalSesion(); });
</script>

</body>
</html>