<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

// Que mysqli lance excepciones: así el try/catch + rollback funciona siempre
// (en PHP < 8.1 los errores de SQL pasaban en silencio).
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const URL_LISTADO = "../Mantenimientos/Compras/listar.php";

function volver(string $parametro): void
{
    header("Location: " . URL_LISTADO . "?" . $parametro);
    exit();
}

$accion = $_POST['accion'] ?? '';

// ============================================
// GUARDAR NUEVA COMPRA
// ============================================
if ($accion === 'guardar') {

    $id_proveedor = isset($_POST['id_proveedor']) ? (int) $_POST['id_proveedor'] : 0;
    $comprobante  = trim($_POST['comprobante'] ?? '');
    $tipo_pago    = trim($_POST['tipo_pago']   ?? '');
    $fecha        = trim($_POST['fecha']       ?? '');
    $carrito_json = $_POST['carrito_json']     ?? '[]';

    $comprobantes_validos = ['Ticket', 'Boleta', 'Factura'];
    $pagos_validos        = ['Efectivo', 'Tarjeta', 'Transferencia'];

    if ($id_proveedor <= 0) {
        volver("error=proveedor_invalido");
    }

    // El proveedor debe existir y estar activo
    $stmt_prov = mysqli_prepare($conexion, "SELECT id_proveedor FROM proveedores WHERE id_proveedor = ? AND estado = 'Activo'");
    mysqli_stmt_bind_param($stmt_prov, "i", $id_proveedor);
    mysqli_stmt_execute($stmt_prov);
    if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_prov))) {
        volver("error=proveedor_invalido");
    }
    mysqli_stmt_close($stmt_prov);

    if (!in_array($comprobante, $comprobantes_validos, true)) {
        volver("error=comprobante_invalido");
    }

    if (!in_array($tipo_pago, $pagos_validos, true)) {
        volver("error=pago_invalido");
    }

    // Fecha: si viene vacía o con formato inválido, usamos hoy
    $f = DateTime::createFromFormat('Y-m-d', $fecha);
    if ($fecha === '' || !$f || $f->format('Y-m-d') !== $fecha) {
        $fecha = date('Y-m-d');
    }

    $carrito = json_decode($carrito_json, true);

    if (!is_array($carrito) || count($carrito) === 0) {
        volver("error=carrito_vacio");
    }

    // Validamos cada producto contra la base de datos.
    // El costo de compra sí viene del formulario (se negocia con el proveedor),
    // pero verificamos que el producto exista y esté activo.
    // Si el mismo producto llega repetido, se agrupa en una sola línea.
    $items_por_producto = [];

    foreach ($carrito as $item) {
        $id_producto   = isset($item['id_producto'])   ? (int)   $item['id_producto']   : 0;
        $cantidad      = isset($item['cantidad'])      ? (int)   $item['cantidad']      : 0;
        $precio_compra = isset($item['precio_compra']) ? (float) $item['precio_compra'] : 0.0;

        // Una línea con datos inválidos invalida la compra completa
        // (antes se ignoraba en silencio y se guardaba una compra distinta a la mostrada).
        if ($id_producto <= 0 || $cantidad <= 0 || $precio_compra <= 0) {
            volver("error=producto_invalido");
        }

        if (isset($items_por_producto[$id_producto])) {
            $items_por_producto[$id_producto]['cantidad']     += $cantidad;
            $items_por_producto[$id_producto]['precio_compra'] = $precio_compra;
        } else {
            $items_por_producto[$id_producto] = [
                'id_producto'   => $id_producto,
                'cantidad'      => $cantidad,
                'precio_compra' => $precio_compra,
            ];
        }
    }

    $stmt_prod = mysqli_prepare($conexion, "SELECT id_producto, nombre FROM productos WHERE id_producto = ? AND estado = 'Activo'");

    $total_compra    = 0.0;
    $items_validados = [];

    foreach ($items_por_producto as $item) {
        mysqli_stmt_bind_param($stmt_prod, "i", $item['id_producto']);
        mysqli_stmt_execute($stmt_prod);
        $producto = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_prod));

        if (!$producto) {
            volver("error=producto_invalido");
        }

        $precio   = round($item['precio_compra'], 2);
        $subtotal = round($precio * $item['cantidad'], 2);
        $total_compra += $subtotal;

        $items_validados[] = [
            'id_producto'     => $item['id_producto'],
            'nombre_producto' => $producto['nombre'],
            'cantidad'        => $item['cantidad'],
            'precio_compra'   => $precio,
            'subtotal'        => $subtotal,
        ];
    }
    mysqli_stmt_close($stmt_prod);

    $total_compra = round($total_compra, 2);

    mysqli_begin_transaction($conexion);

    try {
        // Cabecera de la compra
        $stmt_compra = mysqli_prepare(
            $conexion,
            "INSERT INTO compras (id_proveedor, comprobante, tipo_pago, fecha, total, estado)
             VALUES (?, ?, ?, ?, ?, 'Aceptado')"
        );
        mysqli_stmt_bind_param($stmt_compra, "isssd", $id_proveedor, $comprobante, $tipo_pago, $fecha, $total_compra);
        mysqli_stmt_execute($stmt_compra);

        $id_compra = mysqli_insert_id($conexion);

        $stmt_detalle = mysqli_prepare(
            $conexion,
            "INSERT INTO compra_detalle (id_compra, id_producto, nombre_producto, precio_unitario, cantidad, subtotal)
             VALUES (?, ?, ?, ?, ?, ?)"
        );

        $stmt_stock = mysqli_prepare($conexion, "UPDATE productos SET stock = stock + ? WHERE id_producto = ?");

        foreach ($items_validados as $item) {
            mysqli_stmt_bind_param(
                $stmt_detalle,
                "iisdid",
                $id_compra,
                $item['id_producto'],
                $item['nombre_producto'],
                $item['precio_compra'],
                $item['cantidad'],
                $item['subtotal']
            );
            mysqli_stmt_execute($stmt_detalle);

            // Sumamos el stock recibido
            mysqli_stmt_bind_param($stmt_stock, "ii", $item['cantidad'], $item['id_producto']);
            mysqli_stmt_execute($stmt_stock);
        }

        mysqli_commit($conexion);
        volver("exito=guardado");

    } catch (Throwable $e) {
        mysqli_rollback($conexion);
        error_log('procesar_compra (guardar): ' . $e->getMessage());
        volver("error=guardar");
    }
}

// ============================================
// ANULAR COMPRA (descuenta el stock recibido)
// ============================================
if ($accion === 'cambiar_estado') {

    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

    if ($id <= 0) {
        volver("error=id_invalido");
    }

    mysqli_begin_transaction($conexion);

    try {
        // Bloqueamos la fila para que dos clics/usuarios no anulen la misma compra
        // dos veces (lo que descontaría el stock doble).
        $stmt_actual = mysqli_prepare($conexion, "SELECT estado FROM compras WHERE id_compra = ? FOR UPDATE");
        mysqli_stmt_bind_param($stmt_actual, "i", $id);
        mysqli_stmt_execute($stmt_actual);
        $compra_actual = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_actual));
        mysqli_stmt_close($stmt_actual);

        if (!$compra_actual) {
            throw new Exception('id_invalido');
        }

        if ($compra_actual['estado'] === 'Anulado') {
            throw new Exception('ya_anulado');
        }

        $stmt_estado = mysqli_prepare($conexion, "UPDATE compras SET estado = 'Anulado' WHERE id_compra = ?");
        mysqli_stmt_bind_param($stmt_estado, "i", $id);
        mysqli_stmt_execute($stmt_estado);

        // Revertimos el stock que se había ingresado con esta compra
        $stmt_detalle = mysqli_prepare($conexion, "SELECT id_producto, cantidad FROM compra_detalle WHERE id_compra = ?");
        mysqli_stmt_bind_param($stmt_detalle, "i", $id);
        mysqli_stmt_execute($stmt_detalle);
        $res_detalle = mysqli_stmt_get_result($stmt_detalle);

        $stmt_stock = mysqli_prepare($conexion, "UPDATE productos SET stock = stock - ? WHERE id_producto = ? AND stock >= ?");

        while ($fila = mysqli_fetch_assoc($res_detalle)) {
            mysqli_stmt_bind_param($stmt_stock, "iii", $fila['cantidad'], $fila['id_producto'], $fila['cantidad']);
            mysqli_stmt_execute($stmt_stock);

            // Si el stock no alcanza para revertir (ya se vendió), se cancela la anulación
            if (mysqli_stmt_affected_rows($stmt_stock) === 0) {
                throw new Exception('stock_insuficiente');
            }
        }

        mysqli_commit($conexion);
        volver("exito=anulado");

    } catch (Throwable $e) {
        mysqli_rollback($conexion);

        $codigos_conocidos = ['id_invalido', 'ya_anulado', 'stock_insuficiente'];
        if (in_array($e->getMessage(), $codigos_conocidos, true)) {
            volver("error=" . $e->getMessage());
        }

        error_log('procesar_compra (anular): ' . $e->getMessage());
        volver("error=guardar");
    }
}

// ============================================
// ACCIÓN NO RECONOCIDA
// ============================================
volver("error=accion_invalida");