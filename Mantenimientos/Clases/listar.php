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
$por_pagina = 10;
$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) $pagina_actual = 1;

$total = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM clases_actividades"))['total'];
$total_paginas = (int) ceil($total / $por_pagina);
if ($total_paginas < 1) $total_paginas = 1;
if ($pagina_actual > $total_paginas) $pagina_actual = $total_paginas;

$offset = ($pagina_actual - 1) * $por_pagina;

$sql = "SELECT ca.*, ca.id_clase_actividad AS id, ca.id_entrenador AS entrenador_id,
               CONCAT(UPPER(LEFT(ca.estado, 1)), LOWER(SUBSTRING(ca.estado, 2))) AS estado,
               pe.nombre AS entrenador_nombre,
               CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS entrenador_apellido
        FROM clases_actividades ca
        LEFT JOIN entrenadores e ON ca.id_entrenador = e.id_entrenador
        LEFT JOIN persona pe ON pe.id_persona = e.id_persona
        ORDER BY ca.id_clase_actividad DESC LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "ii", $por_pagina, $offset);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$clases = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $clases[] = $fila;
}

$entrenadores = [];
$res_ent = mysqli_query($conexion, "SELECT e.id_entrenador AS id, p.nombre, CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido
     FROM entrenadores e
     INNER JOIN persona p ON p.id_persona = e.id_persona
     WHERE e.estado = 'activo'
     ORDER BY p.nombre");
while ($e = mysqli_fetch_assoc($res_ent)) {
    $entrenadores[] = $e;
}

$clase_editar = null;
if (isset($_GET['editar'])) {
    $id_editar = (int) $_GET['editar'];
    $stmt_ed = mysqli_prepare($conexion, "SELECT ca.*, ca.id_clase_actividad AS id, ca.id_entrenador AS entrenador_id,
                CONCAT(UPPER(LEFT(ca.estado, 1)), LOWER(SUBSTRING(ca.estado, 2))) AS estado
         FROM clases_actividades ca
         WHERE ca.id_clase_actividad = ?");
    mysqli_stmt_bind_param($stmt_ed, "i", $id_editar);
    mysqli_stmt_execute($stmt_ed);
    $clase_editar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ed));
}

$clase_ver = null;
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];
    $stmt_ver = mysqli_prepare($conexion,
        "SELECT ca.*, ca.id_clase_actividad AS id, ca.id_entrenador AS entrenador_id,
                CONCAT(UPPER(LEFT(ca.estado, 1)), LOWER(SUBSTRING(ca.estado, 2))) AS estado,
                pe.nombre AS entrenador_nombre,
                CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS entrenador_apellido
         FROM clases_actividades ca
         LEFT JOIN entrenadores e ON ca.id_entrenador = e.id_entrenador
         LEFT JOIN persona pe ON pe.id_persona = e.id_persona
         WHERE ca.id_clase_actividad = ?");
    mysqli_stmt_bind_param($stmt_ver, "i", $id_ver);
    mysqli_stmt_execute($stmt_ver);
    $clase_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ver));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Clases y Actividades - Mi Gimnasio</title>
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
                        <li><a href="../Horarios/listar.php"><i data-lucide="clock"></i> Horarios de Clases</a></li>
                        <li><a href="../Clases/listar.php" class="activo"><i data-lucide="trophy"></i> Clases y Actividades</a></li>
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
            <h1>Clases y Actividades</h1>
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
                    case 'actualizado':  $toast_mensaje = 'Clase actualizada correctamente'; break;
                    case 'desactivado':  $toast_mensaje = 'Clase desactivada correctamente'; break;
                    case 'reactivado':   $toast_mensaje = 'Clase reactivada correctamente';  break;
                    default:             $toast_mensaje = 'Clase guardada correctamente';
                }
            } elseif (isset($_GET['error'])) {
                $toast_tipo = 'error';
                switch ($_GET['error']) {
                    case 'guardar':           $toast_mensaje = 'No se pudo guardar. Verifica que el nombre no este ya registrado'; break;
                    case 'campos_vacios':     $toast_mensaje = 'Todos los campos obligatorios deben estar completos'; break;
                    case 'tipo_foto':         $toast_mensaje = 'La foto debe ser JPG, PNG o WEBP'; break;
                    case 'tamano_foto':       $toast_mensaje = 'La foto no debe pesar mas de 3 MB'; break;
                    case 'nombre_invalido':   $toast_mensaje = 'El nombre contiene caracteres no permitidos'; break;
                    case 'duracion_invalida': $toast_mensaje = 'La duracion debe ser un numero mayor a 0'; break;
                    case 'capacidad_invalida':$toast_mensaje = 'La capacidad debe ser un numero mayor a 0'; break;
                    default:                  $toast_mensaje = 'Ocurrio un error al procesar la solicitud';
                }
            }
            ?>

            <div class="encabezado-tabla">
                <div class="encabezado-texto">
                    <h2>Clases registradas</h2>
                    <p class="subtitulo">Actividades y programas ofrecidos en el gimnasio</p>
                </div>
                <button type="button" class="btn-nuevo" onclick="prepararModalNuevo(); abrirModal();">
                    + Nueva clase
                </button>
            </div>

            <table class="tabla-estilizada">
                <thead>
                    <tr>
                        <th>Nombre <span class="icono-orden">&#8645;</span></th>
                        <th>Categoria <span class="icono-orden">&#8645;</span></th>
                        <th>Nivel <span class="icono-orden">&#8645;</span></th>
                        <th>Duracion <span class="icono-orden">&#8645;</span></th>
                        <th>Capacidad <span class="icono-orden">&#8645;</span></th>
                        <th>Entrenador <span class="icono-orden">&#8645;</span></th>
                        <th>Estado <span class="icono-orden">&#8645;</span></th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clases as $clase): ?>
                    <tr>
                        <td>
                            <div class="nombre-con-foto">
                                <?php if (!empty($clase['foto'])): ?>
                                    <img src="../../recursos/imagenes/clases/<?php echo htmlspecialchars($clase['foto']); ?>"
                                         alt="" class="miniatura-foto">
                                <?php else: ?>
                                    <div class="miniatura-foto miniatura-vacia">
                                        <?php echo strtoupper(substr($clase['nombre'], 0, 1)); ?>
                                    </div>
                                <?php endif; ?>
                                <span><?php echo htmlspecialchars($clase['nombre']); ?></span>
                            </div>
                        </td>
                        <td><?php echo htmlspecialchars($clase['categoria']); ?></td>
                        <td>
                            <?php
                            $colores_nivel = [
                                'Todos'      => '#6c757d',
                                'Basico'     => '#28a745',
                                'Intermedio' => '#fd7e14',
                                'Avanzado'   => '#d9435e',
                            ];
                            $nivel_texto = !empty($clase['nivel']) ? $clase['nivel'] : 'Todos';
                            $color = $colores_nivel[$nivel_texto] ?? '#6c757d';
                            ?>
                            <span style="background:<?php echo $color; ?>;color:#fff;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;white-space:nowrap;">
                                <?php echo htmlspecialchars($nivel_texto); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($clase['duracion_minutos']); ?> min</td>
                        <td><?php echo htmlspecialchars($clase['capacidad_maxima']); ?> personas</td>
                        <td>
                            <?php if (!empty($clase['entrenador_nombre'])): ?>
                                <?php echo htmlspecialchars($clase['entrenador_nombre'] . ' ' . $clase['entrenador_apellido']); ?>
                            <?php else: ?>
                                <span style="color:#aaa;">Sin asignar</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($clase['estado'] === 'Activo'): ?>
                                <span class="badge badge-activo">Activo</span>
                            <?php else: ?>
                                <span class="badge badge-inactivo">Inactivo</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="listar.php?editar=<?php echo $clase['id']; ?>" class="btn-circulo btn-editar" title="Editar">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 20h9"/>
                                    <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                </svg>
                            </a>
                            <?php if ($clase['estado'] === 'Activo'): ?>
                                <a href="#" class="btn-circulo btn-eliminar" title="Desactivar"
                                   onclick="abrirModalEstado(<?php echo $clase['id']; ?>, '<?php echo htmlspecialchars($clase['nombre'], ENT_QUOTES); ?>', 'Inactivo'); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                        <path d="M18 6 6 18"/><path d="M6 6l12 12"/>
                                    </svg>
                                </a>
                            <?php else: ?>
                                <a href="#" class="btn-circulo btn-reactivar" title="Reactivar"
                                   onclick="abrirModalEstado(<?php echo $clase['id']; ?>, '<?php echo htmlspecialchars($clase['nombre'], ENT_QUOTES); ?>', 'Activo'); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M20 6 9 17l-5-5"/>
                                    </svg>
                                </a>
                            <?php endif; ?>
                            <a href="listar.php?ver=<?php echo $clase['id']; ?>" class="btn-circulo btn-info" title="Ver detalle">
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
                    (<?php echo $total; ?> clases en total)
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
             MODAL: NUEVO / EDITAR CLASE
        ==================================================== -->
        <div class="modal-overlay" id="modalClase">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header">
                    <h2 id="tituloModal"><?php echo $clase_editar ? 'Editar Clase' : 'Nueva Clase'; ?></h2>
                    <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                </div>

                <form id="formClase" action="../../procesos/procesar_clases.php"
                      method="POST" enctype="multipart/form-data" class="form-modal">

                    <input type="hidden" name="accion" id="inputAccion"
                           value="<?php echo $clase_editar ? 'actualizar' : 'guardar'; ?>">

                    <?php if ($clase_editar): ?>
                        <input type="hidden" name="id" id="inputClaseId" value="<?php echo $clase_editar['id']; ?>">
                        <input type="hidden" name="foto_actual" id="inputFotoActual"
                               value="<?php echo htmlspecialchars($clase_editar['foto'] ?? ''); ?>">
                    <?php endif; ?>

                    <!-- Foto (ancho completo) - PRIMERO -->
                    <div class="campo" id="contenedorCampoFoto">
                        <label>Foto de la clase</label>
                        <?php if ($clase_editar && !empty($clase_editar['foto'])): ?>
                            <img src="../../recursos/imagenes/clases/<?php echo htmlspecialchars($clase_editar['foto']); ?>"
                                 alt="Foto actual" class="preview-foto-actual">
                            <small class="ayuda-foto">Deja vacio para conservar la foto actual.</small>
                        <?php endif; ?>
                        <input type="file" name="foto" id="campoFoto" accept="image/png,image/jpeg,image/webp">
                    </div>

                    <!-- Fila 1: Nombre | Categoria -->
                    <div class="fila-doble">
                        <div class="campo">
                            <label>Nombre <span class="obligatorio">*</span></label>
                            <input type="text" name="nombre" id="campoNombre" maxlength="100"
                                   placeholder="Ej: Zumba, Yoga, Spinning..."
                                   value="<?php echo $clase_editar ? htmlspecialchars($clase_editar['nombre']) : ''; ?>" required>
                        </div>
                        <div class="campo">
                            <label>Categoria <span class="obligatorio">*</span></label>
                            <select name="categoria" id="campoCategoria" required>
                                <option value="">-- Seleccionar --</option>
                                <?php
                                $categorias = ['Cardio','Fuerza','Baile','Mente-Cuerpo','Flexibilidad','Funcional','Artes Marciales','Otro'];
                                foreach ($categorias as $cat):
                                    $sel = ($clase_editar && $clase_editar['categoria'] === $cat) ? 'selected' : '';
                                ?>
                                <option value="<?php echo $cat; ?>" <?php echo $sel; ?>><?php echo $cat; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Fila 2: Nivel | Estado -->
                    <div class="fila-doble">
                        <div class="campo">
                            <label>Nivel <span class="obligatorio">*</span></label>
                            <select name="nivel" id="campoNivel" required>
                                <?php
                                $niveles = ['Todos','Basico','Intermedio','Avanzado'];
                                foreach ($niveles as $niv):
                                    $sel = ($clase_editar && $clase_editar['nivel'] === $niv) ? 'selected' : '';
                                ?>
                                <option value="<?php echo $niv; ?>" <?php echo $sel; ?>><?php echo $niv; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo">
                            <label>Estado <span class="obligatorio">*</span></label>
                            <select name="estado" id="campoEstado" required>
                                <?php
                                $estados = ['Activo','Inactivo'];
                                foreach ($estados as $est):
                                    $sel = ($clase_editar && $clase_editar['estado'] === $est) ? 'selected' : '';
                                ?>
                                <option value="<?php echo $est; ?>" <?php echo $sel; ?>><?php echo $est; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Fila 3: Duracion | Capacidad -->
                    <div class="fila-doble">
                        <div class="campo">
                            <label>Duracion (minutos) <span class="obligatorio">*</span></label>
                            <input type="number" name="duracion_minutos" id="campoDuracion" min="1" max="300"
                                   placeholder="60"
                                   value="<?php echo $clase_editar ? htmlspecialchars($clase_editar['duracion_minutos']) : '60'; ?>" required>
                        </div>
                        <div class="campo">
                            <label>Capacidad maxima <span class="obligatorio">*</span></label>
                            <input type="number" name="capacidad_maxima" id="campoCapacidad" min="1" max="500"
                                   placeholder="20"
                                   value="<?php echo $clase_editar ? htmlspecialchars($clase_editar['capacidad_maxima']) : '20'; ?>" required>
                        </div>
                    </div>

                    <!-- Fila 4: Entrenador | Costo extra -->
                    <div class="fila-doble">
                        <div class="campo">
                            <label>Entrenador titular</label>
                            <select name="entrenador_id" id="campoEntrenador">
                                <option value="">-- Sin asignar --</option>
                                <?php foreach ($entrenadores as $ent):
                                    $sel = ($clase_editar && (int)$clase_editar['entrenador_id'] === (int)$ent['id']) ? 'selected' : '';
                                ?>
                                <option value="<?php echo $ent['id']; ?>" <?php echo $sel; ?>>
                                    <?php echo htmlspecialchars($ent['nombre'] . ' ' . $ent['apellido']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo">
                            <label>Costo extra (RD$)</label>
                            <input type="number" name="costo_extra" id="campoCosto" min="0" step="0.01"
                                   placeholder="0.00"
                                   value="<?php echo $clase_editar ? htmlspecialchars($clase_editar['costo_extra']) : '0.00'; ?>">
                        </div>
                    </div>

                    <!-- Descripcion (ancho completo) -->
                    <div class="campo">
                        <label>Descripcion</label>
                        <textarea name="descripcion" id="campoDescripcion" rows="3"
                                  maxlength="500" placeholder="Breve descripcion de la clase..."><?php
                            echo $clase_editar ? htmlspecialchars($clase_editar['descripcion'] ?? '') : '';
                        ?></textarea>
                    </div>

                    <div class="modal-acciones">
                        <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                        <button type="submit" class="btn-guardar">
                            <span id="textoBotonGuardar">
                                <?php echo $clase_editar ? 'Actualizar clase' : 'Guardar clase'; ?>
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ====================================================
             MODAL: VER DETALLE
        ==================================================== -->
        <div class="modal-overlay <?php echo $clase_ver ? 'activo' : ''; ?>" id="modalInfo">
            <div class="modal-caja modal-caja-ancha">
                <div class="modal-header">
                    <h2>Detalle de la Clase</h2>
                    <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                </div>

                <?php if ($clase_ver): ?>
                <div style="padding:8px 0;">

                    <?php if (!empty($clase_ver['foto'])): ?>
                        <div style="text-align:center; margin-bottom:20px;">
                            <img src="../../recursos/imagenes/clases/<?php echo htmlspecialchars($clase_ver['foto']); ?>"
                                 alt="Foto" style="max-height:140px; border-radius:10px; object-fit:cover;">
                        </div>
                    <?php endif; ?>

                    <?php
                    $colores_nivel = [
                        'Todos'      => '#6c757d',
                        'Basico'     => '#28a745',
                        'Intermedio' => '#fd7e14',
                        'Avanzado'   => '#d9435e',
                    ];
                    $nivel_ver  = !empty($clase_ver['nivel']) ? $clase_ver['nivel'] : 'Todos';
                    $color_nivel = $colores_nivel[$nivel_ver] ?? '#6c757d';

                    $estilo_grilla = 'display:grid; grid-template-columns:1fr 1fr 1fr; gap:0; border-top:1px solid #e9ecef;';
                    $estilo_celda  = 'padding:16px 20px; border-bottom:1px solid #e9ecef;';
                    $estilo_label  = 'display:block; font-size:11px; font-weight:700; letter-spacing:.06em; color:#9ca3af; text-transform:uppercase; margin-bottom:5px;';
                    $estilo_valor  = 'display:block; font-size:15px; color:#1f2937; font-weight:500;';
                    ?>

                    <!-- Fila 1: Nombre | Categoria | Duracion -->
                    <div style="<?php echo $estilo_grilla; ?>">
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Nombre</span>
                            <span style="<?php echo $estilo_valor; ?>"><?php echo htmlspecialchars($clase_ver['nombre']); ?></span>
                        </div>
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Categoria</span>
                            <span style="<?php echo $estilo_valor; ?>"><?php echo htmlspecialchars($clase_ver['categoria']); ?></span>
                        </div>
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Duracion</span>
                            <span style="<?php echo $estilo_valor; ?>"><?php echo htmlspecialchars($clase_ver['duracion_minutos']); ?> min</span>
                        </div>
                    </div>

                    <!-- Fila 2: Nivel | Estado | Capacidad -->
                    <div style="<?php echo $estilo_grilla; ?>">
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Nivel</span>
                            <span style="background:<?php echo $color_nivel; ?>;color:#fff;padding:3px 12px;border-radius:20px;font-size:12px;font-weight:600;display:inline-block;">
                                <?php echo htmlspecialchars($nivel_ver); ?>
                            </span>
                        </div>
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Estado</span>
                            <?php if ($clase_ver['estado'] === 'Activo'): ?>
                                <span class="badge badge-activo">Activo</span>
                            <?php else: ?>
                                <span class="badge badge-inactivo">Inactivo</span>
                            <?php endif; ?>
                        </div>
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Capacidad maxima</span>
                            <span style="<?php echo $estilo_valor; ?>"><?php echo htmlspecialchars($clase_ver['capacidad_maxima']); ?> personas</span>
                        </div>
                    </div>

                    <!-- Fila 3: Entrenador | Costo extra | Fecha -->
                    <div style="<?php echo $estilo_grilla; ?>">
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Entrenador titular</span>
                            <span style="<?php echo $estilo_valor; ?>">
                                <?php echo !empty($clase_ver['entrenador_nombre'])
                                    ? htmlspecialchars($clase_ver['entrenador_nombre'] . ' ' . $clase_ver['entrenador_apellido'])
                                    : 'Sin asignar'; ?>
                            </span>
                        </div>
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Costo extra</span>
                            <span style="<?php echo $estilo_valor; ?>">RD$ <?php echo number_format((float)$clase_ver['costo_extra'], 2); ?></span>
                        </div>
                        <div style="<?php echo $estilo_celda; ?>">
                            <span style="<?php echo $estilo_label; ?>">Fecha de registro</span>
                            <span style="<?php echo $estilo_valor; ?>"><?php echo htmlspecialchars($clase_ver['fecha_registro']); ?></span>
                        </div>
                    </div>

                    <!-- Fila 4: Descripcion (ancho completo) -->
                    <div style="border-top:1px solid #e9ecef; border-bottom:1px solid #e9ecef; padding:16px 20px;">
                        <span style="<?php echo $estilo_label; ?>">Descripcion</span>
                        <span style="<?php echo $estilo_valor; ?>"><?php echo htmlspecialchars(!empty($clase_ver['descripcion']) ? $clase_ver['descripcion'] : 'Sin descripcion'); ?></span>
                    </div>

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
    // ===== Submenu toggle =====
    document.querySelectorAll('.submenu-toggle').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const li = this.closest('.menu-item');
            li.classList.toggle('abierto');
        });
    });

    // ===== Modal nuevo/editar =====
    function prepararModalNuevo() {
        document.getElementById('tituloModal').textContent = 'Nueva Clase';
        document.getElementById('textoBotonGuardar').textContent = 'Guardar clase';
        document.getElementById('inputAccion').value = 'guardar';

        ['campoNombre','campoDuracion','campoCapacidad','campoCosto','campoDescripcion','campoFoto']
            .forEach(function (id) {
                const c = document.getElementById(id);
                if (c) { c.value = ''; c.classList.remove('campo-error'); }
            });

        ['campoCategoria','campoNivel','campoEntrenador','campoEstado']
            .forEach(function (id) {
                const s = document.getElementById(id);
                if (s) s.selectedIndex = 0;
            });

        const inputId = document.getElementById('inputClaseId');
        if (inputId) inputId.remove();

        const inputFoto = document.getElementById('inputFotoActual');
        if (inputFoto) inputFoto.remove();

        const preview = document.querySelector('#contenedorCampoFoto .preview-foto-actual');
        if (preview) preview.remove();

        const ayuda = document.querySelector('#contenedorCampoFoto .ayuda-foto');
        if (ayuda) ayuda.remove();

        const duracion = document.getElementById('campoDuracion');
        if (duracion) duracion.value = '60';

        const capacidad = document.getElementById('campoCapacidad');
        if (capacidad) capacidad.value = '20';

        const costo = document.getElementById('campoCosto');
        if (costo) costo.value = '0.00';
    }

    function abrirModal() {
        document.getElementById('modalClase').classList.add('activo');
    }

    function cerrarModal() {
        document.getElementById('modalClase').classList.remove('activo');
        const url = new URL(window.location);
        if (url.searchParams.has('editar')) {
            url.searchParams.delete('editar');
            window.history.replaceState({}, '', url);
        }
    }

    // ===== Modal info =====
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

    // ===== Modal cambiar estado =====
    function abrirModalEstado(id, nombre, nuevoEstado) {
        const existente = document.getElementById('modalEstado');
        if (existente) existente.remove();

        const esDesactivar = (nuevoEstado === 'Inactivo');
        const titulo     = esDesactivar ? 'Desactivar clase' : 'Reactivar clase';
        const texto      = esDesactivar
            ? `&iquest;Seguro que deseas desactivar <strong>${nombre}</strong>? Solo quedara marcada como <strong>Inactivo</strong>.`
            : `&iquest;Deseas reactivar <strong>${nombre}</strong>? Volvera a aparecer como <strong>Activo</strong>.`;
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
            form.action = '../../procesos/procesar_clases.php';

            [['accion','cambiar_estado'],['id', id],['nuevo_estado', nuevoEstado]].forEach(function([n,v]) {
                const inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = n; inp.value = v;
                form.appendChild(inp);
            });

            document.body.appendChild(form);
            form.submit();
        });

        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) cerrarModalEstado();
        });

        requestAnimationFrame(() => overlay.classList.add('activo'));
    }

    function cerrarModalEstado() {
        const overlay = document.getElementById('modalEstado');
        if (overlay) overlay.remove();
    }

    // ===== Modal alerta exito/error =====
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

    // ===== Eventos cierre con Escape / click fuera =====
    document.getElementById('modalInfo').addEventListener('click', function (e) {
        if (e.target === this) cerrarModalInfo();
    });
    document.getElementById('modalClase').addEventListener('click', function (e) {
        if (e.target === this) cerrarModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { cerrarModal(); cerrarModalEstado(); cerrarModalInfo(); cerrarModalAlerta(); }
    });

    <?php if ($clase_editar): ?>
    abrirModal();
    <?php endif; ?>

    <?php if ($clase_ver): ?>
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