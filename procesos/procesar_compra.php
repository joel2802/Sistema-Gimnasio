<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$accion = $_POST['accion'] ?? '';

// ============================================
// GUARDAR NUEVA COMPRA
// ============================================
if ($accion === 'guardar') {

    $id_proveedor   = isset($_POST['id_proveedor']) ? (int) $_POST['id_proveedor'] : 0;
    $comprobante    = trim($_POST['comprobante']    ?? '');
    $tipo_pago      = trim($_POST['tipo_pago']      ?? '');
    $fecha          = trim($_POST['fecha']          ?? '');
    $carrito_json   = $_POST['carrito_json']        ?? '[]';

    $comprobantes_validos = ['Ticket', 'Boleta', 'Factura'];
    $pagos_validos        = ['Efectivo', 'Tarjeta', 'Transferencia'];

    if ($id_proveedor <= 0) {
        header("Location: ../Mantenimientos/Compras/listar.php?error=proveedor_invalido");
        exit();
    }

    if (!in_array($comprobante, $comprobantes_validos, true)) {
        header("Location: ../Mantenimientos/Compras/listar.php?error=comprobante_invalido");
        exit();
    }

    if (!in_array($tipo_pago, $pagos_validos, true)) {
        header("Location: ../Mantenimientos/Compras/listar.php?error=pago_invalido");
        exit();
    }

    if ($fecha === '') {
        $fecha = date('Y-m-d');
    }

    $carrito = json_decode($carrito_json, true);

    if (!is_array($carrito) || count($carrito) === 0) {
        header("Location: ../Mantenimientos/Compras/listar.php?error=carrito_vacio");
        exit();
    }

    // Validamos cada producto contra la base de datos.
    // El precio de compra (costo) sí viene del formulario porque el sistema
    // no almacena un precio de coste fijo; el usuario lo negocia con el proveedor.
    // Sin embargo, sí verificamos que el producto exista y esté activo.
    $total_compra    = 0;
    $items_validados = [];

    foreach ($carrito as $item) {
        $id_producto    = isset($item['id_producto'])    ? (int)   $item['id_producto']    : 0;
        $cantidad       = isset($item['cantidad'])       ? (int)   $item['cantidad']        : 0;
        $precio_compra  = isset($item['precio_compra'])  ? (float) $item['precio_compra']  : 0.0;

        if ($id_producto <= 0 || $cantidad <= 0 || $precio_compra <= 0) {
            continue;
        }

        $sql_prod = "SELECT id, nombre FROM productos WHERE id = ? AND estado = 'Activo'";
        $stmt_prod = mysqli_prepare($conexion, $sql_prod);
        mysqli_stmt_bind_param($stmt_prod, "i", $id_producto);
        mysqli_stmt_execute($stmt_prod);
        $producto = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_prod));

        if (!$producto) {
            header("Location: ../Mantenimientos/Compras/listar.php?error=producto_invalido");
            exit();
        }

        $subtotal      = $precio_compra * $cantidad;
        $total_compra += $subtotal;

        $items_validados[] = [
            'id_producto'     => $id_producto,
            'nombre_producto' => $producto['nombre'],
            'cantidad'        => $cantidad,
            'precio_compra'   => $precio_compra,
            'subtotal'        => $subtotal,
        ];
    }

    if (count($items_validados) === 0) {
        header("Location: ../Mantenimientos/Compras/listar.php?error=carrito_vacio");
        exit();
    }

    mysqli_begin_transaction($conexion);

    try {
        // Insertamos la cabecera de la compra
        $sql_compra = "INSERT INTO compras (id_proveedor, comprobante, tipo_pago, fecha, total, estado)
                       VALUES (?, ?, ?, ?, ?, 'Aceptado')";
        $stmt_compra = mysqli_prepare($conexion, $sql_compra);
        if (!$stmt_compra) {
            throw new Exception('preparar');
        }
        mysqli_stmt_bind_param($stmt_compra, "isssd", $id_proveedor, $comprobante, $tipo_pago, $fecha, $total_compra);
        mysqli_stmt_execute($stmt_compra);

        $id_compra = mysqli_insert_id($conexion);

        // Preparamos los statements de detalle y de actualización de stock
        $sql_detalle = "INSERT INTO compra_detalle (id_compra, id_producto, nombre_producto, precio_unitario, cantidad, subtotal)
                        VALUES (?, ?, ?, ?, ?, ?)";
        $stmt_detalle = mysqli_prepare($conexion, $sql_detalle);

        $sql_stock = "UPDATE productos SET stock = stock + ? WHERE id = ?";
        $stmt_stock = mysqli_prepare($conexion, $sql_stock);

        foreach ($items_validados as $item) {
            // Detalle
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
        header("Location: ../Mantenimientos/Compras/listar.php?exito=guardado");
        exit();

    } catch (Exception $e) {
        mysqli_rollback($conexion);
        header("Location: ../Mantenimientos/Compras/listar.php?error=guardar");
        exit();
    }
}

// ============================================
// ANULAR COMPRA (descuenta el stock recibido)
// ============================================
if ($accion === 'cambiar_estado') {

    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

    if ($id <= 0) {
        header("Location: ../Mantenimientos/Compras/listar.php?error=id_invalido");
        exit();
    }

    $sql_actual = "SELECT estado FROM compras WHERE id = ?";
    $stmt_actual = mysqli_prepare($conexion, $sql_actual);
    mysqli_stmt_bind_param($stmt_actual, "i", $id);
    mysqli_stmt_execute($stmt_actual);
    $compra_actual = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_actual));

    if (!$compra_actual) {
        header("Location: ../Mantenimientos/Compras/listar.php?error=id_invalido");
        exit();
    }

    if ($compra_actual['estado'] === 'Anulado') {
        header("Location: ../Mantenimientos/Compras/listar.php?error=ya_anulado");
        exit();
    }

    mysqli_begin_transaction($conexion);

    try {
        // Marcamos la compra como anulada
        $sql_estado = "UPDATE compras SET estado = 'Anulado' WHERE id = ?";
        $stmt_estado = mysqli_prepare($conexion, $sql_estado);
        if (!$stmt_estado) {
            throw new Exception('preparar');
        }
        mysqli_stmt_bind_param($stmt_estado, "i", $id);
        mysqli_stmt_execute($stmt_estado);

        // Revertimos el stock que se había ingresado con esta compra
        $sql_detalle = "SELECT id_producto, cantidad FROM compra_detalle WHERE id_compra = ?";
        $stmt_detalle = mysqli_prepare($conexion, $sql_detalle);
        mysqli_stmt_bind_param($stmt_detalle, "i", $id);
        mysqli_stmt_execute($stmt_detalle);
        $res_detalle = mysqli_stmt_get_result($stmt_detalle);

        $sql_stock = "UPDATE productos SET stock = stock - ? WHERE id = ? AND stock >= ?";
        $stmt_stock = mysqli_prepare($conexion, $sql_stock);

        while ($fila = mysqli_fetch_assoc($res_detalle)) {
            mysqli_stmt_bind_param($stmt_stock, "iii", $fila['cantidad'], $fila['id_producto'], $fila['cantidad']);
            mysqli_stmt_execute($stmt_stock);

            // Si el stock no alcanza para revertir, cancelamos la anulación
            if (mysqli_stmt_affected_rows($stmt_stock) === 0) {
                throw new Exception('stock_insuficiente');
            }
        }

        mysqli_commit($conexion);
        header("Location: ../Mantenimientos/Compras/listar.php?exito=anulado");
        exit();

    } catch (Exception $e) {
        mysqli_rollback($conexion);
        $codigo = $e->getMessage() === 'stock_insuficiente' ? 'stock_insuficiente' : 'guardar';
        header("Location: ../Mantenimientos/Compras/listar.php?error=" . $codigo);
        exit();
    }
}

// ============================================
// ACCIÓN NO RECONOCIDA
// ============================================
header("Location: ../Mantenimientos/Compras/listar.php?error=accion_invalida");
exit();