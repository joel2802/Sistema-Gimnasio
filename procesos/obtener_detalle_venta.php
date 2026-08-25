<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['usuario'])) {
    http_response_code(401);
    echo json_encode(['error' => 'no_autenticado']);
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$id_venta = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id_venta <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'id_invalido']);
    exit();
}

$sql = "SELECT nombre_producto, cantidad, precio_unitario, subtotal
        FROM venta_detalle
        WHERE id_venta = ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "i", $id_venta);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$items = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $items[] = $fila;
}

echo json_encode($items);