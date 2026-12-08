<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

// ============================================
// PAGINACIÓN
// ============================================
$por_pagina    = 10;
$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) $pagina_actual = 1;

// ============================================
// FILTROS
// ============================================
$filtro_estado  = isset($_GET['filtro_estado'])  ? trim($_GET['filtro_estado'])  : '';
$filtro_cliente = isset($_GET['filtro_cliente']) ? trim($_GET['filtro_cliente']) : '';
$filtro_fecha   = isset($_GET['filtro_fecha'])   ? trim($_GET['filtro_fecha'])   : '';

$where_parts = [];
$bind_types  = '';
$bind_vals   = [];

if ($filtro_estado !== '') {
    $where_parts[] = 'v.estado = ?';
    $bind_types   .= 's';
    $bind_vals[]   = $filtro_estado;
}
if ($filtro_cliente !== '') {
    $like = "%{$filtro_cliente}%";
    $where_parts[] = '(v.cliente_nombre LIKE ? OR v.cliente_apellido LIKE ? OR v.cliente_cedula LIKE ?)';
    $bind_types   .= 'sss';
    $bind_vals[]   = $like;
    $bind_vals[]   = $like;
    $bind_vals[]   = $like;
}
if ($filtro_fecha !== '') {
    $where_parts[] = 'v.fecha_reserva = ?';
    $bind_types   .= 's';
    $bind_vals[]   = $filtro_fecha;
}

$where_sql = $where_parts ? 'WHERE ' . implode(' AND ', $where_parts) : '';

// Consulta base (equivale a la vista v_reservas_detalle, pero sin depender de ella)
$vista_sql = "SELECT
        r.id_reserva_clase AS id, r.estado, r.fecha_reserva, r.observaciones, r.fecha_registro,
        c.id_cliente AS cliente_id, pc.cedula AS cliente_cedula, pc.nombre AS cliente_nombre,
        CONCAT_WS(' ', pc.apellido_p, pc.apellido_m) AS cliente_apellido,
        c.celular AS cliente_celular, pc.email AS cliente_correo,
        h.id_horario_clase AS horario_id, h.dia_semana, h.hora_inicio, h.hora_fin, h.aula,
        h.cupos_disponibles,
        ca.id_clase_actividad AS clase_id, ca.nombre AS clase_nombre,
        ca.categoria AS clase_categoria, ca.nivel AS clase_nivel,
        ca.duracion_minutos, ca.costo_extra,
        e.id_entrenador AS entrenador_id, pe.nombre AS entrenador_nombre,
        CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS entrenador_apellido
    FROM reservas_clases r
    JOIN clientes c            ON r.cliente_id  = c.id_cliente
    JOIN persona pc            ON pc.id_persona = c.id_persona
    JOIN horarios_clases h     ON r.horario_id  = h.id_horario_clase
    JOIN clases_actividades ca ON h.clase_id    = ca.id_clase_actividad
    LEFT JOIN entrenadores e   ON h.entrenador_id = e.id_entrenador
    LEFT JOIN persona pe       ON pe.id_persona = e.id_persona";

// Total con filtros
$sql_total = "SELECT COUNT(*) AS total
              FROM ($vista_sql) v
              $where_sql";

$stmt_total = mysqli_prepare($conexion, $sql_total);
if (!$stmt_total) {
    die('Error SQL (total): ' . mysqli_error($conexion));
}
if ($bind_types) {
    mysqli_stmt_bind_param($stmt_total, $bind_types, ...$bind_vals);
}
mysqli_stmt_execute($stmt_total);
$total = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_total))['total'];

$total_paginas = max(1, (int) ceil($total / $por_pagina));
if ($pagina_actual > $total_paginas) $pagina_actual = $total_paginas;
$offset = ($pagina_actual - 1) * $por_pagina;

// Listado paginado
$sql = "SELECT v.id, v.estado, v.fecha_reserva, v.observaciones, v.fecha_registro,
               v.cliente_id, v.cliente_nombre, v.cliente_apellido,
               v.cliente_cedula, v.cliente_celular,
               v.horario_id, v.dia_semana, v.hora_inicio, v.hora_fin, v.aula,
               v.cupos_disponibles,
               v.clase_nombre, v.clase_categoria AS categoria, v.clase_nivel AS nivel, v.costo_extra,
               v.entrenador_nombre, v.entrenador_apellido
        FROM ($vista_sql) v
        $where_sql
        ORDER BY v.id DESC
        LIMIT ? OFFSET ?";

$stmt = mysqli_prepare($conexion, $sql);
if (!$stmt) {
    die('Error SQL (listado): ' . mysqli_error($conexion));
}
$tipos_pag  = $bind_types . 'ii';
$vals_pag   = array_merge($bind_vals, [$por_pagina, $offset]);
mysqli_stmt_bind_param($stmt, $tipos_pag, ...$vals_pag);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$reservas = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $reservas[] = $fila;
}

// Catálogos para los selects
$clientes = [];
$res_cli  = mysqli_query($conexion,
    "SELECT c.id_cliente AS id, p.cedula, p.nombre,
            CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido
     FROM clientes c
     INNER JOIN persona p ON c.id_persona = p.id_persona
     WHERE c.estado = 'activo'
     ORDER BY p.nombre");
while ($row = mysqli_fetch_assoc($res_cli)) $clientes[] = $row;

$horarios = [];
$res_hor  = mysqli_query($conexion,
    "SELECT h.id_horario_clase AS id, h.dia_semana, h.hora_inicio, h.hora_fin, h.aula, h.cupos_disponibles,
            ca.nombre AS clase_nombre, ca.nivel,
            pe.nombre AS entrenador_nombre,
            CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS entrenador_apellido
     FROM horarios_clases h
     JOIN clases_actividades ca ON h.clase_id      = ca.id_clase_actividad
     LEFT JOIN entrenadores  e  ON h.entrenador_id = e.id_entrenador
     LEFT JOIN persona       pe ON e.id_persona    = pe.id_persona
     WHERE h.estado = 'Activo' AND ca.estado = 'Activo'
     ORDER BY h.dia_semana, h.hora_inicio");
while ($row = mysqli_fetch_assoc($res_hor)) $horarios[] = $row;

// Datos para editar
$reserva_editar = null;
if (isset($_GET['editar'])) {
    $id_ed  = (int) $_GET['editar'];
    $st_ed  = mysqli_prepare($conexion, "SELECT *, id_reserva_clase AS id FROM reservas_clases WHERE id_reserva_clase = ?");
    mysqli_stmt_bind_param($st_ed, 'i', $id_ed);
    mysqli_stmt_execute($st_ed);
    $reserva_editar = mysqli_fetch_assoc(mysqli_stmt_get_result($st_ed));
}

// Datos para ver detalle
$reserva_ver = null;
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];
    $st_ver = mysqli_prepare($conexion,
        "SELECT v.*, v.cliente_cedula AS cedula, v.cliente_celular AS celular,
                v.cliente_correo AS correo,
                v.clase_categoria AS categoria, v.clase_nivel AS nivel
         FROM ($vista_sql) v
         WHERE v.id = ?");
    mysqli_stmt_bind_param($st_ver, 'i', $id_ver);
    mysqli_stmt_execute($st_ver);
    $reserva_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($st_ver));
}

// Helper: contar reservas confirmadas/pendientes de un horario en una fecha
function cupos_ocupados(mysqli $con, int $horario_id, string $fecha, int $excluir_id = 0): int {
    $st = mysqli_prepare($con,
        "SELECT COUNT(*) AS n FROM reservas_clases
         WHERE horario_id = ? AND fecha_reserva = ?
           AND estado IN ('Pendiente','Confirmada','Asistio')
           AND id_reserva_clase <> ?");
    mysqli_stmt_bind_param($st, 'isi', $horario_id, $fecha, $excluir_id);
    mysqli_stmt_execute($st);
    return (int) mysqli_fetch_assoc(mysqli_stmt_get_result($st))['n'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reservas de Clases - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* ── Estilos internos del form-modal (label encima del input) ── */
        #modalReserva .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 6px;
        }
        #modalReserva .form-input {
            width: 100%;
            box-sizing: border-box;
            padding: 9px 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 14px;
            color: #1f2937;
            background: #fff;
            transition: border-color .2s, box-shadow .2s;
            outline: none;
        }
        #modalReserva .form-input:focus {
            border-color: #1a73e8;
            box-shadow: 0 0 0 3px rgba(26,115,232,.15);
        }
        #modalReserva textarea.form-input {
            resize: vertical;
            min-height: 80px;
        }

        /* ── Badges de estado específicos de reservas ── */
        .badge-pendiente   { background:#fff3cd; color:#856404;  border:1px solid #ffc107; }
        .badge-confirmada  { background:#d1e7dd; color:#0a5c36;  border:1px solid #28a745; }
        .badge-cancelada   { background:#f8d7da; color:#842029;  border:1px solid #d9435e; }
        .badge-asistio     { background:#cfe2ff; color:#084298;  border:1px solid #0d6efd; }
        .badge-no_asistio  { background:#e2e3e5; color:#41464b;  border:1px solid #adb5bd; }

        .badge-reserva {
            display:inline-block;
            padding:3px 10px;
            border-radius:20px;
            font-size:12px;
            font-weight:600;
            white-space:nowrap;
        }

        /* ── Barra de filtros nueva ── */
        .barra-filtros-reservas {
            display: flex;
            align-items: flex-end;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }
        /* ── Barra de filtros ── */
        .barra-filtros-reservas {
            display: flex;
            align-items: flex-end;
            gap: 10px;
            margin-bottom: 22px;
        }
        .bfr-grupo { display:flex; flex-direction:column; gap:5px; }
        .bfr-grupo-valor { flex:1; }
        .bfr-label { font-size:13px; font-weight:600; color:#1f2937; }
        .bfr-select-tipo {
            height: 42px;
            width: 200px;
            padding: 0 10px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 14px;
            color: #374151;
            background: #fff;
            cursor: pointer;
            outline: none;
            box-sizing: border-box;
        }
        .bfr-input-buscar {
            height: 42px;
            width: 100%;
            padding: 0 14px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 14px;
            color: #374151;
            background: #fff;
            outline: none;
            box-sizing: border-box;
        }
        .bfr-input-buscar::placeholder { color:#9ca3af; }
        .bfr-input-buscar:focus,
        .bfr-select-tipo:focus { border-color:#06b6d4; }
        .bfr-oculto { display:none !important; }
        .bfr-btn-buscar {
            display: flex;
            align-items: center;
            gap: 7px;
            padding: 0 18px;
            height: 42px;
            background: #06b6d4;
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            flex-shrink: 0;
            transition: background .2s;
        }
        .bfr-btn-buscar:hover { background:#0891b2; }
        .bfr-btn-limpiar {
            height: 42px;
            padding: 0 14px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: #fff;
            color: #6b7280;
            font-size: 13px;
            cursor: pointer;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .bfr-btn-limpiar:hover { background:#f3f4f6; }

        /* ── Ficha cliente en tabla ── */
        .celda-cliente { display:flex; flex-direction:column; gap:1px; }
        .celda-cliente .nombre-cli { font-weight:600; color:#1f2937; font-size:14px; }
        .celda-cliente .cedula-cli { font-size:11px; color:#6c757d; }

        /* ── Info horario ── */
        .celda-horario { display:flex; flex-direction:column; gap:1px; }
        .celda-horario .clase-hor   { font-weight:600; color:#1f2937; font-size:13px; }
        .celda-horario .detalle-hor { font-size:11px; color:#6c757d; }

        /* ── Select cupos (modal) coloreado según disponibilidad ── */
        .cupos-ok     { color:#0a5c36; font-weight:600; }
        .cupos-alerta { color:#856404; font-weight:600; }
        .cupos-lleno  { color:#842029; font-weight:600; }

        /* ── Cards de resumen ── */
        .stats-reservas {
            display:grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap:14px;
            margin-bottom:20px;
        }
        .stat-card {
            background:#fff;
            border:1px solid #e9ecef;
            border-radius:10px;
            padding:14px 16px;
            text-align:center;
        }
        .stat-card .stat-num  { font-size:26px; font-weight:700; line-height:1; }
        .stat-card .stat-lbl  { font-size:11px; color:#6c757d; margin-top:4px; text-transform:uppercase; letter-spacing:.05em; }
        .stat-num-pendiente  { color:#856404; }
        .stat-num-confirmada { color:#0a5c36; }
        .stat-num-cancelada  { color:#842029; }
        .stat-num-asistio    { color:#084298; }
        .stat-num-total      { color:#1a73e8; }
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
                <li><a href="../Reservas/listar.php" class="activo"><i data-lucide="calendar-days"></i> Reservas de Clases</a></li>
                <li><a href="../Entrenamiento/listar.php"><i data-lucide="dumbbell"></i> Entrenamiento Personalizado</a></li>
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

    <!-- ======== CONTENIDO ======== -->
    <main class="contenido">

        <div class="topbar">
            <h1>Reservas de Clases</h1>
            <div class="usuario-info">
                Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
            </div>
        </div>

        <div class="tabla-clientes">

            <?php
            /* ── Toasts ── */
            $toast_mensaje = null;
            $toast_tipo    = null;
            if (isset($_GET['exito'])) {
                $toast_tipo = 'exito';
                switch ($_GET['exito']) {
                    case 'actualizado':  $toast_mensaje = 'Reserva actualizada correctamente';    break;
                    case 'cancelado':    $toast_mensaje = 'Reserva cancelada correctamente';      break;
                    case 'confirmado':   $toast_mensaje = 'Reserva confirmada correctamente';     break;
                    case 'asistio':      $toast_mensaje = 'Asistencia registrada correctamente';  break;
                    case 'no_asistio':   $toast_mensaje = 'Inasistencia registrada correctamente';break;
                    default:             $toast_mensaje = 'Reserva guardada correctamente';
                }
            } elseif (isset($_GET['error'])) {
                $toast_tipo = 'error';
                switch ($_GET['error']) {
                    case 'duplicada':       $toast_mensaje = 'El cliente ya tiene una reserva activa en ese horario y fecha'; break;
                    case 'sin_cupos':       $toast_mensaje = 'No hay cupos disponibles para ese horario en esa fecha';        break;
                    case 'campos_vacios':   $toast_mensaje = 'Todos los campos obligatorios deben estar completos';            break;
                    case 'fecha_pasada':    $toast_mensaje = 'No se puede reservar una fecha anterior a hoy';                 break;
                    case 'cliente_inactivo':$toast_mensaje = 'El cliente seleccionado está inactivo';                         break;
                    default:                $toast_mensaje = 'Ocurrió un error al procesar la solicitud';
                }
            }
            ?>

            <!-- ── Estadísticas rápidas ── -->
            <?php
            $stats = mysqli_fetch_assoc(mysqli_query($conexion,
                "SELECT
                    COUNT(*) AS total,
                    SUM(estado='Pendiente')  AS pendiente,
                    SUM(estado='Confirmada') AS confirmada,
                    SUM(estado='Cancelada')  AS cancelada,
                    SUM(estado='Asistio')    AS asistio
                 FROM reservas_clases"));
            ?>
            <div class="stats-reservas">
                <div class="stat-card">
                    <div class="stat-num stat-num-total"><?php echo $stats['total']; ?></div>
                    <div class="stat-lbl">Total</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num stat-num-pendiente"><?php echo $stats['pendiente']; ?></div>
                    <div class="stat-lbl">Pendientes</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num stat-num-confirmada"><?php echo $stats['confirmada']; ?></div>
                    <div class="stat-lbl">Confirmadas</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num stat-num-asistio"><?php echo $stats['asistio']; ?></div>
                    <div class="stat-lbl">Asistieron</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num stat-num-cancelada"><?php echo $stats['cancelada']; ?></div>
                    <div class="stat-lbl">Canceladas</div>
                </div>
            </div>

            <!-- ── Encabezado y filtros ── -->
            <div class="encabezado-tabla">
                <div class="encabezado-texto">
                    <h2>Reservas registradas</h2>
                    <p class="subtitulo">Gestión de inscripciones a clases y horarios</p>
                </div>
                <button type="button" class="btn-nuevo"
                        onclick="prepararModalNuevo(); abrirModal();">
                    + Nueva reserva
                </button>
            </div>

            <!-- ── Barra de filtros ── -->
            <div style="margin-bottom:22px;">
                <table style="width:100%; border-collapse:separate; border-spacing:10px 0;">
                    <tr style="vertical-align:bottom;">
                        <td style="width:200px; padding:0;">
                            <div style="font-size:13px; font-weight:600; color:#1f2937; margin-bottom:5px;">Filtrar por:</div>
                            <select id="tipoBusqueda"
                                    style="width:200px; height:42px; padding:0 10px;
                                           border:1px solid #d1d5db; border-radius:8px;
                                           font-size:14px; color:#374151; background:#fff;
                                           cursor:pointer; outline:none;">
                                <option value="cliente">Nombre / Apellido</option>
                                <option value="estado">Estado</option>
                                <option value="fecha">Fecha de clase</option>
                            </select>
                        </td>
                        <td style="padding:0;">
                            <div style="font-size:13px; font-weight:600; color:#1f2937; margin-bottom:5px;">Valor a buscar:</div>
                            <input type="text" id="campoBuscarTexto"
                                   placeholder="Escribe para buscar..."
                                   value="<?php echo htmlspecialchars($filtro_cliente); ?>"
                                   autocomplete="off"
                                   style="width:100%; height:42px; padding:0 14px;
                                          border:1px solid #d1d5db; border-radius:8px;
                                          font-size:14px; color:#374151; background:#fff;
                                          outline:none; box-sizing:border-box;">
                            <select id="campoBuscarEstado"
                                    style="width:100%; height:42px; padding:0 10px;
                                           border:1px solid #d1d5db; border-radius:8px;
                                           font-size:14px; color:#374151; background:#fff;
                                           outline:none; box-sizing:border-box; display:none;">
                                <option value="">Todos los estados</option>
                                <?php foreach (['Pendiente','Confirmada','Cancelada','Asistio','No_Asistio'] as $est): ?>
                                    <option value="<?php echo $est; ?>"
                                        <?php echo $filtro_estado === $est ? 'selected' : ''; ?>>
                                        <?php echo str_replace('_',' ', $est); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="date" id="campoBuscarFecha"
                                   value="<?php echo htmlspecialchars($filtro_fecha); ?>"
                                   style="width:100%; height:42px; padding:0 14px;
                                          border:1px solid #d1d5db; border-radius:8px;
                                          font-size:14px; color:#374151; background:#fff;
                                          outline:none; box-sizing:border-box; display:none;">
                        </td>
                        <td style="width:110px; padding:0; vertical-align:bottom;">
                            <button type="button" onclick="aplicarFiltro()"
                                    style="width:110px; height:42px; display:flex; align-items:center;
                                           justify-content:center; gap:7px; background:#06b6d4;
                                           color:#fff; border:none; border-radius:8px; font-size:14px;
                                           font-weight:700; cursor:pointer; white-space:nowrap;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                                Buscar
                            </button>
                        </td>
                        <?php if ($filtro_cliente || $filtro_estado || $filtro_fecha): ?>
                        <td style="width:90px; padding:0; vertical-align:bottom;">
                            <button type="button" onclick="limpiarFiltros()"
                                    style="width:90px; height:42px; border:1px solid #d1d5db;
                                           border-radius:8px; background:#fff; color:#6b7280;
                                           font-size:13px; cursor:pointer; white-space:nowrap;">
                                &#10006; Limpiar
                            </button>
                        </td>
                        <?php endif; ?>
                    </tr>
                </table>
            </div>

            <form method="GET" action="listar.php" id="formFiltros" style="display:none;">
                <input type="hidden" id="hFiltroCliente" name="filtro_cliente" value="<?php echo htmlspecialchars($filtro_cliente); ?>">
                <input type="hidden" id="hFiltroEstado"  name="filtro_estado"  value="<?php echo htmlspecialchars($filtro_estado); ?>">
                <input type="hidden" id="hFiltroFecha"   name="filtro_fecha"   value="<?php echo htmlspecialchars($filtro_fecha); ?>">
            </form>

            <!-- ── Tabla ── -->
            <table class="tabla-estilizada">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Cliente</th>
                        <th>Clase / Horario</th>
                        <th>Fecha reserva</th>
                        <th>Estado</th>
                        <th>Registrado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($reservas)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center;padding:30px;color:#aaa;">
                            No hay reservas que coincidan con los filtros aplicados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reservas as $r): ?>
                    <tr>
                        <td><?php echo $r['id']; ?></td>
                        <td>
                            <div class="celda-cliente">
                                <span class="nombre-cli">
                                    <?php echo htmlspecialchars($r['cliente_nombre'] . ' ' . $r['cliente_apellido']); ?>
                                </span>
                                <span class="cedula-cli"><?php echo htmlspecialchars($r['cliente_cedula']); ?></span>
                            </div>
                        </td>
                        <td>
                            <div class="celda-horario">
                                <span class="clase-hor"><?php echo htmlspecialchars($r['clase_nombre']); ?></span>
                                <span class="detalle-hor">
                                    <?php echo htmlspecialchars($r['dia_semana']); ?> &bull;
                                    <?php echo substr($r['hora_inicio'], 0, 5); ?> –
                                    <?php echo substr($r['hora_fin'], 0, 5); ?>
                                    <?php if (!empty($r['aula'])): ?>
                                        &bull; <?php echo htmlspecialchars($r['aula']); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </td>
                        <td><?php echo date('d/m/Y', strtotime($r['fecha_reserva'])); ?></td>
                        <td>
                            <?php
                            $badge_map = [
                                'Pendiente'  => 'badge-pendiente',
                                'Confirmada' => 'badge-confirmada',
                                'Cancelada'  => 'badge-cancelada',
                                'Asistio'    => 'badge-asistio',
                                'No_Asistio' => 'badge-no_asistio',
                            ];
                            $bc = $badge_map[$r['estado']] ?? 'badge-pendiente';
                            ?>
                            <span class="badge badge-reserva <?php echo $bc; ?>">
                                <?php echo str_replace('_', ' ', $r['estado']); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#6c757d;">
                            <?php echo date('d/m/Y H:i', strtotime($r['fecha_registro'])); ?>
                        </td>
                        <td>
                            <!-- Editar -->
                            <a href="listar.php?editar=<?php echo $r['id']; ?><?php
                                if ($filtro_estado)  echo '&filtro_estado='  . urlencode($filtro_estado);
                                if ($filtro_cliente) echo '&filtro_cliente=' . urlencode($filtro_cliente);
                                if ($filtro_fecha)   echo '&filtro_fecha='   . urlencode($filtro_fecha);
                               ?>"
                               class="btn-circulo btn-editar" title="Editar">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 20h9"/>
                                    <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                </svg>
                            </a>

                            <!-- Cambiar estado rápido -->
                            <?php if (in_array($r['estado'], ['Pendiente','Confirmada'])): ?>
                                <a href="#" class="btn-circulo btn-reactivar" title="Confirmar reserva"
                                   onclick="abrirModalEstado(<?php echo $r['id']; ?>,
                                       '<?php echo htmlspecialchars($r['cliente_nombre'].' '.$r['cliente_apellido'], ENT_QUOTES); ?>',
                                       'Confirmada'); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                         stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M20 6 9 17l-5-5"/>
                                    </svg>
                                </a>
                                <a href="#" class="btn-circulo btn-eliminar" title="Cancelar reserva"
                                   onclick="abrirModalEstado(<?php echo $r['id']; ?>,
                                       '<?php echo htmlspecialchars($r['cliente_nombre'].' '.$r['cliente_apellido'], ENT_QUOTES); ?>',
                                       'Cancelada'); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                         stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                        <path d="M18 6 6 18"/><path d="M6 6l12 12"/>
                                    </svg>
                                </a>
                            <?php elseif ($r['estado'] === 'Confirmada'): ?>
                                <!-- Botones asistencia aparecen si ya llegó la fecha -->
                            <?php endif; ?>

                            <?php if (in_array($r['estado'], ['Confirmada','Pendiente']) &&
                                      $r['fecha_reserva'] <= date('Y-m-d')): ?>
                                <a href="#" class="btn-circulo" title="Registrar asistencia"
                                   style="background:#0d6efd;color:#fff;"
                                   onclick="abrirModalAsistencia(<?php echo $r['id']; ?>,
                                       '<?php echo htmlspecialchars($r['cliente_nombre'].' '.$r['cliente_apellido'], ENT_QUOTES); ?>');
                                       return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                         stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                        <circle cx="9" cy="7" r="4"/>
                                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                                        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                                    </svg>
                                </a>
                            <?php endif; ?>

                            <!-- Ver detalle -->
                            <a href="listar.php?ver=<?php echo $r['id']; ?><?php
                                if ($filtro_estado)  echo '&filtro_estado='  . urlencode($filtro_estado);
                                if ($filtro_cliente) echo '&filtro_cliente=' . urlencode($filtro_cliente);
                                if ($filtro_fecha)   echo '&filtro_fecha='   . urlencode($filtro_fecha);
                               ?>"
                               class="btn-circulo btn-info" title="Ver detalle">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"/>
                                    <line x1="12" y1="11" x2="12" y2="16"/>
                                    <circle cx="12" cy="7.5" r="0.6" fill="currentColor" stroke="none"/>
                                </svg>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>

            <!-- PAGINACIÓN -->
            <div class="paginacion">
                <span class="paginacion-info">
                    Página <?php echo $pagina_actual; ?> de <?php echo $total_paginas; ?>
                    (<?php echo $total; ?> reservas en total)
                </span>
                <div class="paginacion-botones">
                    <?php
                    $qs = http_build_query(array_filter([
                        'filtro_estado'  => $filtro_estado,
                        'filtro_cliente' => $filtro_cliente,
                        'filtro_fecha'   => $filtro_fecha,
                    ]));
                    $qs = $qs ? '&' . $qs : '';
                    ?>
                    <?php if ($pagina_actual > 1): ?>
                        <a href="listar.php?pagina=<?php echo $pagina_actual - 1 . $qs; ?>" class="paginacion-btn">&#8249; Anterior</a>
                    <?php else: ?>
                        <span class="paginacion-btn paginacion-deshabilitado">&#8249; Anterior</span>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                        <?php if ($i === $pagina_actual): ?>
                            <span class="paginacion-numero paginacion-actual"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="listar.php?pagina=<?php echo $i . $qs; ?>" class="paginacion-numero"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($pagina_actual < $total_paginas): ?>
                        <a href="listar.php?pagina=<?php echo $pagina_actual + 1 . $qs; ?>" class="paginacion-btn">Siguiente &#8250;</a>
                    <?php else: ?>
                        <span class="paginacion-btn paginacion-deshabilitado">Siguiente &#8250;</span>
                    <?php endif; ?>
                </div>
            </div>

        </div><!-- /tabla-clientes -->

        <!-- ====================================================
             MODAL: NUEVA / EDITAR RESERVA
        ==================================================== -->
        <div class="modal-overlay" id="modalReserva">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header">
                    <h2 id="tituloModal"><?php echo $reserva_editar ? 'Editar Reserva' : 'Nueva Reserva'; ?></h2>
                    <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                </div>

                <form id="formReserva" action="../../procesos/procesar_reservas.php"
                      method="POST" class="form-modal">

                    <input type="hidden" name="accion" id="inputAccion"
                           value="<?php echo $reserva_editar ? 'actualizar' : 'guardar'; ?>">

                    <?php if ($reserva_editar): ?>
                        <input type="hidden" name="id" value="<?php echo $reserva_editar['id']; ?>">
                    <?php endif; ?>

                    <!-- Fila 1: Cliente (ancho completo) -->
                    <div style="display:grid;grid-template-columns:1fr;gap:16px;margin-bottom:16px;">
                        <div>
                            <label class="form-label" for="campoCliente">
                                Cliente <span style="color:#d9435e;">*</span>
                            </label>
                            <select class="form-input" id="campoCliente" name="cliente_id" required
                                    style="width:100%;">
                                <option value="">— Selecciona un cliente —</option>
                                <?php foreach ($clientes as $cli): ?>
                                    <option value="<?php echo $cli['id']; ?>"
                                        <?php echo ($reserva_editar && $reserva_editar['cliente_id'] == $cli['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars("{$cli['nombre']} {$cli['apellido']} — {$cli['cedula']}"); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Fila 2: Horario (ancho completo) -->
                    <div style="display:grid;grid-template-columns:1fr;gap:16px;margin-bottom:16px;">
                        <div>
                            <label class="form-label" for="campoHorario">
                                Horario de clase <span style="color:#d9435e;">*</span>
                            </label>
                            <select class="form-input" id="campoHorario" name="horario_id"
                                    required onchange="actualizarInfoHorario(this)"
                                    style="width:100%;">
                                <option value="">— Selecciona un horario —</option>
                                <?php foreach ($horarios as $h): ?>
                                    <option value="<?php echo $h['id']; ?>"
                                            data-cupos="<?php echo $h['cupos_disponibles']; ?>"
                                            data-dia="<?php echo htmlspecialchars($h['dia_semana']); ?>"
                                        <?php echo ($reserva_editar && $reserva_editar['horario_id'] == $h['id']) ? 'selected' : ''; ?>>
                                        <?php
                                        $entren = !empty($h['entrenador_nombre'])
                                            ? " · " . $h['entrenador_nombre'] . " " . $h['entrenador_apellido']
                                            : '';
                                        echo htmlspecialchars(
                                            "{$h['clase_nombre']} | {$h['dia_semana']} {$h['hora_inicio']}–{$h['hora_fin']} | {$h['aula']}{$entren}"
                                        );
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <!-- Info de cupos -->
                            <div id="infoCupos" style="margin-top:6px;font-size:12px;color:#6c757d;display:none;">
                                Cupos disponibles del horario: <span id="txtCuposMax" style="font-weight:700;color:#1f2937;"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Fila 3: Fecha de asistencia | Estado -->
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px;">
                        <div>
                            <label class="form-label" for="campoFecha">
                                Fecha de asistencia <span style="color:#d9435e;">*</span>
                            </label>
                            <input type="date" class="form-input" id="campoFecha"
                                   name="fecha_reserva" required
                                   min="<?php echo date('Y-m-d'); ?>"
                                   value="<?php echo $reserva_editar ? $reserva_editar['fecha_reserva'] : date('Y-m-d'); ?>"
                                   style="width:100%;box-sizing:border-box;">
                        </div>
                        <div>
                            <label class="form-label" for="campoEstado">Estado</label>
                            <select class="form-input" id="campoEstado" name="estado"
                                    style="width:100%;">
                                <?php
                                $estados_select = ['Pendiente','Confirmada','Cancelada','Asistio','No_Asistio'];
                                foreach ($estados_select as $est):
                                    $sel = ($reserva_editar && $reserva_editar['estado'] === $est) ? 'selected' : '';
                                    if (!$reserva_editar && $est === 'Pendiente') $sel = 'selected';
                                ?>
                                <option value="<?php echo $est; ?>" <?php echo $sel; ?>>
                                    <?php echo str_replace('_', ' ', $est); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Fila 4: Observaciones (ancho completo) -->
                    <div style="display:grid;grid-template-columns:1fr;gap:16px;margin-bottom:8px;">
                        <div>
                            <label class="form-label" for="campoObs">Observaciones</label>
                            <textarea class="form-input" id="campoObs" name="observaciones"
                                      rows="3" placeholder="Anotaciones adicionales (opcional)"
                                      style="width:100%;box-sizing:border-box;resize:vertical;"><?php
                                echo $reserva_editar ? htmlspecialchars($reserva_editar['observaciones'] ?? '') : '';
                            ?></textarea>
                        </div>
                    </div>

                    <div class="modal-acciones">
                        <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                        <button type="submit" class="btn-guardar" id="textoBotonGuardar">
                            <?php echo $reserva_editar ? 'Actualizar reserva' : 'Guardar reserva'; ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ====================================================
             MODAL: VER DETALLE
        ==================================================== -->
        <div class="modal-overlay" id="modalInfo">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header">
                    <h2>Detalle de Reserva</h2>
                    <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                </div>

                <?php if ($reserva_ver): ?>
                <?php
                $badge_map_ver = [
                    'Pendiente'  => ['cls'=>'badge-pendiente',  'txt'=>'Pendiente'],
                    'Confirmada' => ['cls'=>'badge-confirmada', 'txt'=>'Confirmada'],
                    'Cancelada'  => ['cls'=>'badge-cancelada',  'txt'=>'Cancelada'],
                    'Asistio'    => ['cls'=>'badge-asistio',    'txt'=>'Asistió'],
                    'No_Asistio' => ['cls'=>'badge-no_asistio', 'txt'=>'No Asistió'],
                ];
                $bv = $badge_map_ver[$reserva_ver['estado']] ?? ['cls'=>'badge-pendiente','txt'=>$reserva_ver['estado']];

                $eg = 'display:grid; grid-template-columns:1fr 1fr 1fr; gap:0; border-top:1px solid #e9ecef;';
                $ec = 'padding:16px 20px; border-bottom:1px solid #e9ecef;';
                $el = 'display:block; font-size:11px; font-weight:700; letter-spacing:.06em; color:#9ca3af; text-transform:uppercase; margin-bottom:5px;';
                $ev = 'display:block; font-size:15px; color:#1f2937; font-weight:500;';
                ?>
                <!-- Encabezado de la reserva -->
                <div style="padding:16px 20px; display:flex; align-items:center; gap:12px; border-bottom:1px solid #e9ecef;">
                    <div>
                        <div style="font-size:18px; font-weight:700; color:#1f2937;">
                            Reserva #<?php echo $reserva_ver['id']; ?>
                        </div>
                        <div style="margin-top:4px;">
                            <span class="badge badge-reserva <?php echo $bv['cls']; ?>"><?php echo $bv['txt']; ?></span>
                        </div>
                    </div>
                </div>

                <!-- Sección cliente -->
                <div style="padding:12px 20px 0; font-size:11px; font-weight:700; letter-spacing:.08em; color:#1a73e8; text-transform:uppercase;">
                    👤 Cliente
                </div>
                <div style="<?php echo $eg; ?>">
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Nombre</span>
                        <span style="<?php echo $ev; ?>"><?php echo htmlspecialchars($reserva_ver['cliente_nombre'] . ' ' . $reserva_ver['cliente_apellido']); ?></span>
                    </div>
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Cédula</span>
                        <span style="<?php echo $ev; ?>"><?php echo htmlspecialchars($reserva_ver['cedula']); ?></span>
                    </div>
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Celular</span>
                        <span style="<?php echo $ev; ?>"><?php echo htmlspecialchars($reserva_ver['celular']); ?></span>
                    </div>
                </div>

                <!-- Sección clase/horario -->
                <div style="padding:12px 20px 0; font-size:11px; font-weight:700; letter-spacing:.08em; color:#1a73e8; text-transform:uppercase;">
                    🏋️ Clase y Horario
                </div>
                <div style="<?php echo $eg; ?>">
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Clase</span>
                        <span style="<?php echo $ev; ?>"><?php echo htmlspecialchars($reserva_ver['clase_nombre']); ?></span>
                    </div>
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Categoría / Nivel</span>
                        <span style="<?php echo $ev; ?>"><?php echo htmlspecialchars($reserva_ver['categoria'] . ' · ' . $reserva_ver['nivel']); ?></span>
                    </div>
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Duración</span>
                        <span style="<?php echo $ev; ?>"><?php echo $reserva_ver['duracion_minutos']; ?> min</span>
                    </div>
                </div>
                <div style="<?php echo $eg; ?>">
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Día</span>
                        <span style="<?php echo $ev; ?>"><?php echo htmlspecialchars($reserva_ver['dia_semana']); ?></span>
                    </div>
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Hora</span>
                        <span style="<?php echo $ev; ?>"><?php echo substr($reserva_ver['hora_inicio'],0,5) . ' – ' . substr($reserva_ver['hora_fin'],0,5); ?></span>
                    </div>
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Aula</span>
                        <span style="<?php echo $ev; ?>"><?php echo htmlspecialchars($reserva_ver['aula'] ?: '—'); ?></span>
                    </div>
                </div>
                <div style="<?php echo $eg; ?>">
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Entrenador</span>
                        <span style="<?php echo $ev; ?>">
                            <?php echo !empty($reserva_ver['entrenador_nombre'])
                                ? htmlspecialchars($reserva_ver['entrenador_nombre'] . ' ' . $reserva_ver['entrenador_apellido'])
                                : 'Sin asignar'; ?>
                        </span>
                    </div>
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Costo extra</span>
                        <span style="<?php echo $ev; ?>">RD$ <?php echo number_format((float)$reserva_ver['costo_extra'], 2); ?></span>
                    </div>
                    <div style="<?php echo $ec; ?>">
                        <span style="<?php echo $el; ?>">Fecha de asistencia</span>
                        <span style="<?php echo $ev; ?>"><?php echo date('d/m/Y', strtotime($reserva_ver['fecha_reserva'])); ?></span>
                    </div>
                </div>

                <!-- Observaciones -->
                <div style="border-top:1px solid #e9ecef; border-bottom:1px solid #e9ecef; padding:16px 20px;">
                    <span style="<?php echo $el; ?>">Observaciones</span>
                    <span style="<?php echo $ev; ?>">
                        <?php echo htmlspecialchars(!empty($reserva_ver['observaciones']) ? $reserva_ver['observaciones'] : 'Sin observaciones'); ?>
                    </span>
                </div>

                <div style="padding:10px 20px; font-size:12px; color:#aaa; border-bottom:1px solid #e9ecef;">
                    Registrado: <?php echo date('d/m/Y H:i', strtotime($reserva_ver['fecha_registro'])); ?>
                </div>
                <?php endif; ?>

                <div class="modal-acciones">
                    <button type="button" class="btn-cancelar" onclick="cerrarModalInfo()">Cerrar</button>
                </div>
            </div>
        </div>

    </main>
</div><!-- /layout -->

<script>
// ── Submenu toggle ──
document.querySelectorAll('.submenu-toggle').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
        e.preventDefault();
        this.closest('.menu-item').classList.toggle('abierto');
    });
});

// ════════════════════════════════════════════
//  FILTRO EN TIEMPO REAL — sin recargar página
// ════════════════════════════════════════════
(function () {
    const selectTipo   = document.getElementById('tipoBusqueda');
    const inputTexto   = document.getElementById('campoBuscarTexto');
    const selectEstado = document.getElementById('campoBuscarEstado');
    const inputFecha   = document.getElementById('campoBuscarFecha');
    const tbody        = document.querySelector('.tabla-estilizada tbody');

    if (!selectTipo || !tbody) return;

    // Mostrar el campo correcto según el tipo seleccionado
    function actualizarCampoVisible() {
        const tipo = selectTipo.value;
        inputTexto.style.display   = tipo === 'cliente' ? '' : 'none';
        selectEstado.style.display = tipo === 'estado'  ? '' : 'none';
        inputFecha.style.display   = tipo === 'fecha'   ? '' : 'none';
        if (tipo !== 'cliente') inputTexto.value   = '';
        if (tipo !== 'estado')  selectEstado.value = '';
        if (tipo !== 'fecha')   inputFecha.value   = '';
        filtrarTabla();
    }

    // Normaliza texto quitando tildes y pasando a minúsculas
    function normalizar(str) {
        return str.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    }

    // Filtra las filas de la tabla sin tocar el servidor
    function filtrarTabla() {
        const tipo = selectTipo.value;
        let buscar = '';

        if (tipo === 'cliente') buscar = normalizar(inputTexto.value);
        if (tipo === 'estado')  buscar = selectEstado.value.toLowerCase();
        if (tipo === 'fecha')   buscar = inputFecha.value; // YYYY-MM-DD

        const filas = tbody.querySelectorAll('tr');
        let visibles = 0;

        filas.forEach(function (fila) {
            // Ignorar la fila de "sin resultados"
            if (fila.cells.length <= 1) return;

            let mostrar = true;

            if (buscar !== '') {
                if (tipo === 'cliente') {
                    // Columna 1 = Cliente (nombre + cédula)
                    const celdaCliente = normalizar(fila.cells[1] ? fila.cells[1].textContent : '');
                    mostrar = celdaCliente.includes(buscar);

                } else if (tipo === 'estado') {
                    // Columna 4 = Estado (badge)
                    const celdaEstado = (fila.cells[4] ? fila.cells[4].textContent : '').trim().toLowerCase().replace(/\s+/g,'_');
                    // buscar ya viene en minúsculas con guion bajo
                    mostrar = buscar === '' || celdaEstado.includes(buscar.replace('_',' ').trim());

                } else if (tipo === 'fecha') {
                    // Columna 3 = Fecha reserva (d/m/Y en el HTML)
                    // Convertimos buscar (YYYY-MM-DD) a d/m/Y para comparar
                    if (buscar) {
                        const partes   = buscar.split('-'); // [YYYY, MM, DD]
                        const fechaFmt = partes[2] + '/' + partes[1] + '/' + partes[0];
                        const celdaFecha = (fila.cells[3] ? fila.cells[3].textContent : '').trim();
                        mostrar = celdaFecha === fechaFmt;
                    }
                }
            }

            fila.style.display = mostrar ? '' : 'none';
            if (mostrar) visibles++;
        });

        // Mostrar/ocultar fila "sin resultados"
        let filaVacia = tbody.querySelector('.fila-sin-resultados');
        if (visibles === 0 && buscar !== '') {
            if (!filaVacia) {
                filaVacia = document.createElement('tr');
                filaVacia.className = 'fila-sin-resultados';
                filaVacia.innerHTML = '<td colspan="7" style="text-align:center;padding:30px;color:#aaa;">No hay reservas que coincidan con la búsqueda.</td>';
                tbody.appendChild(filaVacia);
            }
            filaVacia.style.display = '';
        } else if (filaVacia) {
            filaVacia.style.display = 'none';
        }
    }

    // Debounce solo para el texto
    let timer = null;
    inputTexto.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(filtrarTabla, 280);
    });

    // Inmediato para select y fecha
    selectEstado.addEventListener('change', filtrarTabla);
    inputFecha.addEventListener('change', filtrarTabla);
    selectTipo.addEventListener('change', actualizarCampoVisible);

    // Botón buscar
    window.aplicarFiltro = function () { filtrarTabla(); };

    // Limpiar todos los filtros
    window.limpiarFiltros = function () {
        inputTexto.value   = '';
        selectEstado.value = '';
        inputFecha.value   = '';
        selectTipo.value   = 'cliente';
        actualizarCampoVisible();
        filtrarTabla();
        // Si venía con parámetros en la URL, limpiar la URL también
        if (window.location.search) {
            window.history.replaceState({}, '', 'listar.php');
        }
    };

    // Inicializar al cargar
    actualizarCampoVisible();

    // Si hay filtro activo desde PHP (por URL), aplicarlo también en la tabla
    <?php if ($filtro_cliente || $filtro_estado || $filtro_fecha): ?>
    filtrarTabla();
    <?php endif; ?>
})();

// ── Info horario → cupos ──
function actualizarInfoHorario(sel) {
    const opt    = sel.options[sel.selectedIndex];
    const cupos  = opt ? opt.getAttribute('data-cupos') : null;
    const caja   = document.getElementById('infoCupos');
    const txtMax = document.getElementById('txtCuposMax');

    if (!cupos) { caja.style.display = 'none'; return; }

    caja.style.display = 'block';
    txtMax.textContent  = cupos + ' cupos';
}

// ── Modal nuevo / editar ──
function prepararModalNuevo() {
    document.getElementById('tituloModal').textContent      = 'Nueva Reserva';
    document.getElementById('textoBotonGuardar').textContent = 'Guardar reserva';
    document.getElementById('inputAccion').value            = 'guardar';
    document.getElementById('campoCliente').selectedIndex   = 0;
    document.getElementById('campoHorario').selectedIndex   = 0;
    document.getElementById('campoFecha').value             = '<?php echo date("Y-m-d"); ?>';
    document.getElementById('campoEstado').value            = 'Pendiente';
    document.getElementById('campoObs').value               = '';
    document.getElementById('infoCupos').style.display      = 'none';
    const inputId = document.querySelector('#formReserva input[name="id"]');
    if (inputId) inputId.remove();
}

function abrirModal() {
    document.getElementById('modalReserva').classList.add('activo');
}

function cerrarModal() {
    document.getElementById('modalReserva').classList.remove('activo');
    const url = new URL(window.location);
    if (url.searchParams.has('editar')) {
        url.searchParams.delete('editar');
        window.history.replaceState({}, '', url);
    }
}

// ── Modal info ──
function abrirModalInfo() {
    document.getElementById('modalInfo').classList.add('activo');
}

function cerrarModalInfo() {
    document.getElementById('modalInfo').classList.remove('activo');
    const url = new URL(window.location);
    if (url.searchParams.has('ver')) {
        url.searchParams.delete('ver');
        window.history.replaceState({}, '', url);
    }
}

// ── Modal cambiar estado (confirmar / cancelar) ──
function abrirModalEstado(id, nombre, nuevoEstado) {
    const existente = document.getElementById('modalEstado');
    if (existente) existente.remove();

    const mapa = {
        'Confirmada': { titulo:'Confirmar reserva',  color:'#28a745', boton:'Sí, confirmar',  cls:'btn-reactivar-confirmar' },
        'Cancelada':  { titulo:'Cancelar reserva',   color:'#d9435e', boton:'Sí, cancelar',   cls:'btn-desactivar' },
    };
    const cfg = mapa[nuevoEstado] || { titulo:'Cambiar estado', color:'#1a73e8', boton:'Sí, cambiar', cls:'btn-guardar' };

    const iconoSvg = nuevoEstado === 'Cancelada'
        ? `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
               <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${cfg.color}"/>
               <path fill="none" stroke-width="4" stroke-linecap="round" stroke="${cfg.color}" d="M22 22l22 22"/>
               <path fill="none" stroke-width="4" stroke-linecap="round" stroke="${cfg.color}" d="M44 22l-22 22"/>
           </svg>`
        : `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
               <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${cfg.color}"/>
               <path class="alerta-check" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"
                     stroke="${cfg.color}" d="M18 34l10 10 20-20"/>
           </svg>`;

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.id = 'modalEstado';
    overlay.innerHTML = `
        <div class="modal-caja modal-alerta-caja">
            <div class="alerta-icono-contenedor">${iconoSvg}</div>
            <h2 class="alerta-titulo">${cfg.titulo}</h2>
            <p class="alerta-mensaje">¿Deseas cambiar el estado de la reserva de
               <strong>${nombre}</strong> a <strong>${nuevoEstado.replace('_',' ')}</strong>?</p>
            <div class="modal-acciones modal-acciones-centradas">
                <button type="button" class="btn-cancelar"  id="btnCancelarEstado">Cancelar</button>
                <button type="button" class="${cfg.cls}" id="btnConfirmarEstado">${cfg.boton}</button>
            </div>
        </div>`;

    document.body.appendChild(overlay);

    overlay.querySelector('#btnCancelarEstado').addEventListener('click', () => overlay.remove());
    overlay.querySelector('#btnConfirmarEstado').addEventListener('click', function () {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '../../procesos/procesar_reservas.php';
        [['accion','cambiar_estado'],['id', id],['nuevo_estado', nuevoEstado]].forEach(([n,v]) => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = n; inp.value = v;
            form.appendChild(inp);
        });
        document.body.appendChild(form);
        form.submit();
    });
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
    requestAnimationFrame(() => overlay.classList.add('activo'));
}

// ── Modal asistencia ──
function abrirModalAsistencia(id, nombre) {
    const existente = document.getElementById('modalAsistencia');
    if (existente) existente.remove();

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.id = 'modalAsistencia';
    overlay.innerHTML = `
        <div class="modal-caja modal-alerta-caja">
            <div class="alerta-icono-contenedor">
                <svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
                    <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="#0d6efd"/>
                    <path fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"
                          stroke="#0d6efd" d="M33 20v13l8 5"/>
                </svg>
            </div>
            <h2 class="alerta-titulo">Registrar asistencia</h2>
            <p class="alerta-mensaje">¿<strong>${nombre}</strong> asistió a la clase?</p>
            <div class="modal-acciones modal-acciones-centradas">
                <button type="button" class="btn-desactivar"        id="btnNoAsistio">No asistió</button>
                <button type="button" class="btn-reactivar-confirmar" id="btnAsistio">Sí asistió</button>
            </div>
        </div>`;

    document.body.appendChild(overlay);

    const enviar = (estado) => {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '../../procesos/procesar_reservas.php';
        [['accion','cambiar_estado'],['id', id],['nuevo_estado', estado]].forEach(([n,v]) => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = n; inp.value = v;
            form.appendChild(inp);
        });
        document.body.appendChild(form);
        form.submit();
    };

    overlay.querySelector('#btnAsistio').addEventListener('click',   () => enviar('Asistio'));
    overlay.querySelector('#btnNoAsistio').addEventListener('click',  () => enviar('No_Asistio'));
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
    requestAnimationFrame(() => overlay.classList.add('activo'));
}

// ── Modal alerta éxito/error ──
function mostrarAlerta(mensaje, tipo) {
    const existente = document.getElementById('modalAlerta');
    if (existente) existente.remove();

    const esExito  = (tipo === 'exito');
    const colorSvg = esExito ? '#28a745' : '#d9435e';
    const claseBtn = esExito ? 'btn-continuar-exito' : 'btn-continuar-error';

    const iconoSvg = esExito
        ? `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
               <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${colorSvg}"/>
               <path class="alerta-check" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"
                     stroke="${colorSvg}" d="M18 34l10 10 20-20"/>
           </svg>`
        : `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
               <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${colorSvg}"/>
               <path fill="none" stroke-width="4" stroke-linecap="round" stroke="${colorSvg}" d="M22 22l22 22"/>
               <path fill="none" stroke-width="4" stroke-linecap="round" stroke="${colorSvg}" d="M44 22l-22 22"/>
           </svg>`;

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.id = 'modalAlerta';
    overlay.innerHTML = `
        <div class="modal-caja modal-alerta-caja">
            <div class="alerta-icono-contenedor">${iconoSvg}</div>
            <h2 class="alerta-titulo">${esExito ? '¡Listo!' : 'Ups, algo salió mal'}</h2>
            <p class="alerta-mensaje">${mensaje}</p>
            <button type="button" class="btn-continuar-alerta ${claseBtn}">Continuar</button>
        </div>`;

    document.body.appendChild(overlay);
    overlay.querySelector('.btn-continuar-alerta').addEventListener('click', () => overlay.remove());
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
    requestAnimationFrame(() => overlay.classList.add('activo'));
}

// ── Escape / click fuera ──
document.getElementById('modalInfo').addEventListener('click',    e => { if (e.target === document.getElementById('modalInfo'))    cerrarModalInfo(); });
document.getElementById('modalReserva').addEventListener('click', e => { if (e.target === document.getElementById('modalReserva')) cerrarModal(); });
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { cerrarModal(); cerrarModalInfo(); }
});

// ── Auto-abrir si viene parámetro ──
<?php if ($reserva_editar): ?>
abrirModal();
actualizarInfoHorario(document.getElementById('campoHorario'));
<?php endif; ?>

<?php if ($reserva_ver): ?>
abrirModalInfo();
<?php endif; ?>

<?php if ($toast_mensaje): ?>
mostrarAlerta(<?php echo json_encode($toast_mensaje); ?>, <?php echo json_encode($toast_tipo); ?>);
(function () {
    const url = new URL(window.location);
    url.searchParams.delete('exito');
    url.searchParams.delete('error');
    window.history.replaceState({}, '', url);
})();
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
            <a href="#" onclick="cerrarModalSesion(); return false;" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#e2e8f0; color:#1e293b; font-size:0.95rem; font-weight:600; text-decoration:none; white-space:nowrap; display:inline-block;">Cancelar</a>
            <a href="../../login/login.php" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#2563eb; color:#fff; font-size:0.95rem; font-weight:600; text-decoration:none; white-space:nowrap; display:inline-block;">Sí, cerrar sesión</a>
        </div>
    </div>
</div>

<script>
    document.querySelector('a[href="../../login/login.php"]').addEventListener('click', function(e) {
        e.preventDefault();
        document.getElementById('modalCerrarSesion').style.display = 'flex';
    });

    function cerrarModalSesion() {
        document.getElementById('modalCerrarSesion').style.display = 'none';
    }

    document.getElementById('modalCerrarSesion').addEventListener('click', function(e) {
        if (e.target === this) cerrarModalSesion();
    });
</script>


</body>
</html>