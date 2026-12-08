<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */
mysqli_report(MYSQLI_REPORT_OFF);

/* ==========================================================================
   PANTALLA: ENTRENAMIENTO PERSONALIZADO
   --------------------------------------------------------------------------
   Flujo: valoraciones_iniciales -> objetivos_cliente -> rutinas (+ rutina_detalle)
          -> sesiones_entrenamiento y seguimientos
   Este archivo solo LEE. Todo lo que escribe se procesa en
   ../../procesos/procesar_entrenamiento.php
   ========================================================================== */

$fase_activa = isset($_GET['fase']) ? (int) $_GET['fase'] : 1;
if ($fase_activa < 1 || $fase_activa > 5) $fase_activa = 1;

$errores_bd = [];

/** Ejecuta un SELECT y devuelve todas las filas (arreglo vacio si falla, y guarda el error). */
function consultar(mysqli $con, string $sql): array {
    global $errores_bd;
    $rs = mysqli_query($con, $sql);
    if (!$rs) {
        $errores_bd[] = mysqli_error($con);
        return [];
    }
    return mysqli_fetch_all($rs, MYSQLI_ASSOC);
}

/** json_encode seguro para incrustar dentro de <script>. */
function j($v): string {
    $r = json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
    return $r === false ? 'null' : $r;
}

/** Argumentos JS para usar dentro de un atributo onclick="..." (escapados para HTML). */
function js_args(...$args): string {
    $partes = array_map(function ($a) {
        return json_encode($a, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    }, $args);
    return htmlspecialchars(implode(', ', $partes), ENT_QUOTES);
}

function a_float($v): ?float { return $v === null ? null : (float) $v; }

// ---- Fase 1 · membresias (servicios + planes + clientes + persona) ----
$membresias = consultar($conexion, "
    SELECT s.id_servicio AS id, s.id_cliente,
           CONCAT_WS(' ', p.nombre, p.apellido_p, p.apellido_m) AS cliente,
           pl.nombre AS plan, s.estado, s.fecha_vencimiento AS vence,
           TIMESTAMPDIFF(YEAR, p.fecha_nacimiento, CURDATE()) AS edad
      FROM servicios s
      INNER JOIN clientes c ON c.id_cliente = s.id_cliente
      INNER JOIN persona  p ON p.id_persona = c.id_persona
      INNER JOIN planes  pl ON pl.id_plan   = s.id_plan
     WHERE c.estado = 'activo'
     ORDER BY (s.estado = 'Activo' AND s.fecha_vencimiento >= CURDATE()) DESC, p.nombre, s.id_servicio");
foreach ($membresias as &$m) {
    $m['id'] = (int) $m['id'];
    $m['id_cliente'] = (int) $m['id_cliente'];
    $m['edad'] = $m['edad'] !== null ? (int) $m['edad'] : null;
}
unset($m);

// ---- Clientes activos para reservar sesion (con indicador de membresia vigente) ----
$clientes_sel = consultar($conexion, "
    SELECT c.id_cliente,
           CONCAT_WS(' ', p.nombre, p.apellido_p, p.apellido_m) AS cliente,
           IF(EXISTS (SELECT 1 FROM servicios s
                       WHERE s.id_cliente = c.id_cliente AND s.estado = 'Activo'
                         AND s.fecha_vencimiento >= CURDATE()), 'Activo', 'Vencido') AS estado
      FROM clientes c
      INNER JOIN persona p ON p.id_persona = c.id_persona
     WHERE c.estado = 'activo'
     ORDER BY p.nombre, p.apellido_p");

// ---- Entrenadores activos ----
$entrenadores = consultar($conexion, "
    SELECT e.id_entrenador AS id,
           CONCAT_WS(' ', p.nombre, p.apellido_p) AS nombre,
           e.especialidad
      FROM entrenadores e
      INNER JOIN persona p ON p.id_persona = e.id_persona
     WHERE e.estado = 'activo'
     ORDER BY p.nombre");
foreach ($entrenadores as &$e) { $e['id'] = (int) $e['id']; }
unset($e);

// ---- Ejercicios activos ----
$ejercicios = consultar($conexion, "
    SELECT id_ejercicio AS id, nombre, REPLACE(grupo_muscular, '_', ' ') AS grupo
      FROM ejercicios
     WHERE estado = 'activo'
     ORDER BY grupo_muscular, nombre");
foreach ($ejercicios as &$e) { $e['id'] = (int) $e['id']; }
unset($e);

// ---- valoraciones_iniciales ----
$valoraciones = consultar($conexion, "
    SELECT v.id_valoracion AS id, v.id_servicio AS servicio,
           CONCAT_WS(' ', pc.nombre, pc.apellido_p, pc.apellido_m) AS cliente,
           CONCAT_WS(' ', pe.nombre, pe.apellido_p) AS entrenador,
           v.fecha_valoracion AS fecha, v.peso_kg AS peso, v.estatura_cm AS estatura,
           v.grasa_corporal AS grasa, v.lesiones, v.limitaciones_fisicas AS limitaciones,
           v.condiciones_medicas AS condiciones, v.medicamentos, v.observaciones, v.id_entrenador AS entrenador_id, v.estado
      FROM valoraciones_iniciales v
      INNER JOIN servicios s     ON s.id_servicio   = v.id_servicio
      INNER JOIN clientes c      ON c.id_cliente    = s.id_cliente
      INNER JOIN persona pc      ON pc.id_persona   = c.id_persona
      INNER JOIN entrenadores en ON en.id_entrenador = v.id_entrenador
      INNER JOIN persona pe      ON pe.id_persona   = en.id_persona
     ORDER BY v.fecha_valoracion DESC, v.id_valoracion DESC");
foreach ($valoraciones as &$v) {
    $v['id'] = (int) $v['id'];
    $v['servicio'] = (int) $v['servicio'];
    $v['entrenador_id'] = (int) $v['entrenador_id'];
    $v['peso'] = (float) $v['peso'];
    $v['estatura'] = (float) $v['estatura'];
    $v['grasa'] = a_float($v['grasa']);
}
unset($v);

// ---- objetivos_cliente ----
$objetivos = consultar($conexion, "
    SELECT o.id_objetivo AS id, o.id_valoracion AS valoracion,
           CONCAT_WS(' ', pc.nombre, pc.apellido_p, pc.apellido_m) AS cliente,
           o.tipo_objetivo AS tipo, o.descripcion, o.peso_meta_kg AS peso_meta,
           o.plazo_semanas AS plazo, o.fecha_inicio AS inicio, o.estado
      FROM objetivos_cliente o
      INNER JOIN valoraciones_iniciales v ON v.id_valoracion = o.id_valoracion
      INNER JOIN servicios s ON s.id_servicio = v.id_servicio
      INNER JOIN clientes c  ON c.id_cliente  = s.id_cliente
      INNER JOIN persona pc  ON pc.id_persona = c.id_persona
     ORDER BY o.fecha_inicio DESC, o.id_objetivo DESC");
foreach ($objetivos as &$o) {
    $o['id'] = (int) $o['id'];
    $o['valoracion'] = (int) $o['valoracion'];
    $o['peso_meta'] = a_float($o['peso_meta']);
    $o['plazo'] = (int) $o['plazo'];
}
unset($o);

// ---- rutinas + rutina_detalle ----
$rutinas = consultar($conexion, "
    SELECT r.id_rutina AS id, r.id_objetivo AS objetivo,
           CONCAT_WS(' ', pc.nombre, pc.apellido_p, pc.apellido_m) AS cliente,
           CONCAT_WS(' ', pe.nombre, pe.apellido_p) AS entrenador,
           r.nombre, r.fecha_inicio AS inicio, r.fecha_fin AS fin, r.estado,
           r.id_entrenador AS entrenador_id, r.observaciones AS obs,
           v.peso_kg AS peso_ini, v.grasa_corporal AS grasa_ini, o.peso_meta_kg AS peso_meta
      FROM rutinas r
      INNER JOIN objetivos_cliente o      ON o.id_objetivo   = r.id_objetivo
      INNER JOIN valoraciones_iniciales v ON v.id_valoracion = o.id_valoracion
      INNER JOIN servicios s              ON s.id_servicio   = v.id_servicio
      INNER JOIN clientes c               ON c.id_cliente    = s.id_cliente
      INNER JOIN persona pc               ON pc.id_persona   = c.id_persona
      INNER JOIN entrenadores en          ON en.id_entrenador = r.id_entrenador
      INNER JOIN persona pe               ON pe.id_persona   = en.id_persona
     ORDER BY r.fecha_inicio DESC, r.id_rutina DESC");

$detalle_por_rutina = [];
$filas_detalle = consultar($conexion, "
    SELECT d.id_rutina, d.id_ejercicio, d.dia_semana AS dia, ej.nombre AS ejercicio, d.orden, d.series,
           d.repeticiones AS reps, d.peso_kg AS peso, d.descanso_segundos AS descanso
      FROM rutina_detalle d
      INNER JOIN ejercicios ej ON ej.id_ejercicio = d.id_ejercicio
     ORDER BY d.id_rutina,
              FIELD(d.dia_semana,'Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo'),
              d.orden");
foreach ($filas_detalle as $d) {
    $d['id_ejercicio'] = (int) $d['id_ejercicio'];
    $d['orden']    = (int) $d['orden'];
    $d['series']   = (int) $d['series'];
    $d['reps']     = (int) $d['reps'];
    $d['peso']     = a_float($d['peso']);
    $d['descanso'] = $d['descanso'] !== null ? (int) $d['descanso'] : null;
    $detalle_por_rutina[(int) $d['id_rutina']][] = $d;
}
foreach ($rutinas as &$r) {
    $r['id'] = (int) $r['id'];
    $r['objetivo'] = (int) $r['objetivo'];
    $r['entrenador_id'] = (int) $r['entrenador_id'];
    $r['peso_ini'] = (float) $r['peso_ini'];
    $r['grasa_ini'] = a_float($r['grasa_ini']);
    $r['peso_meta'] = a_float($r['peso_meta']);
    $r['detalle'] = $detalle_por_rutina[$r['id']] ?? [];
}
unset($r);

// ---- sesiones_entrenamiento ----
$sesiones = consultar($conexion, "
    SELECT st.id_sesion AS id,
           CONCAT_WS(' ', pc.nombre, pc.apellido_p, pc.apellido_m) AS cliente,
           st.id_entrenador AS entrenador_id,
           CONCAT_WS(' ', pe.nombre, pe.apellido_p) AS entrenador,
           r.nombre AS rutina, st.fecha_sesion AS fecha,
           TIME_FORMAT(st.hora_inicio, '%H:%i') AS ini,
           TIME_FORMAT(st.hora_fin, '%H:%i') AS fin,
           st.estado, st.ajuste_rutina AS ajuste, st.id_cliente, st.id_rutina, st.observaciones AS obs
      FROM sesiones_entrenamiento st
      INNER JOIN clientes c      ON c.id_cliente    = st.id_cliente
      INNER JOIN persona pc      ON pc.id_persona   = c.id_persona
      INNER JOIN entrenadores en ON en.id_entrenador = st.id_entrenador
      INNER JOIN persona pe      ON pe.id_persona   = en.id_persona
      LEFT JOIN rutinas r        ON r.id_rutina     = st.id_rutina
     ORDER BY st.fecha_sesion DESC, st.hora_inicio DESC");
foreach ($sesiones as &$s) {
    $s['id'] = (int) $s['id'];
    $s['entrenador_id'] = (int) $s['entrenador_id'];
    $s['id_cliente'] = (int) $s['id_cliente'];
    $s['id_rutina'] = $s['id_rutina'] !== null ? (int) $s['id_rutina'] : null;
}
unset($s);

// ---- seguimientos ----
$seguimientos = consultar($conexion, "
    SELECT sg.id_seguimiento AS id, r.nombre AS rutina,
           CONCAT_WS(' ', pc.nombre, pc.apellido_p, pc.apellido_m) AS cliente,
           sg.fecha_seguimiento AS fecha, sg.peso_actual_kg AS peso, sg.grasa_corporal AS grasa,
           sg.resultado, sg.decision, sg.observaciones AS obs
      FROM seguimientos sg
      INNER JOIN rutinas r                ON r.id_rutina    = sg.id_rutina
      INNER JOIN objetivos_cliente o      ON o.id_objetivo  = r.id_objetivo
      INNER JOIN valoraciones_iniciales v ON v.id_valoracion = o.id_valoracion
      INNER JOIN servicios s              ON s.id_servicio  = v.id_servicio
      INNER JOIN clientes c               ON c.id_cliente   = s.id_cliente
      INNER JOIN persona pc               ON pc.id_persona  = c.id_persona
     ORDER BY sg.fecha_seguimiento DESC, sg.id_seguimiento DESC");
foreach ($seguimientos as &$sg) {
    $sg['peso']  = a_float($sg['peso']);
    $sg['grasa'] = a_float($sg['grasa']);
}
unset($sg);

$tipos_objetivo = ['Perdida_Peso','Ganancia_Masa_Muscular','Reduccion_Grasa','Tonificacion','Resistencia','Rehabilitacion','Otro'];
$dias = ['Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo'];

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function etiqueta($s) { return str_replace('_', ' ', $s); }
function badge_estado($estado) {
    $c = ['Vigente'=>'#28a745','Reemplazada'=>'#6c757d','Anulada'=>'#d9435e','En_Progreso'=>'#2563eb','Cumplido'=>'#28a745',
          'Parcial'=>'#fd7e14','No_Cumplido'=>'#d9435e','Cancelado'=>'#6c757d','Activa'=>'#28a745','Ajustada'=>'#fd7e14',
          'Finalizada'=>'#6c757d','Cancelada'=>'#d9435e','Pendiente'=>'#fd7e14','Confirmada'=>'#2563eb','Asistio'=>'#28a745','No_Asistio'=>'#d9435e'];
    $col = $c[$estado] ?? '#6c757d';
    return '<span style="background:' . $col . ';color:#fff;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;white-space:nowrap;">' . h(etiqueta($estado)) . '</span>';
}
function imc($peso, $est_cm) { return $est_cm > 0 ? round($peso / pow($est_cm / 100, 2), 1) : 0; }

$fases = [
    1 => ['Valoracion inicial',  '&#129658;'],
    2 => ['Objetivos',           '&#127919;'],
    3 => ['Rutinas',             '&#128203;'],
    4 => ['Sesiones',            '&#128197;'],
    5 => ['Seguimiento y cierre','&#128200;'],
];

$toast_mensaje = null; $toast_tipo = null;
$msg_exito = [
    'guardado'    => 'Registro guardado correctamente',
    'actualizado' => 'Registro actualizado correctamente',
    'anulado'     => 'Valoracion anulada correctamente',
    'cancelado'   => 'Registro cancelado correctamente',
    'estado'      => 'Estado de la sesion actualizado',
    'seguimiento' => 'Seguimiento registrado y plan actualizado',
];
$msg_error = [
    'sin_membresia'         => 'El cliente no tiene una membresia activa',
    'membresia_vencida'     => 'La membresia del cliente ya paso su fecha de vencimiento. Renuevala desde Cobros',
    'choque'                => 'El entrenador ya tiene una sesion en ese horario',
    'choque_cliente'        => 'El cliente ya tiene otra sesion en ese horario',
    'campos_vacios'         => 'Todos los campos obligatorios deben estar completos',
    'fecha_invalida'        => 'La fecha u hora ingresada no es valida',
    'fecha_pasada'          => 'La fecha de la sesion no puede ser anterior a hoy',
    'valores_invalidos'     => 'Alguno de los valores ingresados esta fuera de rango',
    'entrenador_invalido'   => 'El entrenador seleccionado no esta activo',
    'no_encontrado'         => 'El registro solicitado no existe',
    'valoracion_no_vigente' => 'Solo se pueden crear objetivos sobre una valoracion vigente',
    'objetivo_no_vigente'   => 'Solo se pueden crear rutinas sobre un objetivo en progreso',
    'tiene_dependencias'    => 'No se puede completar: hay registros activos que dependen de este',
    'sin_ejercicios'        => 'La rutina debe tener al menos un ejercicio',
    'ejercicio_invalido'    => 'Alguno de los ejercicios seleccionados no esta activo',
    'rutina_invalida'       => 'La rutina seleccionada no pertenece a ese cliente',
    'rutina_inactiva'       => 'La rutina no esta en curso (activa o ajustada)',
    'estado_invalido'       => 'El estado solicitado no es valido',
    'sesion_futura'         => 'La asistencia solo se registra el dia de la sesion o despues',
    'ya_finalizado'         => 'Ese registro ya estaba finalizado o cancelado',
    'accion_invalida'       => 'Accion no reconocida',
    'no_editable'           => 'Ese registro ya no se puede modificar por su estado actual',
    'guardar'               => 'No se pudo guardar el registro',
];
if (isset($_GET['exito'])) {
    $k = $_GET['exito'];
    $toast_tipo = 'exito';
    $toast_mensaje = (is_string($k) && isset($msg_exito[$k])) ? $msg_exito[$k] : 'Registro guardado correctamente';
} elseif (isset($_GET['error'])) {
    $k = $_GET['error'];
    $toast_tipo = 'error';
    $toast_mensaje = (is_string($k) && isset($msg_error[$k])) ? $msg_error[$k] : 'Ocurrio un error al procesar la solicitud';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Entrenamiento Personalizado - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* Solo estilos nuevos de esta pantalla (el resto viene de style.css / dashboard.css) */
        .proceso-info{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 20px;margin-bottom:18px}
        .proceso-info summary{cursor:pointer;font-weight:700;color:#1e293b}
        .proceso-info .cols{display:grid;grid-template-columns:2fr 1fr;gap:24px;margin-top:14px}
        .proceso-info ol{margin:0;padding-left:20px;color:#475569;font-size:14px;line-height:1.6}
        .proceso-info ul{margin:0;padding-left:18px;color:#475569;font-size:14px;line-height:1.6}
        .proceso-info h4{margin:0 0 8px;font-size:13px;letter-spacing:.06em;text-transform:uppercase;color:#64748b}
        .stepper{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-bottom:22px}
        .paso{display:flex;align-items:center;gap:10px;padding:12px 14px;border:2px solid #e2e8f0;border-radius:12px;background:#fff;cursor:pointer;text-align:left;font:inherit;color:#475569;transition:.15s}
        .paso:hover{border-color:#93c5fd}
        .paso .num{width:30px;height:30px;border-radius:50%;background:#e2e8f0;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;flex:none}
        .paso small{display:block;font-size:11px;color:#94a3b8}
        .paso strong{font-size:14px}
        .paso.activo{border-color:#2563eb;background:#eff6ff;color:#1e3a8a}
        .paso.activo .num{background:#2563eb;color:#fff}
        .panel-fase{display:none}.panel-fase.activo{display:block}
        .aviso{padding:10px 14px;border-radius:8px;font-size:13px;margin:4px 0 14px}
        .aviso-ok{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
        .aviso-err{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
        .aviso-inf{background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe}
        .tabla-det{width:100%;border-collapse:collapse;font-size:13px;margin-bottom:10px}
        .tabla-det th{background:#f1f5f9;padding:6px;text-align:left;font-size:11px;text-transform:uppercase;color:#64748b}
        .tabla-det td{padding:4px}
        .tabla-det input,.tabla-det select{width:100%;box-sizing:border-box}
        .comparativa{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:14px}
        .comparativa div{background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px}
        .comparativa span{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#94a3b8;font-weight:700}
        .comparativa b{font-size:16px;color:#1f2937}
        @media(max-width:900px){.stepper{grid-template-columns:1fr 1fr}.proceso-info .cols{grid-template-columns:1fr}}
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
                <li><a href="../Entrenamiento/listar.php" class="activo"><i data-lucide="dumbbell"></i> Entrenamiento Personalizado</a></li>
                <li><a href="../AccesoQR/listar.php"><i data-lucide="scan-qr-code"></i> Acceso con QR</a></li>
                <li><a href="../MantenimientoMaquinas/listar.php"><i data-lucide="wrench"></i> Reparación de Equipos</a></li>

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

                <!-- ✅ REPORTES -->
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

                <!-- ✅ CONSULTAS -->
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
            <h1>Entrenamiento Personalizado</h1>
            <div class="usuario-info">
                Usuario: <strong><?php echo h($_SESSION['usuario']); ?></strong>
            </div>
        </div>

        <div class="tabla-clientes">

            <?php foreach (array_unique($errores_bd) as $err): ?>
            <div class="aviso aviso-err">&#9888; Error de base de datos: <?php echo h($err); ?></div>
            <?php endforeach; ?>

            <!-- STEPPER / PESTANAS DE FASES -->
            <div class="stepper">
                <?php foreach ($fases as $n => $f): ?>
                <button type="button" class="paso <?php echo $n === $fase_activa ? 'activo' : ''; ?>" data-fase="<?php echo $n; ?>">
                    <span class="num"><?php echo $n; ?></span>
                    <span><small>Fase <?php echo $n; ?></small><strong><?php echo $f[0]; ?></strong></span>
                </button>
                <?php endforeach; ?>
            </div>

            <!-- ==================== FASE 1: VALORACIONES ==================== -->
            <section class="panel-fase <?php echo $fase_activa === 1 ? 'activo' : ''; ?>" id="fase1">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Valoraciones iniciales</h2>
                        <p class="subtitulo">Estado de partida del socio. Requiere membresia activa.</p>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="nuevaValoracion()">+ Nueva valoracion</button>
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Cliente</th><th>Entrenador</th><th>Fecha</th><th>Peso</th><th>Estatura</th><th>IMC</th><th>% Grasa</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php if (!$valoraciones): ?><tr class="fila-vacia"><td colspan="9" style="text-align:center;color:#94a3b8;padding:18px;">No hay valoraciones registradas.</td></tr><?php endif; ?>
                    <?php foreach ($valoraciones as $v): ?>
                    <tr>
                        <td><?php echo h($v['cliente']); ?></td>
                        <td><?php echo h($v['entrenador']); ?></td>
                        <td><?php echo h($v['fecha']); ?></td>
                        <td><?php echo number_format($v['peso'], 1); ?> kg</td>
                        <td><?php echo round($v['estatura'], 1); ?> cm</td>
                        <td><?php echo imc($v['peso'], $v['estatura']); ?></td>
                        <td><?php echo $v['grasa'] !== null ? number_format($v['grasa'], 1) . '%' : '—'; ?></td>
                        <td><?php echo badge_estado($v['estado']); ?></td>
                        <td>
                            <a href="#" class="btn-circulo btn-info" title="Ver detalle" onclick="verValoracion(<?php echo $v['id']; ?>); return false;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="11" x2="12" y2="16"/><circle cx="12" cy="7.5" r="0.6" fill="currentColor" stroke="none"/></svg>
                            </a>
                            <?php if ($v['estado'] === 'Vigente'): ?>
                            <a href="#" class="btn-circulo btn-editar" title="Editar" onclick="editarValoracion(<?php echo (int) $v['id']; ?>); return false;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></a>
                            <a href="#" class="btn-circulo btn-eliminar" title="Anular" onclick="confirmarAccion(<?php echo js_args('Anular valoracion', '¿Seguro que deseas anular la valoracion de <strong>' . h($v['cliente']) . '</strong>?', 'Si, anular', 'anular_valoracion', $v['id'], 1); ?>); return false;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg>
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <!-- ==================== FASE 2: OBJETIVOS ==================== -->
            <section class="panel-fase <?php echo $fase_activa === 2 ? 'activo' : ''; ?>" id="fase2">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Objetivos del cliente</h2>
                        <p class="subtitulo">Meta a alcanzar y plazo aproximado en semanas</p>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="nuevoObjetivo()">+ Nuevo objetivo</button>
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Cliente</th><th>Objetivo</th><th>Descripcion</th><th>Peso meta</th><th>Plazo</th><th>Inicio</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php if (!$objetivos): ?><tr class="fila-vacia"><td colspan="8" style="text-align:center;color:#94a3b8;padding:18px;">No hay objetivos registrados.</td></tr><?php endif; ?>
                    <?php foreach ($objetivos as $o): ?>
                    <tr>
                        <td><?php echo h($o['cliente']); ?></td>
                        <td><?php echo h(etiqueta($o['tipo'])); ?></td>
                        <td><?php echo h($o['descripcion']); ?></td>
                        <td><?php echo $o['peso_meta'] ? number_format($o['peso_meta'], 1) . ' kg' : '—'; ?></td>
                        <td><?php echo (int) $o['plazo']; ?> semanas</td>
                        <td><?php echo h($o['inicio']); ?></td>
                        <td><?php echo badge_estado($o['estado']); ?></td>
                        <td>
                            <?php if ($o['estado'] !== 'Cancelado'): ?>
                            <a href="#" class="btn-circulo btn-editar" title="Editar" onclick="editarObjetivo(<?php echo (int) $o['id']; ?>); return false;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                            </a>
                            <?php endif; ?>
                            <?php if ($o['estado'] !== 'Cancelado'): ?>
                            <a href="#" class="btn-circulo btn-eliminar" title="Cancelar" onclick="confirmarAccion(<?php echo js_args('Cancelar objetivo', '¿Seguro que deseas cancelar el objetivo de <strong>' . h($o['cliente']) . '</strong>?', 'Si, cancelar', 'cancelar_objetivo', $o['id'], 2); ?>); return false;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg>
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <!-- ==================== FASE 3: RUTINAS ==================== -->
            <section class="panel-fase <?php echo $fase_activa === 3 ? 'activo' : ''; ?>" id="fase3">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Rutinas de ejercicio</h2>
                        <p class="subtitulo">Ejercicios, series, repeticiones y pesos por dia</p>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="nuevaRutina()">+ Nueva rutina</button>
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Rutina</th><th>Cliente</th><th>Entrenador</th><th>Inicio</th><th>Fin</th><th>Ejercicios</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php if (!$rutinas): ?><tr class="fila-vacia"><td colspan="8" style="text-align:center;color:#94a3b8;padding:18px;">No hay rutinas registradas.</td></tr><?php endif; ?>
                    <?php foreach ($rutinas as $r): ?>
                    <tr>
                        <td><?php echo h($r['nombre']); ?></td>
                        <td><?php echo h($r['cliente']); ?></td>
                        <td><?php echo h($r['entrenador']); ?></td>
                        <td><?php echo h($r['inicio']); ?></td>
                        <td><?php echo $r['fin'] ? h($r['fin']) : '—'; ?></td>
                        <td><?php echo count($r['detalle']); ?></td>
                        <td><?php echo badge_estado($r['estado']); ?></td>
                        <td>
                            <a href="#" class="btn-circulo btn-info" title="Ver rutina" onclick="verRutina(<?php echo $r['id']; ?>); return false;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="11" x2="12" y2="16"/><circle cx="12" cy="7.5" r="0.6" fill="currentColor" stroke="none"/></svg>
                            </a>
                            <?php if (in_array($r['estado'], ['Activa','Ajustada'], true)): ?>
                            <a href="#" class="btn-circulo btn-editar" title="Editar" onclick="editarRutina(<?php echo (int) $r['id']; ?>); return false;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></a>
                            <a href="#" class="btn-circulo btn-eliminar" title="Cancelar" onclick="confirmarAccion(<?php echo js_args('Cancelar rutina', '¿Seguro que deseas cancelar la rutina <strong>' . h($r['nombre']) . '</strong>?', 'Si, cancelar', 'cancelar_rutina', $r['id'], 3); ?>); return false;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg>
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <!-- ==================== FASE 4: SESIONES ==================== -->
            <section class="panel-fase <?php echo $fase_activa === 4 ? 'activo' : ''; ?>" id="fase4">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Sesiones con el entrenador</h2>
                        <p class="subtitulo">Agenda con validacion de membresia y choque de horarios</p>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="nuevaSesion()">+ Reservar sesion</button>
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Fecha</th><th>Horario</th><th>Cliente</th><th>Entrenador</th><th>Rutina</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php if (!$sesiones): ?><tr class="fila-vacia"><td colspan="7" style="text-align:center;color:#94a3b8;padding:18px;">No hay sesiones registradas.</td></tr><?php endif; ?>
                    <?php foreach ($sesiones as $s): ?>
                    <tr>
                        <td><?php echo h($s['fecha']); ?></td>
                        <td><?php echo h($s['ini']); ?> - <?php echo h($s['fin']); ?></td>
                        <td><?php echo h($s['cliente']); ?></td>
                        <td><?php echo h($s['entrenador']); ?></td>
                        <td><?php echo h($s['rutina'] ?? '—'); ?></td>
                        <td><?php echo badge_estado($s['estado']); ?></td>
                        <td>
                            <?php if (in_array($s['estado'], ['Pendiente','Confirmada'], true)): ?>
                            <a href="#" class="btn-circulo btn-editar" title="Editar" onclick="editarSesion(<?php echo (int) $s['id']; ?>); return false;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></a>
                            <?php endif; ?>
                            <?php if (in_array($s['estado'], ['Pendiente','Confirmada'], true)): ?>
                            <a href="#" class="btn-circulo btn-reactivar" title="Confirmar asistencia" onclick="confirmarAccion(<?php echo js_args('Registrar asistencia', '¿Marcar la sesion de <strong>' . h($s['cliente']) . '</strong> como asistida?', 'Si, registrar', 'cambiar_estado_sesion', $s['id'], 4, ['nuevo_estado' => 'Asistio']); ?>); return false;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                            </a>
                            <?php endif; ?>
                            <?php if (in_array($s['estado'], ['Pendiente','Confirmada'], true)): ?>
                            <a href="#" class="btn-circulo btn-eliminar" title="Cancelar sesion" onclick="confirmarAccion(<?php echo js_args('Cancelar sesion', '¿Seguro que deseas cancelar esta sesion?', 'Si, cancelar', 'cambiar_estado_sesion', $s['id'], 4, ['nuevo_estado' => 'Cancelada']); ?>); return false;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg>
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <!-- ==================== FASE 5: SEGUIMIENTO ==================== -->
            <section class="panel-fase <?php echo $fase_activa === 5 ? 'activo' : ''; ?>" id="fase5">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Seguimiento y cierre</h2>
                        <p class="subtitulo">Comparacion con la condicion inicial y decision sobre el plan</p>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="abrirM('mSeguimiento')">+ Nuevo seguimiento</button>
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Fecha</th><th>Cliente</th><th>Rutina</th><th>Peso actual</th><th>% Grasa</th><th>Resultado</th><th>Decision</th><th>Observaciones</th></tr></thead>
                    <tbody>
                    <?php if (!$seguimientos): ?><tr class="fila-vacia"><td colspan="8" style="text-align:center;color:#94a3b8;padding:18px;">No hay seguimientos registrados.</td></tr><?php endif; ?>
                    <?php foreach ($seguimientos as $s): ?>
                    <tr>
                        <td><?php echo h($s['fecha']); ?></td>
                        <td><?php echo h($s['cliente']); ?></td>
                        <td><?php echo h($s['rutina'] ?? '—'); ?></td>
                        <td><?php echo $s['peso'] !== null ? number_format($s['peso'], 1) . ' kg' : '—'; ?></td>
                        <td><?php echo $s['grasa'] !== null ? number_format($s['grasa'], 1) . '%' : '—'; ?></td>
                        <td><?php echo badge_estado($s['resultado']); ?></td>
                        <td><?php echo h(etiqueta($s['decision'])); ?></td>
                        <td><?php echo h($s['obs']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <!-- PAGINACION de la fase activa (10 filas por pagina) -->
            <div class="paginacion" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding-top:12px;">
                <span class="paginacion-info" id="pagInfo"></span>
                <span>
                    <button type="button" class="btn-cancelar" id="pagPrev">&lsaquo; Anterior</button>
                    <button type="button" class="btn-cancelar" id="pagNext">Siguiente &rsaquo;</button>
                </span>
            </div>
        </div>

        <!-- ================= MODAL: VALORACION ================= -->
        <div class="modal-overlay" id="mValoracion">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header"><h2 id="tValoracion">Nueva Valoracion Inicial</h2><span class="modal-cerrar" onclick="cerrarM('mValoracion')">&times;</span></div>
                <form action="../../procesos/procesar_entrenamiento.php" method="POST" class="form-modal frm-fase">
                    <input type="hidden" name="accion" value="guardar_valoracion">
                    <input type="hidden" name="id_valoracion" value="">
                    <div class="fila-doble">
                        <div class="campo">
                            <label>Cliente / Membresia <span class="obligatorio">*</span></label>
                            <select name="id_servicio" id="vMembresia" required>
                                <option value="">-- Seleccionar --</option>
                                <?php foreach ($membresias as $m): ?>
                                <option value="<?php echo $m['id']; ?>" data-estado="<?php echo h($m['estado']); ?>" data-vence="<?php echo h($m['vence']); ?>" data-edad="<?php echo $m['edad'] !== null ? (int) $m['edad'] : ''; ?>">
                                    <?php echo h($m['cliente'] . ' — ' . $m['plan'] . ' (' . $m['estado'] . ')'); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo">
                            <label>Entrenador <span class="obligatorio">*</span></label>
                            <select name="id_entrenador" required>
                                <option value="">-- Seleccionar --</option>
                                <?php foreach ($entrenadores as $e): ?>
                                <option value="<?php echo $e['id']; ?>"><?php echo h($e['nombre'] . ' · ' . $e['especialidad']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div id="avisoMembresia"></div>
                    <div class="fila-doble">
                        <div class="campo"><label>Fecha de valoracion <span class="obligatorio">*</span></label>
                            <input type="date" name="fecha_valoracion" value="<?php echo date('Y-m-d'); ?>" required></div>
                        <div class="campo"><label>Edad</label>
                            <input type="text" id="vEdad" placeholder="Se calcula segun el cliente" readonly></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>Peso (kg) <span class="obligatorio">*</span></label>
                            <input type="number" name="peso_kg" id="vPeso" min="20" max="300" step="0.01" required></div>
                        <div class="campo"><label>Estatura (cm) <span class="obligatorio">*</span></label>
                            <input type="number" name="estatura_cm" id="vEstatura" min="100" max="250" step="0.01" required></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>% Grasa corporal</label>
                            <input type="number" name="grasa_corporal" min="1" max="70" step="0.01"></div>
                        <div class="campo"><label>IMC (calculado)</label>
                            <input type="text" id="vImc" placeholder="—" readonly></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>Lesiones</label><textarea name="lesiones" rows="2" placeholder="Antecedentes de lesiones..."></textarea></div>
                        <div class="campo"><label>Limitaciones fisicas</label><textarea name="limitaciones_fisicas" rows="2"></textarea></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>Condiciones medicas</label><textarea name="condiciones_medicas" rows="2"></textarea></div>
                        <div class="campo"><label>Medicamentos</label><textarea name="medicamentos" rows="2"></textarea></div>
                    </div>
                    <div class="campo"><label>Observaciones</label><textarea name="observaciones" rows="2"></textarea></div>
                    <div class="modal-acciones">
                        <button type="button" class="btn-cancelar" onclick="cerrarM('mValoracion')">Cancelar</button>
                        <button type="submit" class="btn-guardar">Guardar valoracion</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ================= MODAL: VER VALORACION ================= -->
        <div class="modal-overlay" id="mVerValoracion">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header"><h2>Detalle de la Valoracion</h2><span class="modal-cerrar" onclick="cerrarM('mVerValoracion')">&times;</span></div>
                <div id="cuerpoVerValoracion" style="padding:8px 0;"></div>
                <div class="modal-acciones"><button type="button" class="btn-cancelar" onclick="cerrarM('mVerValoracion')">Cerrar</button></div>
            </div>
        </div>

        <!-- ================= MODAL: OBJETIVO ================= -->
        <div class="modal-overlay" id="mObjetivo">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header"><h2 id="tObjetivo">Objetivo del Cliente</h2><span class="modal-cerrar" onclick="cerrarM('mObjetivo')">&times;</span></div>
                <form action="../../procesos/procesar_entrenamiento.php" method="POST" class="form-modal frm-fase">
                    <input type="hidden" name="accion" value="guardar_objetivo">
                    <input type="hidden" name="id_objetivo" value="">
                    <div class="fila-doble">
                        <div class="campo"><label>Valoracion (cliente) <span class="obligatorio">*</span></label>
                            <select name="id_valoracion" required>
                                <option value="">-- Seleccionar --</option>
                                <?php foreach ($valoraciones as $v): if ($v['estado'] !== 'Vigente') continue; ?>
                                <option value="<?php echo $v['id']; ?>"><?php echo h($v['cliente'] . ' — ' . $v['fecha']); ?></option>
                                <?php endforeach; ?>
                            </select></div>
                        <div class="campo"><label>Tipo de objetivo <span class="obligatorio">*</span></label>
                            <select name="tipo_objetivo" required>
                                <?php foreach ($tipos_objetivo as $t): ?><option value="<?php echo $t; ?>"><?php echo h(etiqueta($t)); ?></option><?php endforeach; ?>
                            </select></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>Peso meta (kg)</label><input type="number" name="peso_meta_kg" min="20" max="300" step="0.01"></div>
                        <div class="campo"><label>Plazo (semanas) <span class="obligatorio">*</span></label><input type="number" name="plazo_semanas" min="1" max="104" value="12" required></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>Fecha de inicio <span class="obligatorio">*</span></label><input type="date" name="fecha_inicio" value="<?php echo date('Y-m-d'); ?>" required></div>
                        <div class="campo"><label>Estado</label>
                            <select name="estado"><?php foreach (['En_Progreso','Cumplido','Parcial','No_Cumplido','Cancelado'] as $e): ?><option value="<?php echo $e; ?>"><?php echo h(etiqueta($e)); ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div class="campo"><label>Descripcion</label><textarea name="descripcion" rows="2" maxlength="255" placeholder="Detalle de la meta..."></textarea></div>
                    <div class="modal-acciones">
                        <button type="button" class="btn-cancelar" onclick="cerrarM('mObjetivo')">Cancelar</button>
                        <button type="submit" class="btn-guardar">Guardar objetivo</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ================= MODAL: RUTINA ================= -->
        <div class="modal-overlay" id="mRutina">
            <div class="modal-caja modal-caja-ancha" style="max-width:980px;">
                <div class="modal-header"><h2 id="tRutina">Nueva Rutina</h2><span class="modal-cerrar" onclick="cerrarM('mRutina')">&times;</span></div>
                <form action="../../procesos/procesar_entrenamiento.php" method="POST" class="form-modal frm-fase">
                    <input type="hidden" name="accion" value="guardar_rutina">
                    <input type="hidden" name="id_rutina" value="">
                    <div class="fila-doble">
                        <div class="campo"><label>Objetivo (cliente) <span class="obligatorio">*</span></label>
                            <select name="id_objetivo" id="rObjetivo" required>
                                <option value="">-- Seleccionar --</option>
                                <?php foreach ($objetivos as $o): if ($o['estado'] !== 'En_Progreso') continue; ?>
                                <option value="<?php echo $o['id']; ?>" data-vid="<?php echo $o['valoracion']; ?>"><?php echo h($o['cliente'] . ' — ' . etiqueta($o['tipo'])); ?></option>
                                <?php endforeach; ?>
                            </select></div>
                        <div class="campo"><label>Entrenador <span class="obligatorio">*</span></label>
                            <select name="id_entrenador" required><option value="">-- Seleccionar --</option>
                                <?php foreach ($entrenadores as $e): ?><option value="<?php echo $e['id']; ?>"><?php echo h($e['nombre']); ?></option><?php endforeach; ?>
                            </select></div>
                    </div>
                    <div id="avisoCondiciones"></div>
                    <div class="fila-doble">
                        <div class="campo"><label>Nombre de la rutina <span class="obligatorio">*</span></label><input type="text" name="nombre" maxlength="100" placeholder="Ej: Definicion A" required></div>
                        <div class="campo"><label>Observaciones</label><input type="text" name="observaciones"></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>Fecha inicio <span class="obligatorio">*</span></label><input type="date" name="fecha_inicio" value="<?php echo date('Y-m-d'); ?>" required></div>
                        <div class="campo"><label>Fecha fin</label><input type="date" name="fecha_fin"></div>
                    </div>

                    <?php if (!$ejercicios): ?>
                    <div class="aviso aviso-err">&#9888; No hay ejercicios activos en el catalogo (tabla <strong>ejercicios</strong>). Registra ejercicios antes de crear una rutina.</div>
                    <?php endif; ?>
                    <label style="font-weight:600;display:block;margin:6px 0;">Ejercicios de la rutina</label>
                    <div style="overflow-x:auto;">
                    <table class="tabla-det">
                        <thead><tr><th>Ejercicio</th><th>Dia</th><th style="width:60px">Orden</th><th style="width:70px">Series</th><th style="width:70px">Reps</th><th style="width:80px">Peso kg</th><th style="width:90px">Descanso s</th><th style="width:36px"></th></tr></thead>
                        <tbody id="filasRutina"></tbody>
                    </table>
                    </div>
                    <button type="button" class="btn-cancelar" onclick="agregarFila()">+ Agregar ejercicio</button>

                    <div class="modal-acciones">
                        <button type="button" class="btn-cancelar" onclick="cerrarM('mRutina')">Cancelar</button>
                        <button type="submit" class="btn-guardar">Guardar rutina</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ================= MODAL: VER RUTINA ================= -->
        <div class="modal-overlay" id="mVerRutina">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header"><h2 id="tVerRutina">Rutina</h2><span class="modal-cerrar" onclick="cerrarM('mVerRutina')">&times;</span></div>
                <div id="cuerpoVerRutina" style="padding:8px 0;"></div>
                <div class="modal-acciones"><button type="button" class="btn-cancelar" onclick="cerrarM('mVerRutina')">Cerrar</button></div>
            </div>
        </div>

        <!-- ================= MODAL: SESION ================= -->
        <div class="modal-overlay" id="mSesion">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header"><h2 id="tSesion">Reservar Sesion</h2><span class="modal-cerrar" onclick="cerrarM('mSesion')">&times;</span></div>
                <form action="../../procesos/procesar_entrenamiento.php" method="POST" class="form-modal frm-fase" id="formSesion">
                    <input type="hidden" name="accion" value="guardar_sesion">
                    <input type="hidden" name="id_sesion" value="">
                    <div class="fila-doble">
                        <div class="campo"><label>Cliente <span class="obligatorio">*</span></label>
                            <select name="id_cliente" id="sCliente" required><option value="">-- Seleccionar --</option>
                                <?php foreach ($clientes_sel as $m): ?>
                                <option value="<?php echo $m['id_cliente']; ?>" data-estado="<?php echo h($m['estado']); ?>"><?php echo h($m['cliente'] . ' (' . $m['estado'] . ')'); ?></option>
                                <?php endforeach; ?>
                            </select></div>
                        <div class="campo"><label>Entrenador <span class="obligatorio">*</span></label>
                            <select name="id_entrenador" id="sEntrenador" required><option value="">-- Seleccionar --</option>
                                <?php foreach ($entrenadores as $e): ?><option value="<?php echo $e['id']; ?>"><?php echo h($e['nombre']); ?></option><?php endforeach; ?>
                            </select></div>
                    </div>
                    <div class="campo"><label>Rutina</label>
                        <select name="id_rutina"><option value="">-- Sin rutina --</option>
                            <?php foreach ($rutinas as $r): if (!in_array($r['estado'], ['Activa','Ajustada'], true)) continue; ?><option value="<?php echo $r['id']; ?>"><?php echo h($r['nombre'] . ' — ' . $r['cliente']); ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="fila-doble">
                        <div class="campo"><label>Fecha <span class="obligatorio">*</span></label><input type="date" name="fecha_sesion" id="sFecha" min="<?php echo date('Y-m-d'); ?>" required></div>
                        <div class="fila-doble" style="margin:0;">
                            <div class="campo"><label>Inicio <span class="obligatorio">*</span></label><input type="time" name="hora_inicio" id="sIni" required></div>
                            <div class="campo"><label>Fin <span class="obligatorio">*</span></label><input type="time" name="hora_fin" id="sFin" required></div>
                        </div>
                    </div>
                    <div class="campo"><label>Estado inicial</label><select name="estado"><option value="Pendiente">Pendiente</option><option value="Confirmada">Confirmada</option></select></div>
                    <div id="avisoSesion"></div>
                    <div class="campo"><label>Ajuste de rutina</label><textarea name="ajuste_rutina" rows="2" placeholder="Cambios hechos a la rutina durante la sesion..."></textarea></div>
                    <div class="campo"><label>Observaciones</label><textarea name="observaciones" rows="2"></textarea></div>
                    <div class="modal-acciones">
                        <button type="button" class="btn-cancelar" onclick="cerrarM('mSesion')">Cancelar</button>
                        <button type="submit" class="btn-guardar" id="btnSesion">Reservar sesion</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ================= MODAL: SEGUIMIENTO ================= -->
        <div class="modal-overlay" id="mSeguimiento">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header"><h2>Nuevo Seguimiento</h2><span class="modal-cerrar" onclick="cerrarM('mSeguimiento')">&times;</span></div>
                <form action="../../procesos/procesar_entrenamiento.php" method="POST" class="form-modal frm-fase">
                    <input type="hidden" name="accion" value="guardar_seguimiento">
                    <div class="fila-doble">
                        <div class="campo"><label>Rutina <span class="obligatorio">*</span></label>
                            <select name="id_rutina" id="fRutina" required><option value="">-- Seleccionar --</option>
                                <?php foreach ($rutinas as $r): if (!in_array($r['estado'], ['Activa','Ajustada'], true)) continue; ?><option value="<?php echo $r['id']; ?>"><?php echo h($r['nombre'] . ' — ' . $r['cliente']); ?></option><?php endforeach; ?>
                            </select></div>
                        <div class="campo"><label>Entrenador <span class="obligatorio">*</span></label>
                            <select name="id_entrenador" required><option value="">-- Seleccionar --</option>
                                <?php foreach ($entrenadores as $e): ?><option value="<?php echo $e['id']; ?>"><?php echo h($e['nombre']); ?></option><?php endforeach; ?>
                            </select></div>
                    </div>
                    <div class="comparativa" id="comparativa" style="display:none;">
                        <div><span>Peso inicial</span><b id="cPesoIni">—</b></div>
                        <div><span>Peso meta</span><b id="cPesoMeta">—</b></div>
                        <div><span>Diferencia vs inicial</span><b id="cDif">—</b></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>Fecha <span class="obligatorio">*</span></label><input type="date" name="fecha_seguimiento" value="<?php echo date('Y-m-d'); ?>" required></div>
                        <div class="campo"><label>Peso actual (kg)</label><input type="number" name="peso_actual_kg" id="fPeso" min="20" max="300" step="0.01"></div>
                    </div>
                    <div class="fila-doble">
                        <div class="campo"><label>% Grasa corporal</label><input type="number" name="grasa_corporal" min="1" max="70" step="0.01"></div>
                        <div class="campo"><label>Resultado <span class="obligatorio">*</span></label>
                            <select name="resultado" required><?php foreach (['En_Progreso','Cumplido','Parcial','No_Cumplido'] as $e): ?><option value="<?php echo $e; ?>"><?php echo h(etiqueta($e)); ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div class="campo"><label>Decision <span class="obligatorio">*</span></label>
                        <select name="decision" required><?php foreach (['Continuar','Reajustar_Rutina','Renovar_Plan','Cerrar_Plan'] as $d): ?><option value="<?php echo $d; ?>"><?php echo h(etiqueta($d)); ?></option><?php endforeach; ?></select></div>
                    <div class="campo"><label>Observaciones</label><textarea name="observaciones" rows="2"></textarea></div>
                    <div class="modal-acciones">
                        <button type="button" class="btn-cancelar" onclick="cerrarM('mSeguimiento')">Cancelar</button>
                        <button type="submit" class="btn-guardar">Guardar seguimiento</button>
                    </div>
                </form>
            </div>
        </div>

    </main>
</div>

<script>
    const ACCION_URL  = '../../procesos/procesar_entrenamiento.php';
    const VALORACIONES = <?php echo j(array_column($valoraciones, null, 'id')); ?>;
    const RUTINAS      = <?php echo j(array_column($rutinas, null, 'id')); ?>;
    const SESIONES     = <?php echo j($sesiones); ?>;
    const EJERCICIOS   = <?php echo j($ejercicios); ?>;
    const DIAS         = <?php echo j($dias); ?>;
    const OBJ_VAL      = <?php echo j(array_column($objetivos, 'valoracion', 'id')); ?>;
    const OBJETIVOS    = <?php echo j(array_column($objetivos, null, 'id')); ?>;

    // ===== Submenu =====
    document.querySelectorAll('.submenu-toggle').forEach(function (btn) {
        btn.addEventListener('click', function (e) { e.preventDefault(); this.closest('.menu-item').classList.toggle('abierto'); });
    });

    // ===== Pestanas de fases =====
    document.querySelectorAll('.paso').forEach(function (p) {
        p.addEventListener('click', function () {
            const n = this.dataset.fase;
            document.querySelectorAll('.paso').forEach(x => x.classList.toggle('activo', x === this));
            document.querySelectorAll('.panel-fase').forEach(x => x.classList.toggle('activo', x.id === 'fase' + n));
            const url = new URL(window.location); url.searchParams.set('fase', n);
            window.history.replaceState({}, '', url);
            pintarPaginacion();
        });
    });

    // ===== Abrir / cerrar modales =====
    function abrirM(id)  { document.getElementById(id).classList.add('activo'); }
    function cerrarM(id) { document.getElementById(id).classList.remove('activo'); }
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const aviso = (el, clase, txt) => { document.getElementById(el).innerHTML = txt ? `<div class="aviso ${clase}">${txt}</div>` : ''; };

    // ===== FASE 1: validar membresia + edad + IMC =====
    document.getElementById('vMembresia').addEventListener('change', function () {
        const o = this.options[this.selectedIndex];
        document.getElementById('vEdad').value = o.dataset.edad ? o.dataset.edad + ' años' : '';
        if (!o.value) return aviso('avisoMembresia', '', '');
        const ok = o.dataset.estado === 'Activo' && o.dataset.vence >= new Date().toISOString().slice(0, 10);
        aviso('avisoMembresia', ok ? 'aviso-ok' : 'aviso-err',
              ok ? '&#10004; Membresia activa. Vence el ' + esc(o.dataset.vence) + '.'
                 : '&#10006; El cliente no tiene una membresia activa. No se puede registrar la valoracion.');
        this.dataset.valida = ok ? '1' : '0';
    });
    function calcImc() {
        const p = parseFloat(vPeso.value), e = parseFloat(vEstatura.value);
        vImc.value = (p > 0 && e > 0) ? (p / Math.pow(e / 100, 2)).toFixed(1) : '';
    }
    vPeso.addEventListener('input', calcImc); vEstatura.addEventListener('input', calcImc);

    function verValoracion(id) {
        const v = VALORACIONES[id]; if (!v) return;
        const celda = (l, val) => `<div style="padding:14px 20px;border-bottom:1px solid #e9ecef;"><span style="display:block;font-size:11px;font-weight:700;letter-spacing:.06em;color:#9ca3af;text-transform:uppercase;margin-bottom:4px;">${l}</span><span style="font-size:15px;color:#1f2937;">${esc(val || '—')}</span></div>`;
        const imc = (v.peso / Math.pow(v.estatura / 100, 2)).toFixed(1);
        document.getElementById('cuerpoVerValoracion').innerHTML =
            `<div style="display:grid;grid-template-columns:1fr 1fr 1fr;border-top:1px solid #e9ecef;">
              ${celda('Cliente', v.cliente)}${celda('Entrenador', v.entrenador)}${celda('Fecha', v.fecha)}
              ${celda('Peso', v.peso + ' kg')}${celda('Estatura', v.estatura + ' cm')}${celda('IMC', imc)}
              ${celda('Lesiones', v.lesiones)}${celda('Limitaciones', v.limitaciones)}${celda('Condiciones medicas', v.condiciones)}
              ${celda('Medicamentos', v.medicamentos)}${celda('% Grasa', v.grasa ? v.grasa + '%' : '')}${celda('Estado', v.estado)}</div>`;
        abrirM('mVerValoracion');
    }

    // ===== FASE 3: filas de ejercicios + alerta de condiciones medicas =====
    let contFila = 0;
    function agregarFila(pre) {
        const i = ++contFila, d = pre || {};
        const sel = (a, b) => a == b ? ' selected' : '';
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td><select name="detalle[${i}][id_ejercicio]" required><option value="">--</option>${EJERCICIOS.map(e => `<option value="${e.id}"${sel(e.id, d.id_ejercicio)}>${esc(e.grupo)} · ${esc(e.nombre)}</option>`).join('')}</select></td>
          <td><select name="detalle[${i}][dia_semana]">${DIAS.map(x => `<option${sel(x, d.dia)}>${x}</option>`).join('')}</select></td>
          <td><input type="number" name="detalle[${i}][orden]" min="1" value="${d.orden ?? 1}"></td>
          <td><input type="number" name="detalle[${i}][series]" min="1" value="${d.series ?? 3}" required></td>
          <td><input type="number" name="detalle[${i}][repeticiones]" min="1" value="${d.reps ?? 10}" required></td>
          <td><input type="number" name="detalle[${i}][peso_kg]" min="0" step="0.01" value="${d.peso ?? ''}"></td>
          <td><input type="number" name="detalle[${i}][descanso_segundos]" min="0" step="5" value="${pre ? (d.descanso ?? '') : 60}"></td>
          <td><a href="#" class="btn-circulo btn-eliminar" title="Quitar" onclick="this.closest('tr').remove(); return false;">&times;</a></td>`;
        document.getElementById('filasRutina').appendChild(tr);
    }
    document.getElementById('rObjetivo').addEventListener('change', function () {
        const v = VALORACIONES[OBJ_VAL[this.value]];
        if (!v) return aviso('avisoCondiciones', '', '');
        const hay = [v.lesiones, v.limitaciones, v.condiciones].some(x => x && x !== 'Ninguna' && x !== 'Ninguno');
        aviso('avisoCondiciones', hay ? 'aviso-err' : 'aviso-ok',
              hay ? `&#9888; <strong>Tener en cuenta al elegir ejercicios:</strong> lesiones: ${esc(v.lesiones)}; limitaciones: ${esc(v.limitaciones)}; condiciones: ${esc(v.condiciones)}.`
                  : '&#10004; El cliente no reporta lesiones ni limitaciones.');
    });
    function verRutina(id) {
        const r = RUTINAS[id]; if (!r) return;
        document.getElementById('tVerRutina').textContent = 'Rutina: ' + r.nombre;
        let filas = r.detalle.map(d => `<tr><td>${esc(d.dia)}</td><td>${d.orden}</td><td>${esc(d.ejercicio)}</td><td>${d.series}</td><td>${d.reps}</td><td>${d.peso ?? '—'}</td><td>${d.descanso ?? '—'} s</td></tr>`).join('');
        document.getElementById('cuerpoVerRutina').innerHTML =
            `<p style="margin:0 0 10px;color:#475569;">Cliente: <strong>${esc(r.cliente)}</strong> · Entrenador: <strong>${esc(r.entrenador)}</strong> · ${badgeTxt(r.estado)}</p>
             <table class="tabla-estilizada"><thead><tr><th>Dia</th><th>Orden</th><th>Ejercicio</th><th>Series</th><th>Reps</th><th>Peso kg</th><th>Descanso</th></tr></thead><tbody>${filas}</tbody></table>`;
        abrirM('mVerRutina');
    }
    const badgeTxt = e => `<strong>${esc(e)}</strong>`;

    // ===== FASE 4: membresia activa + choque de horarios =====
    function validarSesion() {
        const cli = sCliente.options[sCliente.selectedIndex];
        const ent = sEntrenador.value, f = sFecha.value, ini = sIni.value, fin = sFin.value;
        let msg = '', ok = true;
        const idEdit = formSesion.elements['id_sesion'].value, editando = idEdit !== '';
        if (!editando && cli && cli.value && cli.dataset.estado !== 'Activo') { msg = '&#10006; El cliente no tiene una membresia activa.'; ok = false; }
        else if (ini && fin && fin <= ini) { msg = '&#10006; La hora de fin debe ser mayor que la de inicio.'; ok = false; }
        else if (ent && f && ini && fin) {
            const choque = SESIONES.find(s => String(s.entrenador_id) === ent && s.fecha === f && String(s.id) !== idEdit &&
                !['Cancelada'].includes(s.estado) && ini < s.fin && fin > s.ini);
            if (choque) { msg = `&#10006; Choque de horarios: el entrenador ya tiene una sesion de ${esc(choque.ini)} a ${esc(choque.fin)} ese dia.`; ok = false; }
            else msg = '&#10004; Horario disponible para el entrenador.';
        }
        aviso('avisoSesion', ok ? (msg ? 'aviso-ok' : '') : 'aviso-err', msg);
        return ok;
    }
    ['sCliente','sEntrenador','sFecha','sIni','sFin'].forEach(id => document.getElementById(id).addEventListener('change', validarSesion));

    // ===== FASE 5: comparativa inicial vs actual =====
    function actualizarComparativa() {
        const r = RUTINAS[fRutina.value], box = document.getElementById('comparativa');
        if (!r) { box.style.display = 'none'; return; }
        box.style.display = 'grid';
        cPesoIni.textContent  = r.peso_ini + ' kg';
        cPesoMeta.textContent = r.peso_meta ? r.peso_meta + ' kg' : '—';
        const a = parseFloat(fPeso.value);
        cDif.textContent = a ? ((a - r.peso_ini) > 0 ? '+' : '') + (a - r.peso_ini).toFixed(1) + ' kg' : '—';
    }
    fRutina.addEventListener('change', actualizarComparativa); fPeso.addEventListener('input', actualizarComparativa);

    // ===== Envio de formularios =====
    document.querySelectorAll('.frm-fase').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (f.id === 'formSesion' && !validarSesion()) { e.preventDefault(); return; }
            if (f.querySelector('#vMembresia') && vMembresia.dataset.valida === '0') { e.preventDefault(); return; }
            if (f.querySelector('#filasRutina') && !f.querySelector('#filasRutina tr')) {
                e.preventDefault();
                mostrarAlerta('Agrega al menos un ejercicio a la rutina.', 'error');
                return;
            }
            const btn = f.querySelector('button[type="submit"]');
            if (btn) { btn.disabled = true; }
        });
    });

    // ===== Confirmacion generica =====
    function confirmarAccion(titulo, texto, textoBoton, accion, id, fase, extra) {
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
        ov.querySelector('#cfSi').onclick = () => {
            ov.remove();
            enviarAccion(accion, id, fase, extra);
        };
        requestAnimationFrame(() => ov.classList.add('activo'));
    }

    // ===== Enviar una accion (anular / cancelar / cambiar estado) como POST =====
    function enviarAccion(accion, id, fase, extra) {
        const f = document.createElement('form');
        f.method = 'POST'; f.action = ACCION_URL;
        const campos = Object.assign({ accion: accion, id: id, fase: fase }, extra || {});
        Object.keys(campos).forEach(function (k) {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = k; i.value = campos[k];
            f.appendChild(i);
        });
        document.body.appendChild(f);
        f.submit();
    }

    // ===== Objetivo: nuevo / editar =====
    function nuevoObjetivo() {
        const f = document.querySelector('#mObjetivo form');
        f.reset();
        f.elements['accion'].value = 'guardar_objetivo';
        f.elements['id_objetivo'].value = '';
        f.elements['id_valoracion'].disabled = false;
        document.getElementById('tObjetivo').textContent = 'Objetivo del Cliente';
        abrirM('mObjetivo');
    }
    function editarObjetivo(id) {
        const o = OBJETIVOS[id]; if (!o) return;
        const f = document.querySelector('#mObjetivo form');
        f.reset();
        f.elements['accion'].value = 'actualizar_objetivo';
        f.elements['id_objetivo'].value = id;
        const sel = f.elements['id_valoracion'];
        if (![...sel.options].some(x => x.value == o.valoracion)) sel.add(new Option(o.cliente, o.valoracion));
        sel.value = o.valoracion;
        sel.disabled = true;   // la valoracion de origen no se cambia al editar
        f.elements['tipo_objetivo'].value = o.tipo;
        f.elements['peso_meta_kg'].value = o.peso_meta ?? '';
        f.elements['plazo_semanas'].value = o.plazo;
        f.elements['fecha_inicio'].value = o.inicio;
        f.elements['estado'].value = o.estado;
        f.elements['descripcion'].value = o.descripcion ?? '';
        document.getElementById('tObjetivo').textContent = 'Editar Objetivo';
        abrirM('mObjetivo');
    }

    // ===== Valoracion: nueva / editar =====
    function nuevaValoracion() {
        const f = document.querySelector('#mValoracion form');
        f.reset();
        f.elements['accion'].value = 'guardar_valoracion';
        f.elements['id_valoracion'].value = '';
        f.elements['id_servicio'].disabled = false;
        vMembresia.dataset.valida = '';
        vEdad.value = ''; vImc.value = '';
        aviso('avisoMembresia', '', '');
        document.getElementById('tValoracion').textContent = 'Nueva Valoracion Inicial';
        abrirM('mValoracion');
    }
    function editarValoracion(id) {
        const v = VALORACIONES[id]; if (!v) return;
        const f = document.querySelector('#mValoracion form');
        f.reset();
        f.elements['accion'].value = 'actualizar_valoracion';
        f.elements['id_valoracion'].value = id;
        const sv = f.elements['id_servicio'];
        sv.value = v.servicio;
        sv.disabled = true;   // la membresia de origen no se cambia al editar
        vMembresia.dataset.valida = '';
        const o = sv.options[sv.selectedIndex];
        vEdad.value = (o && o.dataset.edad) ? o.dataset.edad + ' años' : '';
        aviso('avisoMembresia', '', '');
        const se = f.elements['id_entrenador'];
        if (![...se.options].some(x => x.value == v.entrenador_id)) se.add(new Option(v.entrenador, v.entrenador_id));
        se.value = v.entrenador_id;
        f.elements['fecha_valoracion'].value = v.fecha;
        f.elements['peso_kg'].value = v.peso;
        f.elements['estatura_cm'].value = v.estatura;
        f.elements['grasa_corporal'].value = v.grasa ?? '';
        f.elements['lesiones'].value = v.lesiones ?? '';
        f.elements['limitaciones_fisicas'].value = v.limitaciones ?? '';
        f.elements['condiciones_medicas'].value = v.condiciones ?? '';
        f.elements['medicamentos'].value = v.medicamentos ?? '';
        f.elements['observaciones'].value = v.observaciones ?? '';
        calcImc();
        document.getElementById('tValoracion').textContent = 'Editar Valoracion Inicial';
        abrirM('mValoracion');
    }

    // ===== Rutina: nueva / editar =====
    function nuevaRutina() {
        const f = document.querySelector('#mRutina form');
        f.reset();
        f.elements['accion'].value = 'guardar_rutina';
        f.elements['id_rutina'].value = '';
        f.elements['id_objetivo'].disabled = false;
        document.getElementById('filasRutina').innerHTML = '';
        aviso('avisoCondiciones', '', '');
        document.getElementById('tRutina').textContent = 'Nueva Rutina';
        agregarFila();
        abrirM('mRutina');
    }
    function editarRutina(id) {
        const r = RUTINAS[id]; if (!r) return;
        const f = document.querySelector('#mRutina form');
        f.reset();
        f.elements['accion'].value = 'actualizar_rutina';
        f.elements['id_rutina'].value = id;
        const so = f.elements['id_objetivo'];
        if (![...so.options].some(x => x.value == r.objetivo)) so.add(new Option(r.cliente, r.objetivo));
        so.value = r.objetivo;
        so.dispatchEvent(new Event('change'));   // muestra el aviso de lesiones / condiciones
        so.disabled = true;                      // el objetivo de origen no se cambia al editar
        const se = f.elements['id_entrenador'];
        if (![...se.options].some(x => x.value == r.entrenador_id)) se.add(new Option(r.entrenador, r.entrenador_id));
        se.value = r.entrenador_id;
        f.elements['nombre'].value = r.nombre;
        f.elements['observaciones'].value = r.obs ?? '';
        f.elements['fecha_inicio'].value = r.inicio;
        f.elements['fecha_fin'].value = r.fin ?? '';
        document.getElementById('filasRutina').innerHTML = '';
        r.detalle.forEach(d => agregarFila(d));
        if (!r.detalle.length) agregarFila();
        document.getElementById('tRutina').textContent = 'Editar Rutina';
        abrirM('mRutina');
    }

    // ===== Sesion: nueva / editar =====
    const FECHA_MIN = document.getElementById('sFecha').min;
    function nuevaSesion() {
        const f = document.getElementById('formSesion');
        f.reset();
        f.elements['accion'].value = 'guardar_sesion';
        f.elements['id_sesion'].value = '';
        f.elements['id_cliente'].disabled = false;
        sFecha.min = FECHA_MIN;
        aviso('avisoSesion', '', '');
        document.getElementById('tSesion').textContent = 'Reservar Sesion';
        document.getElementById('btnSesion').textContent = 'Reservar sesion';
        abrirM('mSesion');
    }
    function editarSesion(id) {
        const s = SESIONES.find(x => x.id === id); if (!s) return;
        const f = document.getElementById('formSesion');
        f.reset();
        f.elements['accion'].value = 'actualizar_sesion';
        f.elements['id_sesion'].value = id;
        const sc = f.elements['id_cliente'];
        sc.value = s.id_cliente;
        sc.disabled = true;   // el cliente no se cambia al editar (la rutina es suya)
        const se = f.elements['id_entrenador'];
        if (![...se.options].some(x => x.value == s.entrenador_id)) se.add(new Option(s.entrenador, s.entrenador_id));
        se.value = s.entrenador_id;
        const sr = f.elements['id_rutina'];
        if (s.id_rutina && ![...sr.options].some(x => x.value == s.id_rutina)) sr.add(new Option(s.rutina || ('Rutina #' + s.id_rutina), s.id_rutina));
        sr.value = s.id_rutina ?? '';
        sFecha.min = '';      // permite conservar una fecha ya pasada si no se cambia
        sFecha.value = s.fecha; sIni.value = s.ini; sFin.value = s.fin;
        f.elements['estado'].value = s.estado;
        f.elements['ajuste_rutina'].value = s.ajuste ?? '';
        f.elements['observaciones'].value = s.obs ?? '';
        document.getElementById('tSesion').textContent = 'Editar Sesion';
        document.getElementById('btnSesion').textContent = 'Guardar cambios';
        validarSesion();
        abrirM('mSesion');
    }

    // ===== Paginacion de la fase activa (10 filas por pagina) =====
    const POR_PAG = 10, pagFase = {};
    function pintarPaginacion() {
        const sec = document.querySelector('.panel-fase.activo'); if (!sec) return;
        const filas = [...sec.querySelectorAll('tbody tr:not(.fila-vacia)')];
        const total = filas.length, paginas = Math.max(1, Math.ceil(total / POR_PAG));
        const p = Math.min(Math.max(pagFase[sec.id] || 1, 1), paginas);
        pagFase[sec.id] = p;
        filas.forEach((tr, i) => { tr.style.display = (i >= (p - 1) * POR_PAG && i < p * POR_PAG) ? '' : 'none'; });
        const ini = total ? (p - 1) * POR_PAG + 1 : 0, fin = Math.min(p * POR_PAG, total);
        document.getElementById('pagInfo').textContent = total ? `Mostrando ${ini}-${fin} de ${total} registros` : 'Sin registros';
        document.getElementById('pagPrev').disabled = p <= 1;
        document.getElementById('pagNext').disabled = p >= paginas;
    }
    document.getElementById('pagPrev').addEventListener('click', () => {
        const s = document.querySelector('.panel-fase.activo'); pagFase[s.id] = (pagFase[s.id] || 1) - 1; pintarPaginacion();
    });
    document.getElementById('pagNext').addEventListener('click', () => {
        const s = document.querySelector('.panel-fase.activo'); pagFase[s.id] = (pagFase[s.id] || 1) + 1; pintarPaginacion();
    });
    pintarPaginacion();

    // ===== Alerta exito / error (igual a Clases/listar.php) =====
    function mostrarAlerta(mensaje, tipo) {
        const ex = document.getElementById('modalAlerta'); if (ex) ex.remove();
        const ok = (tipo === 'exito'), col = ok ? '#28a745' : '#d9435e';
        const icono = ok
            ? `<path class="alerta-check" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" stroke="${col}" d="M18 34l10 10 20-20"/>`
            : `<path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round" stroke="${col}" d="M22 22l22 22"/><path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round" stroke="${col}" d="M44 22l-22 22"/>`;
        const ov = document.createElement('div');
        ov.className = 'modal-overlay'; ov.id = 'modalAlerta';
        ov.innerHTML = `<div class="modal-caja modal-alerta-caja">
            <div class="alerta-icono-contenedor"><svg class="alerta-icono-svg animar" viewBox="0 0 66 66"><circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${col}"/>${icono}</svg></div>
            <h2 class="alerta-titulo">${ok ? '¡Listo!' : 'Ups, algo salio mal'}</h2><p class="alerta-mensaje">${esc(mensaje)}</p>
            <button type="button" class="btn-continuar-alerta ${ok ? 'btn-continuar-exito' : 'btn-continuar-error'}">Continuar</button></div>`;
        document.body.appendChild(ov);
        ov.querySelector('button').onclick = () => ov.remove();
        ov.onclick = e => { if (e.target === ov) ov.remove(); };
        requestAnimationFrame(() => ov.classList.add('activo'));
    }

    // ===== Cierre con Escape / click fuera =====
    document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.remove('activo'); }));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('.modal-overlay.activo').forEach(m => m.classList.remove('activo')); });

    <?php if ($toast_mensaje): ?>
    mostrarAlerta(<?php echo j($toast_mensaje); ?>, <?php echo j($toast_tipo); ?>);
    (function () { const u = new URL(window.location); u.searchParams.delete('exito'); u.searchParams.delete('error'); window.history.replaceState({}, '', u); })();
    <?php endif; ?>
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