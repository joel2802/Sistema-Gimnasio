<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

mysqli_set_charset($conexion, 'utf8mb4');

// ============================================
// PAGINACIÓN
// ============================================
$maquinas_por_pagina = 10;

$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) {
    $pagina_actual = 1;
}

// Las máquinas "eliminadas" no se muestran
$total_maquinas = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM maquinas WHERE estado <> 'eliminado'"))['total'];
$total_paginas = (int) ceil($total_maquinas / $maquinas_por_pagina);
if ($total_paginas < 1) {
    $total_paginas = 1;
}

if ($pagina_actual > $total_paginas) {
    $pagina_actual = $total_paginas;
}

$offset = ($pagina_actual - 1) * $maquinas_por_pagina;

/** Clase CSS del badge según el estado operativo */
function clase_operativo(string $e): string {
    $mapa = [
        'Operativa'         => 'badge-operativa',
        'En_Mantenimiento'  => 'badge-mantenimiento',
        'Fuera_de_Servicio' => 'badge-fuera',
    ];
    return $mapa[$e] ?? '';
}

/** Texto legible: En_Mantenimiento -> En Mantenimiento */
function texto_operativo(string $e): string {
    return str_replace('_', ' ', $e);
}

$campos_select = "m.id_maquina AS id, m.codigo, m.nombre, m.marca, m.modelo, m.numero_serie, m.ubicacion,
                  m.fecha_adquisicion, m.estado_operativo, m.foto,
                  CONCAT(UPPER(LEFT(m.estado, 1)), LOWER(SUBSTRING(m.estado, 2))) AS estado,
                  m.fecha_registro";

$sql = "SELECT $campos_select
        FROM maquinas m
        WHERE m.estado <> 'eliminado'
        ORDER BY m.id_maquina DESC LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "ii", $maquinas_por_pagina, $offset);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$maquinas = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $maquinas[] = $fila;
}

// ¿Estamos editando una máquina? (viene ?editar=ID en la URL)
$maquina_editar = null;
if (isset($_GET['editar'])) {
    $id_editar = (int) $_GET['editar'];

    $stmt_editar = mysqli_prepare($conexion, "SELECT $campos_select FROM maquinas m WHERE m.id_maquina = ? AND m.estado <> 'eliminado'");
    mysqli_stmt_bind_param($stmt_editar, "i", $id_editar);
    mysqli_stmt_execute($stmt_editar);
    $maquina_editar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_editar));
}

// ¿Estamos viendo el detalle de una máquina? (viene ?ver=ID en la URL) - SOLO LECTURA
$maquina_ver = null;
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];

    $sql_ver = "SELECT $campos_select,
                       (SELECT COUNT(*) FROM mantenimientos mt WHERE mt.id_maquina = m.id_maquina) AS total_mantenimientos,
                       (SELECT COUNT(*) FROM mantenimientos mt WHERE mt.id_maquina = m.id_maquina
                           AND mt.estado IN ('Pendiente','En_Proceso')) AS mantenimientos_abiertos
                FROM maquinas m
                WHERE m.id_maquina = ? AND m.estado <> 'eliminado'";
    $stmt_ver = mysqli_prepare($conexion, $sql_ver);
    mysqli_stmt_bind_param($stmt_ver, "i", $id_ver);
    mysqli_stmt_execute($stmt_ver);
    $maquina_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ver));
}

$estados_operativos = ['Operativa', 'En_Mantenimiento', 'Fuera_de_Servicio'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Máquinas - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* Badges del estado operativo (los de Activo/Inactivo ya existen en tu CSS) */
        .badge-operativa    { background:#e6f6ea; color:#1e7e34; }
        .badge-mantenimiento{ background:#fff4db; color:#a06a00; }
        .badge-fuera        { background:#fde8ec; color:#b02a45; }
        .badge-operativa, .badge-mantenimiento, .badge-fuera {
            display:inline-block; padding:4px 12px; border-radius:999px; font-size:.8rem; font-weight:600;
        }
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
                        <li><a href="../Clases/listar.php"><i data-lucide="trophy"></i> Clases y Actividades</a></li>
                        <li><a href="../Maquinas/listar.php" class="activo"><i data-lucide="cog"></i> Máquinas</a></li>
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

        <script src="../../recursos/scripts/lucide.min.js"></script>
        <script>lucide.createIcons();</script>

        <!-- CONTENIDO -->
        <main class="contenido">

            <div class="topbar">
                <h1>Mantenimiento de Máquinas</h1>
                <div class="usuario-info">
                    Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
                </div>
            </div>

            <div class="tabla-clientes">

                <?php
                $toast_mensaje = null;
                $toast_tipo = null;

                if (isset($_GET['exito'])) {
                    $toast_tipo = 'exito';
                    switch ($_GET['exito']) {
                        case 'actualizado':
                            $toast_mensaje = 'Máquina actualizada correctamente';
                            break;
                        case 'desactivado':
                            $toast_mensaje = 'Máquina desactivada correctamente';
                            break;
                        case 'reactivado':
                            $toast_mensaje = 'Máquina reactivada correctamente';
                            break;
                        default:
                            $toast_mensaje = 'Máquina guardada correctamente';
                    }
                } elseif (isset($_GET['error'])) {
                    $toast_tipo = 'error';
                    switch ($_GET['error']) {
                        case 'guardar':
                            $toast_mensaje = 'No se pudo guardar la máquina. Intenta de nuevo';
                            break;
                        case 'campos_vacios':
                            $toast_mensaje = 'Código, nombre y estado operativo son obligatorios';
                            break;
                        case 'codigo_invalido':
                            $toast_mensaje = 'El código solo puede tener letras, números, guiones y guion bajo (máx. 30)';
                            break;
                        case 'codigo_duplicado':
                            $toast_mensaje = 'Ya existe una máquina con ese código';
                            break;
                        case 'texto_largo':
                            $toast_mensaje = 'Alguno de los textos supera la longitud permitida';
                            break;
                        case 'fecha_invalida':
                            $toast_mensaje = 'La fecha de adquisición no es válida o está en el futuro';
                            break;
                        case 'mantenimiento_abierto':
                            $toast_mensaje = 'No se puede desactivar: la máquina tiene mantenimientos pendientes o en proceso';
                            break;
                        case 'tipo_foto':
                            $toast_mensaje = 'La foto debe ser JPG, PNG o WEBP';
                            break;
                        case 'tamano_foto':
                            $toast_mensaje = 'La foto no debe pesar más de 3 MB';
                            break;
                        case 'subir_foto':
                            $toast_mensaje = 'No se pudo subir la foto. Intenta de nuevo';
                            break;
                        case 'id_invalido':
                            $toast_mensaje = 'La máquina no existe o el identificador no es válido';
                            break;
                        default:
                            $toast_mensaje = 'Ocurrió un error al procesar la solicitud';
                    }
                }
                ?>

                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Máquinas registradas</h2>
                        <p class="subtitulo">Equipos y maquinaria del gimnasio</p>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="prepararModalNuevo(); abrirModal();">
                        + Nueva máquina
                    </button>
                </div>

                <table class="tabla-estilizada">
                    <thead>
                        <tr>
                            <th>Código <span class="icono-orden">⇅</span></th>
                            <th>Nombre <span class="icono-orden">⇅</span></th>
                            <th>Marca / Modelo <span class="icono-orden">⇅</span></th>
                            <th>Ubicación <span class="icono-orden">⇅</span></th>
                            <th>Operativo <span class="icono-orden">⇅</span></th>
                            <th>Estado <span class="icono-orden">⇅</span></th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($maquinas as $maquina): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($maquina['codigo']); ?></strong></td>
                            <td>
                                <div class="nombre-con-foto">
                                    <?php if (!empty($maquina['foto'])): ?>
                                        <img src="../../recursos/imagenes/maquinas/<?php echo htmlspecialchars($maquina['foto']); ?>"
                                             alt="" class="miniatura-foto">
                                    <?php else: ?>
                                        <div class="miniatura-foto miniatura-vacia">
                                            <?php echo strtoupper(mb_substr($maquina['nombre'], 0, 1)); ?>
                                        </div>
                                    <?php endif; ?>
                                    <span><?php echo htmlspecialchars($maquina['nombre']); ?></span>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars(trim(($maquina['marca'] ?? '') . ' ' . ($maquina['modelo'] ?? '')) ?: '—'); ?></td>
                            <td><?php echo htmlspecialchars($maquina['ubicacion'] ?? '—'); ?></td>
                            <td>
                                <span class="<?php echo clase_operativo($maquina['estado_operativo']); ?>">
                                    <?php echo htmlspecialchars(texto_operativo($maquina['estado_operativo'])); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($maquina['estado'] === 'Activo'): ?>
                                    <span class="badge badge-activo">Activo</span>
                                <?php else: ?>
                                    <span class="badge badge-inactivo">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="listar.php?editar=<?php echo $maquina['id']; ?>" class="btn-circulo btn-editar" title="Editar">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 20h9"/>
                                        <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                    </svg>
                                </a>
                                <?php if ($maquina['estado'] === 'Activo'): ?>
                                    <a href="#" class="btn-circulo btn-eliminar" title="Desactivar"
                                       onclick="abrirModalEstado(<?php echo $maquina['id']; ?>, '<?php echo htmlspecialchars($maquina['codigo'] . ' - ' . $maquina['nombre'], ENT_QUOTES); ?>', 'Inactivo'); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                            <path d="M18 6 6 18"/>
                                            <path d="M6 6l12 12"/>
                                        </svg>
                                    </a>
                                <?php else: ?>
                                    <a href="#" class="btn-circulo btn-reactivar" title="Reactivar"
                                       onclick="abrirModalEstado(<?php echo $maquina['id']; ?>, '<?php echo htmlspecialchars($maquina['codigo'] . ' - ' . $maquina['nombre'], ENT_QUOTES); ?>', 'Activo'); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M20 6 9 17l-5-5"/>
                                        </svg>
                                    </a>
                                <?php endif; ?>
                                <a href="listar.php?ver=<?php echo $maquina['id']; ?>" class="btn-circulo btn-info" title="Ver detalle">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10"/>
                                        <line x1="12" y1="11" x2="12" y2="16"/>
                                        <circle cx="12" cy="7.5" r="0.6" fill="currentColor" stroke="none"/>
                                    </svg>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$maquinas): ?>
                        <tr><td colspan="7" style="text-align:center; padding:24px;">No hay máquinas registradas todavía.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- PAGINACIÓN -->
                <div class="paginacion">
                    <span class="paginacion-info">
                        Página <?php echo $pagina_actual; ?> de <?php echo $total_paginas; ?>
                        (<?php echo $total_maquinas; ?> máquinas en total)
                    </span>

                    <div class="paginacion-botones">
                        <?php if ($pagina_actual > 1): ?>
                            <a href="listar.php?pagina=<?php echo $pagina_actual - 1; ?>" class="paginacion-btn">‹ Anterior</a>
                        <?php else: ?>
                            <span class="paginacion-btn paginacion-deshabilitado">‹ Anterior</span>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                            <?php if ($i === $pagina_actual): ?>
                                <span class="paginacion-numero paginacion-actual"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="listar.php?pagina=<?php echo $i; ?>" class="paginacion-numero"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($pagina_actual < $total_paginas): ?>
                            <a href="listar.php?pagina=<?php echo $pagina_actual + 1; ?>" class="paginacion-btn">Siguiente ›</a>
                        <?php else: ?>
                            <span class="paginacion-btn paginacion-deshabilitado">Siguiente ›</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- MODAL: NUEVA / EDITAR MÁQUINA -->
            <div class="modal-overlay" id="modalCliente">
                <div class="modal-caja modal-caja-ancha">
                    <div class="modal-header">
                        <h2 id="tituloModalCliente"><?php echo $maquina_editar ? 'Editar Máquina' : 'Nueva Máquina'; ?></h2>
                        <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                    </div>

                    <form id="formCliente" action="../../procesos/procesar_maquina.php" method="POST" enctype="multipart/form-data" class="form-modal">

                        <input type="hidden" name="accion" id="inputAccion" value="<?php echo $maquina_editar ? 'actualizar' : 'guardar'; ?>">

                        <?php if ($maquina_editar): ?>
                            <input type="hidden" name="id" id="inputClienteId" value="<?php echo $maquina_editar['id']; ?>">
                        <?php endif; ?>

                        <div class="campo campo-foto" id="contenedorCampoFoto">
                            <label>Foto de la máquina</label>
                            <?php if ($maquina_editar && !empty($maquina_editar['foto'])): ?>
                                <img src="../../recursos/imagenes/maquinas/<?php echo htmlspecialchars($maquina_editar['foto']); ?>"
                                     alt="Foto actual" class="preview-foto-actual">
                                <small class="ayuda-foto">Deja vacío para conservar la foto actual.</small>
                            <?php endif; ?>
                            <input type="file" name="foto" id="campoFoto" accept="image/png, image/jpeg, image/webp">
                        </div>

                        <div class="fila-triple">
                            <div class="campo">
                                <label>Código</label>
                                <input type="text" name="codigo" id="campoCodigo" placeholder="MAQ-001" maxlength="30"
                                       style="text-transform:uppercase;"
                                       value="<?php echo $maquina_editar ? htmlspecialchars($maquina_editar['codigo']) : ''; ?>" required>
                            </div>
                            <div class="campo">
                                <label>Nombre</label>
                                <input type="text" name="nombre" id="campoNombre" maxlength="100"
                                       value="<?php echo $maquina_editar ? htmlspecialchars($maquina_editar['nombre']) : ''; ?>" required>
                            </div>
                            <div class="campo">
                                <label>Número de serie</label>
                                <input type="text" name="numero_serie" id="campoSerie" maxlength="80"
                                       value="<?php echo $maquina_editar ? htmlspecialchars($maquina_editar['numero_serie'] ?? '') : ''; ?>">
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="campo">
                                <label>Marca</label>
                                <input type="text" name="marca" id="campoMarca" maxlength="60"
                                       value="<?php echo $maquina_editar ? htmlspecialchars($maquina_editar['marca'] ?? '') : ''; ?>">
                            </div>
                            <div class="campo">
                                <label>Modelo</label>
                                <input type="text" name="modelo" id="campoModelo" maxlength="60"
                                       value="<?php echo $maquina_editar ? htmlspecialchars($maquina_editar['modelo'] ?? '') : ''; ?>">
                            </div>
                            <div class="campo">
                                <label>Ubicación</label>
                                <input type="text" name="ubicacion" id="campoUbicacion" maxlength="100" placeholder="Ej: Zona de cardio"
                                       value="<?php echo $maquina_editar ? htmlspecialchars($maquina_editar['ubicacion'] ?? '') : ''; ?>">
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="campo">
                                <label>Fecha de adquisición</label>
                                <input type="date" name="fecha_adquisicion" id="campoFecha" max="<?php echo date('Y-m-d'); ?>"
                                       value="<?php echo $maquina_editar ? htmlspecialchars($maquina_editar['fecha_adquisicion'] ?? '') : ''; ?>">
                            </div>
                            <div class="campo">
                                <label>Estado operativo</label>
                                <select name="estado_operativo" id="campoOperativo" required>
                                    <?php foreach ($estados_operativos as $op): ?>
                                        <option value="<?php echo $op; ?>" <?php echo ($maquina_editar && $maquina_editar['estado_operativo'] === $op) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars(texto_operativo($op)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Estado</label>
                                <select name="estado" id="campoEstado" required>
                                    <option value="Activo" <?php echo ($maquina_editar && $maquina_editar['estado'] === 'Activo') ? 'selected' : ''; ?>>Activo</option>
                                    <option value="Inactivo" <?php echo ($maquina_editar && $maquina_editar['estado'] === 'Inactivo') ? 'selected' : ''; ?>>Inactivo</option>
                                </select>
                            </div>
                        </div>

                        <div class="modal-acciones">
                            <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                            <button type="submit" class="btn-guardar">
                                <span id="textoBotonGuardar"><?php echo $maquina_editar ? 'Actualizar máquina' : 'Guardar máquina'; ?></span>
                            </button>
                        </div>

                    </form>
                </div>
            </div>

            <!-- MODAL: VER DETALLE (SOLO LECTURA) -->
            <div class="modal-overlay" id="modalInfo">
                <div class="modal-caja modal-caja-ancha">
                    <div class="modal-header">
                        <h2>Detalle de la Máquina</h2>
                        <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                    </div>

                    <?php if ($maquina_ver): ?>
                    <div class="detalle-cliente">

                        <div class="foto-detalle-contenedor">
                            <?php if (!empty($maquina_ver['foto'])): ?>
                                <img src="../../recursos/imagenes/maquinas/<?php echo htmlspecialchars($maquina_ver['foto']); ?>"
                                     alt="Foto de la máquina" class="foto-detalle">
                            <?php else: ?>
                                <div class="foto-detalle foto-detalle-vacia">Sin foto</div>
                            <?php endif; ?>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Código</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($maquina_ver['codigo']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Nombre</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($maquina_ver['nombre']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Número de serie</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($maquina_ver['numero_serie'] ?? '—'); ?></span>
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Marca</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($maquina_ver['marca'] ?? '—'); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Modelo</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($maquina_ver['modelo'] ?? '—'); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Ubicación</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($maquina_ver['ubicacion'] ?? '—'); ?></span>
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Estado operativo</span>
                                <span class="detalle-valor">
                                    <span class="<?php echo clase_operativo($maquina_ver['estado_operativo']); ?>">
                                        <?php echo htmlspecialchars(texto_operativo($maquina_ver['estado_operativo'])); ?>
                                    </span>
                                </span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Estado</span>
                                <span class="detalle-valor">
                                    <?php if ($maquina_ver['estado'] === 'Activo'): ?>
                                        <span class="badge badge-activo">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-inactivo">Inactivo</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Fecha de adquisición</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($maquina_ver['fecha_adquisicion'] ?? '—'); ?></span>
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Mantenimientos registrados</span>
                                <span class="detalle-valor"><?php echo (int) $maquina_ver['total_mantenimientos']; ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Mantenimientos abiertos</span>
                                <span class="detalle-valor"><?php echo (int) $maquina_ver['mantenimientos_abiertos']; ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Registrada el</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($maquina_ver['fecha_registro']); ?></span>
                            </div>
                        </div>

                        <div class="modal-acciones">
                            <button type="button" class="btn-cancelar" onclick="cerrarModalInfo()">Cerrar</button>
                        </div>

                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </main>
    </div>

    <script src="../../recursos/scripts/dashboard.js"></script>
    <script>
        function prepararModalNuevo() {
            document.getElementById('tituloModalCliente').textContent = 'Nueva Máquina';
            document.getElementById('textoBotonGuardar').textContent = 'Guardar máquina';
            document.getElementById('inputAccion').value = 'guardar';

            ['campoCodigo', 'campoNombre', 'campoSerie', 'campoMarca', 'campoModelo', 'campoUbicacion', 'campoFecha']
                .forEach(function (id) {
                    const campo = document.getElementById(id);
                    if (campo) {
                        campo.value = '';
                        campo.classList.remove('campo-error');
                    }
                });

            document.getElementById('campoOperativo').selectedIndex = 0;
            document.getElementById('campoEstado').selectedIndex = 0;

            const campoFoto = document.getElementById('campoFoto');
            if (campoFoto) campoFoto.value = '';

            const preview = document.querySelector('#contenedorCampoFoto .preview-foto-actual');
            if (preview) preview.remove();

            const ayuda = document.querySelector('#contenedorCampoFoto .ayuda-foto');
            if (ayuda) ayuda.remove();

            const inputId = document.getElementById('inputClienteId');
            if (inputId) inputId.remove();
        }

        function abrirModal() {
            document.getElementById('modalCliente').classList.add('activo');
        }

        function cerrarModal() {
            document.getElementById('modalCliente').classList.remove('activo');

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

        // ===== Modal de confirmación: desactivar / reactivar =====
        function abrirModalEstado(id, nombre, nuevoEstado) {

            const existente = document.getElementById('modalEstado');
            if (existente) existente.remove();

            const esDesactivar = (nuevoEstado === 'Inactivo');

            const titulo = esDesactivar ? 'Desactivar máquina' : 'Reactivar máquina';
            const texto = esDesactivar
                ? `¿Seguro que deseas desactivar <strong>${nombre}</strong>? La máquina no se eliminará, solo quedará marcada como <strong>Inactiva</strong>.`
                : `¿Deseas reactivar <strong>${nombre}</strong>? Volverá a aparecer como <strong>Activa</strong>.`;
            const textoBoton = esDesactivar ? 'Sí, desactivar' : 'Sí, reactivar';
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
                </div>
            `;

            document.body.appendChild(overlay);

            overlay.querySelector('#btnCancelarEstado').addEventListener('click', cerrarModalEstado);

            overlay.querySelector('#btnConfirmarEstado').addEventListener('click', function () {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '../../procesos/procesar_maquina.php';

                [['accion', 'cambiar_estado'], ['id', id], ['nuevo_estado', nuevoEstado]].forEach(function (par) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = par[0];
                    input.value = par[1];
                    form.appendChild(input);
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

        // ===== Modal de alerta (éxito / error) =====
        function mostrarAlerta(mensaje, tipo) {

            const existente = document.getElementById('modalAlerta');
            if (existente) existente.remove();

            const esExito = (tipo === 'exito');

            const titulo   = esExito ? '¡Listo!' : 'Ups, algo salió mal';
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
                </div>
            `;

            document.body.appendChild(overlay);

            overlay.querySelector('.btn-continuar-alerta').addEventListener('click', cerrarModalAlerta);
            overlay.addEventListener('click', function (e) {
                if (e.target === overlay) cerrarModalAlerta();
            });

            requestAnimationFrame(() => overlay.classList.add('activo'));
        }

        function cerrarModalAlerta() {
            const overlay = document.getElementById('modalAlerta');
            if (overlay) overlay.remove();
        }

        // Cerrar modales al hacer clic fuera / con Escape
        document.getElementById('modalInfo').addEventListener('click', function (e) {
            if (e.target === this) cerrarModalInfo();
        });
        document.getElementById('modalCliente').addEventListener('click', function (e) {
            if (e.target === this) cerrarModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                cerrarModal();
                cerrarModalEstado();
                cerrarModalInfo();
                cerrarModalAlerta();
            }
        });

        // El código siempre en mayúsculas mientras se escribe
        document.getElementById('campoCodigo').addEventListener('input', function () {
            this.value = this.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '');
        });

        <?php if ($maquina_editar): ?>
        abrirModal();
        <?php endif; ?>

        <?php if ($maquina_ver): ?>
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