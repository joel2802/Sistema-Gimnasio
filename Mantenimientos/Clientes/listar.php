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
$clientes_por_pagina = 7;

$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) {
    $pagina_actual = 1;
}

// Contar cuántos clientes hay en total (para saber cuántas páginas hacen falta)
$total_clientes = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM clientes"))['total'];
$total_paginas = (int) ceil($total_clientes / $clientes_por_pagina);
if ($total_paginas < 1) {
    $total_paginas = 1;
}

// Si alguien pone ?pagina=999 y no existe, lo dejamos en la última página válida
if ($pagina_actual > $total_paginas) {
    $pagina_actual = $total_paginas;
}

$offset = ($pagina_actual - 1) * $clientes_por_pagina;

// Normaliza el estado que viene de la BD: acepta 'activo', 'ACTIVO', ' Activo ', 1, '1', etc.
// y siempre devuelve exactamente 'Activo' o 'Inactivo'.
/**
 * @param string|int|null $valor Estado tal como viene de la BD
 * @return string 'Activo' o 'Inactivo'
 */
function normalizar_estado($valor): string {
    $v = mb_strtolower(trim((string) $valor), 'UTF-8');
    return in_array($v, ['activo', '1', 'true', 'a'], true) ? 'Activo' : 'Inactivo';
}

/**
 * Teléfonos adicionales activos de un cliente (tabla telefono, ligada a persona).
 * El celular principal sigue viviendo en clientes.celular.
 * @param mysqli $conexion
 * @param int $id_cliente
 * @return array<int, array{numero: string, tipo: string}>
 */
function obtener_telefonos($conexion, $id_cliente): array {
    $lista = [];
    $sql = "SELECT t.numero, t.tipo
            FROM telefono t
            JOIN clientes c ON c.id_persona = t.id_persona
            WHERE c.id_cliente = ? AND t.estado = 'Activo'
            ORDER BY t.id_telefono";
    $stmt = mysqli_prepare($conexion, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $id_cliente);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($f = mysqli_fetch_assoc($res)) {
            $lista[] = ['numero' => $f['numero'], 'tipo' => $f['tipo']];
        }
        mysqli_stmt_close($stmt);
    }
    return $lista;
}

// Traer solo los clientes de la página actual
$sql = "SELECT c.id_cliente AS id, p.cedula, p.nombre,
               CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido,
               p.sexo, c.celular, p.email AS correo,
               p.fecha_nacimiento AS nacimiento, c.estado, c.foto, c.fecha_registro
        FROM clientes c
        JOIN persona p ON p.id_persona = c.id_persona
        ORDER BY c.id_cliente DESC LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "ii", $clientes_por_pagina, $offset);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$clientes = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $fila['estado'] = normalizar_estado($fila['estado']);
    $clientes[] = $fila;
}

// ¿Estamos editando un cliente? (viene ?editar=ID en la URL)
$cliente_editar = null;
$telefonos_editar = [];
if (isset($_GET['editar'])) {
    $id_editar = (int) $_GET['editar'];

    $sql_editar = "SELECT c.id_cliente AS id, p.cedula, p.nombre,
               p.apellido_p AS apellido,
               p.sexo, c.celular, p.email AS correo,
               p.fecha_nacimiento AS nacimiento, c.estado, c.foto, c.fecha_registro
        FROM clientes c
        JOIN persona p ON p.id_persona = c.id_persona
        WHERE c.id_cliente = ?";
    $stmt_editar = mysqli_prepare($conexion, $sql_editar);
    mysqli_stmt_bind_param($stmt_editar, "i", $id_editar);
    mysqli_stmt_execute($stmt_editar);
    $res_editar = mysqli_stmt_get_result($stmt_editar);
    $cliente_editar = mysqli_fetch_assoc($res_editar);
    if ($cliente_editar) $cliente_editar['estado'] = normalizar_estado($cliente_editar['estado']);
    $telefonos_editar = $cliente_editar ? obtener_telefonos($conexion, $id_editar) : [];
}

// ¿Estamos viendo el detalle de un cliente? (viene ?ver=ID en la URL) - SOLO LECTURA
$cliente_ver = null;
$telefonos_ver = [];
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];

    $sql_ver = "SELECT c.id_cliente AS id, p.cedula, p.nombre,
               CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido,
               p.sexo, c.celular, p.email AS correo,
               p.fecha_nacimiento AS nacimiento, c.estado, c.foto, c.fecha_registro
        FROM clientes c
        JOIN persona p ON p.id_persona = c.id_persona
        WHERE c.id_cliente = ?";
    $stmt_ver = mysqli_prepare($conexion, $sql_ver);
    mysqli_stmt_bind_param($stmt_ver, "i", $id_ver);
    mysqli_stmt_execute($stmt_ver);
    $res_ver = mysqli_stmt_get_result($stmt_ver);
    $cliente_ver = mysqli_fetch_assoc($res_ver);
    if ($cliente_ver) $cliente_ver['estado'] = normalizar_estado($cliente_ver['estado']);
    $telefonos_ver = $cliente_ver ? obtener_telefonos($conexion, $id_ver) : [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Clientes - Mi Gimnasio</title>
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
                        <li><a href="../Clientes/listar.php" class="activo"><i data-lucide="users"></i> Clientes</a></li>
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
                <h1>Mantenimiento de Clientes</h1>
                <div class="usuario-info">
                    Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
                </div>
            </div>

            <div class="tabla-clientes">

                <?php
                // Preparamos el mensaje para el toast (JS lo mostrará más abajo)
                $toast_mensaje = null;
                $toast_tipo = null;

                if (isset($_GET['exito'])) {
                    $toast_tipo = 'exito';
                    switch ($_GET['exito']) {
                        case 'actualizado':
                            $toast_mensaje = 'Cliente actualizado correctamente';
                            break;
                        case 'desactivado':
                            $toast_mensaje = 'Cliente desactivado correctamente';
                            break;
                        case 'reactivado':
                            $toast_mensaje = 'Cliente reactivado correctamente';
                            break;
                        default:
                            $toast_mensaje = 'Cliente guardado correctamente';
                    }
                } elseif (isset($_GET['error'])) {
                    $toast_tipo = 'error';
                    switch ($_GET['error']) {
                        case 'guardar':
                            $toast_mensaje = 'No se pudo guardar. Verifica que la cédula no esté ya registrada';
                            break;
                        case 'campos_vacios':
                            $toast_mensaje = 'Todos los campos obligatorios deben estar completos';
                            break;
                        case 'tipo_foto':
                            $toast_mensaje = 'La foto debe ser JPG, PNG o WEBP';
                            break;
                        case 'tamano_foto':
                            $toast_mensaje = 'La foto no debe pesar más de 3 MB';
                            break;
                        case 'cedula_invalida':
                            $toast_mensaje = 'La cédula solo debe contener números y guiones';
                            break;
                        case 'telefono_invalido':
                            $toast_mensaje = 'Los teléfonos adicionales deben tener entre 7 y 15 caracteres, solo números y guiones';
                            break;
                        case 'celular_invalido':
                            $toast_mensaje = 'El celular solo debe contener números y guiones';
                            break;
                        case 'nombre_invalido':
                            $toast_mensaje = 'El nombre solo debe contener letras';
                            break;
                        case 'apellido_invalido':
                            $toast_mensaje = 'El apellido solo debe contener letras';
                            break;
                        case 'correo_invalido':
                            $toast_mensaje = 'El correo no tiene un formato válido';
                            break;
                        case 'celular_duplicado':
                            $toast_mensaje = 'Ese celular ya pertenece a otro cliente';
                            break;
                        case 'telefono_duplicado':
                            $toast_mensaje = 'Uno de los teléfonos adicionales ya pertenece a otro cliente';
                            break;
                        default:
                            $toast_mensaje = 'Ocurrió un error al procesar la solicitud';
                    }
                }
                ?>

                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Clientes recientes</h2>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="prepararModalNuevo(); abrirModal();">
                        + Nuevo cliente
                    </button>
                </div>

                <table class="tabla-estilizada">
                    <thead>
                        <tr>
                            <th>Nombres <span class="icono-orden">⇅</span></th>
                            <th>Apellidos <span class="icono-orden">⇅</span></th>
                            <th>Sexo <span class="icono-orden">⇅</span></th>
                            <th>Celular <span class="icono-orden">⇅</span></th>
                            <th>Correo <span class="icono-orden">⇅</span></th>
                            <th>Estado <span class="icono-orden">⇅</span></th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clientes as $cliente): ?>
                        <tr>
                            <td>
                                <div class="nombre-con-foto">
                                    <?php if (!empty($cliente['foto'])): ?>
                                        <img src="../../recursos/imagenes/clientes/<?php echo htmlspecialchars($cliente['foto']); ?>"
                                             alt="" class="miniatura-foto">
                                    <?php else: ?>
                                        <div class="miniatura-foto miniatura-vacia">
                                            <?php echo strtoupper(substr($cliente['nombre'], 0, 1)); ?>
                                        </div>
                                    <?php endif; ?>
                                    <span><?php echo htmlspecialchars($cliente['nombre']); ?></span>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($cliente['apellido']); ?></td>
                            <td><?php echo htmlspecialchars($cliente['sexo']); ?></td>
                            <td><?php echo htmlspecialchars($cliente['celular']); ?></td>
                            <td><?php echo htmlspecialchars($cliente['correo']); ?></td>
                            <td>
                                <?php if ($cliente['estado'] === 'Activo'): ?>
                                    <span class="badge badge-activo">Activo</span>
                                <?php else: ?>
                                    <span class="badge badge-inactivo">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="listar.php?editar=<?php echo $cliente['id']; ?>" class="btn-circulo btn-editar" title="Editar">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 20h9"/>
                                        <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                    </svg>
                                </a>
                                <?php if ($cliente['estado'] === 'Activo'): ?>
                                    <a href="#" class="btn-circulo btn-eliminar" title="Desactivar"
                                       onclick="abrirModalEstado(<?php echo $cliente['id']; ?>, '<?php echo htmlspecialchars($cliente['nombre'] . ' ' . $cliente['apellido'], ENT_QUOTES); ?>', 'Inactivo'); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                            <path d="M18 6 6 18"/>
                                            <path d="M6 6l12 12"/>
                                        </svg>
                                    </a>
                                <?php else: ?>
                                    <a href="#" class="btn-circulo btn-reactivar" title="Reactivar"
                                       onclick="abrirModalEstado(<?php echo $cliente['id']; ?>, '<?php echo htmlspecialchars($cliente['nombre'] . ' ' . $cliente['apellido'], ENT_QUOTES); ?>', 'Activo'); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M20 6 9 17l-5-5"/>
                                        </svg>
                                    </a>
                                <?php endif; ?>
                                <a href="listar.php?ver=<?php echo $cliente['id']; ?>" class="btn-circulo btn-info" title="Ver detalle">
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

                <!-- PAGINACIÓN -->
                <div class="paginacion">
                    <span class="paginacion-info">
                        Página <?php echo $pagina_actual; ?> de <?php echo $total_paginas; ?>
                        (<?php echo $total_clientes; ?> clientes en total)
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

            <!-- MODAL: NUEVO / EDITAR CLIENTE -->
            <div class="modal-overlay" id="modalCliente">
                <div class="modal-caja modal-caja-ancha">
                    <div class="modal-header">
                        <h2 id="tituloModalCliente"><?php echo $cliente_editar ? 'Editar Cliente' : 'Nuevo Cliente'; ?></h2>
                        <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                    </div>

                    <form id="formCliente"
                          action="<?php echo $cliente_editar ? '../../procesos/actualizar_cliente.php' : '../../procesos/guardar_cliente.php'; ?>"
                          method="POST" enctype="multipart/form-data" class="form-modal">

                        <?php if ($cliente_editar): ?>
                            <input type="hidden" name="id" id="inputClienteId" value="<?php echo $cliente_editar['id']; ?>">
                            <input type="hidden" name="foto_actual" id="inputFotoActual" value="<?php echo htmlspecialchars($cliente_editar['foto'] ?? ''); ?>">
                        <?php endif; ?>

                        <div class="campo campo-foto" id="contenedorCampoFoto">
                            <label>Foto del cliente</label>
                            <?php if ($cliente_editar && !empty($cliente_editar['foto'])): ?>
                                <img src="../../recursos/imagenes/clientes/<?php echo htmlspecialchars($cliente_editar['foto']); ?>"
                                     alt="Foto actual" class="preview-foto-actual">
                                <small class="ayuda-foto">Deja vacío para conservar la foto actual.</small>
                            <?php endif; ?>
                            <input type="file" name="foto" id="campoFoto" accept="image/png, image/jpeg, image/jpg, image/webp">
                        </div>

                        <div class="fila-triple">
                            <div class="campo">
                                <label>Cédula</label>
                                <input type="text" name="cedula" id="campoCedula" placeholder="000-0000000-0"
                                       inputmode="numeric" maxlength="13"
                                       value="<?php echo $cliente_editar ? htmlspecialchars($cliente_editar['cedula']) : ''; ?>" required>
                            </div>
                            <div class="campo">
                                <label>Nombre</label>
                                <input type="text" name="nombre" id="campoNombre"
                                       value="<?php echo $cliente_editar ? htmlspecialchars($cliente_editar['nombre']) : ''; ?>" required>
                            </div>
                            <div class="campo">
                                <label>Apellido</label>
                                <input type="text" name="apellido" id="campoApellido"
                                       value="<?php echo $cliente_editar ? htmlspecialchars($cliente_editar['apellido']) : ''; ?>" required>
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="campo">
                                <label>Sexo</label>
                                <select name="sexo" id="campoSexo" required>
                                    <option value="">Seleccione...</option>
                                    <option value="Masculino" <?php echo ($cliente_editar && $cliente_editar['sexo'] === 'Masculino') ? 'selected' : ''; ?>>Masculino</option>
                                    <option value="Femenino" <?php echo ($cliente_editar && $cliente_editar['sexo'] === 'Femenino') ? 'selected' : ''; ?>>Femenino</option>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Celular</label>
                                <input type="text" name="celular" id="campoCelular" placeholder="809-000-0000"
                                       inputmode="numeric" maxlength="12"
                                       value="<?php echo $cliente_editar ? htmlspecialchars($cliente_editar['celular']) : ''; ?>" required>
                            </div>
                            <div class="campo">
                                <label>Correo</label>
                                <input type="email" name="correo" id="campoCorreo"
                                       value="<?php echo $cliente_editar ? htmlspecialchars($cliente_editar['correo']) : ''; ?>">
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="campo">
                                <label>Fecha de nacimiento</label>
                                <input type="date" name="nacimiento" id="campoNacimiento"
                                       value="<?php echo $cliente_editar ? htmlspecialchars($cliente_editar['nacimiento']) : ''; ?>" required>
                            </div>
                            <div class="campo">
                                <label>Estado</label>
                                <select name="estado" id="campoEstado" required>
                                    <option value="Activo" <?php echo ($cliente_editar && $cliente_editar['estado'] === 'Activo') ? 'selected' : ''; ?>>Activo</option>
                                    <option value="Inactivo" <?php echo ($cliente_editar && $cliente_editar['estado'] === 'Inactivo') ? 'selected' : ''; ?>>Inactivo</option>
                                </select>
                            </div>
                            <div class="campo campo-relleno" aria-hidden="true"></div>
                        </div>

                        <div class="campo" id="contenedorTelefonos" style="margin-bottom:18px;">
                            <label>Teléfonos adicionales (opcional)</label>
                            <div id="listaTelefonos">
                                <?php foreach ($telefonos_editar as $tel): ?>
                                    <div class="fila-triple fila-telefono" style="margin-bottom:14px;">
                                        <div class="campo">
                                            <input type="text" name="telefonos[]" placeholder="809-000-0000"
                                                   inputmode="numeric" maxlength="12" value="<?php echo htmlspecialchars($tel['numero']); ?>">
                                        </div>
                                        <div class="campo">
                                            <select name="tipos_telefono[]">
                                                <?php foreach (['Celular', 'Casa', 'Trabajo', 'Otro'] as $opcion_tipo): ?>
                                                    <option value="<?php echo $opcion_tipo; ?>" <?php echo ($tel['tipo'] === $opcion_tipo) ? 'selected' : ''; ?>><?php echo $opcion_tipo; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="campo">
                                            <button type="button" class="btn-cancelar" style="width:auto;" onclick="this.closest('.fila-telefono').remove()">Quitar</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="btn-cancelar" style="width:auto;margin-top:6px;" onclick="agregarTelefono('', 'Celular')">+ Agregar teléfono</button>
                        </div>

                        <div class="modal-acciones">
                            <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                            <button type="submit" class="btn-guardar">
                                <span id="textoBotonGuardar"><?php echo $cliente_editar ? 'Actualizar cliente' : 'Guardar cliente'; ?></span>
                            </button>
                        </div>

                    </form>
                </div>
            </div>

            <!-- El modal de confirmar desactivar/reactivar ya no va aquí escrito a mano:
                 se crea completo desde JavaScript con abrirModalEstado() -->

            <!-- MODAL: VER DETALLE (SOLO LECTURA) -->
            <div class="modal-overlay" id="modalInfo">
                <div class="modal-caja modal-caja-ancha">
                    <div class="modal-header">
                        <h2>Detalle del Cliente</h2>
                        <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                    </div>

                    <?php if ($cliente_ver): ?>
                    <div class="detalle-cliente">

                        <div class="foto-detalle-contenedor">
                            <?php if (!empty($cliente_ver['foto'])): ?>
                                <img src="../../recursos/imagenes/clientes/<?php echo htmlspecialchars($cliente_ver['foto']); ?>"
                                     alt="Foto del cliente" class="foto-detalle">
                            <?php else: ?>
                                <div class="foto-detalle foto-detalle-vacia">Sin foto</div>
                            <?php endif; ?>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Cédula</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($cliente_ver['cedula']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Nombre</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($cliente_ver['nombre']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Apellido</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($cliente_ver['apellido']); ?></span>
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Sexo</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($cliente_ver['sexo']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Estado</span>
                                <span class="detalle-valor">
                                    <?php if ($cliente_ver['estado'] === 'Activo'): ?>
                                        <span class="badge badge-activo">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-inactivo">Inactivo</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Celular</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($cliente_ver['celular']); ?></span>
                            </div>
                            <?php if ($telefonos_ver): ?>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Otros teléfonos</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars(implode(', ', array_map(function ($t) { return $t['numero'] . ' (' . $t['tipo'] . ')'; }, $telefonos_ver))); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Correo</span>
                                <span class="detalle-valor"><?php echo $cliente_ver['correo'] ? htmlspecialchars($cliente_ver['correo']) : '—'; ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Fecha de nacimiento</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($cliente_ver['nacimiento']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Cliente desde</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($cliente_ver['fecha_registro']); ?></span>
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

    <!-- El modal de alerta (éxito/error) ya no va aquí escrito a mano:
         se crea completo desde JavaScript con mostrarAlerta() -->

    <script src="../../recursos/scripts/dashboard.js"></script>
    <script>
        // ===== Validación: solo números (y guión) en Cédula y Celular =====
        function permitirSoloNumeros(input) {
            input.addEventListener('input', function () {
                // Quita cualquier caracter que NO sea número o guión
                this.value = this.value.replace(/[^0-9-]/g, '');
            });

            // También bloqueamos el pegado de texto con letras
            input.addEventListener('paste', function (e) {
                const textoPegado = (e.clipboardData || window.clipboardData).getData('text');
                if (/[^0-9-]/.test(textoPegado)) {
                    e.preventDefault();
                }
            });
        }

        // ===== Teléfonos adicionales: filas dinámicas (número + tipo) =====
        function agregarTelefono(valor, tipo) {
            const fila = document.createElement('div');
            fila.className = 'fila-triple fila-telefono';
            fila.style.marginBottom = '14px';

            const celdaInput = document.createElement('div');
            celdaInput.className = 'campo';
            const input = document.createElement('input');
            input.type = 'text';
            input.name = 'telefonos[]';
            input.placeholder = '809-000-0000';
            input.inputMode = 'numeric';
            input.maxLength = 12;
            input.value = valor || '';
            permitirSoloNumeros(input);
            celdaInput.appendChild(input);

            const celdaTipo = document.createElement('div');
            celdaTipo.className = 'campo';
            const select = document.createElement('select');
            select.name = 'tipos_telefono[]';
            ['Celular', 'Casa', 'Trabajo', 'Otro'].forEach(function (t) {
                const op = document.createElement('option');
                op.value = t;
                op.textContent = t;
                if (t === (tipo || 'Celular')) op.selected = true;
                select.appendChild(op);
            });
            celdaTipo.appendChild(select);

            const celdaBoton = document.createElement('div');
            celdaBoton.className = 'campo';
            const quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.className = 'btn-cancelar';
            quitar.style.width = 'auto';
            quitar.textContent = 'Quitar';
            quitar.addEventListener('click', function () { fila.remove(); });
            celdaBoton.appendChild(quitar);

            fila.appendChild(celdaInput);
            fila.appendChild(celdaTipo);
            fila.appendChild(celdaBoton);
            document.getElementById('listaTelefonos').appendChild(fila);
            if (!valor) input.focus();
        }

        // ===== Validación: solo letras (y espacios) en Nombre y Apellido =====
        function permitirSoloLetras(input) {
            // Acepta letras normales, acentuadas, ñ y espacios. Bloquea números y símbolos.
            const regex = /[^a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]/g;

            input.addEventListener('input', function () {
                this.value = this.value.replace(regex, '');
            });

            input.addEventListener('paste', function (e) {
                const textoPegado = (e.clipboardData || window.clipboardData).getData('text');
                if (/[0-9]/.test(textoPegado)) {
                    e.preventDefault();
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            const campoCedula = document.getElementById('campoCedula');
            const campoCelular = document.getElementById('campoCelular');
            const campoNombre = document.getElementById('campoNombre');
            const campoApellido = document.getElementById('campoApellido');
            const campoCorreo = document.getElementById('campoCorreo');
            const formCliente = document.getElementById('formCliente');

            if (campoCedula) permitirSoloNumeros(campoCedula);
            if (campoCelular) permitirSoloNumeros(campoCelular);
            document.querySelectorAll('#listaTelefonos input').forEach(permitirSoloNumeros);
            if (campoNombre) permitirSoloLetras(campoNombre);
            if (campoApellido) permitirSoloLetras(campoApellido);

            // ===== Validación del formato de correo (opcional, pero si lo llenan debe ser válido) =====
            const patronCorreo = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (formCliente && campoCorreo) {
                formCliente.addEventListener('submit', function (e) {
                    const valor = campoCorreo.value.trim();

                    // Vacío está permitido (es opcional)
                    if (valor === '') {
                        campoCorreo.classList.remove('campo-error');
                        return;
                    }

                    if (!patronCorreo.test(valor)) {
                        e.preventDefault();
                        campoCorreo.classList.add('campo-error');
                        campoCorreo.focus();
                        mostrarAlerta('El correo no tiene un formato válido. Ejemplo: nombre@correo.com', 'error');
                    } else {
                        campoCorreo.classList.remove('campo-error');
                    }
                });

                // Quitar el resaltado de error apenas empieza a corregirlo
                campoCorreo.addEventListener('input', function () {
                    campoCorreo.classList.remove('campo-error');
                });
            }
        });

        function prepararModalNuevo() {
            // Título y botón vuelven a decir "Nuevo"/"Guardar"
            document.getElementById('tituloModalCliente').textContent = 'Nuevo Cliente';
            document.getElementById('textoBotonGuardar').textContent = 'Guardar cliente';

            // El formulario vuelve a apuntar a guardar_cliente.php (no actualizar)
            const form = document.getElementById('formCliente');
            form.action = '../../procesos/guardar_cliente.php';

            // Limpiar todos los campos de texto, fecha, email y archivo
            ['campoCedula', 'campoNombre', 'campoApellido', 'campoCelular', 'campoCorreo', 'campoNacimiento', 'campoFoto']
                .forEach(function (id) {
                    const campo = document.getElementById(id);
                    if (campo) {
                        campo.value = '';
                        campo.classList.remove('campo-error');
                    }
                });

            // Quitar teléfonos adicionales de una edición anterior
            const listaTel = document.getElementById('listaTelefonos');
            if (listaTel) listaTel.innerHTML = '';

            // Regresar los <select> a su primera opción
            const selectSexo = document.getElementById('campoSexo');
            if (selectSexo) selectSexo.selectedIndex = 0;

            const selectEstado = document.getElementById('campoEstado');
            if (selectEstado) selectEstado.selectedIndex = 0;

            // Quitar el id oculto y la foto_actual (si venían de un cliente editado antes)
            const inputId = document.getElementById('inputClienteId');
            if (inputId) inputId.remove();

            const inputFotoActual = document.getElementById('inputFotoActual');
            if (inputFotoActual) inputFotoActual.remove();

            // Quitar la vista previa de la foto anterior y su texto de ayuda
            const preview = document.querySelector('#contenedorCampoFoto .preview-foto-actual');
            if (preview) preview.remove();

            const ayuda = document.querySelector('#contenedorCampoFoto .ayuda-foto');
            if (ayuda) ayuda.remove();
        }

        function abrirModal() {
            document.getElementById('modalCliente').classList.add('activo');
        }

        function cerrarModal() {
            document.getElementById('modalCliente').classList.remove('activo');

            // Quitar el ?editar=ID de la URL para que un refresh no reabra el modal
            const url = new URL(window.location);
            if (url.searchParams.has('editar')) {
                url.searchParams.delete('editar');
                window.history.replaceState({}, '', url);
            }
        }

        function abrirModalEstado(id, nombre, nuevoEstado) {

            // Por si ya hay uno en pantalla, lo quitamos primero
            const existente = document.getElementById('modalEstado');
            if (existente) {
                existente.remove();
            }

            const esDesactivar = (nuevoEstado === 'Inactivo');

            const titulo = esDesactivar ? 'Desactivar cliente' : 'Reactivar cliente';
            const texto = esDesactivar
                ? `¿Seguro que deseas desactivar a <strong>${nombre}</strong>? El cliente no se eliminará, solo quedará marcado como <strong>Inactivo</strong>.`
                : `¿Deseas reactivar a <strong>${nombre}</strong>? Volverá a aparecer como <strong>Activo</strong>.`;
            const textoBoton = esDesactivar ? 'Sí, desactivar' : 'Sí, reactivar';
            const claseBoton = esDesactivar ? 'btn-desactivar' : 'btn-reactivar-confirmar';
            const colorIcono = esDesactivar ? '#d9435e' : '#28a745';

            // Icono de advertencia: círculo con una X (o un check si es reactivar)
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

            // Creamos el modal completo desde cero
            const overlay = document.createElement('div');
            overlay.className = 'modal-overlay';
            overlay.id = 'modalEstado';

            overlay.innerHTML = `
                <div class="modal-caja modal-alerta-caja">
                    <div class="alerta-icono-contenedor">
                        ${iconoSvg}
                    </div>
                    <h2 class="alerta-titulo">${titulo}</h2>
                    <p class="alerta-mensaje">${texto}</p>
                    <div class="modal-acciones modal-acciones-centradas">
                        <button type="button" class="btn-cancelar" id="btnCancelarEstado">Cancelar</button>
                        <button type="button" class="${claseBoton}" id="btnConfirmarEstado">${textoBoton}</button>
                    </div>
                </div>
            `;

            document.body.appendChild(overlay);

            // Cancelar cierra el modal
            overlay.querySelector('#btnCancelarEstado').addEventListener('click', cerrarModalEstado);

            // Confirmar envía el cambio de estado de verdad (creamos un form al vuelo y lo enviamos)
            overlay.querySelector('#btnConfirmarEstado').addEventListener('click', function () {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '../../procesos/cambiar_estado_cliente.php';

                const inputId = document.createElement('input');
                inputId.type = 'hidden';
                inputId.name = 'id';
                inputId.value = id;

                const inputEstado = document.createElement('input');
                inputEstado.type = 'hidden';
                inputEstado.name = 'nuevo_estado';
                inputEstado.value = nuevoEstado;

                form.appendChild(inputId);
                form.appendChild(inputEstado);
                document.body.appendChild(form);
                form.submit();
            });

            // Cerrar si se hace clic fuera de la caja
            overlay.addEventListener('click', function (e) {
                if (e.target === overlay) {
                    cerrarModalEstado();
                }
            });

            requestAnimationFrame(() => overlay.classList.add('activo'));
        }

        function cerrarModalEstado() {
            const overlay = document.getElementById('modalEstado');
            if (overlay) {
                overlay.remove();
            }
        }

        function abrirModalInfo() {
            document.getElementById('modalInfo').classList.add('activo');
        }

        function cerrarModalInfo() {
            document.getElementById('modalInfo').classList.remove('activo');

            // Quitar el ?ver=ID de la URL para que un refresh no reabra el modal
            const url = new URL(window.location);
            if (url.searchParams.has('ver')) {
                url.searchParams.delete('ver');
                window.history.replaceState({}, '', url);
            }
        }

        // Cerrar el modal de info si se hace clic fuera de la caja
        document.getElementById('modalInfo').addEventListener('click', function (e) {
            if (e.target === this) {
                cerrarModalInfo();
            }
        });

        // Cerrar si se hace clic fuera de la caja blanca (en el fondo oscuro)
        document.getElementById('modalCliente').addEventListener('click', function (e) {
            if (e.target === this) {
                cerrarModal();
            }
        });

        // Cerrar con la tecla ESC
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                cerrarModal();
                cerrarModalEstado();
                cerrarModalInfo();
                cerrarModalAlerta();
            }
        });

        <?php if ($cliente_editar): ?>
        // Abrir el modal automáticamente porque venimos de "Editar"
        abrirModal();
        <?php endif; ?>

        <?php if ($cliente_ver): ?>
        // Abrir el modal de detalle automáticamente porque venimos de "Ver"
        abrirModalInfo();
        <?php endif; ?>

        // ===== MODAL DE ALERTA (éxito / error), 100% generado con JavaScript =====
        function mostrarAlerta(mensaje, tipo) {

            // Por si ya hay una alerta en pantalla, la quitamos primero
            const existente = document.getElementById('modalAlerta');
            if (existente) {
                existente.remove();
            }

            const esExito = (tipo === 'exito');

            const titulo   = esExito ? '¡Listo!' : 'Ups, algo salió mal';
            const colorSvg = esExito ? '#28a745' : '#d9435e';
            const claseBtn = esExito ? 'btn-continuar-exito' : 'btn-continuar-error';

            // El ícono SVG cambia según sea éxito (check) o error (x)
            const iconoSvg = esExito
                ? `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
                       <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${colorSvg}"/>
                       <path class="alerta-check" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"
                             stroke="${colorSvg}" d="M18 34l10 10 20-20"/>
                   </svg>`
                : `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
                       <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${colorSvg}"/>
                       <path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round"
                             stroke="${colorSvg}" d="M22 22l22 22"/>
                       <path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round"
                             stroke="${colorSvg}" d="M44 22l-22 22"/>
                   </svg>`;

            // Creamos el overlay completo desde cero
            const overlay = document.createElement('div');
            overlay.className = 'modal-overlay';
            overlay.id = 'modalAlerta';

            overlay.innerHTML = `
                <div class="modal-caja modal-alerta-caja">
                    <div class="alerta-icono-contenedor">
                        ${iconoSvg}
                    </div>
                    <h2 class="alerta-titulo">${titulo}</h2>
                    <p class="alerta-mensaje">${mensaje}</p>
                    <button type="button" class="btn-continuar-alerta ${claseBtn}">Continuar</button>
                </div>
            `;

            // Lo agregamos al final del <body>
            document.body.appendChild(overlay);

            // Cerrar al hacer clic en "Continuar"
            overlay.querySelector('.btn-continuar-alerta').addEventListener('click', cerrarModalAlerta);

            // Cerrar al hacer clic fuera de la caja blanca
            overlay.addEventListener('click', function (e) {
                if (e.target === overlay) {
                    cerrarModalAlerta();
                }
            });

            // Mostrar (activa la clase que dispara la animación vía CSS)
            requestAnimationFrame(() => overlay.classList.add('activo'));
        }

        function cerrarModalAlerta() {
            const overlay = document.getElementById('modalAlerta');
            if (overlay) {
                overlay.remove();
            }
        }

        <?php if ($toast_mensaje): ?>
        mostrarAlerta(<?php echo json_encode($toast_mensaje); ?>, <?php echo json_encode($toast_tipo); ?>);

        // Limpiar ?exito= o ?error= de la URL para que un refresh no repita la alerta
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