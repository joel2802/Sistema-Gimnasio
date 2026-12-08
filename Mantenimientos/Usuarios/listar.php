<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
require_once '../../config/rol.php';
/** @var mysqli $conexion */

// Mantenimiento de Usuarios: SOLO el Administrador. Un Recepcionista que
// escriba la dirección a mano vuelve al panel.
if (!es_admin($conexion)) {
    header("Location: ../../Menu/menu.php?error=sin_permiso");
    exit();
}

// ============================================
// PAGINACIÓN
// ============================================
$usuarios_por_pagina = 7;

$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) {
    $pagina_actual = 1;
}

$total_usuarios = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM usuarios"))['total'];
$total_paginas = (int) ceil($total_usuarios / $usuarios_por_pagina);
if ($total_paginas < 1) {
    $total_paginas = 1;
}

if ($pagina_actual > $total_paginas) {
    $pagina_actual = $total_paginas;
}

$offset = ($pagina_actual - 1) * $usuarios_por_pagina;

$sql = "SELECT * FROM usuarios ORDER BY id_usuario DESC LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "ii", $usuarios_por_pagina, $offset);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$usuarios = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $usuarios[] = $fila;
}

// ¿Estamos editando un usuario? (viene ?editar=ID en la URL)
$usuario_editar = null;
if (isset($_GET['editar'])) {
    $id_editar = (int) $_GET['editar'];

    $sql_editar = "SELECT * FROM usuarios WHERE id_usuario = ?";
    $stmt_editar = mysqli_prepare($conexion, $sql_editar);
    mysqli_stmt_bind_param($stmt_editar, "i", $id_editar);
    mysqli_stmt_execute($stmt_editar);
    $usuario_editar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_editar));
}

// ¿Estamos viendo el detalle de un usuario? (viene ?ver=ID en la URL) - SOLO LECTURA
$usuario_ver = null;
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];

    $sql_ver = "SELECT * FROM usuarios WHERE id_usuario = ?";
    $stmt_ver = mysqli_prepare($conexion, $sql_ver);
    mysqli_stmt_bind_param($stmt_ver, "i", $id_ver);
    mysqli_stmt_execute($stmt_ver);
    $usuario_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ver));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Usuarios - Mi Gimnasio</title>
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
                        <li><a href="../Usuarios/listar.php" class="activo"><i data-lucide="circle-user"></i> Usuarios</a></li>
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
                <h1>Mantenimiento de Usuarios</h1>
                <div class="usuario-info">
                    <?php echo htmlspecialchars(etiqueta_usuario($conexion)); ?>: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
                </div>
            </div>

            <div class="tabla-clientes">

                <?php
                $toast_mensaje = null;
                $toast_tipo = null;

                if (isset($_GET['exito'])) {
                    $toast_tipo = 'exito';
                    switch ($_GET['exito']) {
                        case 'guardado':
                            $toast_mensaje = 'Usuario guardado correctamente';
                            break;
                        case 'actualizado':
                            $toast_mensaje = 'Usuario actualizado correctamente';
                            break;
                        case 'desactivado':
                            $toast_mensaje = 'Usuario desactivado correctamente';
                            break;
                        case 'reactivado':
                            $toast_mensaje = 'Usuario reactivado correctamente';
                            break;
                        default:
                            $toast_mensaje = 'Usuario guardado correctamente';
                    }
                } elseif (isset($_GET['error'])) {
                    $toast_tipo = 'error';
                    switch ($_GET['error']) {
                        case 'guardar':
                            $toast_mensaje = 'No se pudo guardar. Verifica que el usuario o correo no estén ya registrados';
                            break;
                        case 'campos_vacios':
                            $toast_mensaje = 'Todos los campos obligatorios deben estar completos';
                            break;
                        case 'nombre_invalido':
                            $toast_mensaje = 'El nombre solo debe contener letras';
                            break;
                        case 'apellido_invalido':
                            $toast_mensaje = 'El apellido solo debe contener letras';
                            break;
                        case 'usuario_invalido':
                            $toast_mensaje = 'El nombre de usuario solo debe contener letras, números o guión bajo';
                            break;
                        case 'correo_invalido':
                            $toast_mensaje = 'El correo no tiene un formato válido';
                            break;
                        case 'password_corta':
                            $toast_mensaje = 'La contraseña debe tener al menos 6 caracteres';
                            break;
                        case 'password_requerida':
                            $toast_mensaje = 'Debes asignar una contraseña para el usuario nuevo';
                            break;
                        case 'rol_invalido':
                            $toast_mensaje = 'El rol seleccionado no es válido';
                            break;
                        case 'estado_invalido':
                            $toast_mensaje = 'El estado enviado no es válido';
                            break;
                        case 'id_invalido':
                            $toast_mensaje = 'Usuario no válido';
                            break;
                        case 'accion_invalida':
                            $toast_mensaje = 'Acción no reconocida';
                            break;
                        case 'preparar':
                            $toast_mensaje = 'Error interno al preparar la consulta';
                            break;
                        default:
                            $toast_mensaje = 'Ocurrió un error al procesar la solicitud';
                    }
                }
                ?>

                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Usuarios del sistema</h2>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="prepararModalNuevo(); abrirModal();">
                        + Nuevo usuario
                    </button>
                </div>

                <table class="tabla-estilizada">
                    <thead>
                        <tr>
                            <th>Nombre <span class="icono-orden">⇅</span></th>
                            <th>Usuario <span class="icono-orden">⇅</span></th>
                            <th>Correo <span class="icono-orden">⇅</span></th>
                            <th>Rol <span class="icono-orden">⇅</span></th>
                            <th>Estado <span class="icono-orden">⇅</span></th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $u): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($u['nombre'] . ' ' . $u['apellido']); ?></td>
                            <td><?php echo htmlspecialchars($u['usuario']); ?></td>
                            <td><?php echo $u['correo'] ? htmlspecialchars($u['correo']) : '—'; ?></td>
                            <td><span class="badge badge-activo"><?php echo htmlspecialchars(ucfirst(strtolower($u['rol']))); ?></span></td>
                            <td>
                                <?php if ((int) $u['estado'] === 1): ?>
                                    <span class="badge badge-activo">Activo</span>
                                <?php else: ?>
                                    <span class="badge badge-inactivo">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="listar.php?editar=<?php echo $u['id_usuario']; ?>" class="btn-circulo btn-editar" title="Editar">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 20h9"/>
                                        <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                    </svg>
                                </a>
                                <?php if ((int) $u['estado'] === 1): ?>
                                    <a href="#" class="btn-circulo btn-eliminar" title="Desactivar"
                                       onclick="abrirModalEstado(<?php echo $u['id_usuario']; ?>, '<?php echo htmlspecialchars($u['nombre'] . ' ' . $u['apellido'], ENT_QUOTES); ?>', 0); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                            <path d="M18 6 6 18"/>
                                            <path d="M6 6l12 12"/>
                                        </svg>
                                    </a>
                                <?php else: ?>
                                    <a href="#" class="btn-circulo btn-reactivar" title="Reactivar"
                                       onclick="abrirModalEstado(<?php echo $u['id_usuario']; ?>, '<?php echo htmlspecialchars($u['nombre'] . ' ' . $u['apellido'], ENT_QUOTES); ?>', 1); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M20 6 9 17l-5-5"/>
                                        </svg>
                                    </a>
                                <?php endif; ?>
                                <a href="listar.php?ver=<?php echo $u['id_usuario']; ?>" class="btn-circulo btn-info" title="Ver detalle">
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
                        (<?php echo $total_usuarios; ?> usuarios en total)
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

            <!-- MODAL: NUEVO / EDITAR USUARIO -->
            <div class="modal-overlay" id="modalUsuario">
                <div class="modal-caja">
                    <div class="modal-header">
                        <h2 id="tituloModalUsuario"><?php echo $usuario_editar ? 'Editar Usuario' : 'Nuevo Usuario'; ?></h2>
                        <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                    </div>

                    <form id="formUsuario" action="../../procesos/procesar_usuario.php"
                          method="POST" class="form-modal">

                        <input type="hidden" name="accion" id="inputAccion" value="<?php echo $usuario_editar ? 'actualizar' : 'guardar'; ?>">

                        <?php if ($usuario_editar): ?>
                            <input type="hidden" name="id" id="inputUsuarioId" value="<?php echo $usuario_editar['id_usuario']; ?>">
                        <?php endif; ?>

                        <div class="fila-doble">
                            <div class="campo">
                                <label>Nombre</label>
                                <input type="text" name="nombre" id="campoNombre"
                                       value="<?php echo $usuario_editar ? htmlspecialchars($usuario_editar['nombre']) : ''; ?>" required>
                            </div>
                            <div class="campo">
                                <label>Apellido</label>
                                <input type="text" name="apellido" id="campoApellido"
                                       value="<?php echo $usuario_editar ? htmlspecialchars($usuario_editar['apellido']) : ''; ?>" required>
                            </div>
                        </div>

                        <div class="campo">
                            <label>Correo</label>
                            <input type="email" name="correo" id="campoCorreo"
                                   value="<?php echo $usuario_editar ? htmlspecialchars($usuario_editar['correo'] ?? '') : ''; ?>">
                        </div>

                        <div class="fila-doble">
                            <div class="campo">
                                <label>Usuario</label>
                                <input type="text" name="usuario" id="campoUsuario"
                                       value="<?php echo $usuario_editar ? htmlspecialchars($usuario_editar['usuario']) : ''; ?>" required>
                            </div>
                            <div class="campo">
                                <label>Contraseña<?php echo $usuario_editar ? ' (dejar vacío para no cambiarla)' : ''; ?></label>
                                <input type="password" name="password" id="campoPassword" autocomplete="new-password">
                            </div>
                        </div>

                        <div class="fila-doble">
                            <div class="campo">
                                <label>Rol</label>
                                <select name="rol" id="campoRol" required>
                                    <option value="">Seleccione...</option>
                                    <option value="Administrador" <?php echo ($usuario_editar && $usuario_editar['rol'] === 'Administrador') ? 'selected' : ''; ?>>Administrador</option>
                                    <option value="Recepcionista" <?php echo ($usuario_editar && $usuario_editar['rol'] === 'Recepcionista') ? 'selected' : ''; ?>>Recepcionista</option>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Estado</label>
                                <select name="estado" id="campoEstado" required>
                                    <option value="Activo" <?php echo (!$usuario_editar || (int) $usuario_editar['estado'] === 1) ? 'selected' : ''; ?>>Activo</option>
                                    <option value="Inactivo" <?php echo ($usuario_editar && (int) $usuario_editar['estado'] === 0) ? 'selected' : ''; ?>>Inactivo</option>
                                </select>
                            </div>
                        </div>

                        <div class="modal-acciones">
                            <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                            <button type="submit" class="btn-guardar">
                                <span id="textoBotonGuardar"><?php echo $usuario_editar ? 'Actualizar usuario' : 'Guardar usuario'; ?></span>
                            </button>
                        </div>

                    </form>
                </div>
            </div>

            <!-- El modal de confirmar desactivar/reactivar ya no va aquí escrito a mano:
                 se crea completo desde JavaScript con abrirModalEstado() -->

            <!-- MODAL: VER DETALLE (SOLO LECTURA) -->
            <div class="modal-overlay" id="modalInfo">
                <div class="modal-caja">
                    <div class="modal-header">
                        <h2>Detalle del Usuario</h2>
                        <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                    </div>

                    <?php if ($usuario_ver): ?>
                    <div class="detalle-cliente">

                        <div class="detalle-fila">
                            <span class="detalle-etiqueta">Nombre completo</span>
                            <span class="detalle-valor"><?php echo htmlspecialchars($usuario_ver['nombre'] . ' ' . $usuario_ver['apellido']); ?></span>
                        </div>

                        <div class="fila-doble">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Usuario</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($usuario_ver['usuario']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Correo</span>
                                <span class="detalle-valor"><?php echo $usuario_ver['correo'] ? htmlspecialchars($usuario_ver['correo']) : '—'; ?></span>
                            </div>
                        </div>

                        <div class="fila-doble">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Rol</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($usuario_ver['rol']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Estado</span>
                                <span class="detalle-valor">
                                    <?php if ((int) $usuario_ver['estado'] === 1): ?>
                                        <span class="badge badge-activo">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-inactivo">Inactivo</span>
                                    <?php endif; ?>
                                </span>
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
        function permitirSoloLetras(input) {
            const regex = /[^a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]/g;
            input.addEventListener('input', function () {
                this.value = this.value.replace(regex, '');
            });
        }

        function permitirUsuarioValido(input) {
            const regex = /[^a-zA-Z0-9_]/g;
            input.addEventListener('input', function () {
                this.value = this.value.replace(regex, '');
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            const campoNombre = document.getElementById('campoNombre');
            const campoApellido = document.getElementById('campoApellido');
            const campoUsuario = document.getElementById('campoUsuario');
            const campoPassword = document.getElementById('campoPassword');
            const formUsuario = document.getElementById('formUsuario');

            if (campoNombre) permitirSoloLetras(campoNombre);
            if (campoApellido) permitirSoloLetras(campoApellido);
            if (campoUsuario) permitirUsuarioValido(campoUsuario);

            if (formUsuario) {
                formUsuario.addEventListener('submit', function (e) {
                    const passVal = campoPassword.value;
                    // Se lee en el momento del envío: el modal puede pasar de editar a nuevo sin recargar
                    const esEdicion = document.getElementById('inputAccion').value === 'actualizar';

                    if (!esEdicion && passVal.trim() === '') {
                        e.preventDefault();
                        mostrarAlerta('Debes asignar una contraseña para el usuario nuevo', 'error');
                        return;
                    }

                    if (passVal.trim() !== '' && passVal.length < 6) {
                        e.preventDefault();
                        mostrarAlerta('La contraseña debe tener al menos 6 caracteres', 'error');
                    }
                });
            }
        });

        function prepararModalNuevo() {
            document.getElementById('tituloModalUsuario').textContent = 'Nuevo Usuario';
            document.getElementById('textoBotonGuardar').textContent = 'Guardar usuario';

            document.getElementById('inputAccion').value = 'guardar';

            ['campoNombre', 'campoApellido', 'campoCorreo', 'campoUsuario', 'campoPassword']
                .forEach(function (id) {
                    const campo = document.getElementById(id);
                    if (campo) campo.value = '';
                });

            const selectRol = document.getElementById('campoRol');
            if (selectRol) selectRol.selectedIndex = 0;

            const selectEstado = document.getElementById('campoEstado');
            if (selectEstado) selectEstado.selectedIndex = 0;

            const inputId = document.getElementById('inputUsuarioId');
            if (inputId) inputId.remove();
        }

        function abrirModal() {
            document.getElementById('modalUsuario').classList.add('activo');
        }

        function cerrarModal() {
            document.getElementById('modalUsuario').classList.remove('activo');

            const url = new URL(window.location);
            if (url.searchParams.has('editar')) {
                url.searchParams.delete('editar');
                window.history.replaceState({}, '', url);
            }
        }

        function abrirModalEstado(id, nombre, nuevoEstado) {

            const existente = document.getElementById('modalEstado');
            if (existente) {
                existente.remove();
            }

            const esDesactivar = (nuevoEstado === 0);

            const titulo = esDesactivar ? 'Desactivar usuario' : 'Reactivar usuario';
            const texto = esDesactivar
                ? `¿Seguro que deseas desactivar a <strong>${nombre}</strong>? No podrá iniciar sesión mientras esté <strong>Inactivo</strong>.`
                : `¿Deseas reactivar a <strong>${nombre}</strong>? Podrá volver a iniciar sesión normalmente.`;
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

            overlay.querySelector('#btnCancelarEstado').addEventListener('click', cerrarModalEstado);

            overlay.querySelector('#btnConfirmarEstado').addEventListener('click', function () {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '../../procesos/procesar_usuario.php';

                const inputAccion = document.createElement('input');
                inputAccion.type = 'hidden';
                inputAccion.name = 'accion';
                inputAccion.value = 'cambiar_estado';

                const inputId = document.createElement('input');
                inputId.type = 'hidden';
                inputId.name = 'id';
                inputId.value = id;

                const inputEstado = document.createElement('input');
                inputEstado.type = 'hidden';
                inputEstado.name = 'nuevo_estado';
                inputEstado.value = nuevoEstado;

                form.appendChild(inputAccion);
                form.appendChild(inputId);
                form.appendChild(inputEstado);
                document.body.appendChild(form);
                form.submit();
            });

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

            const url = new URL(window.location);
            if (url.searchParams.has('ver')) {
                url.searchParams.delete('ver');
                window.history.replaceState({}, '', url);
            }
        }

        document.getElementById('modalInfo').addEventListener('click', function (e) {
            if (e.target === this) {
                cerrarModalInfo();
            }
        });

        document.getElementById('modalUsuario').addEventListener('click', function (e) {
            if (e.target === this) {
                cerrarModal();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                cerrarModal();
                cerrarModalEstado();
                cerrarModalInfo();
                cerrarModalAlerta();
            }
        });

        <?php if ($usuario_editar): ?>
        abrirModal();
        <?php endif; ?>

        <?php if ($usuario_ver): ?>
        abrirModalInfo();
        <?php endif; ?>

        function mostrarAlerta(mensaje, tipo) {

            const existente = document.getElementById('modalAlerta');
            if (existente) {
                existente.remove();
            }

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
                       <path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round"
                             stroke="${colorSvg}" d="M22 22l22 22"/>
                       <path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round"
                             stroke="${colorSvg}" d="M44 22l-22 22"/>
                   </svg>`;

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

            document.body.appendChild(overlay);

            overlay.querySelector('.btn-continuar-alerta').addEventListener('click', cerrarModalAlerta);

            overlay.addEventListener('click', function (e) {
                if (e.target === overlay) {
                    cerrarModalAlerta();
                }
            });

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