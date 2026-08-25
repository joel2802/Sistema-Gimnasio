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
// GUARDAR NUEVA VENTA
// ============================================
if ($accion === 'guardar') {

    $id_cliente = isset($_POST['id_cliente']) ? (int) $_POST['id_cliente'] : 0;
    $comprobante = trim($_POST['comprobante'] ?? '');
    $tipo_pago = trim($_POST['tipo_pago'] ?? '');
    $fecha = trim($_POST['fecha'] ?? '');
    $carrito_json = $_POST['carrito_json'] ?? '[]';

    $comprobantes_validos = ['Ticket', 'Boleta', 'Factura'];
    $pagos_validos = ['Efectivo', 'Tarjeta', 'Transferencia'];

    if ($id_cliente <= 0) {
        header("Location: ../Mantenimientos/Ventas/listar.php?error=cliente_invalido");
        exit();
    }

    if (!in_array($comprobante, $comprobantes_validos, true)) {
        header("Location: ../Mantenimientos/Ventas/listar.php?error=comprobante_invalido");
        exit();
    }

    if (!in_array($tipo_pago, $pagos_validos, true)) {
        header("Location: ../Mantenimientos/Ventas/listar.php?error=pago_invalido");
        exit();
    }

    if ($fecha === '') {
        $fecha = date('Y-m-d');
    }

    $carrito = json_decode($carrito_json, true);

    if (!is_array($carrito) || count($carrito) === 0) {
        header("Location: ../Mantenimientos/Ventas/listar.php?error=carrito_vacio");
        exit();
    }

    // Revalidamos cada producto contra la base de datos: nunca confiamos
    // en el precio/stock que venga del navegador.
    $total_venta = 0;
    $items_validados = [];

    foreach ($carrito as $item) {
        $id_producto = isset($item['id_producto']) ? (int) $item['id_producto'] : 0;
        $cantidad = isset($item['cantidad']) ? (int) $item['cantidad'] : 0;

        if ($id_producto <= 0 || $cantidad <= 0) {
            continue;
        }

        $sql_prod = "SELECT id, nombre, precio, stock FROM productos WHERE id = ? AND estado = 'Activo'";
        $stmt_prod = mysqli_prepare($conexion, $sql_prod);
        mysqli_stmt_bind_param($stmt_prod, "i", $id_producto);
        mysqli_stmt_execute($stmt_prod);
        $producto = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_prod));

        if (!$producto) {
            header("Location: ../Mantenimientos/Ventas/listar.php?error=producto_invalido");
            exit();
        }

        if ((int) $producto['stock'] < $cantidad) {
            header("Location: ../Mantenimientos/Ventas/listar.php?error=stock_insuficiente");
            exit();
        }

        $precio = (float) $producto['precio'];
        $subtotal = $precio * $cantidad;
        $total_venta += $subtotal;

        $items_validados[] = [
            'id_producto' => $id_producto,
            'nombre_producto' => $producto['nombre'],
            'cantidad' => $cantidad,
            'precio' => $precio,
            'subtotal' => $subtotal,
        ];
    }

    if (count($items_validados) === 0) {
        header("Location: ../Mantenimientos/Ventas/listar.php?error=carrito_vacio");
        exit();
    }

    mysqli_begin_transaction($conexion);

    try {
        $sql_venta = "INSERT INTO ventas (id_cliente, comprobante, tipo_pago, fecha, total, estado)
                      VALUES (?, ?, ?, ?, ?, 'Aceptado')";
        $stmt_venta = mysqli_prepare($conexion, $sql_venta);
        if (!$stmt_venta) {
            throw new Exception('preparar');
        }
        mysqli_stmt_bind_param($stmt_venta, "isssd", $id_cliente, $comprobante, $tipo_pago, $fecha, $total_venta);
        mysqli_stmt_execute($stmt_venta);

        $id_venta = mysqli_insert_id($conexion);

        $sql_detalle = "INSERT INTO venta_detalle (id_venta, id_producto, nombre_producto, precio_unitario, cantidad, subtotal)
                         VALUES (?, ?, ?, ?, ?, ?)";
        $stmt_detalle = mysqli_prepare($conexion, $sql_detalle);

        $sql_stock = "UPDATE productos SET stock = stock - ? WHERE id = ? AND stock >= ?";
        $stmt_stock = mysqli_prepare($conexion, $sql_stock);

        foreach ($items_validados as $item) {
            mysqli_stmt_bind_param(
                $stmt_detalle,
                "iisdid",
                $id_venta,
                $item['id_producto'],
                $item['nombre_producto'],
                $item['precio'],
                $item['cantidad'],
                $item['subtotal']
            );
            mysqli_stmt_execute($stmt_detalle);

            mysqli_stmt_bind_param($stmt_stock, "iii", $item['cantidad'], $item['id_producto'], $item['cantidad']);
            mysqli_stmt_execute($stmt_stock);

            if (mysqli_stmt_affected_rows($stmt_stock) === 0) {
                throw new Exception('stock_insuficiente');
            }
        }

        mysqli_commit($conexion);
        header("Location: ../Mantenimientos/Ventas/listar.php?exito=guardado");
        exit();

    } catch (Exception $e) {
        mysqli_rollback($conexion);
        $codigo = $e->getMessage() === 'stock_insuficiente' ? 'stock_insuficiente' : 'guardar';
        header("Location: ../Mantenimientos/Ventas/listar.php?error=" . $codigo);
        exit();
    }
}

// ============================================
// ANULAR VENTA (devuelve el stock)
// ============================================
if ($accion === 'cambiar_estado') {

    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

    if ($id <= 0) {
        header("Location: ../Mantenimientos/Ventas/listar.php?error=id_invalido");
        exit();
    }

    $sql_actual = "SELECT estado FROM ventas WHERE id = ?";
    $stmt_actual = mysqli_prepare($conexion, $sql_actual);
    mysqli_stmt_bind_param($stmt_actual, "i", $id);
    mysqli_stmt_execute($stmt_actual);
    $venta_actual = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_actual));

    if (!$venta_actual) {
        header("Location: ../Mantenimientos/Ventas/listar.php?error=id_invalido");
        exit();
    }

    if ($venta_actual['estado'] === 'Anulado') {
        header("Location: ../Mantenimientos/Ventas/listar.php?error=ya_anulado");
        exit();
    }

    mysqli_begin_transaction($conexion);

    try {
        $sql_estado = "UPDATE ventas SET estado = 'Anulado' WHERE id = ?";
        $stmt_estado = mysqli_prepare($conexion, $sql_estado);
        if (!$stmt_estado) {
            throw new Exception('preparar');
        }
        mysqli_stmt_bind_param($stmt_estado, "i", $id);
        mysqli_stmt_execute($stmt_estado);

        // Devolvemos el stock de cada producto de esa venta
        $sql_detalle = "SELECT id_producto, cantidad FROM venta_detalle WHERE id_venta = ?";
        $stmt_detalle = mysqli_prepare($conexion, $sql_detalle);
        mysqli_stmt_bind_param($stmt_detalle, "i", $id);
        mysqli_stmt_execute($stmt_detalle);
        $res_detalle = mysqli_stmt_get_result($stmt_detalle);

        $sql_stock = "UPDATE productos SET stock = stock + ? WHERE id = ?";
        $stmt_stock = mysqli_prepare($conexion, $sql_stock);

        while ($fila = mysqli_fetch_assoc($res_detalle)) {
            mysqli_stmt_bind_param($stmt_stock, "ii", $fila['cantidad'], $fila['id_producto']);
            mysqli_stmt_execute($stmt_stock);
        }

        mysqli_commit($conexion);
        header("Location: ../Mantenimientos/Ventas/listar.php?exito=anulado");
        exit();

    } catch (Exception $e) {
        mysqli_rollback($conexion);
        header("Location: ../Mantenimientos/Ventas/listar.php?error=guardar");
        exit();
    }
}

// ============================================
// ACCIÓN NO RECONOCIDA
// ============================================
header("Location: ../Mantenimientos/Ventas/listar.php?error=accion_invalida");
exit();