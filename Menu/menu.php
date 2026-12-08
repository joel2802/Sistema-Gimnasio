<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

date_default_timezone_set('America/Santo_Domingo');
$hoy       = date('Y-m-d');
$inicioMes = date('Y-m-01');
$finMes    = date('Y-m-t');
$en7dias   = date('Y-m-d', strtotime('+7 days'));
$hace90    = date('Y-m-d', strtotime('-90 days'));
$limiteStock = 5;

$totalClientes = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COUNT(*) AS total FROM clientes WHERE estado = 'activo'")
)['total'];

$totalProductos = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COUNT(*) AS total FROM productos WHERE estado = 'Activo'")
)['total'];

$ventasHoy = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COALESCE(SUM(total), 0) AS total
                              FROM ventas
                              WHERE fecha = '$hoy' AND estado = 'Aceptado'")
)['total'];

$ventasMes = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COALESCE(SUM(total), 0) AS total
                              FROM ventas
                              WHERE fecha BETWEEN '$inicioMes' AND '$finMes' AND estado = 'Aceptado'")
)['total'];

$totalUsuarios = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COUNT(*) AS total FROM usuarios WHERE estado = 1")
)['total'];

$accesosHoy = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COUNT(*) AS total FROM registro_accesos
                              WHERE DATE(fecha_hora) = '$hoy' AND resultado = 'Permitido'")
)['total'];

$maquinasReparacion = mysqli_fetch_assoc(
    mysqli_query($conexion, "SELECT COUNT(*) AS total FROM maquinas
                              WHERE estado = 'activo' AND estado_operativo <> 'Operativa'")
)['total'];

// Membresías que vencen en los próximos 7 días
$porVencer = [];
$res = mysqli_query($conexion, "SELECT CONCAT_WS(' ', pe.nombre, pe.apellido_p) AS cliente,
                                       pl.nombre AS plan, s.fecha_vencimiento
                                FROM servicios s
                                JOIN clientes c ON c.id_cliente = s.id_cliente
                                JOIN persona pe ON pe.id_persona = c.id_persona
                                JOIN planes pl ON pl.id_plan = s.id_plan
                                WHERE s.estado = 'Activo'
                                  AND s.fecha_vencimiento BETWEEN '$hoy' AND '$en7dias'
                                ORDER BY s.fecha_vencimiento");
while ($fila = mysqli_fetch_assoc($res)) {
    $porVencer[] = $fila;
}

// Productos con poco stock
$stockBajo = [];
$res = mysqli_query($conexion, "SELECT nombre, stock FROM productos
                                WHERE estado = 'Activo' AND stock <= $limiteStock
                                ORDER BY stock, nombre");
while ($fila = mysqli_fetch_assoc($res)) {
    $stockBajo[] = $fila;
}

// Productos más vendidos (últimos 90 días)
$topProductos = [];
$res = mysqli_query($conexion, "SELECT d.nombre_producto AS nombre, SUM(d.cantidad) AS cantidad
                                FROM venta_detalle d
                                JOIN ventas v ON v.id_venta = d.id_venta
                                WHERE v.estado = 'Aceptado' AND v.fecha >= '$hace90'
                                GROUP BY d.id_producto, d.nombre_producto
                                ORDER BY cantidad DESC
                                LIMIT 5");
while ($fila = mysqli_fetch_assoc($res)) {
    $topProductos[] = $fila;
}
$maxVendido = $topProductos ? $topProductos[0]['cantidad'] : 1;

// Planes más adquiridos (membresías activas)
$planes = [];
$res = mysqli_query($conexion, "SELECT pl.nombre, COUNT(*) AS cantidad
                                FROM servicios s
                                JOIN planes pl ON pl.id_plan = s.id_plan
                                WHERE s.estado = 'Activo'
                                GROUP BY pl.id_plan, pl.nombre
                                ORDER BY cantidad DESC");
while ($fila = mysqli_fetch_assoc($res)) {
    $planes[] = $fila;
}
$totalPlanes = array_sum(array_column($planes, 'cantidad'));

// Colores de la dona (conic-gradient)
$colores = ['#e63946', '#a4161a', '#f4777f', '#6b0f1a', '#fbb1b7'];
$gradiente = '';
$acumulado = 0;
foreach ($planes as $i => $p) {
    $inicio = $acumulado;
    $acumulado += $p['cantidad'] / $totalPlanes * 100;
    $gradiente .= $colores[$i % count($colores)] . " {$inicio}% {$acumulado}%, ";
}
$gradiente = rtrim($gradiente, ', ');

$clientesRecientes = [];
$res_clientes = mysqli_query($conexion, "SELECT c.id_cliente AS id, p.nombre,
                                                 CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido,
                                                 c.celular, p.email AS correo
                                          FROM clientes c
                                          JOIN persona p ON p.id_persona = c.id_persona
                                          ORDER BY c.id_cliente DESC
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
    <link rel="stylesheet" href="../recursos/estilo/dashboard.css?v=3">
    <style>
        .tarjetas { display: flex !important; flex-wrap: wrap; justify-content: center; gap: 16px !important; }
        .tarjetas .card {
            flex: 0 0 calc((100% - 64px) / 5) !important;
            width: auto !important; height: auto !important; min-height: 110px !important;
            margin: 0 !important; padding: 16px 12px !important; box-sizing: border-box;
            display: flex !important; flex-direction: column; align-items: center; justify-content: space-between;
            text-align: center;
        }
        .tarjetas .card span { font-size: .85rem; min-height: 2.5em; display: flex; align-items: center; justify-content: center; }
        .tarjetas .card h2 { margin: 8px 0 0 !important; font-size: 1.6rem; white-space: nowrap; }

        .graficos { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 24px 0; }
        .panel { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,.06); }
        .panel h2 { margin: 0 0 4px; font-size: 1.05rem; color: #1e293b; }
        .subtitulo { margin: 0 0 14px; font-size: .85rem; color: #64748b; }
        .sin-datos { color: #94a3b8; text-align: center; padding: 30px 0; margin: 0; }

        .dona-caja { display: flex; align-items: center; justify-content: center; gap: 32px; flex-wrap: wrap; }
        .dona { width: 150px; height: 150px; border-radius: 50%; position: relative; }
        .dona span { position: absolute; inset: 28px; background: #fff; border-radius: 50%;
                     display: flex; align-items: center; justify-content: center; font-size: 1.4rem; font-weight: 700; }
        .leyenda { list-style: none; margin: 0; padding: 0; flex: 0 1 240px; min-width: 160px; }
        .leyenda li { padding: 6px 0; border-bottom: 1px solid #f1f5f9; font-size: .9rem; display: flex; gap: 8px; align-items: center; }
        .leyenda li strong { margin-left: auto; }
        .leyenda i { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }

        .barra-item { margin-bottom: 12px; font-size: .9rem; }
        .barra-item div:first-child { display: flex; justify-content: space-between; margin-bottom: 4px; }
        .barra-fondo { background: #fde8ea; border-radius: 6px; height: 10px; }
        .barra-fondo div { background: #e63946; height: 10px; border-radius: 6px; }

        .tabla-mini { width: 100%; border-collapse: collapse; font-size: .9rem; }
        .tabla-mini th { text-align: left; color: #64748b; padding: 6px 4px; border-bottom: 1px solid #e5e7eb; }
        .tabla-mini td { padding: 8px 4px; border-bottom: 1px solid #f1f5f9; }
        .rojo { color: #dc2626; font-weight: 600; }

        @media (max-width: 1100px) { .tarjetas .card { flex-basis: calc((100% - 32px) / 3) !important; } }
        @media (max-width: 900px) { .graficos { grid-template-columns: 1fr; } }
        @media (max-width: 600px) { .tarjetas .card { flex-basis: calc((100% - 16px) / 2) !important; } }
    </style>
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
                <li><a href="menu.php" class="activo"><i data-lucide="layout-dashboard"></i> Panel administrativo</a></li>
                <li><a href="../Mantenimientos/Ventas/listar.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                <li><a href="../Mantenimientos/Compras/listar.php"><i data-lucide="shopping-bag"></i> Compras</a></li>
                <li><a href="../Mantenimientos/Cobros/listar.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                <li><a href="../Mantenimientos/Reservas/listar.php"><i data-lucide="calendar-days"></i> Reservas de Clases</a></li>
                <li><a href="../Mantenimientos/Entrenamiento/listar.php"><i data-lucide="dumbbell"></i> Entrenamiento Personalizado</a></li>
                <li><a href="../Mantenimientos/AccesoQR/listar.php"><i data-lucide="scan-qr-code"></i> Acceso con QR</a></li>
                <li><a href="../Mantenimientos/MantenimientoMaquinas/listar.php"><i data-lucide="wrench"></i> Reparación de Equipos</a></li>
 



                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="folder"></i> Mantenimientos</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../Mantenimientos/Clientes/listar.php"><i data-lucide="users"></i> Clientes</a></li>
                        <li><a href="../Mantenimientos/Entrenadores/listar.php"><i data-lucide="user-round"></i> Entrenadores</a></li>
                        <li><a href="../Mantenimientos/Planes/listar.php"><i data-lucide="clipboard-list"></i> Planes</a></li>
                        <li><a href="../Mantenimientos/Servicios/listar.php"><i data-lucide="wrench"></i> Servicios</a></li>
                        <li><a href="../Mantenimientos/Usuarios/listar.php"><i data-lucide="circle-user"></i> Usuarios</a></li>
                        <li><a href="../Mantenimientos/Productos/listar.php"><i data-lucide="package"></i> Productos</a></li>
                        <li><a href="../Mantenimientos/Categorias/listar.php"><i data-lucide="layers"></i> Categorías</a></li>
                        <li><a href="../Mantenimientos/Proveedores/listar.php"><i data-lucide="truck"></i> Proveedores</a></li>
                        <li><a href="../Mantenimientos/Horarios/listar.php"><i data-lucide="clock"></i> Horarios de Clases</a></li>
                        <li><a href="../Mantenimientos/Clases/listar.php"><i data-lucide="trophy"></i> Clases y Actividades</a></li>
                        <li><a href="../Mantenimientos/Maquinas/listar.php"><i data-lucide="cog"></i> Máquinas</a></li>
                        
                    </ul>
                    
                </li>

                <!-- ✅ REPORTES -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="trending-up"></i> Reportes</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../Mantenimientos/Reportes/balance_pendiente.php"><i data-lucide="wallet"></i> Balance Pendiente</a></li>
                        <li><a href="../Mantenimientos/Reportes/clientes.php"><i data-lucide="users"></i> Clientes</a></li>
                        <li><a href="../Mantenimientos/Reportes/membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                        <li><a href="../Mantenimientos/Reportes/cobros_fecha.php"><i data-lucide="credit-card"></i> Cobros por Fecha</a></li>
                        <li><a href="../Mantenimientos/Reportes/ventas_fecha.php"><i data-lucide="shopping-cart"></i> Ventas por Fecha</a></li>
                        <li><a href="../Mantenimientos/Reportes/compras_fecha.php"><i data-lucide="package"></i> Compras por Fecha</a></li>
                        <li><a href="../Mantenimientos/Reportes/cargos_pendientes.php"><i data-lucide="circle-alert"></i> Cargos Pendientes</a></li>
                        <li><a href="../Mantenimientos/Reportes/cobros_mes.php"><i data-lucide="chart-no-axes-combined"></i> Cobros por Mes</a></li>
                    </ul>
                </li>


                <!-- ✅ CONSULTAS -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="search"></i> Consultas</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../consultas/ventas.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                        <li><a href="../consultas/cobros.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                        <li><a href="../consultas/compras.php"><i data-lucide="package"></i> Compras</a></li>
                        <li><a href="../consultas/membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                        <li><a href="../consultas/entrenadores.php"><i data-lucide="dumbbell"></i> Entrenadores</a></li>
                        <li><a href="../consultas/productos.php"><i data-lucide="store"></i> Productos</a></li>
                        <li><a href="../consultas/reservas.php"><i data-lucide="calendar-days"></i> Reservas</a></li>
                        <li><a href="../consultas/clases.php"><i data-lucide="trophy"></i> Clases</a></li>
                        <li><a href="../consultas/proveedores.php"><i data-lucide="truck"></i> Proveedores</a></li>
                    </ul>
                </li>

                <li><a href="../login/login.php"><i data-lucide="log-out"></i> Cerrar sesión</a></li>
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
                    <span>Ventas del mes</span>
                    <h2>RD$<?php echo number_format((float) $ventasMes, 2); ?></h2>
                </div>
                <div class="card">
                    <span>Usuarios</span>
                    <h2><?php echo $totalUsuarios; ?></h2>
                </div>
                <div class="card">
                    <span>Accesos de hoy</span>
                    <h2><?php echo $accesosHoy; ?></h2>
                </div>
                <div class="card">
                    <span>Membresías por vencer</span>
                    <h2><?php echo count($porVencer); ?></h2>
                </div>
                <div class="card">
                    <span>Stock bajo</span>
                    <h2><?php echo count($stockBajo); ?></h2>
                </div>
                <div class="card">
                    <span>Máquinas en reparación</span>
                    <h2><?php echo $maquinasReparacion; ?></h2>
                </div>
            </div>

            <!-- GRÁFICOS -->
            <div class="graficos">

                <div class="panel">
                    <h2>Plan más adquirido</h2>
                    <p class="subtitulo">Membresías activas por plan</p>
                    <?php if ($totalPlanes > 0): ?>
                    <div class="dona-caja">
                        <div class="dona" style="background: conic-gradient(<?php echo $gradiente; ?>);">
                            <span><?php echo $totalPlanes; ?></span>
                        </div>
                        <ul class="leyenda">
                            <?php foreach ($planes as $i => $p): ?>
                            <li>
                                <i style="background: <?php echo $colores[$i % count($colores)]; ?>;"></i>
                                <?php echo htmlspecialchars($p['nombre']); ?>
                                <strong><?php echo $p['cantidad']; ?></strong>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php else: ?>
                    <p class="sin-datos">No hay membresías activas</p>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2>Productos más vendidos</h2>
                    <p class="subtitulo">Unidades vendidas en los últimos 90 días</p>
                    <?php foreach ($topProductos as $prod): ?>
                    <div class="barra-item">
                        <div>
                            <span><?php echo htmlspecialchars($prod['nombre']); ?></span>
                            <strong><?php echo $prod['cantidad']; ?></strong>
                        </div>
                        <div class="barra-fondo">
                            <div style="width: <?php echo round($prod['cantidad'] / $maxVendido * 100); ?>%;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php if (empty($topProductos)): ?>
                    <p class="sin-datos">Todavía no hay ventas registradas</p>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2>Membresías por vencer</h2>
                    <p class="subtitulo">Próximos 7 días</p>
                    <?php if (empty($porVencer)): ?>
                    <p class="sin-datos">Ninguna por vencer</p>
                    <?php else: ?>
                    <table class="tabla-mini">
                        <thead>
                            <tr><th>Cliente</th><th>Plan</th><th>Vence</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($porVencer, 0, 6) as $m): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($m['cliente']); ?></td>
                                <td><?php echo htmlspecialchars($m['plan']); ?></td>
                                <td><?php echo date('d/m/Y', strtotime($m['fecha_vencimiento'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2>Stock bajo</h2>
                    <p class="subtitulo">Productos con <?php echo $limiteStock; ?> unidades o menos</p>
                    <?php if (empty($stockBajo)): ?>
                    <p class="sin-datos">El inventario está bien</p>
                    <?php else: ?>
                    <table class="tabla-mini">
                        <thead>
                            <tr><th>Producto</th><th>Stock</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($stockBajo, 0, 6) as $prod): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($prod['nombre']); ?></td>
                                <td class="<?php echo $prod['stock'] == 0 ? 'rojo' : ''; ?>"><?php echo $prod['stock']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>

            </div>

            <!-- TABLA CLIENTES RECIENTES -->
            <div class="tabla-clientes">
                <h2>Clientes recientes</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Teléfono</th>
                            <th>Correo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clientesRecientes as $cliente): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cliente['nombre']); ?></td>
                            <td><?php echo htmlspecialchars($cliente['telefono'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($cliente['correo'] ?? ''); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($clientesRecientes)): ?>
                        <tr>
                            <td colspan="3" style="text-align:center; color:#999;">No hay clientes registrados</td>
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

<script src="../recursos/scripts/lucide.min.js"></script>
<script>lucide.createIcons();</script>
<script src="../recursos/scripts/dashboard.js"></script>
</body>
</html>