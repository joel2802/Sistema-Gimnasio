<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['usuario'])) {
    http_response_code(401);
    echo json_encode([]);
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if (!$id) {
    echo json_encode([]);
    exit();
}

$sql  = "SELECT nombre_producto, precio_unitario, cantidad, subtotal FROM compra_detalle WHERE id_compra = ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$res  = mysqli_stmt_get_result($stmt);

$detalle = [];
while ($fila = mysqli_fetch_assoc($res)) {
    $detalle[] = $fila;
}

echo json_encode($detalle);