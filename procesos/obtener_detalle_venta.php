<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['usuario'])) {
    http_response_code(401);
    echo json_encode([]);
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    echo json_encode([]);
    exit();
}

$sql = "SELECT id_producto, nombre_producto, precio_unitario, cantidad, subtotal
        FROM venta_detalle
        WHERE id_venta = ?
        ORDER BY id_venta_detalle ASC";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$items = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $items[] = $fila;
}

mysqli_stmt_close($stmt);
mysqli_close($conexion);

echo json_encode($items, JSON_UNESCAPED_UNICODE);