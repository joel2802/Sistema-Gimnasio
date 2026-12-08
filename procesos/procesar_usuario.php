<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
require_once '../config/rol.php';
/** @var mysqli $conexion */

// Crear, editar, activar o desactivar usuarios: SOLO el Administrador
// (se valida aquí también, no solo ocultando el menú).
if (!es_admin($conexion)) {
    header("Location: ../Menu/menu.php?error=sin_permiso");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../Mantenimientos/Usuarios/listar.php");
    exit();
}

$accion = $_POST['accion'] ?? '';

// ============================================
// ACCIÓN: CAMBIAR ESTADO (activar / desactivar)
// ============================================
if ($accion === 'cambiar_estado') {

    $id           = (int) ($_POST['id'] ?? 0);
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    if (!in_array($nuevo_estado, ['0', '1'], true)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=estado_invalido");
        exit();
    }

    if (empty($id)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=id_invalido");
        exit();
    }

    $nuevo_estado = (int) $nuevo_estado;

    $sql = "UPDATE usuarios SET estado = ? WHERE id_usuario = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $nuevo_estado, $id);

    $ok = false;
    try {
        $ok = mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $e) {
        $ok = false;
    }

    if ($ok) {
        $mensaje = ($nuevo_estado === 0) ? 'desactivado' : 'reactivado';
        header("Location: ../Mantenimientos/Usuarios/listar.php?exito=" . $mensaje);
    } else {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=guardar");
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();
}

// ============================================
// ACCIÓN: GUARDAR (nuevo usuario) o ACTUALIZAR (editar usuario)
// ============================================
if ($accion === 'guardar' || $accion === 'actualizar') {

    $es_actualizar = ($accion === 'actualizar');
    $id            = $es_actualizar ? (int) ($_POST['id'] ?? 0) : null;

    $nombre    = trim($_POST['nombre'] ?? '');
    $apellido  = trim($_POST['apellido'] ?? '');
    $correo    = trim($_POST['correo'] ?? '');
    $usuario   = trim($_POST['usuario'] ?? '');
    $password  = $_POST['password'] ?? '';
    $rol       = $_POST['rol'] ?? '';
    $estado    = $_POST['estado'] ?? 'Activo';

    $redir_extra = $es_actualizar ? ('&editar=' . $id) : '';
    $correo_bd   = ($correo !== '') ? $correo : null;

    // Validación básica: nada vacío excepto correo y password (password condicional más abajo)
    if (empty($nombre) || empty($apellido) || empty($usuario) || empty($rol) || empty($estado)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=campos_vacios" . $redir_extra);
        exit();
    }

    if ($es_actualizar && empty($id)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=id_invalido");
        exit();
    }

    // Nombre y apellido: solo letras y espacios
    $regex_letras = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]+$/u';

    if (!preg_match($regex_letras, $nombre)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=nombre_invalido" . $redir_extra);
        exit();
    }

    if (!preg_match($regex_letras, $apellido)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=apellido_invalido" . $redir_extra);
        exit();
    }

    // Usuario (login): solo letras, números y guión bajo
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $usuario)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=usuario_invalido" . $redir_extra);
        exit();
    }

    // Correo: opcional, pero si lo llenan debe ser válido
    if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=correo_invalido" . $redir_extra);
        exit();
    }

    // Rol: solo los permitidos
    if (!in_array($rol, ['Administrador', 'Recepcionista'], true)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=rol_invalido" . $redir_extra);
        exit();
    }

    // Estado: viene como texto del formulario, lo convertimos a 1/0 para la columna INT
    if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=estado_invalido" . $redir_extra);
        exit();
    }
    $estado_int = ($estado === 'Activo') ? 1 : 0;

    // ============================================
    // Contraseña: obligatoria al crear, opcional al editar
    // (si se deja vacía en edición, se conserva la actual)
    // Se guarda SIEMPRE encriptada con password_hash().
    // ============================================
    if (!$es_actualizar && trim($password) === '') {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=password_requerida");
        exit();
    }

    if (trim($password) !== '' && strlen($password) < 6) {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=password_corta" . $redir_extra);
        exit();
    }

    $password_hasheada = null;
    if (trim($password) !== '') {
        $password_hasheada = password_hash($password, PASSWORD_DEFAULT);
    }

    if ($es_actualizar) {

        if ($password_hasheada !== null) {
            // Se actualiza también la contraseña
            $sql = "UPDATE usuarios
                    SET nombre = ?, apellido = ?, correo = ?, usuario = ?, `contraseña` = ?, rol = ?, estado = ?
                    WHERE id_usuario = ?";
            $stmt = mysqli_prepare($conexion, $sql);

            if (!$stmt) {
                header("Location: ../Mantenimientos/Usuarios/listar.php?error=preparar");
                exit();
            }

            mysqli_stmt_bind_param(
                $stmt,
                "sssssssi",
                $nombre, $apellido, $correo_bd, $usuario, $password_hasheada, $rol, $estado_int, $id
            );

        } else {
            // Se conserva la contraseña actual, no se toca
            $sql = "UPDATE usuarios
                    SET nombre = ?, apellido = ?, correo = ?, usuario = ?, rol = ?, estado = ?
                    WHERE id_usuario = ?";
            $stmt = mysqli_prepare($conexion, $sql);

            if (!$stmt) {
                header("Location: ../Mantenimientos/Usuarios/listar.php?error=preparar");
                exit();
            }

            mysqli_stmt_bind_param(
                $stmt,
                "sssssii",
                $nombre, $apellido, $correo_bd, $usuario, $rol, $estado_int, $id
            );
        }

    } else {

        $sql = "INSERT INTO usuarios (nombre, apellido, correo, usuario, `contraseña`, rol, estado)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conexion, $sql);

        if (!$stmt) {
            header("Location: ../Mantenimientos/Usuarios/listar.php?error=preparar");
            exit();
        }

        mysqli_stmt_bind_param(
            $stmt,
            "ssssssi",
            $nombre, $apellido, $correo_bd, $usuario, $password_hasheada, $rol, $estado_int
        );
    }

    $ok = false;
    try {
        $ok = mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $e) {
        $ok = false; // p. ej. usuario duplicado (UNIQUE)
    }

    if ($ok) {
        $exito = $es_actualizar ? 'actualizado' : 'guardado';
        header("Location: ../Mantenimientos/Usuarios/listar.php?exito=" . $exito);
    } else {
        header("Location: ../Mantenimientos/Usuarios/listar.php?error=guardar" . $redir_extra);
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();
}

// ============================================
// Si llega una acción que no reconocemos
// ============================================
header("Location: ../Mantenimientos/Usuarios/listar.php?error=accion_invalida");
exit();