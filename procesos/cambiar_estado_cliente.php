<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id           = (int) $_POST['id'];
    $nuevo_estado = $_POST['nuevo_estado'];

    // Solo permitimos estos dos valores exactos, nada más
    if (!in_array($nuevo_estado, ['Activo', 'Inactivo'], true)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=estado_invalido");
        exit();
    }

    if (empty($id)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=id_invalido");
        exit();
    }

    // Eliminación LÓGICA: solo cambiamos el estado, nunca se borra el registro
    // El estado vive en clientes y también en persona: se cambian los dos a la vez
    $sql = "UPDATE clientes c
            JOIN persona p ON p.id_persona = c.id_persona
            SET c.estado = ?, p.estado = ?
            WHERE c.id_cliente = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "ssi", $nuevo_estado, $nuevo_estado, $id);

    if (mysqli_stmt_execute($stmt)) {

        // ============================================
        // CASCADA: si el cliente se desactiva, sus servicios
        // que estaban Activos pasan a Inactivo automáticamente.
        // Si el cliente se reactiva, sus servicios que estaban
        // Inactivos vuelven a Activo automáticamente.
        //
        // NOTA IMPORTANTE: esta cascada inversa reactiva TODOS los
        // servicios inactivos de ese cliente, sin distinguir si
        // quedaron inactivos por la desactivación del cliente o si
        // el propio servicio se desactivó manualmente por otro motivo
        // (ej. el cliente canceló su plan sin darse de baja del todo).
        // Si luego quieres esa distinción más fina, se puede agregar
        // una columna que marque "desactivado por cascada" vs "manual".
        //
        // Si el servicio ya venció (fecha_vencimiento pasada), al
        // reactivarse mostrará el badge "Vencido" en amarillo en vez
        // de "Activo" en verde, gracias a la lógica de $vencido en
        // Servicios/listar.php, así que no se ve como vigente por error.
        // ============================================
        if ($nuevo_estado === 'Inactivo') {
            $sql_cascada = "UPDATE servicios SET estado = 'Inactivo' WHERE id_cliente = ? AND estado = 'Activo'";
        } else {
            $sql_cascada = "UPDATE servicios SET estado = 'Activo' WHERE id_cliente = ? AND estado = 'Inactivo'";
        }
        $stmt_cascada = mysqli_prepare($conexion, $sql_cascada);
        mysqli_stmt_bind_param($stmt_cascada, "i", $id);
        mysqli_stmt_execute($stmt_cascada);
        mysqli_stmt_close($stmt_cascada);

        $mensaje = ($nuevo_estado === 'Inactivo') ? 'desactivado' : 'reactivado';
        header("Location: ../Mantenimientos/Clientes/listar.php?exito=" . $mensaje);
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