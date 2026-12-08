<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int) $_POST['id'];

    if (empty($id)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=id_invalido");
        exit();
    }

    // Eliminación LÓGICA: solo cambiamos el estado, nunca se borra el registro
    $sql = "UPDATE clientes c
            JOIN persona p ON p.id_persona = c.id_persona
            SET c.estado = 'Inactivo', p.estado = 'Inactivo'
            WHERE c.id_cliente = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?exito=desactivado");
    } else {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=guardar");
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();

} else {
    header("Location: ../Mantenimientos/Clientes/listar.php");
    exit();
}