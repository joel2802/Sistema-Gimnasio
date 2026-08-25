<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$redirigir = '../Mantenimientos/Categorias/listar.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirigir");
    exit();
}

$accion = $_POST['accion'] ?? '';

// ============================================
// ACCIÓN: cambiar_estado (activar / desactivar)
// ============================================
if ($accion === 'cambiar_estado') {

    $id = (int) ($_POST['id'] ?? 0);
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    if (empty($id) || !in_array($nuevo_estado, ['Activo', 'Inactivo'], true)) {
        header("Location: $redirigir?error=estado_invalido");
        exit();
    }

    $sql = "UPDATE categorias SET estado = ? WHERE id = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "si", $nuevo_estado, $id);

    if (mysqli_stmt_execute($stmt)) {
        $exito = ($nuevo_estado === 'Inactivo') ? 'desactivado' : 'reactivado';
        header("Location: $redirigir?exito=$exito");
    } else {
        header("Location: $redirigir?error=guardar");
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();
}

// ============================================
// ACCIÓN: guardar (crear) o actualizar (editar)
// ============================================
if ($accion !== 'guardar' && $accion !== 'actualizar') {
    header("Location: $redirigir");
    exit();
}

$id          = $accion === 'actualizar' ? (int) ($_POST['id'] ?? 0) : null;
$nombre      = trim($_POST['nombre'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');
$estado      = $_POST['estado'] ?? 'Activo';

$sufijo_editar = ($accion === 'actualizar') ? "&editar=$id" : '';

if ($nombre === '') {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

$descripcion_sql = $descripcion !== '' ? $descripcion : null;

if ($accion === 'guardar') {

    $sql = "INSERT INTO categorias (nombre, descripcion, estado) VALUES (?, ?, ?)";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "sss", $nombre, $descripcion_sql, $estado);

    $mensaje_exito = 'exito=1';

} else {

    $sql = "UPDATE categorias SET nombre = ?, descripcion = ?, estado = ? WHERE id = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "sssi", $nombre, $descripcion_sql, $estado, $id);

    $mensaje_exito = 'exito=actualizado';
}

if (mysqli_stmt_execute($stmt)) {
    header("Location: $redirigir?$mensaje_exito");
} else {
    // Ejemplo típico: nombre duplicado (columna UNIQUE)
    header("Location: $redirigir?error=guardar$sufijo_editar");
}

mysqli_stmt_close($stmt);
mysqli_close($conexion);
exit();