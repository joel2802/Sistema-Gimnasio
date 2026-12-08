<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

// ============================================
// DATOS DEL NEGOCIO PARA EL TICKET DE IMPRESIÓN
// (ajusta estos valores con los datos reales del gimnasio)
// ============================================
define('NEGOCIO_NOMBRE', 'MI GIMNASIO');
define('NEGOCIO_RUC', '000-0000000');
define('NEGOCIO_DIRECCION', 'Dirección del gimnasio');
define('NEGOCIO_TELEFONO', '000-000-0000');

// ============================================
// CONSULTA DE PLANES Y CLIENTES (para los selects del modal)
// ============================================
$sql_planes = "SELECT *, id_plan AS id FROM planes ORDER BY nombre ASC";
$res_planes = mysqli_query($conexion, $sql_planes);

$lista_planes = [];
if ($res_planes && mysqli_num_rows($res_planes) > 0) {
    while ($row = mysqli_fetch_assoc($res_planes)) {
        $lista_planes[] = $row;
    }
}

// Si estamos editando, necesitamos el id_cliente actual para no excluirlo aunque esté inactivo
$id_cliente_actual = null;
if (isset($_GET['editar'])) {
    $id_editar_temp = (int) $_GET['editar'];
    $res_temp = mysqli_query($conexion, "SELECT id_cliente FROM servicios WHERE id_servicio = $id_editar_temp");
    if ($res_temp && $fila_temp = mysqli_fetch_assoc($res_temp)) {
        $id_cliente_actual = (int) $fila_temp['id_cliente'];
    }
}

// Solo clientes Activos... pero si estamos editando, incluimos también
// el cliente que ya tenía asignado el servicio, aunque ahora esté Inactivo
// (si no, el combobox se vería sin ese cliente seleccionado al editar)
if ($id_cliente_actual) {
    $sql_clientes = "SELECT c.id_cliente AS id, p.nombre, CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido,
                             CONCAT(UPPER(LEFT(c.estado, 1)), LOWER(SUBSTRING(c.estado, 2))) AS estado
                      FROM clientes c
                      INNER JOIN persona p ON p.id_persona = c.id_persona
                      WHERE c.estado = 'activo' OR c.id_cliente = $id_cliente_actual
                      ORDER BY p.nombre ASC";
} else {
    $sql_clientes = "SELECT c.id_cliente AS id, p.nombre, CONCAT_WS(' ', p.apellido_p, p.apellido_m) AS apellido,
                             CONCAT(UPPER(LEFT(c.estado, 1)), LOWER(SUBSTRING(c.estado, 2))) AS estado
                      FROM clientes c
                      INNER JOIN persona p ON p.id_persona = c.id_persona
                      WHERE c.estado = 'activo'
                      ORDER BY p.nombre ASC";
}
$res_clientes = mysqli_query($conexion, $sql_clientes);

$lista_clientes = [];
if ($res_clientes && mysqli_num_rows($res_clientes) > 0) {
    while ($row = mysqli_fetch_assoc($res_clientes)) {
        $lista_clientes[] = $row;
    }
}

// ============================================
// PAGINACIÓN DE SERVICIOS
// ============================================
$servicios_por_pagina = 7;

$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) {
    $pagina_actual = 1;
}

$total_servicios = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM servicios"))['total'];
$total_paginas = (int) ceil($total_servicios / $servicios_por_pagina);
if ($total_paginas < 1) {
    $total_paginas = 1;
}

if ($pagina_actual > $total_paginas) {
    $pagina_actual = $total_paginas;
}

$offset = ($pagina_actual - 1) * $servicios_por_pagina;

$sql = "SELECT s.*, s.id_servicio AS id,
               pl.nombre AS nombre_plan,
               CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
               c.celular AS telefono_cliente, CONCAT(UPPER(LEFT(c.estado, 1)), LOWER(SUBSTRING(c.estado, 2))) AS estado_cliente
        FROM servicios s
        INNER JOIN planes pl ON s.id_plan = pl.id_plan
        INNER JOIN clientes c ON s.id_cliente = c.id_cliente
        INNER JOIN persona pe ON pe.id_persona = c.id_persona
        ORDER BY s.id_servicio DESC 
        LIMIT ? OFFSET ?";

$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "ii", $servicios_por_pagina, $offset);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$servicios = [];
$hoy = new DateTime('today');

while ($fila = mysqli_fetch_assoc($resultado)) {
    $fecha_venc = new DateTime($fila['fecha_vencimiento']);
    $diferencia = $hoy->diff($fecha_venc);
    $dias_restantes = (int) $diferencia->format("%r%a");
    $fila['dias_restantes'] = ($dias_restantes < 0) ? 0 : $dias_restantes;
    $fila['vencido'] = ($fecha_venc < $hoy);
    $servicios[] = $fila;
}

// ¿Estamos editando un servicio? (viene ?editar=ID en la URL)
$servicio_editar = null;
if (isset($_GET['editar'])) {
    $id_editar = (int) $_GET['editar'];

    $sql_editar = "SELECT *, id_servicio AS id FROM servicios WHERE id_servicio = ?";
    $stmt_editar = mysqli_prepare($conexion, $sql_editar);
    mysqli_stmt_bind_param($stmt_editar, "i", $id_editar);
    mysqli_stmt_execute($stmt_editar);
    $servicio_editar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_editar));

    // Lo realmente pagado y lo que falta vive en la cuenta por cobrar (Cobros).
    // Se muestra eso en el formulario, no el valor viejo de servicios.cancelo.
    $cxc_editar = null;
    if ($servicio_editar) {
        $stmt_cxc_ed = mysqli_prepare($conexion,
            "SELECT monto_total, monto_pagado, saldo_pendiente
               FROM cuentas_por_cobrar
              WHERE id_servicio = ?
              ORDER BY id_cuenta_por_cobrar DESC LIMIT 1");
        if ($stmt_cxc_ed) {
            mysqli_stmt_bind_param($stmt_cxc_ed, "i", $id_editar);
            mysqli_stmt_execute($stmt_cxc_ed);
            $cxc_editar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cxc_ed));
            mysqli_stmt_close($stmt_cxc_ed);
        }
        if ($cxc_editar) {
            $servicio_editar['cancelo'] = $cxc_editar['monto_pagado'];
        }
    }
}

// ¿Estamos viendo el detalle de un servicio? (viene ?ver=ID en la URL) - SOLO LECTURA
$servicio_ver = null;
if (isset($_GET['ver'])) {
    $id_ver = (int) $_GET['ver'];

    $sql_ver = "SELECT s.*, s.id_servicio AS id, pl.nombre AS nombre_plan,
                       CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
                       c.celular AS telefono_cliente, CONCAT(UPPER(LEFT(c.estado, 1)), LOWER(SUBSTRING(c.estado, 2))) AS estado_cliente
                FROM servicios s
                INNER JOIN planes pl ON s.id_plan = pl.id_plan
                INNER JOIN clientes c ON s.id_cliente = c.id_cliente
                INNER JOIN persona pe ON pe.id_persona = c.id_persona
                WHERE s.id_servicio = ?";
    $stmt_ver = mysqli_prepare($conexion, $sql_ver);
    mysqli_stmt_bind_param($stmt_ver, "i", $id_ver);
    mysqli_stmt_execute($stmt_ver);
    $servicio_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ver));

    if ($servicio_ver) {
        $fecha_venc_ver = new DateTime($servicio_ver['fecha_vencimiento']);
        $diferencia_ver = $hoy->diff($fecha_venc_ver);
        $dias_restantes_ver = (int) $diferencia_ver->format("%r%a");
        $servicio_ver['dias_restantes'] = ($dias_restantes_ver < 0) ? 0 : $dias_restantes_ver;
        $servicio_ver['vencido'] = ($fecha_venc_ver < $hoy);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Servicios - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* Estas clases son propias del listado de Servicios y no existen en dashboard.css */
        .badge-plan {
            background-color: #2f6fed;
            color: #fff;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: bold;
        }

        .btn-imprimir {
            background-color: #17a2b8;
        }

        .etiqueta-cliente-inactivo {
            display: inline-block;
            color: #d9435e;
            font-size: 11px;
            font-weight: 700;
            margin-left: 4px;
        }

        .badge-vencido {
            background-color: #f4b400;
            color: #1a1a2e;
        }

        .ticket-contenedor {
            display: none;
            width: 280px;
            margin: auto;
            border: 1px dashed #000;
            padding: 12px;
            background: #fff;
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            line-height: 1.5;
            color: #000;
        }

        .ticket-centro { text-align: center; }

        .ticket-titulo {
            margin: 0 0 4px;
            font-size: 15px;
            letter-spacing: 1px;
        }

        .ticket-linea { margin: 2px 0; }

        .ticket-separador {
            margin: 6px 0;
            text-align: center;
            letter-spacing: 1px;
        }

        .ticket-negrita { font-weight: bold; }

        .ticket-indent { padding-left: 12px; }

        .ticket-fila-monto {
            display: flex;
            justify-content: space-between;
            margin: 2px 0;
        }

        .ticket-total {
            font-weight: bold;
            font-size: 13px;
        }

        .ticket-nota {
            font-size: 10px;
            text-align: center;
            margin: 10px 0;
            line-height: 1.4;
        }

        .ticket-gracias {
            text-align: center;
            font-weight: bold;
            margin: 8px 0 4px;
        }

        .ticket-codigo-barras {
            text-align: center;
            font-size: 28px;
            letter-spacing: 2px;
            margin-top: 4px;
            overflow: hidden;
        }
        /* Ya no se usa @media print: el ticket ahora se descarga
           directo como PDF con html2pdf.js, sin pasar por el
           diálogo de impresión del navegador. */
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
                        <li><a href="../Servicios/listar.php" class="activo"><i data-lucide="wrench"></i> Servicios</a></li>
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
                <h1>Mantenimiento de Servicios</h1>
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
                        case 'guardado':
                            $toast_mensaje = 'Servicio guardado correctamente';
                            break;
                        case 'actualizado':
                            $toast_mensaje = 'Servicio actualizado correctamente';
                            break;
                        case 'desactivado':
                            $toast_mensaje = 'Servicio desactivado correctamente';
                            break;
                        case 'reactivado':
                            $toast_mensaje = 'Servicio reactivado correctamente';
                            break;
                        default:
                            $toast_mensaje = 'Servicio guardado correctamente';
                    }
                } elseif (isset($_GET['error'])) {
                    $toast_tipo = 'error';
                    switch ($_GET['error']) {
                        case 'guardar':
                            $toast_mensaje = 'No se pudo guardar el servicio. Intenta de nuevo';
                            break;
                        case 'campos_vacios':
                            $toast_mensaje = 'Todos los campos obligatorios deben estar completos';
                            break;
                        case 'plan_invalido':
                            $toast_mensaje = 'Debes seleccionar un plan válido';
                            break;
                        case 'cliente_invalido':
                            $toast_mensaje = 'Debes seleccionar un cliente válido';
                            break;
                        case 'cliente_inactivo':
                            $toast_mensaje = 'No puedes asignar un cliente inactivo a un nuevo servicio';
                            break;
                        case 'servicio_duplicado':
                            $toast_mensaje = 'Este cliente ya tiene un servicio activo registrado. Desactívalo antes de crear uno nuevo';
                            break;
                        case 'fecha_invalida':
                            $toast_mensaje = 'La fecha de vencimiento no puede ser anterior a la fecha de inicio';
                            break;
                        case 'metodo_invalido':
                            $toast_mensaje = 'El método de pago no es válido';
                            break;
                        case 'cancelo_invalido':
                            $toast_mensaje = 'El monto pagado debe ser un número válido (puede ser 0)';
                            break;
                        case 'cancelo_excede':
                            $toast_mensaje = 'El abono no puede ser mayor que lo que falta por pagar';
                            break;
                        case 'estado_invalido':
                            $toast_mensaje = 'El estado enviado no es válido';
                            break;
                        case 'id_invalido':
                            $toast_mensaje = 'Servicio no válido';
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
                        <h2>Servicios registrados</h2>
                    </div>
                    <button type="button" class="btn-nuevo" onclick="prepararModalNuevo(); abrirModal();">
                        + Nuevo servicio
                    </button>
                </div>

                <table class="tabla-estilizada">
                    <thead>
                        <tr>
                            <th>Plan <span class="icono-orden">⇅</span></th>
                            <th>Cliente <span class="icono-orden">⇅</span></th>
                            <th>Periodo <span class="icono-orden">⇅</span></th>
                            <th>Días restantes <span class="icono-orden">⇅</span></th>
                            <th>Estado <span class="icono-orden">⇅</span></th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($servicios as $s): ?>
                        <tr>
                            <td><span class="badge-plan"><?php echo htmlspecialchars(strtoupper($s['nombre_plan'])); ?></span></td>
                            <td>
                                <?php echo htmlspecialchars($s['nombre_cliente']); ?>
                                <?php if (($s['estado_cliente'] ?? '') === 'Inactivo'): ?>
                                    <span class="etiqueta-cliente-inactivo">(Inactivo)</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($s['fecha_inicio'] . ' - ' . $s['fecha_vencimiento']); ?></td>
                            <td><strong><?php echo $s['dias_restantes']; ?></strong></td>
                            <td>
                                <?php if ($s['estado'] === 'Inactivo'): ?>
                                    <span class="badge badge-inactivo">Inactivo</span>
                                <?php elseif ($s['vencido']): ?>
                                    <span class="badge badge-vencido">Vencido</span>
                                <?php else: ?>
                                    <span class="badge badge-activo">Activo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="listar.php?editar=<?php echo $s['id']; ?>" class="btn-circulo btn-editar" title="Editar"
                                   onclick="return validarAntesDeEditarServicio('<?php echo htmlspecialchars($s['estado_cliente'] ?? 'Activo', ENT_QUOTES); ?>', '<?php echo htmlspecialchars($s['nombre_cliente'], ENT_QUOTES); ?>');">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 20h9"/>
                                        <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                    </svg>
                                </a>
                                <?php if ($s['estado'] === 'Activo'): ?>
                                    <a href="#" class="btn-circulo btn-eliminar" title="Desactivar"
                                       onclick="abrirModalEstado(<?php echo $s['id']; ?>, '<?php echo htmlspecialchars($s['nombre_cliente'], ENT_QUOTES); ?>', 'Inactivo'); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                            <path d="M18 6 6 18"/>
                                            <path d="M6 6l12 12"/>
                                        </svg>
                                    </a>
                                <?php else: ?>
                                    <a href="#" class="btn-circulo btn-reactivar" title="Reactivar"
                                       onclick="intentarReactivarServicio(<?php echo $s['id']; ?>, '<?php echo htmlspecialchars($s['nombre_cliente'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($s['estado_cliente'] ?? 'Activo', ENT_QUOTES); ?>'); return false;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M20 6 9 17l-5-5"/>
                                        </svg>
                                    </a>
                                <?php endif; ?>
                                <a href="listar.php?ver=<?php echo $s['id']; ?>" class="btn-circulo btn-info" title="Ver detalle">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10"/>
                                        <line x1="12" y1="11" x2="12" y2="16"/>
                                        <circle cx="12" cy="7.5" r="0.6" fill="currentColor" stroke="none"/>
                                    </svg>
                                </a>
                                <a href="#" class="btn-circulo btn-imprimir" title="Imprimir factura"
                                   data-servicio='<?php echo htmlspecialchars(json_encode($s), ENT_QUOTES, 'UTF-8'); ?>'
                                   onclick="imprimirTicket(JSON.parse(this.getAttribute('data-servicio'))); return false;">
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
                        (<?php echo $total_servicios; ?> servicios en total)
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

            <!-- MODAL: NUEVO / EDITAR SERVICIO -->
            <div class="modal-overlay" id="modalServicio">
                <div class="modal-caja modal-caja-ancha">
                    <div class="modal-header">
                        <h2 id="tituloModalServicio"><?php echo $servicio_editar ? 'Editar Servicio' : 'Nuevo Servicio'; ?></h2>
                        <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
                    </div>

                    <form id="formServicio" action="../../procesos/procesar_servicio.php"
                          method="POST" class="form-modal">

                        <input type="hidden" name="accion" id="inputAccion" value="<?php echo $servicio_editar ? 'actualizar' : 'guardar'; ?>">

                        <?php if ($servicio_editar): ?>
                            <input type="hidden" name="id" id="inputServicioId" value="<?php echo $servicio_editar['id']; ?>">
                        <?php endif; ?>

                        <div class="fila-triple">
                            <div class="campo">
                                <label>Plan</label>
                                <select name="id_plan" id="campoPlan" required onchange="actualizarPrecioPlan(this)">
                                    <option value="">Seleccione...</option>
                                    <?php foreach ($lista_planes as $p): ?>
                                        <option value="<?php echo $p['id']; ?>" data-precio="<?php echo $p['precio'] ?? 0; ?>"
                                            <?php echo ($servicio_editar && $servicio_editar['id_plan'] == $p['id']) ? 'selected' : ''; ?>>
                                            <?php
                                                $precio_p = isset($p['precio']) ? ' (RD$ ' . number_format((float) $p['precio'], 2) . ')' : '';
                                                echo htmlspecialchars($p['nombre'] . $precio_p);
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Cliente</label>
                                <select name="id_cliente" id="campoCliente" required>
                                    <option value="">Seleccione...</option>
                                    <?php foreach ($lista_clientes as $c): ?>
                                        <option value="<?php echo $c['id']; ?>"
                                            <?php echo ($servicio_editar && $servicio_editar['id_cliente'] == $c['id']) ? 'selected' : ''; ?>>
                                            <?php
                                                $nombre_opcion = $c['nombre'] . ' ' . $c['apellido'];
                                                if ($c['estado'] === 'Inactivo') {
                                                    $nombre_opcion .= ' (Inactivo)';
                                                }
                                                echo htmlspecialchars($nombre_opcion);
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Estado</label>
                                <select name="estado" id="campoEstado" required>
                                    <option value="Activo" <?php echo ($servicio_editar && $servicio_editar['estado'] === 'Activo') ? 'selected' : ''; ?>>Activo</option>
                                    <option value="Inactivo" <?php echo ($servicio_editar && $servicio_editar['estado'] === 'Inactivo') ? 'selected' : ''; ?>>Inactivo</option>
                                </select>
                            </div>
                        </div>

                        <div class="fila-doble">
                            <div class="campo">
                                <label>Fecha de inicio</label>
                                <input type="date" name="fecha_inicio" id="campoFechaInicio"
                                       value="<?php echo $servicio_editar ? $servicio_editar['fecha_inicio'] : date('Y-m-d'); ?>" required>
                            </div>
                            <div class="campo">
                                <label>Fecha de vencimiento</label>
                                <input type="date" name="fecha_vencimiento" id="campoFechaVencimiento"
                                       value="<?php echo $servicio_editar ? $servicio_editar['fecha_vencimiento'] : date('Y-m-d', strtotime('+1 month')); ?>" required>
                            </div>
                        </div>

                        <div class="fila-doble">
                            <div class="campo">
                                <label>Método de pago</label>
                                <select name="metodo_pago" id="campoMetodoPago" required>
                                    <option value="">Seleccione...</option>
                                    <option value="Efectivo" <?php echo ($servicio_editar && $servicio_editar['metodo_pago'] === 'Efectivo') ? 'selected' : ''; ?>>Efectivo</option>
                                    <option value="Tarjeta" <?php echo ($servicio_editar && $servicio_editar['metodo_pago'] === 'Tarjeta') ? 'selected' : ''; ?>>Tarjeta de Crédito/Débito</option>
                                    <option value="Transferencia" <?php echo ($servicio_editar && $servicio_editar['metodo_pago'] === 'Transferencia') ? 'selected' : ''; ?>>Transferencia</option>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Monto a pagar hoy <small style="color:#888; font-weight:normal;">(abono nuevo; 0 si no paga nada)</small></label>
                                <input type="number" step="0.01" min="0" name="cancelo" id="campoCancelo" placeholder="0.00"
                                       value="0.00">
                                <small id="hintPrecioPlan" style="color:#2f6fed; font-size:12px; display:none; margin-top:3px;"></small>
                            </div>
                        </div>

                        <div class="modal-acciones">
                            <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                            <button type="submit" class="btn-guardar">
                                <span id="textoBotonGuardar"><?php echo $servicio_editar ? 'Actualizar servicio' : 'Guardar servicio'; ?></span>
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
                        <h2>Detalle del Servicio</h2>
                        <span class="modal-cerrar" onclick="cerrarModalInfo()">&times;</span>
                    </div>

                    <?php if ($servicio_ver): ?>
                    <div class="detalle-cliente">

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Cliente</span>
                                <span class="detalle-valor">
                                    <?php echo htmlspecialchars($servicio_ver['nombre_cliente']); ?>
                                    <?php if (($servicio_ver['estado_cliente'] ?? '') === 'Inactivo'): ?>
                                        <span class="etiqueta-cliente-inactivo">(Inactivo)</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Teléfono</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($servicio_ver['telefono_cliente'] ?? '—'); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Estado</span>
                                <span class="detalle-valor">
                                    <?php if ($servicio_ver['estado'] === 'Inactivo'): ?>
                                        <span class="badge badge-inactivo">Inactivo</span>
                                    <?php elseif ($servicio_ver['vencido']): ?>
                                        <span class="badge badge-vencido">Vencido</span>
                                    <?php else: ?>
                                        <span class="badge badge-activo">Activo</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Plan</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($servicio_ver['nombre_plan']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Fecha de inicio</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($servicio_ver['fecha_inicio']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Fecha de vencimiento</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($servicio_ver['fecha_vencimiento']); ?></span>
                            </div>
                        </div>

                        <div class="fila-triple">
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Método de pago</span>
                                <span class="detalle-valor"><?php echo htmlspecialchars($servicio_ver['metodo_pago']); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Monto pagado</span>
                                <span class="detalle-valor">RD$ <?php echo number_format((float) $servicio_ver['cancelo'], 2); ?></span>
                            </div>
                            <div class="detalle-fila">
                                <span class="detalle-etiqueta">Días restantes</span>
                                <span class="detalle-valor"><?php echo (int) $servicio_ver['dias_restantes']; ?></span>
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

    <!-- TICKET OCULTO PARA IMPRESIÓN
         (a propósito FUERA de .layout / <main>: la regla @media print oculta
         "body > *:not(#areaTicket)", es decir, solo hijos DIRECTOS de <body>.
         Si el ticket quedara anidado dentro de .layout, al ocultar .layout
         se ocultaría también el ticket con él, y la impresión salía en blanco.) -->
    <div id="areaTicket" class="ticket-contenedor">

        <div class="ticket-centro">
            <h3 class="ticket-titulo"><?php echo htmlspecialchars(NEGOCIO_NOMBRE); ?></h3>
            <p class="ticket-linea">RUC: <?php echo htmlspecialchars(NEGOCIO_RUC); ?></p>
            <p class="ticket-linea">Dirección: <?php echo htmlspecialchars(NEGOCIO_DIRECCION); ?></p>
            <p class="ticket-linea">Teléfono: <?php echo htmlspecialchars(NEGOCIO_TELEFONO); ?></p>
        </div>

        <p class="ticket-separador">--------------------------------</p>

        <p class="ticket-linea">Fecha: <span id="tFecha"></span></p>
        <p class="ticket-linea">Caja Nro: <span id="tCaja">1</span></p>
        <p class="ticket-linea">Cajero: <span id="tCajero"></span></p>
        <p class="ticket-linea ticket-negrita">FACTURA NRO: <span id="tTicketNro"></span></p>

        <p class="ticket-separador">--------------------------------</p>

        <p class="ticket-linea">Cliente: <span id="tCliente"></span></p>
        <p class="ticket-linea">Teléfono: <span id="tTelefonoCliente"></span></p>

        <p class="ticket-separador">--------------------------------</p>

        <p class="ticket-linea ticket-negrita">Servicio</p>
        <p class="ticket-linea ticket-indent" id="tServicio"></p>
        <p class="ticket-linea ticket-indent" id="tPeriodoInicio"></p>
        <p class="ticket-linea ticket-indent" id="tPeriodoFin"></p>

        <p class="ticket-separador">--------------------------------</p>

        <div class="ticket-fila-monto">
            <span>SUBTOTAL</span>
            <span>RD$ <span id="tSubtotal"></span></span>
        </div>
        <div class="ticket-fila-monto">
            <span>IVA (0%)</span>
            <span>RD$ <span id="tIva">0.00</span></span>
        </div>

        <p class="ticket-separador">--------------------------------</p>

        <div class="ticket-fila-monto ticket-total">
            <span>TOTAL A PAGAR</span>
            <span>RD$ <span id="tTotal"></span></span>
        </div>

        <p class="ticket-nota">*** Precios de productos incluyen impuestos.
        Para poder realizar un reclamo o devolución
        debe de presentar este ticket ***</p>

        <p class="ticket-gracias">Gracias por su compra</p>

        <div class="ticket-codigo-barras">||| || |||| | || ||| | |||| ||</div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="../../recursos/scripts/dashboard.js"></script>
    <script>
        // Datos reales de la cuenta por cobrar del servicio que se está editando (o null)
        const CXC_EDIT = <?php echo ($servicio_editar && !empty($cxc_editar))
            ? json_encode([
                'plan'   => (int) $servicio_editar['id_plan'],
                'total'  => (float) $cxc_editar['monto_total'],
                'pagado' => (float) $cxc_editar['monto_pagado'],
                'saldo'  => (float) $cxc_editar['saldo_pendiente'],
              ])
            : 'null'; ?>;

        // Periodo original del servicio que se edita (para detectar una renovación)
        const SRV_EDIT = <?php echo $servicio_editar
            ? json_encode([
                'inicio' => $servicio_editar['fecha_inicio'],
                'fin'    => $servicio_editar['fecha_vencimiento'],
              ])
            : 'null'; ?>;
        const HOY_ISO = <?php echo json_encode(date('Y-m-d')); ?>;
        let eraRenovacion = false;

        // Renovación = periodo nuevo que empieza donde terminaba el anterior (o después),
        // o servicio ya vencido al que se le extiende el vencimiento.
        function esRenovacionForm() {
            if (!SRV_EDIT || document.getElementById('inputAccion').value !== 'actualizar') return false;
            const ini = document.getElementById('campoFechaInicio').value;
            const fin = document.getElementById('campoFechaVencimiento').value;
            if (!ini || !fin) return false;
            const cambio = (ini !== SRV_EDIT.inicio || fin !== SRV_EDIT.fin);
            const vencido = SRV_EDIT.fin < HOY_ISO;
            return cambio && (ini >= SRV_EDIT.fin || (vencido && fin > SRV_EDIT.fin));
        }

        function revisarRenovacion() {
            const renov = esRenovacionForm();
            const cancelo = document.getElementById('campoCancelo');
            if (renov !== eraRenovacion && cancelo) {
                cancelo.value = '0.00'; // el abono se escribe de nuevo al cambiar de periodo
            }
            eraRenovacion = renov;
            actualizarPrecioPlan(document.getElementById('campoPlan'));
        }

        function actualizarPrecioPlan(select) {
            const opt      = select.options[select.selectedIndex];
            const precio   = parseFloat(opt.getAttribute('data-precio') || 0);
            const hint     = document.getElementById('hintPrecioPlan');
            const cancelo  = document.getElementById('campoCancelo');

            // Tope = precio del plan. Si se conserva el plan que ya tiene cuenta por cobrar,
            // el tope es el total de esa cuenta (no puede pagarse más de lo que se debe).
            const renovacion = esRenovacionForm();
            const mismoPlan = !renovacion && CXC_EDIT && String(select.value) === String(CXC_EDIT.plan);
            const topeTotal = mismoPlan ? Math.max(precio, CXC_EDIT.total) : precio;
            // El campo es un ABONO nuevo: máximo = lo que falta por pagar del periodo actual.
            // En renovación o servicio nuevo, el máximo es el precio completo.
            const yaPagado = (!renovacion && CXC_EDIT) ? CXC_EDIT.pagado : 0;
            const tope = Math.max(0, topeTotal - yaPagado);

            if (cancelo) {
                if (topeTotal > 0) {
                    cancelo.max = tope.toFixed(2);
                    if (parseFloat(cancelo.value || 0) > tope) {
                        cancelo.value = tope.toFixed(2);
                    }
                } else {
                    cancelo.removeAttribute('max');
                }
            }

            if (hint) {
                if (topeTotal > 0) {
                    let texto = 'Precio del plan: RD$ ' + precio.toFixed(2);
                    if (renovacion) {
                        texto += ' · Renovación: periodo nuevo, escribe cuánto paga hoy';
                    } else if (mismoPlan) {
                        texto += ' · Ya pagado: RD$ ' + CXC_EDIT.pagado.toFixed(2) +
                                 ' · Pendiente: RD$ ' + tope.toFixed(2);
                    }
                    hint.textContent = texto;
                    hint.style.display = 'block';
                } else {
                    hint.style.display = 'none';
                }
            }
        }

        // Limita lo que se escribe a mano en "Monto pagado hoy"
        document.addEventListener('DOMContentLoaded', function () {
            const plan    = document.getElementById('campoPlan');
            const cancelo = document.getElementById('campoCancelo');
            if (!plan || !cancelo) return;

            cancelo.addEventListener('input', function () {
                if (cancelo.max === '') return;
                const max = parseFloat(cancelo.max);
                if (parseFloat(cancelo.value || 0) > max) {
                    cancelo.value = max.toFixed(2);
                    if (typeof mostrarAlerta === 'function') {
                        mostrarAlerta('El abono no puede ser mayor que lo que falta por pagar (máximo RD$ ' + max.toFixed(2) + ')', 'error');
                    }
                }
            });

            document.getElementById('campoFechaInicio').addEventListener('change', revisarRenovacion);
            document.getElementById('campoFechaVencimiento').addEventListener('change', revisarRenovacion);

            // Al abrir el modal de edición, aplicar el límite del plan actual
            if (plan.value) actualizarPrecioPlan(plan);
        });

        function prepararModalNuevo() {
            document.getElementById('tituloModalServicio').textContent = 'Nuevo Servicio';
            document.getElementById('textoBotonGuardar').textContent = 'Guardar servicio';
            document.getElementById('inputAccion').value = 'guardar';

            // Quitar el id del servicio que se estaba editando
            const inputId = document.getElementById('inputServicioId');
            if (inputId) inputId.remove();

            // Si la página se abrió con ?editar=ID, quitarlo de la URL
            const url = new URL(window.location);
            if (url.searchParams.has('editar')) {
                url.searchParams.delete('editar');
                window.history.replaceState({}, '', url);
            }

            // OJO: form.reset() NO sirve aquí, porque vuelve a los valores que PHP
            // dejó escritos al cargar la página (los del servicio en edición).
            // Se limpia campo por campo.
            const fmt = function (d) {
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            };
            const hoy = new Date();
            const venc = new Date(hoy.getFullYear(), hoy.getMonth() + 1, hoy.getDate());

            document.getElementById('campoPlan').value = '';
            document.getElementById('campoCliente').value = '';
            document.getElementById('campoEstado').value = 'Activo';
            document.getElementById('campoFechaInicio').value = fmt(hoy);
            document.getElementById('campoFechaVencimiento').value = fmt(venc);
            document.getElementById('campoMetodoPago').value = '';

            const cancelo = document.getElementById('campoCancelo');
            cancelo.value = '0.00';
            cancelo.removeAttribute('max');

            const hint = document.getElementById('hintPrecioPlan');
            if (hint) { hint.textContent = ''; hint.style.display = 'none'; }
        }

        function abrirModal() {
            document.getElementById('modalServicio').classList.add('activo');
        }

        function cerrarModal() {
            document.getElementById('modalServicio').classList.remove('activo');

            const url = new URL(window.location);
            if (url.searchParams.has('editar')) {
                url.searchParams.delete('editar');
                window.history.replaceState({}, '', url);
            }
        }

        // Antes de EDITAR un servicio (lo que incluye poder mover las fechas de
        // inicio/vencimiento, es decir "renovar" la membresía) verificamos que
        // el cliente esté Activo. Si está Inactivo, ni siquiera dejamos entrar
        // al modal de edición: se debe reactivar el cliente primero.
        function validarAntesDeEditarServicio(estadoCliente, nombreCliente) {
            if (estadoCliente === 'Inactivo') {
                mostrarAlerta(
                    'El cliente <strong>' + nombreCliente + '</strong> se encuentra inactivo. ' +
                    'Primero debes reactivarlo desde el mantenimiento de Clientes antes de poder editar o renovar este servicio.',
                    'error'
                );
                return false; // cancela la navegación al enlace (no abre ?editar=ID)
            }
            return true; // deja que el enlace navegue normalmente
        }

        // Antes de reactivar un servicio, verificamos que el cliente esté Activo.
        // Si el cliente está Inactivo, no dejamos ni abrir el modal de confirmación:
        // mostramos un aviso explicando que primero debe reactivarse el cliente
        // desde el mantenimiento de Clientes.
        function intentarReactivarServicio(id, nombreCliente, estadoCliente) {
            if (estadoCliente === 'Inactivo') {
                mostrarAlerta(
                    'El cliente <strong>' + nombreCliente + '</strong> se encuentra inactivo. ' +
                    'Primero debes reactivarlo desde el mantenimiento de Clientes antes de poder reactivar este servicio.',
                    'error'
                );
                return;
            }

            abrirModalEstado(id, nombreCliente, 'Activo');
        }

        function abrirModalEstado(id, nombre, nuevoEstado) {

            const existente = document.getElementById('modalEstado');
            if (existente) {
                existente.remove();
            }

            const esDesactivar = (nuevoEstado === 'Inactivo');

            const titulo = esDesactivar ? 'Desactivar servicio' : 'Reactivar servicio';
            const texto = esDesactivar
                ? `¿Seguro que deseas desactivar el servicio de <strong>${nombre}</strong>? No se eliminará, solo quedará marcado como <strong>Inactivo</strong>.`
                : `¿Deseas reactivar el servicio de <strong>${nombre}</strong>? Volverá a aparecer como <strong>Activo</strong>.`;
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
                form.action = '../../procesos/procesar_servicio.php';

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

        document.getElementById('modalServicio').addEventListener('click', function (e) {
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

        const CAJERO_ACTUAL = <?php echo json_encode($_SESSION['usuario']); ?>;

        let facturando = false;

        // Primero se guarda la factura en la BD (facturas + factura_detalle) y con
        // el número que devuelve el servidor se genera el PDF.
        function imprimirTicket(servicio) {
            if (facturando) return;
            facturando = true;

            const datos = new FormData();
            datos.append('accion', 'facturar');
            datos.append('id', servicio.id);

            fetch('../../procesos/procesar_servicio.php', {
                method: 'POST',
                body: datos,
                credentials: 'same-origin'
            })
            .then(function (r) { return r.json(); })
            .then(function (resp) {
                if (!resp.ok) {
                    facturando = false;
                    mostrarAlerta(resp.mensaje || 'No se pudo generar la factura', 'error');
                    return;
                }
                generarPdfFactura(servicio, resp);
            })
            .catch(function () {
                facturando = false;
                mostrarAlerta('No se pudo generar la factura. Intenta de nuevo', 'error');
            });
        }

        function generarPdfFactura(servicio, factura) {
            const monto = parseFloat(factura.monto || 0);
            const fecha = new Date(String(factura.fecha_emision).replace(' ', 'T'));

            document.getElementById('tFecha').textContent = fecha.toLocaleDateString('es-DO');
            document.getElementById('tCajero').textContent = CAJERO_ACTUAL;
            document.getElementById('tTicketNro').textContent = factura.numero || '';

            document.getElementById('tCliente').textContent = (servicio.nombre_cliente || '').toUpperCase();
            document.getElementById('tTelefonoCliente').textContent = servicio.telefono_cliente || '—';

            document.getElementById('tServicio').textContent = servicio.nombre_plan || '';
            document.getElementById('tPeriodoInicio').textContent = servicio.fecha_inicio || '';
            document.getElementById('tPeriodoFin').textContent = servicio.fecha_vencimiento || '';

            document.getElementById('tSubtotal').textContent = monto.toFixed(2);
            document.getElementById('tTotal').textContent = monto.toFixed(2);

            const ticket = document.getElementById('areaTicket');
            ticket.style.display = 'block';

            const opciones = {
                margin: 0,
                filename: 'factura_' + (factura.numero || servicio.id) + '.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true },
                jsPDF: { unit: 'mm', format: [80, 200], orientation: 'portrait' }
            };

            html2pdf().set(opciones).from(ticket).save().then(function () {
                ticket.style.display = 'none';
                facturando = false;
            }).catch(function () {
                ticket.style.display = 'none';
                facturando = false;
                mostrarAlerta('La factura se guardó, pero no se pudo generar el PDF. Intenta imprimirla de nuevo', 'error');
            });
        }

        <?php if ($servicio_editar): ?>
        abrirModal();
        <?php endif; ?>

        <?php if ($servicio_ver): ?>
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