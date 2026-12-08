<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

define('NEGOCIO_NOMBRE',    'MI GIMNASIO');
define('NEGOCIO_RUC',       '000-0000000');
define('NEGOCIO_DIRECCION', 'Dirección del gimnasio');
define('NEGOCIO_TELEFONO',  '000-000-0000');

// ============================================
// PROVEEDORES ACTIVOS (para el select del formulario)
// ============================================
$res_proveedores = mysqli_query($conexion, "SELECT id_proveedor, nombre_empresa FROM proveedores WHERE estado = 'Activo' ORDER BY nombre_empresa ASC");
if (!$res_proveedores) {
    die('Error al cargar proveedores: ' . mysqli_error($conexion));
}
$lista_proveedores = [];
while ($fila_p = mysqli_fetch_assoc($res_proveedores)) {
    $lista_proveedores[] = $fila_p;
}

// ============================================
// PRODUCTOS ACTIVOS (para el catálogo de la compra)
// ============================================
$res_productos = mysqli_query($conexion, "SELECT id_producto, nombre, precio, stock, foto FROM productos WHERE estado = 'Activo' ORDER BY nombre ASC");
if (!$res_productos) {
    die('Error al cargar productos: ' . mysqli_error($conexion));
}
$lista_productos = [];
while ($fila_prod = mysqli_fetch_assoc($res_productos)) {
    $lista_productos[] = $fila_prod;
}

// ============================================
// PAGINACIÓN DE COMPRAS
// ============================================
$compras_por_pagina = 7;

$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) {
    $pagina_actual = 1;
}

$res_total = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM compras");
if (!$res_total) {
    die('Error: la tabla compras no existe aún. Ejecuta primero el SQL de creación de tablas. ' . mysqli_error($conexion));
}
$total_compras = mysqli_fetch_assoc($res_total)['total'];
$total_paginas = (int) ceil($total_compras / $compras_por_pagina);
if ($total_paginas < 1) {
    $total_paginas = 1;
}

if ($pagina_actual > $total_paginas) {
    $pagina_actual = $total_paginas;
}

$offset = ($pagina_actual - 1) * $compras_por_pagina;

$sql = "SELECT c.*, p.nombre_empresa AS nombre_proveedor
        FROM compras c
        INNER JOIN proveedores p ON c.id_proveedor = p.id_proveedor
        ORDER BY c.id_compra DESC
        LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conexion, $sql);
$compras = [];
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "ii", $compras_por_pagina, $offset);
    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);
    while ($fila = mysqli_fetch_assoc($resultado)) {
        $compras[] = $fila;
    }
    mysqli_stmt_close($stmt);
}

// ¿Estamos viendo el detalle de una compra? (viene ?ver=ID en la URL)
$compra_ver  = null;
$detalle_ver = [];
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];

    $sql_ver = "SELECT c.*, p.nombre_empresa AS nombre_proveedor, p.telefono AS telefono_proveedor
                FROM compras c
                INNER JOIN proveedores p ON c.id_proveedor = p.id_proveedor
                WHERE c.id_compra = ?";
    $stmt_ver = mysqli_prepare($conexion, $sql_ver);
    mysqli_stmt_bind_param($stmt_ver, "i", $id_ver);
    mysqli_stmt_execute($stmt_ver);
    $compra_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ver));

    if ($compra_ver) {
        $sql_detalle = "SELECT * FROM compra_detalle WHERE id_compra = ?";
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
    <title>Compras - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* ── estilos propios del módulo de Compras (equivalentes a los de Ventas) ── */
        .cmp-modal-caja   { width: 1050px; }
        .cmp-modal-caja .cmp-columnas { padding-bottom: 0 !important; }
        .modal-caja { padding-bottom: 16px !important; }

        .cmp-columna h3   { font-size: 14px; color: #1a1a2e; margin-bottom: 10px; }

        .cmp-buscador {
            width: 100%; padding: 8px 10px; margin-bottom: 10px;
            border: 1px solid #ccc; border-radius: 6px;
            box-sizing: border-box; font-size: 13px;
        }
        .cmp-buscador-espaciador { display: none; }

        .cmp-carrito-tabla-envoltorio {
            max-height: none; overflow-y: visible;
            border: 1px solid #eee; border-radius: 8px;
        }
        .cmp-columnas { display: flex; gap: 20px; align-items: flex-start; }
        .cmp-columna  { flex: 1; min-width: 0; }

        .cmp-tabla-catalogo {
            width: 100%; border-collapse: collapse !important; font-size: 13px;
        }
        .cmp-tabla-catalogo thead th {
            text-align: left !important; text-transform: none !important;
            color: #2f6fd6 !important; font-weight: 700 !important;
            font-size: 12px !important; padding: 4px 4px !important;
            border-bottom: 2px solid #e3e3e3 !important; white-space: nowrap;
        }
        /* Sin altura fija — la fila toma la altura del elemento más alto (Opcion) */
        .cmp-tabla-catalogo tbody tr  { height: auto !important; }
        .cmp-tabla-catalogo tbody td  {
            padding: 16px 4px !important; border-bottom: 1px solid #f1f1f1 !important;
            vertical-align: middle !important; line-height: 1 !important;
            white-space: nowrap;
        }
        .cmp-tabla-catalogo tbody tr:last-child td { border-bottom: none !important; }

        table.cmp-tabla-catalogo.cmp-tabla-carrito tbody tr { height: auto !important; }
        table.cmp-tabla-catalogo.cmp-tabla-carrito tbody td {
            padding: 6px 6px !important; vertical-align: middle !important;
        }

        .cmp-catalogo-foto,
        .cmp-catalogo-foto-vacia {
            width: 55px !important; height: 45px !important;
            border-radius: 6px; object-fit: cover; display: block;
        }
        .cmp-catalogo-foto-vacia {
            display: flex; align-items: center; justify-content: center;
            background: #4a6cf7; color: #fff; font-size: 16px; font-weight: 700;
        }

        .cmp-stock-badge {
            display: inline-block; background-color: #28a745; color: #fff;
            font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 10px;
        }

        /* Opcion: columna compacta sin espacios */
        /* Opcion: columna compacta centrada */
        #tablaCatalogo .cmp-opcion {
            display: inline-flex !important;
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 3px !important;
            width: 75px !important;
        }
        #tablaCatalogo .cmp-input-campo {
            width: 75px !important; max-width: 75px !important;
            padding: 3px 4px !important; margin: 0 !important;
            border: 1px solid #ccc !important; border-radius: 5px !important;
            text-align: center !important; box-sizing: border-box !important;
            font-size: 12px !important; height: 26px !important;
            line-height: normal !important;
        }
        #tablaCatalogo .cmp-btn-agregar {
            width: 75px !important; height: 26px !important;
            min-height: 26px !important; max-height: 26px !important;
            background-color: #28a745 !important; color: white !important;
            border: none !important; border-radius: 5px !important;
            cursor: pointer !important; margin: 0 !important; padding: 0 !important;
            display: flex !important; align-items: center !important;
            justify-content: center !important; flex-shrink: 0 !important;
        }
        #tablaCatalogo tbody td:last-child,
        #tablaCatalogo thead th:last-child {
            width: 85px !important; min-width: 85px !important;
            max-width: 85px !important;
            text-align: center !important;
            padding-left: 5px !important; padding-right: 5px !important;
        }

        .cmp-tabla-carrito .cmp-cantidad-carrito {
            width: 60px !important; max-width: 60px !important;
            padding: 3px !important; border: 1px solid #ccc;
            border-radius: 6px; text-align: center; box-sizing: border-box;
        }
        .cmp-tabla-carrito .cmp-precio-carrito {
            width: 72px !important; max-width: 72px !important;
            padding: 3px !important; border: 1px solid #ccc;
            border-radius: 6px; text-align: center; box-sizing: border-box; margin-top: 4px !important;
        }
        .cmp-tabla-carrito .cmp-btn-quitar-fila {
            background: none !important; border: none !important;
            color: #d9435e; cursor: pointer; font-size: 15px; line-height: 1 !important;
            width: 22px !important; height: 22px !important; padding: 0 !important; margin: 0 !important;
            display: inline-flex !important; align-items: center !important; justify-content: center !important;
        }

        .cmp-total-caja {
            display: flex; justify-content: space-between; align-items: center;
            background-color: #1a1a2e; color: white;
            padding: 10px 18px; border-radius: 8px; margin-top: 8px;
            font-size: 16px; font-weight: 700;
        }

        .badge-aceptado { background-color: #28a745; }
        .badge-anulado  { background-color: #d9435e; }

        /* Paginación del catálogo */
        .cmp-paginacion               { display: flex; justify-content: space-between; align-items: center; margin-top: 4px; margin-bottom: 0; font-size: 12px; color: #555; }
        .cmp-columna                  { padding-bottom: 0 !important; margin-bottom: 0 !important; }
        .cmp-columnas                 { margin-bottom: 0 !important; padding-bottom: 0 !important; }
        .cmp-paginacion-botones       { display: flex; align-items: center; gap: 6px; }
        .cmp-paginacion-botones button { border: 1px solid #ddd; background: #fff; border-radius: 6px; padding: 5px 10px; font-size: 12px; cursor: pointer; }
        .cmp-paginacion-botones button:disabled { opacity: 0.5; cursor: not-allowed; }
        .cmp-pagina-num               { border: 1px solid #ddd; border-radius: 6px; padding: 4px 10px; background: #f5f5f5; font-weight: 700; }
        .cmp-sin-resultados           { text-align: center; color: #999; padding: 20px; }

        /* ── Botón imprimir ── */
        .btn-imprimir { background-color: #17a2b8 !important; }

        /* ── Ticket/Factura PDF ── */
        .factura-contenedor {
            display: none; width: 320px; margin: auto;
            border: 1px solid #ccc; padding: 16px;
            background: #fff; font-family: Arial, sans-serif;
            font-size: 12px; line-height: 1.5; color: #000;
        }
        .factura-centro    { text-align: center; margin-bottom: 8px; }
        .factura-titulo    { font-size: 16px; font-weight: bold; margin: 0 0 2px; letter-spacing: 1px; }
        .factura-sep       { border: none; border-top: 1px dashed #999; margin: 8px 0; }
        .factura-fila      { display: flex; justify-content: space-between; margin: 2px 0; font-size: 11px; }
        .factura-fila-bold { display: flex; justify-content: space-between; margin: 2px 0; font-weight: bold; font-size: 12px; }
        .factura-tabla     { width: 100%; border-collapse: collapse; margin: 6px 0; font-size: 11px; }
        .factura-tabla th  { border-bottom: 1px solid #ccc; padding: 3px 4px; text-align: left; font-weight: bold; }
        .factura-tabla td  { padding: 3px 4px; border-bottom: 1px solid #f0f0f0; }
        .factura-gracias   { text-align: center; font-weight: bold; margin-top: 12px; font-size: 12px; }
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
                <li><a href="../Compras/listar.php" class="activo"><i data-lucide="shopping-bag"></i> Compras</a></li>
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
                <h1>Compras</h1>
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
                        case 'guardado': $toast_mensaje = 'Compra registrada correctamente'; break;
                        case 'anulado':  $toast_mensaje = 'Compra anulada correctamente';    break;
                        default:         $toast_mensaje = 'Operación realizada correctamente';
                    }
                } elseif (isset($_GET['error'])) {
                    $toast_tipo = 'error';
                    switch ($_GET['error']) {
                        case 'guardar':               $toast_mensaje = 'No se pudo registrar la compra. Intenta de nuevo';                  break;
                        case 'proveedor_invalido':    $toast_mensaje = 'Debes seleccionar un proveedor válido';                             break;
                        case 'comprobante_invalido':  $toast_mensaje = 'Debes seleccionar un tipo de comprobante válido';                   break;
                        case 'pago_invalido':         $toast_mensaje = 'Debes seleccionar un tipo de pago válido';                         break;
                        case 'carrito_vacio':         $toast_mensaje = 'Agrega al menos un producto a la compra';                          break;
                        case 'producto_invalido':     $toast_mensaje = 'Uno de los productos ya no está disponible en el sistema';          break;
                        case 'stock_insuficiente':    $toast_mensaje = 'No hay stock suficiente para revertir uno o más productos';         break;
                        case 'id_invalido':           $toast_mensaje = 'Compra no válida';                                                  break;
                        case 'ya_anulado':            $toast_mensaje = 'Esta compra ya estaba anulada';                                     break;
                        case 'accion_invalida':       $toast_mensaje = 'Acción no reconocida';                                              break;
                        default:                      $toast_mensaje = 'Ocurrió un error al procesar la solicitud';
                    }
                }
                ?>

                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Compras recientes</h2>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="prepararModalNuevaCompra(); abrirModal();">
                        + Nueva compra
                    </button>
                </div>

                <table class="tabla-estilizada">
                    <thead>
                        <tr>
                            <th>Fecha <span class="icono-orden">⇅</span></th>
                            <th>Proveedor <span class="icono-orden">⇅</span></th>
                            <th>Comprobante <span class="icono-orden">⇅</span></th>
                            <th>Total <span class="icono-orden">⇅</span></th>
                            <th>Estado <span class="icono-orden">⇅</span></th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($compras as $c): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($c['fecha']); ?></td>
                            <td><?php echo htmlspecialchars($c['nombre_proveedor']); ?></td>
                            <td><?php echo htmlspecialchars($c['comprobante']); ?></td>
                            <td>RD$ <?php echo number_format((float) $c['total'], 2); ?></td>
                            <td>
                                <?php if ($c['estado'] === 'Aceptado'): ?>
                                    <span class="badge badge-aceptado">Aceptado</span>
                                <?php else: ?>
                                    <span class="badge badge-anulado">Anulado</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <!-- Ver detalle -->
                                <a href="listar.php?ver=<?php echo (int) $c['id_compra']; ?>" class="btn-circulo btn-info" title="Ver detalle">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </a>
                                <!-- Imprimir factura -->
                                <a href="#" class="btn-circulo btn-imprimir" title="Imprimir factura"
                                   data-compra='<?php echo htmlspecialchars(json_encode($c), ENT_QUOTES, "UTF-8"); ?>'
                                   onclick="imprimirFactura(JSON.parse(this.getAttribute('data-compra'))); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="6 9 6 2 18 2 18 9"/>
                                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                                        <rect x="6" y="14" width="12" height="8"/>
                                    </svg>
                                </a>
                                <!-- Anular (solo si está Aceptado) -->
                                <?php if ($c['estado'] === 'Aceptado'): ?>
                                    <a href="#" class="btn-circulo btn-eliminar" title="Anular"
                                       onclick="abrirModalAnular(<?php echo (int) $c['id_compra']; ?>, '<?php echo htmlspecialchars($c['nombre_proveedor'], ENT_QUOTES); ?>'); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                            <path d="M18 6 6 18"/>
                                            <path d="M6 6l12 12"/>
                                        </svg>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- PAGINACIÓN -->
                <div class="paginacion">
                    <span class="paginacion-info">
                        Página <?php echo $pagina_actual; ?> de <?php echo $total_paginas; ?>
                        (<?php echo $total_compras; ?> compras en total)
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

            <!-- ═══════════════════════════════════════════════════════════════
                 MODAL: NUEVA COMPRA
            ═══════════════════════════════════════════════════════════════ -->
            <div class="modal-overlay" id="modalCompra">
                <div class="modal-caja cmp-modal-caja">
                    <div class="modal-header">
                        <h2>Nueva Compra</h2>
                        <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                    </div>

                    <form id="formCompra" action="../../procesos/procesar_compra.php" method="POST" class="form-modal">

                        <input type="hidden" name="accion"       value="guardar">
                        <input type="hidden" name="carrito_json" id="inputCarritoJson" value="">

                        <div class="fila-triple">
                            <!-- Proveedor -->
                            <div class="campo">
                                <label>Proveedor</label>
                                <select name="id_proveedor" id="campoProveedorCompra" required>
                                    <option value="">Seleccione...</option>
                                    <?php foreach ($lista_proveedores as $p): ?>
                                        <option value="<?php echo (int) $p['id_proveedor']; ?>">
                                            <?php echo htmlspecialchars($p['nombre_empresa']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <!-- Comprobante -->
                            <div class="campo">
                                <label>Comprobante</label>
                                <select name="comprobante" id="campoComprobante" required>
                                    <option value="">Seleccione...</option>
                                    <option value="Ticket">Ticket</option>
                                    <option value="Boleta">Boleta</option>
                                    <option value="Factura">Factura</option>
                                </select>
                            </div>
                            <!-- Tipo de pago -->
                            <div class="campo">
                                <label>Tipo de pago</label>
                                <select name="tipo_pago" id="campoTipoPagoCompra" required>
                                    <option value="">Seleccione...</option>
                                    <option value="Efectivo">Efectivo</option>
                                    <option value="Tarjeta">Tarjeta de Crédito/Débito</option>
                                    <option value="Transferencia">Transferencia</option>
                                </select>
                            </div>
                        </div>

                        <!-- Fecha -->
                        <div class="campo">
                            <label>Fecha</label>
                            <input type="date" name="fecha" id="campoFechaCompra"
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>

                        <!-- ── Columnas: catálogo | carrito ── -->
                        <div class="cmp-columnas">

                            <!-- CATÁLOGO DE PRODUCTOS -->
                            <div class="cmp-columna">
                                <h3>Catálogo de productos</h3>
                                <input type="text" id="buscadorCatalogo" class="cmp-buscador"
                                       placeholder="Buscar producto..." oninput="filtrarCatalogo()">

                                <div class="cmp-carrito-tabla-envoltorio">
                                    <table class="cmp-tabla-catalogo" id="tablaCatalogo">
                                        <thead>
                                            <tr>
                                                <th>Nombre</th>
                                                <th>Precio</th>
                                                <th>Foto</th>
                                                <th>Stock</th>
                                                <th>Opcion</th>
                                            </tr>
                                        </thead>
                                        <tbody id="catalogoCuerpo">
                                            <?php foreach ($lista_productos as $prod): ?>
                                            <tr class="fila-catalogo"
                                                data-nombre="<?php echo strtolower(htmlspecialchars($prod['nombre'])); ?>">
                                                <td><?php echo htmlspecialchars($prod['nombre']); ?></td>
                                                <td><?php echo number_format((float)$prod['precio'], 2, '.', ''); ?></td>
                                                <td>
                                                    <?php if (!empty($prod['foto'])): ?>
                                                        <img src="../../recursos/imagenes/productos/<?php echo htmlspecialchars($prod['foto']); ?>"
                                                             class="cmp-catalogo-foto" alt="">
                                                    <?php else: ?>
                                                        <div class="cmp-catalogo-foto-vacia">
                                                            <?php echo strtoupper(substr($prod['nombre'], 0, 1)); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="cmp-stock-badge"><?php echo (int) $prod['stock']; ?></span>
                                                </td>
                                                <td>
                                                    <div class="cmp-opcion">
                                                        <input type="number" min="1" value="1"
                                                               class="cmp-input-campo cmp-input-cantidad"
                                                               placeholder="Cant."
                                                               data-id="<?php echo (int) $prod['id_producto']; ?>">
                                                        <input type="number" min="0.01" step="0.01"
                                                               value="<?php echo number_format((float)$prod['precio'], 2, '.', ''); ?>"
                                                               class="cmp-input-campo cmp-input-costo"
                                                               placeholder="Costo unit."
                                                               data-id="<?php echo (int) $prod['id_producto']; ?>">
                                                        <button type="button"
                                                                class="cmp-btn-agregar"
                                                                data-id="<?php echo (int) $prod['id_producto']; ?>"
                                                                data-nombre="<?php echo htmlspecialchars($prod['nombre'], ENT_QUOTES); ?>"
                                                                data-foto="<?php echo htmlspecialchars($prod['foto'] ?? '', ENT_QUOTES); ?>"
                                                                onclick="agregarAlCarrito(this)">
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                                                <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/>
                                                                <path d="M3 6h18"/>
                                                                <path d="M16 10a4 4 0 0 1-8 0"/>
                                                            </svg>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    <div id="sinResultadosCatalogo" class="cmp-sin-resultados" style="display:none;">
                                        No se encontraron productos
                                    </div>
                                </div>

                                <!-- paginación del catálogo -->
                                <div class="cmp-paginacion">
                                    <span id="infoCatalogoPag"></span>
                                    <div class="cmp-paginacion-botones">
                                        <button type="button" id="btnCatAnterior" onclick="cambiarPagCatalogo(-1)">‹</button>
                                        <span class="cmp-pagina-num" id="numPagCatalogo">1</span>
                                        <button type="button" id="btnCatSiguiente" onclick="cambiarPagCatalogo(1)">›</button>
                                    </div>
                                </div>
                            </div>

                            <!-- CARRITO DE COMPRA -->
                            <div class="cmp-columna">
                                <h3>Artículos a comprar</h3>
                                <div class="cmp-buscador-espaciador"></div>

                                <div class="cmp-carrito-tabla-envoltorio">
                                    <table class="cmp-tabla-catalogo cmp-tabla-carrito">
                                        <thead>
                                            <tr>
                                                <th>Artículo</th>
                                                <th>Costo</th>
                                                <th>Cant.</th>
                                                <th>Subtotal</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody id="carritoLista"></tbody>
                                    </table>
                                </div>

                                <div class="cmp-total-caja">
                                    <span>TOTAL</span>
                                    <span>RD$ <span id="compraTotalTexto">0.00</span></span>
                                </div>
                            </div>
                        </div>

                        <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:8px;">
                            <button type="button" onclick="cerrarModal()"
                                    style="background:#d9435e; color:#fff; border:none; padding:9px 22px; border-radius:6px; cursor:pointer; font-size:14px; font-weight:600; width:auto !important;">
                                Cancelar
                            </button>
                            <button type="submit" onclick="return prepararEnvio()"
                                    style="background:#28a745; color:#fff; border:none; padding:9px 22px; border-radius:6px; cursor:pointer; font-size:14px; font-weight:600; width:auto !important;">
                                Guardar compra
                            </button>
                        </div>

                    </form>
                </div>
            </div>

            <!-- El modal de confirmar anular se crea desde JS con abrirModalAnular() -->

            <!-- ═══════════════════════════════════════════════════════════════
                 MODAL: VER DETALLE DE COMPRA
            ═══════════════════════════════════════════════════════════════ -->
            <div class="modal-overlay" id="modalInfo">
                <div class="modal-caja modal-caja-ancha">
                    <div class="modal-header">
                        <h2>Detalle de la Compra</h2>
                        <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                    </div>

                    <?php if ($compra_ver): ?>
                    <div class="detalle-cliente">

                        <!-- Fila 1: Proveedor · Fecha · Estado -->
                        <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:16px; margin-bottom:14px;">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Proveedor</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($compra_ver['nombre_proveedor']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Fecha</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($compra_ver['fecha']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Estado</span>
                                <span class="detalle-valor">
                                    <?php if ($compra_ver['estado'] === 'Aceptado'): ?>
                                        <span class="badge badge-aceptado">Aceptado</span>
                                    <?php else: ?>
                                        <span class="badge badge-anulado">Anulado</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>

                        <!-- Fila 2: Comprobante · Tipo de pago · Total -->
                        <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:16px; margin-bottom:18px;">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Comprobante</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($compra_ver['comprobante']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Tipo de pago</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($compra_ver['tipo_pago']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Total</span>
                                <span class="detalle-valor" style="font-weight:700; color:#1a1a2e; font-size:16px;">
                                    RD$ <?php echo number_format((float) $compra_ver['total'], 2); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Productos comprados -->
                        <h3 style="font-size:13px; font-weight:700; color:#2f6fed; text-transform:uppercase; letter-spacing:.5px; margin:0 0 10px;">Productos comprados</h3>
                        <table class="tabla-estilizada" style="margin-bottom:18px;">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th>Costo unit.</th>
                                    <th style="text-align:center;">Cantidad</th>
                                    <th style="text-align:right;">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($detalle_ver as $d): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($d['nombre_producto']); ?></td>
                                    <td>RD$ <?php echo number_format((float) $d['precio_unitario'], 2); ?></td>
                                    <td style="text-align:center;"><?php echo (int) $d['cantidad']; ?></td>
                                    <td style="text-align:right; font-weight:600;">RD$ <?php echo number_format((float) $d['subtotal'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <!-- Total -->
                        <div class="cmp-total-caja">
                            <span>TOTAL</span>
                            <span>RD$ <?php echo number_format((float) $compra_ver['total'], 2); ?></span>
                        </div>

                        <!-- Botones -->
                        <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:8px;">
                            <button type="button"
                                    onclick="cerrarModalInfo()"
                                    style="background:#d9435e; color:#fff; border:none; padding:9px 22px; border-radius:6px; cursor:pointer; font-size:14px; font-weight:600; width:auto !important;">
                                Cerrar
                            </button>
                            <button type="button"
                                    onclick="imprimirFactura(<?php echo htmlspecialchars(json_encode($compra_ver), ENT_QUOTES); ?>)"
                                    style="background:#17a2b8; color:#fff; border:none; padding:9px 22px; border-radius:6px; cursor:pointer; font-size:14px; font-weight:600; width:auto !important;">
                                🖨️ Imprimir factura
                            </button>
                        </div>

                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </main>
    </div>

    <script>
    // ── Datos PHP → JS ──────────────────────────────────────────────────────
    const COMPRAS_PAGINA = <?php echo json_encode($compras); ?>;
    const CAJERO_ACTUAL  = <?php echo json_encode($_SESSION['usuario']); ?>;

    // ── Carrito en memoria ───────────────────────────────────────────────────
    // Estructura: { id_producto, nombre_producto, foto, precio_compra, cantidad }
    let carrito = [];

    // ── Paginación del catálogo ──────────────────────────────────────────────
    const FILAS_POR_PAG = 4;
    let pagCatalogo     = 1;
    let filasVisibles   = [];   // filas después de filtrar

    function initCatalogo() {
        filasVisibles = Array.from(document.querySelectorAll('#catalogoCuerpo .fila-catalogo'));
        pagCatalogo   = 1;
        renderCatalogo();
    }

    function filtrarCatalogo() {
        const q = document.getElementById('buscadorCatalogo').value.toLowerCase();
        filasVisibles = Array.from(document.querySelectorAll('#catalogoCuerpo .fila-catalogo'))
            .filter(function (tr) { return tr.dataset.nombre.includes(q); });
        pagCatalogo = 1;
        renderCatalogo();
    }

    function renderCatalogo() {
        const total   = filasVisibles.length;
        const totalPag = Math.max(1, Math.ceil(total / FILAS_POR_PAG));
        if (pagCatalogo > totalPag) pagCatalogo = totalPag;

        const inicio = (pagCatalogo - 1) * FILAS_POR_PAG;
        const fin    = inicio + FILAS_POR_PAG;

        // Ocultamos/mostramos filas
        document.querySelectorAll('#catalogoCuerpo .fila-catalogo').forEach(function (tr) {
            tr.style.display = 'none';
        });
        filasVisibles.forEach(function (tr, i) {
            tr.style.display = (i >= inicio && i < fin) ? '' : 'none';
        });

        document.getElementById('sinResultadosCatalogo').style.display = (total === 0) ? '' : 'none';
        document.getElementById('numPagCatalogo').textContent     = pagCatalogo;
        document.getElementById('infoCatalogoPag').textContent    = total + ' producto(s)';
        document.getElementById('btnCatAnterior').disabled  = (pagCatalogo <= 1);
        document.getElementById('btnCatSiguiente').disabled = (pagCatalogo >= totalPag);
    }

    function cambiarPagCatalogo(delta) {
        pagCatalogo += delta;
        renderCatalogo();
    }

    // ── Carrito ──────────────────────────────────────────────────────────────
    function agregarAlCarrito(btn) {
        const id     = parseInt(btn.dataset.id);
        const nombre = btn.dataset.nombre;
        const foto   = btn.dataset.foto;

        const fila   = btn.closest('tr');
        const cant   = parseInt(fila.querySelector('.cmp-input-cantidad').value) || 1;
        const costo  = parseFloat(fila.querySelector('.cmp-input-costo').value)  || 0;

        if (cant <= 0) { mostrarAlerta('La cantidad debe ser mayor a 0', 'error'); return; }
        if (costo <= 0) { mostrarAlerta('El costo debe ser mayor a 0', 'error'); return; }

        const existente = carrito.find(function (i) { return i.id_producto === id; });
        if (existente) {
            existente.cantidad     += cant;
            existente.precio_compra = costo;
        } else {
            carrito.push({ id_producto: id, nombre_producto: nombre, foto: foto, precio_compra: costo, cantidad: cant });
        }
        renderCarrito();
    }

    function quitarDelCarrito(id) {
        carrito = carrito.filter(function (i) { return i.id_producto !== id; });
        renderCarrito();
    }

    function renderCarrito() {
        const tbody  = document.getElementById('carritoLista');
        tbody.innerHTML = '';
        let total = 0;

        carrito.forEach(function (item) {
            const subtotal = item.precio_compra * item.cantidad;
            total += subtotal;

            const fotoHtml = item.foto
                ? `<img src="../../recursos/imagenes/productos/${item.foto}" class="cmp-catalogo-foto" style="width:34px;height:34px;" alt="">`
                : `<div class="cmp-catalogo-foto-vacia" style="width:34px;height:34px;font-size:13px;">${item.nombre_producto.charAt(0).toUpperCase()}</div>`;

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td style="display:flex;align-items:center;gap:6px;height:78px;">
                    ${fotoHtml}
                    <span style="font-size:12px;font-weight:700;color:#1a1a2e;">${item.nombre_producto}</span>
                </td>
                <td>
                    <input type="number" min="0.01" step="0.01"
                           value="${item.precio_compra.toFixed(2)}"
                           class="cmp-precio-carrito"
                           onchange="actualizarCosto(${item.id_producto}, this.value)">
                </td>
                <td>
                    <input type="number" min="1"
                           value="${item.cantidad}"
                           class="cmp-cantidad-carrito"
                           onchange="actualizarCantidad(${item.id_producto}, this.value)">
                </td>
                <td style="font-size:13px;font-weight:600;">RD$ ${subtotal.toFixed(2)}</td>
                <td>
                    <button type="button" class="cmp-btn-quitar-fila"
                            onclick="quitarDelCarrito(${item.id_producto})">✕</button>
                </td>
            `;
            tbody.appendChild(tr);
        });

        document.getElementById('compraTotalTexto').textContent = total.toFixed(2);
    }

    function actualizarCantidad(id, val) {
        const item = carrito.find(function (i) { return i.id_producto === id; });
        if (item) { item.cantidad = Math.max(1, parseInt(val) || 1); renderCarrito(); }
    }

    function actualizarCosto(id, val) {
        const item = carrito.find(function (i) { return i.id_producto === id; });
        if (item) { item.precio_compra = Math.max(0.01, parseFloat(val) || 0.01); renderCarrito(); }
    }

    // ── Preparar envío ───────────────────────────────────────────────────────
    function prepararEnvio() {
        if (carrito.length === 0) {
            mostrarAlerta('Agrega al menos un producto a la compra', 'error');
            return false;
        }
        document.getElementById('inputCarritoJson').value = JSON.stringify(
            carrito.map(function (i) {
                return { id_producto: i.id_producto, cantidad: i.cantidad, precio_compra: i.precio_compra };
            })
        );
        return true;
    }

    // ── Modales ──────────────────────────────────────────────────────────────
    function prepararModalNuevaCompra() {
        carrito = [];
        renderCarrito();
        document.getElementById('campoProveedorCompra').value  = '';
        document.getElementById('campoComprobante').value      = '';
        document.getElementById('campoTipoPagoCompra').value   = '';
        document.getElementById('campoFechaCompra').value      = new Date().toISOString().slice(0, 10);
        document.getElementById('buscadorCatalogo').value      = '';
        initCatalogo();
    }

    function abrirModal() {
        const overlay = document.getElementById('modalCompra');
        overlay.classList.add('activo');
    }

    function cerrarModal() {
        document.getElementById('modalCompra').classList.remove('activo');
    }

    function abrirModalInfo() {
        document.getElementById('modalInfo').classList.add('activo');
    }

    function cerrarModalInfo() {
        document.getElementById('modalInfo').classList.remove('activo');
        const url = new URL(window.location);
        url.searchParams.delete('ver');
        window.history.replaceState({}, '', url);
    }

    function abrirModalAnular(id, nombreProveedor) {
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
                <h2 class="alerta-titulo">Anular compra</h2>
                <p class="alerta-mensaje">
                    ¿Seguro que deseas anular la compra de <strong>${nombreProveedor}</strong>?
                    El stock de los productos será revertido automáticamente.
                </p>
                <div class="modal-acciones modal-acciones-centradas">
                    <button type="button" class="btn-cancelar"   id="btnCancelarEstado">Cancelar</button>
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
            form.action = '../../procesos/procesar_compra.php';

            const inputAccion = document.createElement('input');
            inputAccion.type  = 'hidden';
            inputAccion.name  = 'accion';
            inputAccion.value = 'cambiar_estado';

            const inputId = document.createElement('input');
            inputId.type  = 'hidden';
            inputId.name  = 'id';
            inputId.value = id;

            form.appendChild(inputAccion);
            form.appendChild(inputId);
            document.body.appendChild(form);
            form.submit();
        });

        requestAnimationFrame(function () { overlay.classList.add('activo'); });
    }

    // ── Cierre por tecla Escape y clic en overlay ────────────────────────────
    document.getElementById('modalInfo').addEventListener('click', function (e) {
        if (e.target === this) cerrarModalInfo();
    });

    document.getElementById('modalCompra').addEventListener('click', function (e) {
        if (e.target === this) cerrarModal();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            cerrarModal();
            cerrarModalInfo();
            const m = document.getElementById('modalEstado');
            if (m) m.remove();
            cerrarModalAlerta();
        }
    });

    <?php if ($compra_ver): ?>
    abrirModalInfo();
    <?php endif; ?>

    // ── Alertas (éxito / error) ───────────────────────────────────────────────
    function mostrarAlerta(mensaje, tipo) {
        const existente = document.getElementById('modalAlerta');
        if (existente) existente.remove();

        const esExito   = (tipo === 'exito');
        const titulo    = esExito ? '¡Listo!' : 'Ups, algo salió mal';
        const colorSvg  = esExito ? '#28a745' : '#d9435e';
        const claseBtn  = esExito ? 'btn-continuar-exito' : 'btn-continuar-error';

        const iconoSvg  = esExito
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
        overlay.id        = 'modalAlerta';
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
        requestAnimationFrame(function () { overlay.classList.add('activo'); });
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

    // ── Imprimir Factura de Compra ─────────────────────────────────────────────
    function imprimirFactura(compra) {
        if (!compra || !compra.id_compra) {
            mostrarAlerta('No se puede imprimir: datos de la compra no disponibles.', 'error');
            return;
        }

        const ticket = document.getElementById('areaFactura');

        document.getElementById('fNro').textContent         = compra.id_compra;
        document.getElementById('fFecha').textContent       = compra.fecha || '';
        document.getElementById('fProveedor').textContent   = compra.nombre_proveedor || '';
        document.getElementById('fComprobante').textContent = compra.comprobante || '';
        document.getElementById('fPago').textContent        = compra.tipo_pago || '';
        document.getElementById('fTotal').textContent       = 'RD$ ' + parseFloat(compra.total || 0).toFixed(2);
        document.getElementById('fCajero').textContent      = CAJERO_ACTUAL;

        const tbodyFact = document.getElementById('fDetalle');
        tbodyFact.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#aaa;font-size:11px;">Cargando...</td></tr>';
        ticket.style.display = 'block';

        // Cargar detalle via fetch sin necesidad de abrir el modal
        fetch('obtener_detalle.php?id=' + compra.id_compra)
            .then(function(r) { return r.json(); })
            .then(function(detalle) {
                tbodyFact.innerHTML = '';
                if (detalle && detalle.length > 0) {
                    detalle.forEach(function(d) {
                        const fila = document.createElement('tr');
                        fila.innerHTML =
                            '<td>' + d.nombre_producto + '</td>' +
                            '<td style="text-align:right;">RD$ ' + parseFloat(d.precio_unitario).toFixed(2) + '</td>' +
                            '<td style="text-align:center;">' + d.cantidad + '</td>' +
                            '<td style="text-align:right;">RD$ ' + parseFloat(d.subtotal).toFixed(2) + '</td>';
                        tbodyFact.appendChild(fila);
                    });
                } else {
                    tbodyFact.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#888;">Sin productos</td></tr>';
                }
                generarPDFFactura(ticket, compra.id_compra);
            })
            .catch(function() {
                // Si falla el fetch, intentar con lo que hay en el DOM
                tbodyFact.innerHTML = '';
                const filasDet = document.querySelectorAll('#modalInfo .tabla-estilizada tbody tr');
                if (filasDet.length > 0) {
                    filasDet.forEach(function(tr) {
                        const tds = tr.querySelectorAll('td');
                        if (tds.length >= 4) {
                            const fila = document.createElement('tr');
                            fila.innerHTML =
                                '<td>' + tds[0].textContent.trim() + '</td>' +
                                '<td style="text-align:right;">' + tds[1].textContent.trim() + '</td>' +
                                '<td style="text-align:center;">' + tds[2].textContent.trim() + '</td>' +
                                '<td style="text-align:right;">' + tds[3].textContent.trim() + '</td>';
                            tbodyFact.appendChild(fila);
                        }
                    });
                }
                generarPDFFactura(ticket, compra.id_compra);
            });
    }

    function generarPDFFactura(ticket, id) {
        html2pdf().set({
            margin: 0,
            filename: 'factura_compra_' + id + '.pdf',
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true },
            jsPDF: { unit: 'mm', format: [90, 220], orientation: 'portrait' }
        }).from(ticket).outputPdf('blob')
          .then(function(blob) {
              ticket.style.display = 'none';
              // Abrir directamente en el navegador sin descargar
              const url = URL.createObjectURL(blob);
              window.open(url, '_blank');
          })
          .catch(function() {
              ticket.style.display = 'none';
              mostrarAlerta('No se pudo generar el PDF.', 'error');
          });
    }

    </script>

    <!-- FACTURA OCULTA PARA PDF -->
    <div id="areaFactura" class="factura-contenedor">
        <div class="factura-centro">
            <p class="factura-titulo"><?php echo htmlspecialchars(NEGOCIO_NOMBRE); ?></p>
            <p style="margin:2px 0;font-size:11px;">RUC: <?php echo htmlspecialchars(NEGOCIO_RUC); ?></p>
            <p style="margin:2px 0;font-size:11px;"><?php echo htmlspecialchars(NEGOCIO_DIRECCION); ?></p>
            <p style="margin:2px 0;font-size:11px;">Tel: <?php echo htmlspecialchars(NEGOCIO_TELEFONO); ?></p>
        </div>
        <hr class="factura-sep">
        <div class="factura-fila-bold"><span>FACTURA DE COMPRA NRO:</span><span id="fNro"></span></div>
        <hr class="factura-sep">
        <div class="factura-fila"><span>Proveedor:</span><span id="fProveedor"></span></div>
        <div class="factura-fila"><span>Fecha:</span><span id="fFecha"></span></div>
        <div class="factura-fila"><span>Comprobante:</span><span id="fComprobante"></span></div>
        <div class="factura-fila"><span>Tipo de pago:</span><span id="fPago"></span></div>
        <div class="factura-fila"><span>Cajero:</span><span id="fCajero"></span></div>
        <hr class="factura-sep">
        <table class="factura-tabla">
            <thead>
                <tr>
                    <th>Producto</th>
                    <th style="text-align:right;">Costo</th>
                    <th style="text-align:center;">Cant.</th>
                    <th style="text-align:right;">Subtotal</th>
                </tr>
            </thead>
            <tbody id="fDetalle"></tbody>
        </table>
        <hr class="factura-sep">
        <div class="factura-fila-bold"><span>TOTAL:</span><span id="fTotal"></span></div>
        <p class="factura-gracias">*** Gracias por su compra ***</p>
    </div>

    <script src="../../recursos/scripts/dashboard.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>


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