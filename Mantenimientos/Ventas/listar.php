<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

define('NEGOCIO_NOMBRE', 'MI GIMNASIO');
define('NEGOCIO_RUC', '000-0000000');
define('NEGOCIO_DIRECCION', 'Dirección del gimnasio');
define('NEGOCIO_TELEFONO', '000-000-0000');

// ============================================
// CLIENTES ACTIVOS (para el select del carrito)
// ============================================
$res_clientes = mysqli_query($conexion, "SELECT c.id_cliente AS id, p.nombre, CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido
     FROM clientes c
     INNER JOIN persona p ON p.id_persona = c.id_persona
     WHERE c.estado = 'activo'
     ORDER BY p.nombre ASC");
$lista_clientes = [];
while ($fila_c = mysqli_fetch_assoc($res_clientes)) {
    $lista_clientes[] = $fila_c;
}

// ============================================
// PRODUCTOS ACTIVOS CON STOCK (para el catálogo del carrito)
// ============================================
$res_productos = mysqli_query($conexion, "SELECT id_producto AS id, nombre, precio, stock, foto FROM productos WHERE estado = 'Activo' AND stock > 0 ORDER BY nombre ASC");
$lista_productos = [];
while ($fila_p = mysqli_fetch_assoc($res_productos)) {
    $lista_productos[] = $fila_p;
}

// ============================================
// PAGINACIÓN DE VENTAS
// ============================================
$ventas_por_pagina = 7;

$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) {
    $pagina_actual = 1;
}

$total_ventas = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM ventas"))['total'];
$total_paginas = (int) ceil($total_ventas / $ventas_por_pagina);
if ($total_paginas < 1) {
    $total_paginas = 1;
}

if ($pagina_actual > $total_paginas) {
    $pagina_actual = $total_paginas;
}

$offset = ($pagina_actual - 1) * $ventas_por_pagina;

$sql = "SELECT v.*, v.id_venta AS id,
               CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
               f.numero AS factura_numero
        FROM ventas v
        INNER JOIN clientes c ON v.id_cliente = c.id_cliente
        INNER JOIN persona pe ON pe.id_persona = c.id_persona
        LEFT JOIN facturas f ON f.id_venta = v.id_venta
        ORDER BY v.id_venta DESC
        LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "ii", $ventas_por_pagina, $offset);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$ventas = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $ventas[] = $fila;
}

// ¿Estamos viendo el detalle de una venta? (viene ?ver=ID en la URL)
$venta_ver = null;
$detalle_ver = [];
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];

    $sql_ver = "SELECT v.*, v.id_venta AS id,
                       CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
                       c.celular AS telefono_cliente
                FROM ventas v
                INNER JOIN clientes c ON v.id_cliente = c.id_cliente
                INNER JOIN persona pe ON pe.id_persona = c.id_persona
                WHERE v.id_venta = ?";
    $stmt_ver = mysqli_prepare($conexion, $sql_ver);
    mysqli_stmt_bind_param($stmt_ver, "i", $id_ver);
    mysqli_stmt_execute($stmt_ver);
    $venta_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ver));

    if ($venta_ver) {
        $sql_detalle = "SELECT * FROM venta_detalle WHERE id_venta = ?";
        $stmt_detalle = mysqli_prepare($conexion, $sql_detalle);
        mysqli_stmt_bind_param($stmt_detalle, "i", $id_ver);
        mysqli_stmt_execute($stmt_detalle);
        $res_detalle = mysqli_stmt_get_result($stmt_detalle);
        while ($fila_d = mysqli_fetch_assoc($res_detalle)) {
            $detalle_ver[] = $fila_d;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ventas - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* Estas clases son propias de Ventas y no existen en dashboard.css */
        .vta-modal-caja {
            width: 950px;
        }

        .vta-columnas {
            display: flex;
            gap: 20px;
        }

        .vta-columna {
            flex: 1;
            min-width: 0;
        }

        .vta-columna h3 {
            font-size: 14px;
            color: #1a1a2e;
            margin-bottom: 10px;
        }

        .vta-buscador {
            width: 100%;
            padding: 8px 10px;
            margin-bottom: 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
            box-sizing: border-box;
            font-size: 13px;
        }

        .vta-buscador-espaciador {
            height: 43px;
        }

        .vta-carrito-tabla-envoltorio {
            max-height: 280px;
            overflow-y: auto;
            border: 1px solid #eee;
            border-radius: 8px;
        }

        .vta-tabla-carrito .vta-cantidad-carrito {
            width: 60px !important;
            max-width: 60px !important;
            padding: 3px !important;
            border: 1px solid #ccc;
            border-radius: 6px;
            text-align: center;
            box-sizing: border-box;
        }

        .vta-tabla-carrito .vta-btn-quitar-fila {
            background: none !important;
            border: none !important;
            color: #d9435e;
            cursor: pointer;
            font-size: 15px;
            line-height: 1 !important;
            width: 22px !important;
            height: 22px !important;
            padding: 0 !important;
            margin: 0 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
        }

        .vta-tabla-catalogo {
            width: 100%;
            border-collapse: collapse !important;
            font-size: 13px;
        }

        .vta-tabla-catalogo tr {
            margin: 0 !important;
        }

        .vta-tabla-catalogo thead th {
            text-align: left !important;
            text-transform: none !important;
            color: #2f6fd6 !important;
            font-weight: 700 !important;
            font-size: 13px !important;
            padding: 4px 6px !important;
            border-bottom: 2px solid #e3e3e3 !important;
            white-space: nowrap;
        }

        .vta-tabla-catalogo tbody tr {
            height: 108px !important;
        }

        .vta-tabla-catalogo tbody td {
            padding: 4px 6px !important;
            border-bottom: 1px solid #f1f1f1 !important;
            vertical-align: middle !important;
            line-height: 1.2 !important;
            height: 108px !important;
        }

        .vta-tabla-catalogo tbody tr:last-child td {
            border-bottom: none !important;
        }

        /* Selector con dos clases (mayor especificidad) para que el carrito
           no herede la altura de fila alta del catálogo */
        table.vta-tabla-catalogo.vta-tabla-carrito tbody tr {
            height: 78px !important;
        }

        table.vta-tabla-catalogo.vta-tabla-carrito tbody td {
            height: 78px !important;
            vertical-align: middle !important;
        }

        .vta-catalogo-foto,
        .vta-catalogo-foto-vacia {
            width: 55px !important;
            height: 45px !important;
            border-radius: 6px;
            object-fit: cover;
            display: block;
        }

        .vta-catalogo-foto-vacia {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #4a6cf7;
            color: #fff;
            font-size: 16px;
            font-weight: 700;
        }

        .vta-stock-badge {
            display: inline-block;
            background-color: #28a745;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 10px;
        }

        .vta-opcion {
            position: relative;
            width: 78px;
            margin: 0 auto !important;
            padding: 0 !important;
        }

        .vta-cantidad {
            display: block;
            width: 78px !important;
            max-width: 78px !important;
            padding: 5px 3px !important;
            margin: 0 !important;
            border: 1px solid #ccc;
            border-radius: 6px;
            text-align: center;
            box-sizing: border-box;
        }

        .vta-btn-agregar {
            position: absolute;
            top: 100%;
            left: 0;
            margin-top: 6px !important;
            background-color: #28a745;
            color: white;
            border: none;
            width: 78px !important;
            max-width: 78px !important;
            height: 32px !important;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 !important;
        }

        .vta-btn-agregar:hover {
            background-color: #218838;
        }

        .vta-paginacion {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 10px;
            font-size: 12px;
            color: #555;
        }

        .vta-paginacion-botones {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .vta-paginacion-botones button {
            border: 1px solid #ddd;
            background: #fff;
            border-radius: 6px;
            padding: 5px 10px;
            font-size: 12px;
            cursor: pointer;
        }

        .vta-paginacion-botones button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .vta-pagina-num {
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 4px 10px;
            background: #f5f5f5;
            font-weight: 700;
        }

        .vta-sin-resultados {
            text-align: center;
            color: #999;
            padding: 20px;
        }

        .vta-carrito-lista {
            max-height: 250px;
            overflow-y: auto;
            overflow-x: hidden;
            border: 1px solid #eee;
            border-radius: 8px;
        }

        .vta-carrito-vacio {
            padding: 20px;
            text-align: center;
            color: #999;
            font-size: 13px;
        }

        .vta-carrito-item {
            display: flex !important;
            align-items: center !important;
            gap: 10px;
            padding: 8px 10px !important;
            border-bottom: 1px solid #f1f1f1;
            font-size: 13px;
            width: 100%;
            box-sizing: border-box;
        }

        .vta-carrito-item:last-child {
            border-bottom: none;
        }

        .vta-carrito-foto,
        .vta-carrito-foto-vacia {
            width: 34px;
            height: 34px;
            border-radius: 6px;
            object-fit: cover;
            flex-shrink: 0;
        }

        .vta-carrito-foto-vacia {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #4a6cf7;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
        }

        .vta-carrito-info {
            flex: 1 1 auto !important;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .vta-carrito-fila-titulo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .vta-carrito-nombre {
            font-weight: 700;
            color: #1a1a2e;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            min-width: 0;
        }

        .vta-carrito-datos {
            display: flex;
            flex-wrap: wrap;
            gap: 4px 10px;
            font-size: 11px;
            color: #555;
        }

        .vta-carrito-datos strong {
            color: #1a1a2e;
            font-weight: 600;
        }

        .vta-btn-quitar {
            background: none;
            border: none;
            color: #d9435e;
            cursor: pointer;
            font-size: 15px;
            line-height: 1;
            flex-shrink: 0;
        }

        .vta-total-caja {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: #1a1a2e;
            color: white;
            padding: 14px 18px;
            border-radius: 8px;
            margin-top: 12px;
            font-size: 16px;
            font-weight: 700;
        }

        .badge-aceptado {
            background-color: #28a745;
        }

        .badge-anulado {
            background-color: #d9435e;
        }

        .ticket-contenedor {
            display: none;
            width: 280px;
            margin: auto;
            padding: 12px;
            background: #fff;
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            line-height: 1.5;
            color: #000;
            text-align: center;
        }

        .ticket-centro { text-align: center; }
        .ticket-titulo { margin: 0 0 3px; font-size: 15px; letter-spacing: 1px; }
        .ticket-linea { margin: 1px 0; text-align: center; }
        .ticket-separador { margin: 3px 0; text-align: center; letter-spacing: 1px; }
        .ticket-negrita { font-weight: bold; }
        .ticket-fila-monto { display: flex; justify-content: center; gap: 14px; margin: 1px 0; }
        .ticket-tabla { width: 100%; border-collapse: collapse; font-size: 11px; margin: 4px 0; }
        .ticket-tabla th { padding: 4px 3px; border-bottom: 1px solid #000; font-weight: bold; text-transform: none !important; }
        .ticket-tabla td { padding: 4px 3px; vertical-align: top; }
        .ticket-th-izq, .ticket-td-izq { text-align: left; }
        .ticket-th-centro, .ticket-td-centro { text-align: center; font-weight: bold; }
        .ticket-th-der, .ticket-td-der { text-align: right; font-weight: bold; }
        .ticket-total { font-weight: bold; font-size: 13px; }
        .ticket-nota { font-size: 10px; text-align: center; margin: 4px 0; line-height: 1.3; }
        .ticket-gracias { text-align: center; font-weight: bold; margin: 4px 0 2px; }
        .ticket-codigo-barras { text-align: center; font-size: 22px; letter-spacing: 1px; margin-top: 2px; overflow: hidden; white-space: nowrap; }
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
                <li><a href="../Ventas/listar.php" class="activo"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                <li><a href="../Compras/listar.php"><i data-lucide="shopping-bag"></i> Compras</a></li>
                <li><a href="../Cobros/listar.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                <li><a href="../Reservas/listar.php"><i data-lucide="calendar-days"></i> Reservas de Clases</a></li>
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

        <!-- CONTENIDO -->
        <main class="contenido">

            <div class="topbar">
                <h1>Ventas</h1>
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
                        case 'guardado':
                            $toast_mensaje = 'Venta registrada correctamente';
                            break;
                        case 'anulado':
                            $toast_mensaje = 'Venta anulada correctamente';
                            break;
                        default:
                            $toast_mensaje = 'Operación realizada correctamente';
                    }
                } elseif (isset($_GET['error'])) {
                    $toast_tipo = 'error';
                    switch ($_GET['error']) {
                        case 'guardar':
                            $toast_mensaje = 'No se pudo registrar la venta. Intenta de nuevo';
                            break;
                        case 'campos_vacios':
                            $toast_mensaje = 'Todos los campos obligatorios deben estar completos';
                            break;
                        case 'cliente_invalido':
                            $toast_mensaje = 'Debes seleccionar un cliente válido';
                            break;
                        case 'comprobante_invalido':
                            $toast_mensaje = 'Debes seleccionar un tipo de comprobante válido';
                            break;
                        case 'pago_invalido':
                            $toast_mensaje = 'Debes seleccionar un tipo de pago válido';
                            break;
                        case 'carrito_vacio':
                            $toast_mensaje = 'Agrega al menos un producto a la venta';
                            break;
                        case 'stock_insuficiente':
                            $toast_mensaje = 'No hay stock suficiente para uno o más productos del carrito';
                            break;
                        case 'producto_invalido':
                            $toast_mensaje = 'Uno de los productos del carrito ya no está disponible';
                            break;
                        case 'id_invalido':
                            $toast_mensaje = 'Venta no válida';
                            break;
                        case 'ya_anulado':
                            $toast_mensaje = 'Esta venta ya estaba anulada';
                            break;
                        case 'accion_invalida':
                            $toast_mensaje = 'Acción no reconocida';
                            break;
                        default:
                            $toast_mensaje = 'Ocurrió un error al procesar la solicitud';
                    }
                }
                ?>

                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Ventas recientes</h2>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="prepararModalNuevaVenta(); abrirModal();">
                        + Nueva venta
                    </button>
                </div>

                <table class="tabla-estilizada">
                    <thead>
                        <tr>
                            <th>Fecha <span class="icono-orden">⇅</span></th>
                            <th>Cliente <span class="icono-orden">⇅</span></th>
                            <th>Comprobante <span class="icono-orden">⇅</span></th>
                            <th>Total <span class="icono-orden">⇅</span></th>
                            <th>Estado <span class="icono-orden">⇅</span></th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ventas as $v): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($v['fecha']); ?></td>
                            <td><?php echo htmlspecialchars($v['nombre_cliente']); ?></td>
                            <td><?php echo htmlspecialchars($v['comprobante']); ?></td>
                            <td>RD$ <?php echo number_format((float) $v['total'], 2); ?></td>
                            <td>
                                <?php if ($v['estado'] === 'Aceptado'): ?>
                                    <span class="badge badge-aceptado">Aceptado</span>
                                <?php else: ?>
                                    <span class="badge badge-anulado">Anulado</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="listar.php?ver=<?php echo $v['id']; ?>" class="btn-circulo btn-info" title="Ver detalle">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </a>
                                <?php if ($v['estado'] === 'Aceptado'): ?>
                                    <a href="#" class="btn-circulo btn-eliminar" title="Anular"
                                       onclick="abrirModalAnular(<?php echo $v['id']; ?>, '<?php echo htmlspecialchars($v['nombre_cliente'], ENT_QUOTES); ?>'); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                            <path d="M18 6 6 18"/>
                                            <path d="M6 6l12 12"/>
                                        </svg>
                                    </a>
                                <?php endif; ?>
                                <a href="#" class="btn-circulo" style="background-color:#17a2b8;" title="Imprimir"
                                   data-venta-id="<?php echo $v['id']; ?>"
                                   onclick="imprimirVenta(this.getAttribute('data-venta-id')); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="6 9 6 2 18 2 18 9"/>
                                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                                        <rect x="6" y="14" width="12" height="8"/>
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
                        (<?php echo $total_ventas; ?> ventas en total)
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

            <!-- MODAL: NUEVA VENTA (CARRITO) -->
            <div class="modal-overlay" id="modalVenta">
                <div class="modal-caja vta-modal-caja">
                    <div class="modal-header">
                        <h2>Nueva Venta</h2>
                        <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                    </div>

                    <form id="formVenta" action="../../procesos/procesar_venta.php" method="POST" class="form-modal">

                        <input type="hidden" name="accion" value="guardar">
                        <input type="hidden" name="carrito_json" id="inputCarritoJson" value="">

                        <div class="fila-triple">
                            <div class="campo">
                                <label>Cliente</label>
                                <select name="id_cliente" id="campoClienteVenta" required>
                                    <option value="">Seleccione...</option>
                                    <?php foreach ($lista_clientes as $c): ?>
                                        <option value="<?php echo $c['id']; ?>">
                                            <?php echo htmlspecialchars($c['nombre'] . ' ' . $c['apellido']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Comprobante</label>
                                <select name="comprobante" id="campoComprobante" required>
                                    <option value="">Seleccione...</option>
                                    <option value="Ticket">Ticket</option>
                                    <option value="Boleta">Boleta</option>
                                    <option value="Factura">Factura</option>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Tipo de pago</label>
                                <select name="tipo_pago" id="campoTipoPagoVenta" required>
                                    <option value="">Seleccione...</option>
                                    <option value="Efectivo">Efectivo</option>
                                    <option value="Tarjeta">Tarjeta de Crédito/Débito</option>
                                    <option value="Transferencia">Transferencia</option>
                                </select>
                            </div>
                        </div>

                        <div class="campo">
                            <label>Fecha</label>
                            <input type="date" name="fecha" id="campoFechaVenta" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>

                        <div class="vta-columnas">
                            <div class="vta-columna">
                                <h3>Artículo</h3>
                                <input type="text" class="vta-buscador" id="buscadorCatalogo" placeholder="Search:">
                                <table class="vta-tabla-catalogo">
                                    <thead>
                                        <tr>
                                            <th>Nombre</th>
                                            <th>Precio</th>
                                            <th>Foto</th>
                                            <th>Stock</th>
                                            <th>Opcion</th>
                                        </tr>
                                    </thead>
                                    <tbody id="catalogoProductos"></tbody>
                                </table>
                                <div class="vta-paginacion">
                                    <span id="catalogoInfo"></span>
                                    <div class="vta-paginacion-botones">
                                        <button type="button" id="btnCatalogoPrev">Previous</button>
                                        <span class="vta-pagina-num" id="catalogoPaginaActual">1</span>
                                        <button type="button" id="btnCatalogoNext">Next</button>
                                    </div>
                                </div>
                            </div>
                            <div class="vta-columna">
                                <h3>Carrito</h3>
                                <div class="vta-buscador-espaciador" aria-hidden="true"></div>
                                <div class="vta-carrito-tabla-envoltorio">
                                    <table class="vta-tabla-catalogo vta-tabla-carrito">
                                        <thead>
                                            <tr>
                                                <th>Articulo</th>
                                                <th>Precio</th>
                                                <th>Stock</th>
                                                <th>Cantidad</th>
                                                <th>Subtotal</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody id="carritoLista"></tbody>
                                    </table>
                                </div>
                                <div class="vta-total-caja">
                                    <span>TOTAL</span>
                                    <span>RD$ <span id="ventaTotalTexto">0.00</span></span>
                                </div>
                            </div>
                        </div>

                        <div class="modal-acciones">
                            <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                            <button type="submit" class="btn-guardar">Guardar venta</button>
                        </div>

                    </form>
                </div>
            </div>

            <!-- El modal de confirmar anular se crea desde JS con abrirModalAnular() -->

            <!-- MODAL: VER DETALLE DE VENTA -->
            <div class="modal-overlay" id="modalInfo">
                <div class="modal-caja modal-caja-ancha">
                    <div class="modal-header">
                        <h2>Detalle de la Venta</h2>
                        <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                    </div>

                    <?php if ($venta_ver): ?>
                    <div class="detalle-cliente">

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Cliente</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($venta_ver['nombre_cliente']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Fecha</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($venta_ver['fecha']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Estado</span>
                                <span class="detalle-valor">
                                    <?php if ($venta_ver['estado'] === 'Aceptado'): ?>
                                        <span class="badge badge-aceptado">Aceptado</span>
                                    <?php else: ?>
                                        <span class="badge badge-anulado">Anulado</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>

                        <div class="fila-doble">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Comprobante</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($venta_ver['comprobante']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Tipo de pago</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($venta_ver['tipo_pago']); ?></span>
                            </div>
                        </div>

                        <h3 style="font-size:14px; color:#1a1a2e; margin: 15px 0 8px;">Productos vendidos</h3>
                        <table class="tabla-estilizada">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th>Precio</th>
                                    <th>Cantidad</th>
                                    <th>Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($detalle_ver as $d): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($d['nombre_producto']); ?></td>
                                    <td>RD$ <?php echo number_format((float) $d['precio_unitario'], 2); ?></td>
                                    <td><?php echo (int) $d['cantidad']; ?></td>
                                    <td>RD$ <?php echo number_format((float) $d['subtotal'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="vta-total-caja">
                            <span>TOTAL</span>
                            <span>RD$ <?php echo number_format((float) $venta_ver['total'], 2); ?></span>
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

    <!-- TICKET OCULTO PARA IMPRIMIR (fuera de .layout, ver nota en Servicios/listar.php) -->
    <div id="areaTicket" class="ticket-contenedor">
        <div class="ticket-centro">
            <h3 class="ticket-titulo"><?php echo htmlspecialchars(NEGOCIO_NOMBRE); ?></h3>
            <p class="ticket-linea">RUC: <?php echo htmlspecialchars(NEGOCIO_RUC); ?></p>
            <p class="ticket-linea">Dirección: <?php echo htmlspecialchars(NEGOCIO_DIRECCION); ?></p>
            <p class="ticket-linea">Teléfono: <?php echo htmlspecialchars(NEGOCIO_TELEFONO); ?></p>
        </div>
        <p class="ticket-separador">--------------------------------</p>
        <p class="ticket-linea">Fecha: <span id="tFecha"></span></p>
        <p class="ticket-linea">Cajero: <span id="tCajero"></span></p>
        <p class="ticket-linea ticket-negrita">FACTURA NRO: <span id="tVentaNro"></span></p>
        <p class="ticket-separador">--------------------------------</p>
        <p class="ticket-linea">Cliente: <span id="tCliente"></span></p>
        <p class="ticket-linea">Comprobante: <span id="tComprobante"></span></p>
        <p class="ticket-separador">--------------------------------</p>
        <table class="ticket-tabla">
            <thead>
                <tr>
                    <th class="ticket-th-izq">Producto</th>
                    <th class="ticket-th-centro">Cant</th>
                    <th class="ticket-th-der">Subtotal</th>
                </tr>
            </thead>
            <tbody id="tItems"></tbody>
        </table>
        <p class="ticket-separador">--------------------------------</p>
        <div class="ticket-fila-monto ticket-total">
            <span>TOTAL A PAGAR</span>
            <span>RD$ <span id="tTotal"></span></span>
        </div>
        <p class="ticket-nota">*** Para reclamos o devoluciones debe presentar este ticket ***</p>
        <p class="ticket-gracias">Gracias por su compra</p>
        <div class="ticket-codigo-barras">||| || |||| | || ||| | |||| ||</div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="../../recursos/scripts/dashboard.js"></script>
    <script>
        const CAJERO_ACTUAL = <?php echo json_encode($_SESSION['usuario']); ?>;

        // Catálogo de productos disponibles, embebido desde PHP para no hacer
        // peticiones extra al agregar al carrito (igual que hicimos con los
        // precios de Planes en Servicios).
        const PRODUCTOS_DISPONIBLES = <?php echo json_encode($lista_productos); ?>;

        // Datos completos de las ventas de esta página, usados solo para imprimir
        // sin tener que ir al servidor otra vez.
        const VENTAS_PAGINA = <?php echo json_encode($ventas); ?>;

        let carrito = []; // [{id, nombre, precio, stock, cantidad}]

        // ============================================
        // CATÁLOGO: búsqueda + paginación (estilo DataTables)
        // ============================================
        const CATALOGO_POR_PAGINA = 5;
        let catalogoPaginaActual = 1;
        let catalogoTextoBusqueda = '';

        function formatoMoneda(valor) {
            return parseFloat(valor).toFixed(2);
        }

        function capitalizar(texto) {
            if (!texto) return texto;
            return texto.charAt(0).toUpperCase() + texto.slice(1).toLowerCase();
        }

        function obtenerProductosFiltrados() {
            const texto = catalogoTextoBusqueda.toLowerCase();
            if (texto === '') {
                return PRODUCTOS_DISPONIBLES;
            }
            return PRODUCTOS_DISPONIBLES.filter(function (p) {
                return p.nombre.toLowerCase().includes(texto);
            });
        }

        function renderizarCatalogo() {
            const contenedor = document.getElementById('catalogoProductos');
            const infoTexto = document.getElementById('catalogoInfo');
            const paginaTexto = document.getElementById('catalogoPaginaActual');
            const btnPrev = document.getElementById('btnCatalogoPrev');
            const btnNext = document.getElementById('btnCatalogoNext');

            const filtrados = obtenerProductosFiltrados();
            const totalRegistros = filtrados.length;
            const totalPaginas = Math.max(1, Math.ceil(totalRegistros / CATALOGO_POR_PAGINA));

            if (catalogoPaginaActual > totalPaginas) {
                catalogoPaginaActual = totalPaginas;
            }

            contenedor.innerHTML = '';

            if (totalRegistros === 0) {
                contenedor.innerHTML = '<tr><td colspan="5" class="vta-sin-resultados">No hay productos disponibles</td></tr>';
                infoTexto.textContent = 'Showing 0 to 0 of 0 entries';
                paginaTexto.textContent = '1';
                btnPrev.disabled = true;
                btnNext.disabled = true;
                return;
            }

            const inicio = (catalogoPaginaActual - 1) * CATALOGO_POR_PAGINA;
            const fin = Math.min(inicio + CATALOGO_POR_PAGINA, totalRegistros);
            const pagina = filtrados.slice(inicio, fin);

            pagina.forEach(function (p) {
                const fila = document.createElement('tr');

                const foto = p.foto
                    ? `<img class="vta-catalogo-foto" src="../../recursos/imagenes/productos/${p.foto}" alt=""
                          onerror="this.outerHTML = '<div class=&quot;vta-catalogo-foto-vacia&quot;>${p.nombre.charAt(0).toUpperCase()}</div>';">`
                    : `<div class="vta-catalogo-foto-vacia">${p.nombre.charAt(0).toUpperCase()}</div>`;

                fila.innerHTML = `
                    <td>${capitalizar(p.nombre)}</td>
                    <td>${formatoMoneda(p.precio)}</td>
                    <td>${foto}</td>
                    <td><span class="vta-stock-badge">${p.stock}</span></td>
                    <td>
                        <div class="vta-opcion">
                            <input type="number" class="vta-cantidad" min="1" max="${p.stock}" value="1" id="cantidad-${p.id}">
                            <button type="button" class="vta-btn-agregar" onclick="agregarAlCarrito(${p.id})">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="9" cy="21" r="1"/>
                                    <circle cx="20" cy="21" r="1"/>
                                    <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
                                </svg>
                            </button>
                        </div>
                    </td>
                `;

                contenedor.appendChild(fila);
            });

            infoTexto.textContent = 'Showing ' + (inicio + 1) + ' to ' + fin + ' of ' + totalRegistros + ' entries';
            paginaTexto.textContent = String(catalogoPaginaActual);
            btnPrev.disabled = (catalogoPaginaActual <= 1);
            btnNext.disabled = (catalogoPaginaActual >= totalPaginas);
        }

        document.getElementById('buscadorCatalogo').addEventListener('input', function () {
            catalogoTextoBusqueda = this.value;
            catalogoPaginaActual = 1;
            renderizarCatalogo();
        });

        document.getElementById('btnCatalogoPrev').addEventListener('click', function () {
            if (catalogoPaginaActual > 1) {
                catalogoPaginaActual--;
                renderizarCatalogo();
            }
        });

        document.getElementById('btnCatalogoNext').addEventListener('click', function () {
            const totalPaginas = Math.max(1, Math.ceil(obtenerProductosFiltrados().length / CATALOGO_POR_PAGINA));
            if (catalogoPaginaActual < totalPaginas) {
                catalogoPaginaActual++;
                renderizarCatalogo();
            }
        });

        function agregarAlCarrito(idProducto) {
            const producto = PRODUCTOS_DISPONIBLES.find(function (p) { return p.id == idProducto; });
            if (!producto) return;

            const inputCantidad = document.getElementById('cantidad-' + idProducto);
            let cantidad = parseInt(inputCantidad.value, 10);

            if (isNaN(cantidad) || cantidad < 1) {
                cantidad = 1;
            }
            if (cantidad > producto.stock) {
                cantidad = producto.stock;
                inputCantidad.value = cantidad;
                mostrarAlerta('Solo hay ' + producto.stock + ' unidades disponibles de este producto', 'error');
            }

            const existente = carrito.find(function (item) { return item.id == idProducto; });

            if (existente) {
                const nuevaCantidad = existente.cantidad + cantidad;
                if (nuevaCantidad > producto.stock) {
                    mostrarAlerta('No puedes agregar más de ' + producto.stock + ' unidades de este producto', 'error');
                    return;
                }
                existente.cantidad = nuevaCantidad;
            } else {
                carrito.push({
                    id: producto.id,
                    nombre: producto.nombre,
                    precio: parseFloat(producto.precio),
                    stock: producto.stock,
                    foto: producto.foto,
                    cantidad: cantidad
                });
            }

            renderizarCarrito();
        }

        function quitarDelCarrito(idProducto) {
            carrito = carrito.filter(function (item) { return item.id != idProducto; });
            renderizarCarrito();
        }

        function cambiarCantidadCarrito(idProducto, valor) {
            const item = carrito.find(function (i) { return i.id == idProducto; });
            if (!item) return;

            let cantidad = parseInt(valor, 10);

            if (isNaN(cantidad) || cantidad < 1) {
                cantidad = 1;
            }
            if (cantidad > item.stock) {
                cantidad = item.stock;
                mostrarAlerta('Solo hay ' + item.stock + ' unidades disponibles de este producto', 'error');
            }

            item.cantidad = cantidad;
            renderizarCarrito();
        }

        function renderizarCarrito() {
            const contenedor = document.getElementById('carritoLista');
            contenedor.innerHTML = '';

            if (carrito.length === 0) {
                contenedor.innerHTML = '<tr><td colspan="6" class="vta-sin-resultados">El carrito está vacío</td></tr>';
            } else {
                carrito.forEach(function (item) {
                    const subtotal = item.precio * item.cantidad;
                    const fila = document.createElement('tr');

                    fila.innerHTML = `
                        <td>${capitalizar(item.nombre)}</td>
                        <td>${formatoMoneda(item.precio)}</td>
                        <td><span class="vta-stock-badge">${item.stock}</span></td>
                        <td>
                            <input type="number" class="vta-cantidad-carrito" min="1" max="${item.stock}"
                                   value="${item.cantidad}"
                                   onchange="cambiarCantidadCarrito(${item.id}, this.value)">
                        </td>
                        <td>${formatoMoneda(subtotal)}</td>
                        <td>
                            <button type="button" class="vta-btn-quitar-fila" onclick="quitarDelCarrito(${item.id})" title="Quitar">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                    <path d="M18 6 6 18"/>
                                    <path d="M6 6l12 12"/>
                                </svg>
                            </button>
                        </td>
                    `;
                    contenedor.appendChild(fila);
                });
            }

            const total = carrito.reduce(function (acum, item) {
                return acum + (item.precio * item.cantidad);
            }, 0);

            document.getElementById('ventaTotalTexto').textContent = formatoMoneda(total);
        }

        function prepararModalNuevaVenta() {
            carrito = [];
            catalogoTextoBusqueda = '';
            catalogoPaginaActual = 1;
            document.getElementById('buscadorCatalogo').value = '';
            renderizarCatalogo();
            renderizarCarrito();

            document.getElementById('campoClienteVenta').selectedIndex = 0;
            document.getElementById('campoComprobante').selectedIndex = 0;
            document.getElementById('campoTipoPagoVenta').selectedIndex = 0;
            document.getElementById('campoFechaVenta').value = new Date().toISOString().slice(0, 10);
        }

        document.getElementById('formVenta').addEventListener('submit', function (e) {
            if (carrito.length === 0) {
                e.preventDefault();
                mostrarAlerta('Agrega al menos un producto a la venta', 'error');
                return;
            }

            const carritoParaEnviar = carrito.map(function (item) {
                return { id_producto: item.id, cantidad: item.cantidad };
            });

            document.getElementById('inputCarritoJson').value = JSON.stringify(carritoParaEnviar);
        });

        function abrirModal() {
            document.getElementById('modalVenta').classList.add('activo');
        }

        function cerrarModal() {
            document.getElementById('modalVenta').classList.remove('activo');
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

        function abrirModalAnular(id, nombreCliente) {
            const existente = document.getElementById('modalEstado');
            if (existente) existente.remove();

            const overlay = document.createElement('div');
            overlay.className = 'modal-overlay';
            overlay.id = 'modalEstado';

            overlay.innerHTML = `
                <div class="modal-caja modal-alerta-caja">
                    <div class="alerta-icono-contenedor">
                        <svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
                            <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="#d9435e"/>
                            <path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round" stroke="#d9435e" d="M22 22l22 22"/>
                            <path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round" stroke="#d9435e" d="M44 22l-22 22"/>
                        </svg>
                    </div>
                    <h2 class="alerta-titulo">Anular venta</h2>
                    <p class="alerta-mensaje">¿Seguro que deseas anular la venta de <strong>${nombreCliente}</strong>? El stock de los productos se devolverá automáticamente.</p>
                    <div class="modal-acciones modal-acciones-centradas">
                        <button type="button" class="btn-cancelar" id="btnCancelarEstado">Cancelar</button>
                        <button type="button" class="btn-desactivar" id="btnConfirmarEstado">Sí, anular</button>
                    </div>
                </div>
            `;

            document.body.appendChild(overlay);

            overlay.querySelector('#btnCancelarEstado').addEventListener('click', function () {
                overlay.remove();
            });

            overlay.querySelector('#btnConfirmarEstado').addEventListener('click', function () {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '../../procesos/procesar_venta.php';

                const inputAccion = document.createElement('input');
                inputAccion.type = 'hidden';
                inputAccion.name = 'accion';
                inputAccion.value = 'cambiar_estado';

                const inputId = document.createElement('input');
                inputId.type = 'hidden';
                inputId.name = 'id';
                inputId.value = id;

                form.appendChild(inputAccion);
                form.appendChild(inputId);
                document.body.appendChild(form);
                form.submit();
            });

            requestAnimationFrame(() => overlay.classList.add('activo'));
        }

        function imprimirVenta(idVenta) {
            const venta = VENTAS_PAGINA.find(function (v) { return v.id == idVenta; });
            if (!venta) return;

            // Pedimos el detalle completo al servidor solo si hace falta
            fetch('../../procesos/obtener_detalle_venta.php?id=' + idVenta)
                .then(function (resp) { return resp.json(); })
                .then(function (data) {
                    document.getElementById('tFecha').textContent = venta.fecha;
                    document.getElementById('tCajero').textContent = CAJERO_ACTUAL;
                    document.getElementById('tVentaNro').textContent = venta.factura_numero || venta.id;
                    document.getElementById('tCliente').textContent = (venta.nombre_cliente || '');
                    document.getElementById('tComprobante').textContent = venta.comprobante;

                    const contenedorItems = document.getElementById('tItems');
                    contenedorItems.innerHTML = '';
                    data.forEach(function (item) {
                        const fila = document.createElement('tr');
                        fila.innerHTML = `
                            <td class="ticket-td-izq">${capitalizar(item.nombre_producto)}</td>
                            <td class="ticket-td-centro">${item.cantidad}</td>
                            <td class="ticket-td-der">${parseFloat(item.subtotal).toFixed(2)}</td>
                        `;
                        contenedorItems.appendChild(fila);
                    });

                    document.getElementById('tTotal').textContent = parseFloat(venta.total).toFixed(2);

                    const ticket = document.getElementById('areaTicket');
                    ticket.style.display = 'block';

                    // Calculamos el alto real del ticket (en mm) para que la página
                    // del PDF se ajuste exactamente al contenido, sin dejar espacio
                    // en blanco de más al final.
                    const altoPx = ticket.scrollHeight;
                    const altoMm = (altoPx * 25.4 / 96) + 4;

                    const opciones = {
                        margin: 0,
                        filename: 'venta_' + venta.id + '.pdf',
                        image: { type: 'jpeg', quality: 0.98 },
                        html2canvas: { scale: 2, useCORS: true },
                        jsPDF: { unit: 'mm', format: [80, altoMm], orientation: 'portrait' }
                    };

                    // Generamos el PDF como blob y lo abrimos directo en una pestaña
                    // nueva (sin diálogo de "Guardar como" ni ventana de impresión
                    // automática) — el usuario decide si imprime desde ahí.
                    html2pdf().set(opciones).from(ticket).outputPdf('blob').then(function (blobPdf) {
                        ticket.style.display = 'none';

                        const urlPdf = URL.createObjectURL(blobPdf);
                        const ventanaPdf = window.open(urlPdf, '_blank');

                        if (!ventanaPdf) {
                            mostrarAlerta('Tu navegador bloqueó la ventana del PDF. Permite las ventanas emergentes para este sitio', 'error');
                        }
                    });
                })
                .catch(function () {
                    mostrarAlerta('No se pudo generar el ticket de esta venta', 'error');
                });
        }

        document.getElementById('modalInfo').addEventListener('click', function (e) {
            if (e.target === this) cerrarModalInfo();
        });

        document.getElementById('modalVenta').addEventListener('click', function (e) {
            if (e.target === this) cerrarModal();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                cerrarModal();
                cerrarModalInfo();
                const modalEstado = document.getElementById('modalEstado');
                if (modalEstado) modalEstado.remove();
                cerrarModalAlerta();
            }
        });

        <?php if ($venta_ver): ?>
        abrirModalInfo();
        <?php endif; ?>

        function mostrarAlerta(mensaje, tipo) {
            const existente = document.getElementById('modalAlerta');
            if (existente) existente.remove();

            const esExito = (tipo === 'exito');
            const titulo = esExito ? '¡Listo!' : 'Ups, algo salió mal';
            const colorSvg = esExito ? '#28a745' : '#d9435e';
            const claseBtn = esExito ? 'btn-continuar-exito' : 'btn-continuar-error';

            const iconoSvg = esExito
                ? `<svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
                       <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${colorSvg}"/>
                       <path class="alerta-check" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" stroke="${colorSvg}" d="M18 34l10 10 20-20"/>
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
            overlay.addEventListener('click', function (e) { if (e.target === overlay) cerrarModalAlerta(); });
            requestAnimationFrame(() => overlay.classList.add('activo'));
        }

        function cerrarModalAlerta() {
            const overlay = document.getElementById('modalAlerta');
            if (overlay) overlay.remove();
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