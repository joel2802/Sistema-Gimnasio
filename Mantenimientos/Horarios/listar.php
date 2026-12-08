<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

// ============================================
// PAGINACION
// ============================================
$por_pagina    = 10;
$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) $pagina_actual = 1;

$total = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM horarios_clases"))['total'];
$total_paginas = (int) ceil($total / $por_pagina);
if ($total_paginas < 1) $total_paginas = 1;
if ($pagina_actual > $total_paginas) $pagina_actual = $total_paginas;

$offset = ($pagina_actual - 1) * $por_pagina;

$sql = "SELECT hc.*, hc.id_horario_clase AS id,
               ca.nombre  AS clase_nombre,
               ca.nivel   AS clase_nivel,
               pe.nombre  AS entrenador_nombre,
               CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS entrenador_apellido
        FROM horarios_clases hc
        INNER JOIN clases_actividades ca ON hc.clase_id  = ca.id_clase_actividad
        LEFT  JOIN entrenadores       e  ON hc.entrenador_id = e.id_entrenador
        LEFT  JOIN persona            pe ON pe.id_persona = e.id_persona
        ORDER BY
            FIELD(hc.dia_semana,'Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo'),
            hc.hora_inicio
        LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "ii", $por_pagina, $offset);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$horarios = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $horarios[] = $fila;
}

// Selects del formulario
$clases = [];
$res_cl = mysqli_query($conexion, "SELECT id_clase_actividad AS id, nombre FROM clases_actividades WHERE estado = 'activo' ORDER BY nombre");
while ($c = mysqli_fetch_assoc($res_cl)) { $clases[] = $c; }

$entrenadores = [];
$res_en = mysqli_query($conexion, "SELECT e.id_entrenador AS id, p.nombre, CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido
     FROM entrenadores e
     INNER JOIN persona p ON p.id_persona = e.id_persona
     WHERE e.estado = 'activo'
     ORDER BY p.nombre");
while ($e = mysqli_fetch_assoc($res_en)) { $entrenadores[] = $e; }

// Editar
$horario_editar = null;
if (isset($_GET['editar'])) {
    $id_editar = (int) $_GET['editar'];
    $stmt_ed = mysqli_prepare($conexion, "SELECT *, id_horario_clase AS id FROM horarios_clases WHERE id_horario_clase = ?");
    mysqli_stmt_bind_param($stmt_ed, "i", $id_editar);
    mysqli_stmt_execute($stmt_ed);
    $horario_editar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ed));
}

// Ver detalle
$horario_ver = null;
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];
    $stmt_ver = mysqli_prepare($conexion,
        "SELECT hc.*, hc.id_horario_clase AS id, ca.nombre AS clase_nombre, ca.nivel AS clase_nivel,
                ca.duracion_minutos, ca.capacidad_maxima,
                pe.nombre AS entrenador_nombre,
                CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS entrenador_apellido
         FROM horarios_clases hc
         INNER JOIN clases_actividades ca ON hc.clase_id = ca.id_clase_actividad
         LEFT  JOIN entrenadores e ON hc.entrenador_id = e.id_entrenador
         LEFT  JOIN persona pe ON pe.id_persona = e.id_persona
         WHERE hc.id_horario_clase = ?");
    mysqli_stmt_bind_param($stmt_ver, "i", $id_ver);
    mysqli_stmt_execute($stmt_ver);
    $horario_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ver));
}

$dias_semana = ['Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Horarios de Clases - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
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
                <li><a href="../MantenimientoMaquinas/listar.php"><i data-lucide="wrench"></i> Reparación de Equipos</a></li>

                <li class="menu-item abierto">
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
                        <li><a href="../Horarios/listar.php" class="activo"><i data-lucide="clock"></i> Horarios de Clases</a></li>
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
            <h1>Horarios de Clases</h1>
            <div class="usuario-info">
                Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
            </div>
        </div>

        <div class="tabla-clientes">

            <?php
            $toast_mensaje = null;
            $toast_tipo    = null;

            if (isset($_GET['exito'])) {
                $toast_tipo = 'exito';
                switch ($_GET['exito']) {
                    case 'actualizado':  $toast_mensaje = 'Horario actualizado correctamente'; break;
                    case 'desactivado':  $toast_mensaje = 'Horario desactivado correctamente'; break;
                    case 'reactivado':   $toast_mensaje = 'Horario reactivado correctamente';  break;
                    case 'cancelado':    $toast_mensaje = 'Horario cancelado correctamente';   break;
                    default:             $toast_mensaje = 'Horario guardado correctamente';
                }
            } elseif (isset($_GET['error'])) {
                $toast_tipo = 'error';
                switch ($_GET['error']) {
                    case 'guardar':        $toast_mensaje = 'No se pudo guardar. Verifica que no exista otro horario en el mismo salon, dia y hora'; break;
                    case 'campos_vacios':  $toast_mensaje = 'Todos los campos obligatorios deben estar completos'; break;
                    case 'hora_invalida':  $toast_mensaje = 'La hora de fin debe ser mayor a la hora de inicio'; break;
                    case 'horario_conflicto': $toast_mensaje = 'Ya existe un horario activo con la misma aula o el mismo entrenador en ese día y hora'; break;
                    case 'cupos_invalidos':$toast_mensaje = 'Los cupos disponibles deben ser un numero mayor o igual a 0'; break;
                    default:               $toast_mensaje = 'Ocurrio un error al procesar la solicitud';
                }
            }
            ?>

            <div class="encabezado-tabla">
                <div class="encabezado-texto">
                    <h2>Horarios registrados</h2>
                    <p class="subtitulo">Programacion semanal de clases y actividades</p>
                </div>
                <button type="button" class="btn-nuevo" onclick="prepararModalNuevo(); abrirModal();">
                    + Nuevo horario
                </button>
            </div>

            <table class="tabla-estilizada">
                <thead>
                    <tr>
                        <th>Clase <span class="icono-orden">&#8645;</span></th>
                        <th>Dia <span class="icono-orden">&#8645;</span></th>
                        <th>Horario <span class="icono-orden">&#8645;</span></th>
                        <th>Aula <span class="icono-orden">&#8645;</span></th>
                        <th>Entrenador <span class="icono-orden">&#8645;</span></th>
                        <th>Cupos <span class="icono-orden">&#8645;</span></th>
                        <th>Estado <span class="icono-orden">&#8645;</span></th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($horarios as $horario): ?>
                    <tr>
                        <td>
                            <div class="nombre-con-foto">
                                <div class="miniatura-foto miniatura-vacia">
                                    <?php echo strtoupper(substr($horario['clase_nombre'], 0, 1)); ?>
                                </div>
                                <span><?php echo htmlspecialchars($horario['clase_nombre']); ?></span>
                            </div>
                        </td>
                        <td><?php echo htmlspecialchars($horario['dia_semana']); ?></td>
                        <td>
                            <?php
                            echo substr($horario['hora_inicio'], 0, 5) . ' - ' . substr($horario['hora_fin'], 0, 5);
                            ?>
                        </td>
                        <td><?php echo htmlspecialchars($horario['aula'] ?? 'N/A'); ?></td>
                        <td>
                            <?php if (!empty($horario['entrenador_nombre'])): ?>
                                <?php echo htmlspecialchars($horario['entrenador_nombre'] . ' ' . $horario['entrenador_apellido']); ?>
                            <?php else: ?>
                                <span style="color:#aaa;">Sin asignar</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($horario['cupos_disponibles']); ?></td>
                        <td>
                            <?php if ($horario['estado'] === 'Activo'): ?>
                                <span class="badge badge-activo">Activo</span>
                            <?php elseif ($horario['estado'] === 'Cancelado'): ?>
                                <span class="badge badge-inactivo" style="background:#ff9800;color:#fff;">Cancelado</span>
                            <?php else: ?>
                                <span class="badge badge-inactivo">Inactivo</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="listar.php?editar=<?php echo $horario['id']; ?>" class="btn-circulo btn-editar" title="Editar">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                </svg>
                            </a>
                            <?php if ($horario['estado'] === 'Activo'): ?>
                                <a href="#" class="btn-circulo btn-eliminar" title="Desactivar"
                                   onclick="abrirModalEstado(<?php echo $horario['id']; ?>, '<?php echo htmlspecialchars($horario['clase_nombre'] . ' - ' . $horario['dia_semana'], ENT_QUOTES); ?>', 'Inactivo'); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                        <path d="M18 6 6 18"/><path d="M6 6l12 12"/>
                                    </svg>
                                </a>
                            <?php else: ?>
                                <a href="#" class="btn-circulo btn-reactivar" title="Reactivar"
                                   onclick="abrirModalEstado(<?php echo $horario['id']; ?>, '<?php echo htmlspecialchars($horario['clase_nombre'] . ' - ' . $horario['dia_semana'], ENT_QUOTES); ?>', 'Activo'); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M20 6 9 17l-5-5"/>
                                    </svg>
                                </a>
                            <?php endif; ?>
                            <a href="listar.php?ver=<?php echo $horario['id']; ?>" class="btn-circulo btn-info" title="Ver detalle">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"/>
                                    <line x1="12" y1="11" x2="12" y2="16"/>
                                    <circle cx="12" cy="7.5" r="0.6" fill="currentColor" stroke="none"/>
                                </svg>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- PAGINACION -->
            <div class="paginacion">
                <span class="paginacion-info">
                    Pagina <?php echo $pagina_actual; ?> de <?php echo $total_paginas; ?>
                    (<?php echo $total; ?> horarios en total)
                </span>
                <div class="paginacion-botones">
                    <?php if ($pagina_actual > 1): ?>
                        <a href="listar.php?pagina=<?php echo $pagina_actual - 1; ?>" class="paginacion-btn">&#8249; Anterior</a>
                    <?php else: ?>
                        <span class="paginacion-btn paginacion-deshabilitado">&#8249; Anterior</span>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                        <?php if ($i === $pagina_actual): ?>
                            <span class="paginacion-numero paginacion-actual"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="listar.php?pagina=<?php echo $i; ?>" class="paginacion-numero"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($pagina_actual < $total_paginas): ?>
                        <a href="listar.php?pagina=<?php echo $pagina_actual + 1; ?>" class="paginacion-btn">Siguiente &#8250;</a>
                    <?php else: ?>
                        <span class="paginacion-btn paginacion-deshabilitado">Siguiente &#8250;</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ====================================================
             MODAL: NUEVO / EDITAR HORARIO
        ==================================================== -->
        <div class="modal-overlay" id="modalHorario">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header">
                    <h2 id="tituloModal"><?php echo $horario_editar ? 'Editar Horario' : 'Nuevo Horario'; ?></h2>
                    <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                </div>

                <form id="formHorario" action="../../procesos/procesar_horario.php"
                      method="POST" class="form-modal">

                    <input type="hidden" name="accion" id="inputAccion"
                           value="<?php echo $horario_editar ? 'actualizar' : 'guardar'; ?>">

                    <?php if ($horario_editar): ?>
                        <input type="hidden" name="id" id="inputHorarioId" value="<?php echo $horario_editar['id']; ?>">
                    <?php endif; ?>

                    <!-- Clase y Entrenador -->
                    <div class="fila-doble">
                        <div class="campo">
                            <label>Clase / Actividad <span class="obligatorio">*</span></label>
                            <select name="clase_id" id="campoClase" required>
                                <option value="">-- Seleccionar clase --</option>
                                <?php foreach ($clases as $cl):
                                    $sel = ($horario_editar && (int)$horario_editar['clase_id'] === (int)$cl['id']) ? 'selected' : '';
                                ?>
                                <option value="<?php echo $cl['id']; ?>" <?php echo $sel; ?>>
                                    <?php echo htmlspecialchars($cl['nombre']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo">
                            <label>Entrenador</label>
                            <select name="entrenador_id" id="campoEntrenador">
                                <option value="">-- Sin asignar --</option>
                                <?php foreach ($entrenadores as $ent):
                                    $sel = ($horario_editar && (int)$horario_editar['entrenador_id'] === (int)$ent['id']) ? 'selected' : '';
                                ?>
                                <option value="<?php echo $ent['id']; ?>" <?php echo $sel; ?>>
                                    <?php echo htmlspecialchars($ent['nombre'] . ' ' . $ent['apellido']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Dia y Aula -->
                    <div class="fila-doble">
                        <div class="campo">
                            <label>Dia de la semana <span class="obligatorio">*</span></label>
                            <select name="dia_semana" id="campoDia" required>
                                <option value="">-- Seleccionar dia --</option>
                                <?php foreach ($dias_semana as $dia):
                                    $sel = ($horario_editar && $horario_editar['dia_semana'] === $dia) ? 'selected' : '';
                                ?>
                                <option value="<?php echo $dia; ?>" <?php echo $sel; ?>><?php echo $dia; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo">
                            <label>Aula / Salon</label>
                            <input type="text" name="aula" id="campoAula" maxlength="60"
                                   placeholder="Ej: Salon A, Area Cardio..."
                                   value="<?php echo $horario_editar ? htmlspecialchars($horario_editar['aula'] ?? '') : ''; ?>">
                        </div>
                    </div>

                    <!-- Hora inicio, Hora fin -->
                    <?php
                    // Convertir hora 24h a componentes 12h para pre-llenar selects
                    function hora24_a_12($hora24) {
                        if (empty($hora24)) return ['h'=>'', 'm'=>'', 'p'=>'AM'];
                        $partes = explode(':', $hora24);
                        $h = (int)$partes[0];
                        $m = $partes[1] ?? '00';
                        $periodo = $h >= 12 ? 'PM' : 'AM';
                        $h12 = $h % 12;
                        if ($h12 === 0) $h12 = 12;
                        return ['h' => str_pad($h12, 2, '0', STR_PAD_LEFT), 'm' => $m, 'p' => $periodo];
                    }
                    $hi = $horario_editar ? hora24_a_12(substr($horario_editar['hora_inicio'],0,5)) : ['h'=>'','m'=>'','p'=>'AM'];
                    $hf = $horario_editar ? hora24_a_12(substr($horario_editar['hora_fin'],0,5))    : ['h'=>'','m'=>'','p'=>'AM'];
                    ?>
                    <!-- Campo oculto que se enviará al servidor en formato HH:MM -->
                    <input type="hidden" name="hora_inicio" id="campoHoraInicio">
                    <input type="hidden" name="hora_fin"    id="campoHoraFin">

                    <div class="fila-doble">
                        <div class="campo">
                            <label>Hora de inicio <span class="obligatorio">*</span></label>
                            <div class="selector-hora" style="display:flex;gap:6px;align-items:center;">
                                <select id="hiHora" style="flex:1;">
                                    <option value="">HH</option>
                                    <?php for($h=1;$h<=12;$h++): $v=str_pad($h,2,'0',STR_PAD_LEFT); ?>
                                    <option value="<?php echo $v; ?>" <?php echo ($hi['h']==$v)?'selected':''; ?>><?php echo $v; ?></option>
                                    <?php endfor; ?>
                                </select>
                                <span>:</span>
                                <select id="hiMin" style="flex:1;">
                                    <option value="">MM</option>
                                    <?php foreach(['00','05','10','15','20','25','30','35','40','45','50','55'] as $m): ?>
                                    <option value="<?php echo $m; ?>" <?php echo ($hi['m']==$m)?'selected':''; ?>><?php echo $m; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="hiPeriodo" style="flex:1;">
                                    <option value="AM" <?php echo ($hi['p']==='AM')?'selected':''; ?>>AM</option>
                                    <option value="PM" <?php echo ($hi['p']==='PM')?'selected':''; ?>>PM</option>
                                </select>
                            </div>
                        </div>
                        <div class="campo">
                            <label>Hora de fin <span class="obligatorio">*</span></label>
                            <div class="selector-hora" style="display:flex;gap:6px;align-items:center;">
                                <select id="hfHora" style="flex:1;">
                                    <option value="">HH</option>
                                    <?php for($h=1;$h<=12;$h++): $v=str_pad($h,2,'0',STR_PAD_LEFT); ?>
                                    <option value="<?php echo $v; ?>" <?php echo ($hf['h']==$v)?'selected':''; ?>><?php echo $v; ?></option>
                                    <?php endfor; ?>
                                </select>
                                <span>:</span>
                                <select id="hfMin" style="flex:1;">
                                    <option value="">MM</option>
                                    <?php foreach(['00','05','10','15','20','25','30','35','40','45','50','55'] as $m): ?>
                                    <option value="<?php echo $m; ?>" <?php echo ($hf['m']==$m)?'selected':''; ?>><?php echo $m; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="hfPeriodo" style="flex:1;">
                                    <option value="AM" <?php echo ($hf['p']==='AM')?'selected':''; ?>>AM</option>
                                    <option value="PM" <?php echo ($hf['p']==='PM')?'selected':''; ?>>PM</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Cupos y Estado -->
                    <div class="fila-doble">
                        <div class="campo">
                            <label>Cupos disponibles <span class="obligatorio">*</span></label>
                            <input type="number" name="cupos_disponibles" id="campoCupos" min="0" max="500"
                                   placeholder="20"
                                   value="<?php echo $horario_editar ? htmlspecialchars($horario_editar['cupos_disponibles']) : '20'; ?>" required>
                        </div>
                        <div class="campo">
                            <label>Estado <span class="obligatorio">*</span></label>
                            <select name="estado" id="campoEstado" required>
                                <?php
                                $estados_h = ['Activo','Inactivo','Cancelado'];
                                foreach ($estados_h as $est):
                                    $sel = ($horario_editar && $horario_editar['estado'] === $est) ? 'selected' : '';
                                ?>
                                <option value="<?php echo $est; ?>" <?php echo $sel; ?>><?php echo $est; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="modal-acciones">
                        <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                        <button type="submit" class="btn-guardar">
                            <span id="textoBotonGuardar">
                                <?php echo $horario_editar ? 'Actualizar horario' : 'Guardar horario'; ?>
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ====================================================
             MODAL: VER DETALLE
        ==================================================== -->
        <div class="modal-overlay <?php echo $horario_ver ? 'activo' : ''; ?>" id="modalInfo">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header">
                    <h2>Detalle del Horario</h2>
                    <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                </div>

                <?php if ($horario_ver):
                    function formato12h($hora24) {
                        if (empty($hora24)) return 'N/A';
                        $partes = explode(':', $hora24);
                        $h = (int)$partes[0];
                        $m = $partes[1] ?? '00';
                        $periodo = $h >= 12 ? 'PM' : 'AM';
                        $h12 = $h % 12;
                        if ($h12 === 0) $h12 = 12;
                        return str_pad($h12,2,'0',STR_PAD_LEFT) . ':' . $m . ' ' . $periodo;
                    }
                ?>
                <style>
                    .det-grid {
                        display: grid;
                        grid-template-columns: repeat(3, 1fr);
                        border-top: 1px solid #e8e8e8;
                        margin-top: 18px;
                    }
                    .det-cell {
                        padding: 16px 20px;
                        border-bottom: 1px solid #e8e8e8;
                        box-sizing: border-box;
                    }
                    .det-cell-full {
                        grid-column: 1 / -1;
                        padding: 16px 20px;
                        border-bottom: 1px solid #e8e8e8;
                        box-sizing: border-box;
                    }
                    .det-cell:last-child,
                    .det-cell-full:last-child { border-bottom: none; }
                    .det-etiqueta {
                        display: block;
                        font-size: 11px;
                        font-weight: 700;
                        letter-spacing: .08em;
                        color: #999;
                        text-transform: uppercase;
                        margin-bottom: 6px;
                    }
                    .det-valor {
                        font-size: 15px;
                        font-weight: 400;
                        color: #222;
                    }
                    .det-badge {
                        display: inline-block;
                        padding: 4px 16px;
                        border-radius: 999px;
                        font-size: 13px;
                        font-weight: 600;
                        color: #fff;
                    }
                    .det-badge-activo    { background: #28a745; }
                    .det-badge-inactivo  { background: #dc3545; }
                    .det-badge-cancelado { background: #ff9800; }
                </style>

                <div class="det-grid">

                    <!-- Fila 1: Clase / Dia / Duracion -->
                    <div class="det-cell">
                        <span class="det-etiqueta">Clase / Actividad</span>
                        <span class="det-valor"><?php echo htmlspecialchars($horario_ver['clase_nombre']); ?></span>
                    </div>
                    <div class="det-cell">
                        <span class="det-etiqueta">Dia</span>
                        <span class="det-valor"><?php echo htmlspecialchars($horario_ver['dia_semana']); ?></span>
                    </div>
                    <div class="det-cell">
                        <span class="det-etiqueta">Duracion</span>
                        <span class="det-valor"><?php echo htmlspecialchars($horario_ver['duracion_minutos']); ?> min</span>
                    </div>

                    <!-- Fila 2: Nivel / Estado / Cupos -->
                    <div class="det-cell">
                        <span class="det-etiqueta">Nivel</span>
                        <?php
                            $nivel = $horario_ver['clase_nivel'] ?? 'N/A';
                            $nivelClass = match(strtolower($nivel)) {
                                'basico'        => 'det-badge-activo',
                                'intermedio'    => 'det-badge-cancelado',
                                'avanzado'      => 'det-badge-inactivo',
                                default         => 'det-badge-activo'
                            };
                        ?>
                        <span class="det-badge <?php echo $nivelClass; ?>"><?php echo htmlspecialchars($nivel); ?></span>
                    </div>
                    <div class="det-cell">
                        <span class="det-etiqueta">Estado</span>
                        <?php if ($horario_ver['estado'] === 'Activo'): ?>
                            <span class="det-badge det-badge-activo">Activo</span>
                        <?php elseif ($horario_ver['estado'] === 'Cancelado'): ?>
                            <span class="det-badge det-badge-cancelado">Cancelado</span>
                        <?php else: ?>
                            <span class="det-badge det-badge-inactivo">Inactivo</span>
                        <?php endif; ?>
                    </div>
                    <div class="det-cell">
                        <span class="det-etiqueta">Cupos disponibles</span>
                        <span class="det-valor"><?php echo htmlspecialchars($horario_ver['cupos_disponibles']); ?> personas</span>
                    </div>

                    <!-- Fila 3: Entrenador / Hora inicio / Hora fin -->
                    <div class="det-cell">
                        <span class="det-etiqueta">Entrenador</span>
                        <span class="det-valor">
                            <?php echo !empty($horario_ver['entrenador_nombre'])
                                ? htmlspecialchars($horario_ver['entrenador_nombre'] . ' ' . $horario_ver['entrenador_apellido'])
                                : 'Sin asignar'; ?>
                        </span>
                    </div>
                    <div class="det-cell">
                        <span class="det-etiqueta">Hora inicio</span>
                        <span class="det-valor"><?php echo formato12h(substr($horario_ver['hora_inicio'],0,5)); ?></span>
                    </div>
                    <div class="det-cell">
                        <span class="det-etiqueta">Hora fin</span>
                        <span class="det-valor"><?php echo formato12h(substr($horario_ver['hora_fin'],0,5)); ?></span>
                    </div>

                    <!-- Fila 4: Aula / Fecha registro -->
                    <div class="det-cell">
                        <span class="det-etiqueta">Aula / Salon</span>
                        <span class="det-valor"><?php echo htmlspecialchars($horario_ver['aula'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="det-cell">
                        <span class="det-etiqueta">Fecha de registro</span>
                        <span class="det-valor"><?php echo htmlspecialchars($horario_ver['fecha_registro']); ?></span>
                    </div>
                    <div class="det-cell"><!-- espacio --></div>

                </div>
                <?php endif; ?>

                <div class="modal-acciones">
                    <button type="button" class="btn-cancelar" onclick="cerrarModalInfo()">Cerrar</button>
                </div>
            </div>
        </div>

    </main>
</div>

<script>
    document.querySelectorAll('.submenu-toggle').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            this.closest('.menu-item').classList.toggle('abierto');
        });
    });

    function prepararModalNuevo() {
        document.getElementById('tituloModal').textContent = 'Nuevo Horario';
        document.getElementById('textoBotonGuardar').textContent = 'Guardar horario';
        document.getElementById('inputAccion').value = 'guardar';

        ['campoAula','campoHoraInicio','campoHoraFin'].forEach(function (id) {
            const c = document.getElementById(id);
            if (c) { c.value = ''; c.classList.remove('campo-error'); }
        });

        ['campoClase','campoDia','campoEstado','campoEntrenador'].forEach(function (id) {
            const s = document.getElementById(id);
            if (s) s.selectedIndex = 0;
        });

        const campoCupos = document.getElementById('campoCupos');
        if (campoCupos) campoCupos.value = '20';

        const inputId = document.getElementById('inputHorarioId');
        if (inputId) inputId.remove();
    }

    function abrirModal() {
        document.getElementById('modalHorario').classList.add('activo');
    }

    function cerrarModal() {
        document.getElementById('modalHorario').classList.remove('activo');
        const url = new URL(window.location);
        if (url.searchParams.has('editar')) {
            url.searchParams.delete('editar');
            window.history.replaceState({}, '', url);
        }
    }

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

    function abrirModalEstado(id, nombre, nuevoEstado) {
        const existente = document.getElementById('modalEstado');
        if (existente) existente.remove();

        const esDesactivar = (nuevoEstado === 'Inactivo');
        const titulo     = esDesactivar ? 'Desactivar horario' : 'Reactivar horario';
        const texto      = esDesactivar
            ? `&iquest;Seguro que deseas desactivar el horario de <strong>${nombre}</strong>?`
            : `&iquest;Deseas reactivar el horario de <strong>${nombre}</strong>?`;
        const textoBoton = esDesactivar ? 'Si, desactivar' : 'Si, reactivar';
        const claseBoton = esDesactivar ? 'btn-desactivar' : 'btn-reactivar-confirmar';
        const colorIcono = esDesactivar ? '#d9435e' : '#28a745';

        const iconoSvg = esDesactivar
            ? `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
                   <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${colorIcono}"/>
                   <path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round" stroke="${colorIcono}" d="M22 22l22 22"/>
                   <path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round" stroke="${colorIcono}" d="M44 22l-22 22"/>
               </svg>`
            : `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
                   <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${colorIcono}"/>
                   <path class="alerta-check" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"
                         stroke="${colorIcono}" d="M18 34l10 10 20-20"/>
               </svg>`;

        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.id = 'modalEstado';
        overlay.innerHTML = `
            <div class="modal-caja modal-alerta-caja">
                <div class="alerta-icono-contenedor">${iconoSvg}</div>
                <h2 class="alerta-titulo">${titulo}</h2>
                <p class="alerta-mensaje">${texto}</p>
                <div class="modal-acciones modal-acciones-centradas">
                    <button type="button" class="btn-cancelar" id="btnCancelarEstado">Cancelar</button>
                    <button type="button" class="${claseBoton}" id="btnConfirmarEstado">${textoBoton}</button>
                </div>
            </div>`;

        document.body.appendChild(overlay);

        overlay.querySelector('#btnCancelarEstado').addEventListener('click', cerrarModalEstado);
        overlay.querySelector('#btnConfirmarEstado').addEventListener('click', function () {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '../../procesos/procesar_horario.php';
            [['accion','cambiar_estado'],['id', id],['nuevo_estado', nuevoEstado]].forEach(function([n,v]) {
                const inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = n; inp.value = v;
                form.appendChild(inp);
            });
            document.body.appendChild(form);
            form.submit();
        });

        overlay.addEventListener('click', function (e) { if (e.target === overlay) cerrarModalEstado(); });
        requestAnimationFrame(() => overlay.classList.add('activo'));
    }

    function cerrarModalEstado() {
        const overlay = document.getElementById('modalEstado');
        if (overlay) overlay.remove();
    }

    function mostrarAlerta(mensaje, tipo) {
        const existente = document.getElementById('modalAlerta');
        if (existente) existente.remove();

        const esExito  = (tipo === 'exito');
        const titulo   = esExito ? '!Listo!' : 'Ups, algo salio mal';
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
                   <path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round" stroke="${colorSvg}" d="M22 22l22 22"/>
                   <path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round" stroke="${colorSvg}" d="M44 22l-22 22"/>
               </svg>`;

        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.id = 'modalAlerta';
        overlay.innerHTML = `
            <div class="modal-caja modal-alerta-caja">
                <div class="alerta-icono-contenedor">${iconoSvg}</div>
                <h2 class="alerta-titulo">${titulo}</h2>
                <p class="alerta-mensaje">${mensaje}</p>
                <button type="button" class="btn-continuar-alerta ${claseBtn}">Continuar</button>
            </div>`;

        document.body.appendChild(overlay);
        overlay.querySelector('.btn-continuar-alerta').addEventListener('click', cerrarModalAlerta);
        overlay.addEventListener('click', function (e) { if (e.target === overlay) cerrarModalAlerta(); });
        requestAnimationFrame(() => overlay.classList.add('activo'));
    }

    function cerrarModalAlerta() {
        const overlay = document.getElementById('modalAlerta');
        if (overlay) overlay.remove();
    }

    // Convierte selects AM/PM a HH:MM 24h en los campos ocultos
    function selects12hA24h(prefijo, campoOculto) {
        const h = document.getElementById(prefijo + 'Hora').value;
        const m = document.getElementById(prefijo + 'Min').value;
        const p = document.getElementById(prefijo + 'Periodo').value;
        if (!h || !m) return '';
        let h24 = parseInt(h, 10);
        if (p === 'AM' && h24 === 12) h24 = 0;
        if (p === 'PM' && h24 !== 12) h24 += 12;
        const val = String(h24).padStart(2,'0') + ':' + m;
        document.getElementById(campoOculto).value = val;
        return val;
    }

    // Validacion hora: fin > inicio
    document.getElementById('formHorario').addEventListener('submit', function (e) {
        const inicio = selects12hA24h('hi', 'campoHoraInicio');
        const fin    = selects12hA24h('hf', 'campoHoraFin');

        if (!inicio || !fin) {
            e.preventDefault();
            mostrarAlerta('Debes seleccionar la hora de inicio y fin completas.', 'error');
            return;
        }
        if (fin <= inicio) {
            e.preventDefault();
            mostrarAlerta('La hora de fin debe ser mayor a la hora de inicio.', 'error');
        }
    });

    // Limpiar selects de hora al abrir modal nuevo
    const _prepararModalNuevoOriginal = prepararModalNuevo;
    prepararModalNuevo = function () {
        _prepararModalNuevoOriginal();
        ['hiHora','hiMin','hfHora','hfMin'].forEach(function(id){
            const el = document.getElementById(id);
            if (el) el.selectedIndex = 0;
        });
        ['hiPeriodo','hfPeriodo'].forEach(function(id){
            const el = document.getElementById(id);
            if (el) el.value = 'AM';
        });
    };

    document.getElementById('modalInfo').addEventListener('click', function (e) {
        if (e.target === this) cerrarModalInfo();
    });
    document.getElementById('modalHorario').addEventListener('click', function (e) {
        if (e.target === this) cerrarModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { cerrarModal(); cerrarModalEstado(); cerrarModalInfo(); cerrarModalAlerta(); }
    });

    <?php if ($horario_editar): ?>
    abrirModal();
    <?php endif; ?>

    <?php if ($horario_ver): ?>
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