<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$totalClientes = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COUNT(*) AS total FROM clientes WHERE estado = 'Activo'")
)['total'];

$totalProductos = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COUNT(*) AS total FROM productos WHERE estado = 'Activo'")
)['total'];

$ventasHoy = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COALESCE(SUM(total), 0) AS total
                              FROM ventas
                              WHERE fecha = CURDATE() AND estado = 'Aceptado'")
)['total'];

$totalUsuarios = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COUNT(*) AS total FROM usuarios WHERE estado = 1")
)['total'];

$clientesRecientes = [];
$res_clientes = mysqli_query($conexion, "SELECT id, nombre, apellido, celular, correo
                                          FROM clientes
                                          ORDER BY id DESC
                                          LIMIT 5");
while ($fila = mysqli_fetch_assoc($res_clientes)) {
    $clientesRecientes[] = [
        'id'       => $fila['id'],
        'nombre'   => $fila['nombre'] . ' ' . $fila['apellido'],
        'telefono' => $fila['celular'],
        'correo'   => $fila['correo'],
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Menú Gimnasio</title>
    <link rel="stylesheet" href="../recursos/estilo/style.css">
    <link rel="stylesheet" href="../recursos/estilo/dashboard.css">
</head>
<body>

    <div class="layout">

        <!-- SIDEBAR -->
        <aside class="sidebar">
            <div class="logo">
                <img src="../recursos/imagenes/fondoP.jpeg" alt="Logo Gimnasio">
                <span>MI GIMNASIO</span>
            </div>
            <ul class="menu">
                <li><a href="menu.php" class="activo">📊 Panel administrativo</a></li>
                <li><a href="../Mantenimientos/Ventas/listar.php">🛒 Ventas</a></li>
                <li><a href="../Mantenimientos/Compras/listar.php">🛍️ Compras</a></li>
                <li><a href="../Mantenimientos/Cobros/listar.php">💳 Cobros</a></li>
                <li><a href="../Mantenimientos/Reservas/listar.php">&#128197; Reservas de Clases</a></li>



                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        🗂️ Mantenimientos
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../Mantenimientos/Clientes/listar.php">👥 Clientes</a></li>
                        <li><a href="../Mantenimientos/Entrenadores/listar.php">🏋️ Entrenadores</a></li>
                        <li><a href="../Mantenimientos/Planes/listar.php">📋 Planes</a></li>
                        <li><a href="../Mantenimientos/Servicios/listar.php">🛠️ Servicios</a></li>
                        <li><a href="../Mantenimientos/Usuarios/listar.php">👤 Usuarios</a></li>
                        <li><a href="../Mantenimientos/Productos/listar.php">📦 Productos</a></li>
                        <li><a href="../Mantenimientos/Categorias/listar.php">🏷️ Categorías</a></li>
                        <li><a href="../Mantenimientos/Proveedores/listar.php">🚚 Proveedores</a></li>
                        <li><a href="../Mantenimientos/Horarios/listar.php">&#128337; Horarios de Clases</a></li>
                        <li><a href="../Mantenimientos/Clases/listar.php">&#127941; Clases y Actividades</a></li>
                        
                    </ul>
                    
                </li>

                <!-- ✅ REPORTES -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        📈 Reportes
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../Mantenimientos/Reportes/balance_pendiente.php">💰 Balance Pendiente</a></li>
                        <li><a href="../Mantenimientos/Reportes/clientes.php">👥 Clientes</a></li>
                        <li><a href="../Mantenimientos/Reportes/membresias.php">🏷️ Membresías</a></li>
                        <li><a href="../Mantenimientos/Reportes/cobros_fecha.php">💳 Cobros por Fecha</a></li>
                        <li><a href="../Mantenimientos/Reportes/ventas_fecha.php">🛒 Ventas por Fecha</a></li>
                        <li><a href="../Mantenimientos/Reportes/compras_fecha.php">📦 Compras por Fecha</a></li>
                        <li><a href="../Mantenimientos/Reportes/cargos_pendientes.php">🔴 Cargos Pendientes</a></li>
                        <li><a href="../Mantenimientos/Reportes/cobros_mes.php">📊 Cobros por Mes</a></li>
                    </ul>
                </li>


                <!-- ✅ CONSULTAS -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        🔍 Consultas
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../consultas/ventas.php">🛒 Ventas</a></li>
                        <li><a href="../consultas/cobros.php">💳 Cobros</a></li>
                        <li><a href="../consultas/compras.php">📦 Compras</a></li>
                        <li><a href="../consultas/membresias.php">🏷️ Membresías</a></li>
                        <li><a href="../consultas/entrenadores.php">🏋️ Entrenadores</a></li>
                        <li><a href="../consultas/productos.php">📦 Productos</a></li>
                        <li><a href="../consultas/reservas.php">📅 Reservas</a></li>
                        <li><a href="../consultas/clases.php">🎯 Clases</a></li>
                        <li><a href="../consultas/proveedores.php">🚚 Proveedores</a></li>
                    </ul>
                </li>

                <li><a href="../login/login.php">🚪 Cerrar sesión</a></li>
            </ul>
        </aside>

        <!-- CONTENIDO -->
        <main class="contenido">

            <div class="topbar">
                <h1>Bienvenido al sistema del gimnasio</h1>
                <div class="usuario-info">
                    Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
                </div>
            </div>

            <!-- TARJETAS -->
            <div class="tarjetas">
                <div class="card">
                    <span>Clientes</span>
                    <h2><?php echo $totalClientes; ?></h2>
                </div>
                <div class="card">
                    <span>Productos</span>
                    <h2><?php echo $totalProductos; ?></h2>
                </div>
                <div class="card">
                    <span>Ventas de hoy</span>
                    <h2>RD$<?php echo number_format((float) $ventasHoy, 2); ?></h2>
                </div>
                <div class="card">
                    <span>Usuarios</span>
                    <h2><?php echo $totalUsuarios; ?></h2>
                </div>
            </div>

            <!-- TABLA CLIENTES RECIENTES -->
            <div class="tabla-clientes">
                <h2>Clientes recientes</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Teléfono</th>
                            <th>Correo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clientesRecientes as $cliente): ?>
                        <tr>
                            <td><?php echo $cliente['id']; ?></td>
                            <td><?php echo htmlspecialchars($cliente['nombre']); ?></td>
                            <td><?php echo htmlspecialchars($cliente['telefono'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($cliente['correo'] ?? ''); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($clientesRecientes)): ?>
                        <tr>
                            <td colspan="4" style="text-align:center; color:#999;">No hay clientes registrados</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </main>
    </div>

<!-- Modal Cerrar Sesión -->
<div id="modalCerrarSesion" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; justify-content:center; align-items:center;">
    <div style="background:#fff; border-radius:12px; padding:40px 30px; max-width:400px; width:90%; text-align:center; box-shadow:0 10px 30px rgba(0,0,0,0.2);">
        <div style="width:70px; height:70px; border-radius:50%; border:3px solid #2563eb; display:flex; align-items:center; justify-content:center; margin:0 auto 20px;">
            <span style="font-size:32px; color:#2563eb; font-weight:bold;">✕</span>
        </div>
        <h2 style="margin:0 0 10px; font-size:1.4rem; color:#1e293b;">Cerrar sesión</h2>
        <p style="color:#64748b; margin:0 0 30px;">¿Estás seguro de que deseas cerrar sesión del sistema?</p>
        <div style="display:flex; gap:12px; justify-content:center; align-items:center;">
            <a href="#" onclick="cerrarModal(); return false;" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#e2e8f0; color:#1e293b; font-size:0.95rem; font-weight:600; text-decoration:none; white-space:nowrap; display:inline-block;">Cancelar</a>
            <a href="../login/login.php" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#2563eb; color:#fff; font-size:0.95rem; font-weight:600; text-decoration:none; white-space:nowrap; display:inline-block;">Sí, cerrar sesión</a>
        </div>
    </div>
</div>

<script>
    document.querySelector('a[href="../login/login.php"]').addEventListener('click', function(e) {
        e.preventDefault();
        const modal = document.getElementById('modalCerrarSesion');
        modal.style.display = 'flex';
    });

    function cerrarModal() {
        document.getElementById('modalCerrarSesion').style.display = 'none';
    }

    document.getElementById('modalCerrarSesion').addEventListener('click', function(e) {
        if (e.target === this) cerrarModal();
    });
</script>

<script src="../recursos/scripts/dashboard.js"></script>
</body>
</html>