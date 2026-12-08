<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../Mantenimientos/Planes/listar.php");
    exit();
}

$accion = $_POST['accion'] ?? '';

// ============================================
// ACCIÓN: CAMBIAR ESTADO (activar / desactivar)
// ============================================
if ($accion === 'cambiar_estado') {

    $id           = (int) ($_POST['id'] ?? 0);
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    if (!in_array($nuevo_estado, ['Activo', 'Inactivo'], true)) {
        header("Location: ../Mantenimientos/Planes/listar.php?error=estado_invalido");
        exit();
    }

    if (empty($id)) {
        header("Location: ../Mantenimientos/Planes/listar.php?error=id_invalido");
        exit();
    }

    $sql = "UPDATE planes SET estado = ? WHERE id_plan = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "si", $nuevo_estado, $id);

    if (mysqli_stmt_execute($stmt)) {
        $mensaje = ($nuevo_estado === 'Inactivo') ? 'desactivado' : 'reactivado';
        header("Location: ../Mantenimientos/Planes/listar.php?exito=" . $mensaje);
    } else {
        header("Location: ../Mantenimientos/Planes/listar.php?error=guardar");
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();
}

// ============================================
// ACCIÓN: GUARDAR (nuevo plan) o ACTUALIZAR (editar plan)
// ============================================
if ($accion === 'guardar' || $accion === 'actualizar') {

    $es_actualizar = ($accion === 'actualizar');
    $id            = $es_actualizar ? (int) ($_POST['id'] ?? 0) : null;

    $nombre      = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $precio      = $_POST['precio'] ?? '';
    $estado      = $_POST['estado'] ?? 'Activo';

    $redir_extra = $es_actualizar ? ('&editar=' . $id) : '';

    // Validación básica
    if (empty($nombre) || $precio === '' || empty($estado)) {
        header("Location: ../Mantenimientos/Planes/listar.php?error=campos_vacios" . $redir_extra);
        exit();
    }

    if ($es_actualizar && empty($id)) {
        header("Location: ../Mantenimientos/Planes/listar.php?error=id_invalido");
        exit();
    }

    // Nombre: letras, números y espacios básicos (para nombres como "Plan Premium 3")
    if (!preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s]+$/u', $nombre)) {
        header("Location: ../Mantenimientos/Planes/listar.php?error=nombre_invalido" . $redir_extra);
        exit();
    }

    // Precio: debe ser numérico y mayor a 0
    if (!is_numeric($precio) || (float) $precio <= 0) {
        header("Location: ../Mantenimientos/Planes/listar.php?error=precio_invalido" . $redir_extra);
        exit();
    }
    $precio = (float) $precio;

    if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
        header("Location: ../Mantenimientos/Planes/listar.php?error=estado_invalido" . $redir_extra);
        exit();
    }

    // ============================================
    // Foto: si suben una nueva, la guardamos.
    // Si es edición y no suben nueva, conservamos foto_actual.
    // ============================================
    $nombre_foto = $es_actualizar ? trim($_POST['foto_actual'] ?? '') : null;
    $nombre_foto = ($nombre_foto !== '' && $nombre_foto !== null) ? $nombre_foto : null;
    $nombre_foto_nueva      = null;
    $foto_anterior_a_borrar = null;

    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

        $tipos_permitidos = ['image/jpeg', 'image/png', 'image/webp'];
        $tipo_real = mime_content_type($_FILES['foto']['tmp_name']);

        if (!in_array($tipo_real, $tipos_permitidos, true)) {
            header("Location: ../Mantenimientos/Planes/listar.php?error=tipo_foto" . $redir_extra);
            exit();
        }

        if ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
            header("Location: ../Mantenimientos/Planes/listar.php?error=tamano_foto" . $redir_extra);
            exit();
        }

        $extension         = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
        $nombre_foto_nueva = uniqid('plan_') . '.' . strtolower($extension);
        $ruta_destino      = '../recursos/imagenes/planes/' . $nombre_foto_nueva;

        if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
            header("Location: ../Mantenimientos/Planes/listar.php?error=subir_foto" . $redir_extra);
            exit();
        }

        // La foto anterior se borra DESPUÉS de guardar con éxito (más abajo)
        $foto_anterior_a_borrar = $es_actualizar ? $nombre_foto : null;

        $nombre_foto = $nombre_foto_nueva;
    }

    if ($es_actualizar) {

        $sql = "UPDATE planes SET nombre = ?, descripcion = ?, precio = ?, estado = ?, foto = ? WHERE id_plan = ?";
        $stmt = mysqli_prepare($conexion, $sql);

        if (!$stmt) {
            header("Location: ../Mantenimientos/Planes/listar.php?error=preparar");
            exit();
        }

        mysqli_stmt_bind_param($stmt, "ssdssi", $nombre, $descripcion, $precio, $estado, $nombre_foto, $id);

    } else {

        $sql = "INSERT INTO planes (nombre, descripcion, precio, estado, foto) VALUES (?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conexion, $sql);

        if (!$stmt) {
            header("Location: ../Mantenimientos/Planes/listar.php?error=preparar");
            exit();
        }

        mysqli_stmt_bind_param($stmt, "ssdss", $nombre, $descripcion, $precio, $estado, $nombre_foto);
    }

    if (mysqli_stmt_execute($stmt)) {
        // Ahora sí: borrar la foto anterior para no acumular archivos huérfanos
        if ($foto_anterior_a_borrar && file_exists('../recursos/imagenes/planes/' . $foto_anterior_a_borrar)) {
            unlink('../recursos/imagenes/planes/' . $foto_anterior_a_borrar);
        }
        $exito = $es_actualizar ? 'actualizado' : 'guardado';
        header("Location: ../Mantenimientos/Planes/listar.php?exito=" . $exito);
    } else {
        // No dejar la foto nueva si no se guardó
        if ($nombre_foto_nueva && file_exists('../recursos/imagenes/planes/' . $nombre_foto_nueva)) {
            unlink('../recursos/imagenes/planes/' . $nombre_foto_nueva);
        }
        header("Location: ../Mantenimientos/Planes/listar.php?error=guardar" . $redir_extra);
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();
}

// ============================================
// Si llega una acción que no reconocemos
// ============================================
header("Location: ../Mantenimientos/Planes/listar.php?error=accion_invalida");
exit();