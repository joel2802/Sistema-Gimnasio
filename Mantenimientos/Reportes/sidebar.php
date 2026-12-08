<aside class="sidebar">
    <div class="logo">
        <img src="../../recursos/imagenes/fondoP.jpeg" alt="Logo Gimnasio">
        <span>MI GIMNASIO</span>
    </div>
    <ul class="menu">
        <li><a href="../../Menu/menu.php"><i data-lucide="layout-dashboard"></i> Panel administrativo</a></li>
        <li><a href="../../Mantenimientos/Ventas/listar.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
        <li><a href="../../Mantenimientos/Compras/listar.php"><i data-lucide="shopping-bag"></i> Compras</a></li>
        <li><a href="../../Mantenimientos/Cobros/listar.php"><i data-lucide="credit-card"></i> Cobros</a></li>
       <li><a href="../../Mantenimientos/Reservas/listar.php"><i data-lucide="calendar-days"></i> Reservas de Clases</a></li>
        <li><a href="../../Mantenimientos/Entrenamiento/listar.php"><i data-lucide="dumbbell"></i> Entrenamiento Personalizado</a></li>
        <li><a href="../../Mantenimientos/AccesoQR/listar.php"><i data-lucide="scan-qr-code"></i> Acceso con QR</a></li>
        <li><a href="../../Mantenimientos/MantenimientoMaquinas/listar.php"><i data-lucide="wrench"></i> Reparación de Equipos</a></li>

        <li class="menu-item">
            <a href="#" class="submenu-toggle">
                <span class="menu-label"><i data-lucide="folder"></i> Mantenimientos</span>
                <span class="flecha">▾</span>
            </a>
            <ul class="submenu">
                <li><a href="../../Mantenimientos/Clientes/listar.php"><i data-lucide="users"></i> Clientes</a></li>
                <li><a href="../../Mantenimientos/Entrenadores/listar.php"><i data-lucide="user-round"></i> Entrenadores</a></li>
                <li><a href="../../Mantenimientos/Planes/listar.php"><i data-lucide="clipboard-list"></i> Planes</a></li>
                <li><a href="../../Mantenimientos/Servicios/listar.php"><i data-lucide="wrench"></i> Servicios</a></li>
                <li><a href="../../Mantenimientos/Usuarios/listar.php"><i data-lucide="circle-user"></i> Usuarios</a></li>
                <li><a href="../../Mantenimientos/Productos/listar.php"><i data-lucide="package"></i> Productos</a></li>
                <li><a href="../../Mantenimientos/Categorias/listar.php"><i data-lucide="layers"></i> Categorías</a></li>
                <li><a href="../../Mantenimientos/Proveedores/listar.php"><i data-lucide="truck"></i> Proveedores</a></li>
                <li><a href="../../Mantenimientos/Horarios/listar.php"><i data-lucide="clock"></i> Horarios de Clases</a></li>
                <li><a href="../../Mantenimientos/Clases/listar.php"><i data-lucide="trophy"></i> Clases y Actividades</a></li>
                <li><a href="../../Mantenimientos/MantenimientosMaquinas/listar.php"><i data-lucide="cog"></i> Máquinas</a></li>
            </ul>
        </li>

        <li class="menu-item abierto">
            <a href="#" class="submenu-toggle">
                <span class="menu-label"><i data-lucide="trending-up"></i> Reportes</span>
                <span class="flecha">▾</span>
            </a>
            <ul class="submenu">
                <li><a href="balance_pendiente.php"<?= basename($_SERVER['SCRIPT_NAME']) === 'balance_pendiente.php' ? ' class="activo"' : '' ?>><i data-lucide="wallet"></i> Balance Pendiente</a></li>
                <li><a href="clientes.php"<?= basename($_SERVER['SCRIPT_NAME']) === 'clientes.php' ? ' class="activo"' : '' ?>><i data-lucide="users"></i> Clientes</a></li>
                <li><a href="membresias.php"<?= basename($_SERVER['SCRIPT_NAME']) === 'membresias.php' ? ' class="activo"' : '' ?>><i data-lucide="tag"></i> Membresías</a></li>
                <li><a href="cobros_fecha.php"<?= basename($_SERVER['SCRIPT_NAME']) === 'cobros_fecha.php' ? ' class="activo"' : '' ?>><i data-lucide="credit-card"></i> Cobros por Fecha</a></li>
                <li><a href="ventas_fecha.php"<?= basename($_SERVER['SCRIPT_NAME']) === 'ventas_fecha.php' ? ' class="activo"' : '' ?>><i data-lucide="shopping-cart"></i> Ventas por Fecha</a></li>
                <li><a href="compras_fecha.php"<?= basename($_SERVER['SCRIPT_NAME']) === 'compras_fecha.php' ? ' class="activo"' : '' ?>><i data-lucide="package"></i> Compras por Fecha</a></li>
                <li><a href="cargos_pendientes.php"<?= basename($_SERVER['SCRIPT_NAME']) === 'cargos_pendientes.php' ? ' class="activo"' : '' ?>><i data-lucide="circle-alert"></i> Cargos Pendientes</a></li>
                <li><a href="cobros_mes.php"<?= basename($_SERVER['SCRIPT_NAME']) === 'cobros_mes.php' ? ' class="activo"' : '' ?>><i data-lucide="chart-no-axes-combined"></i> Cobros por Mes</a></li>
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


<script src="../../recursos/scripts/lucide.min.js"></script>
<script>lucide.createIcons();</script>
</aside>