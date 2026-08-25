<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $cedula     = trim($_POST['cedula']);
    $nombre     = trim($_POST['nombre']);
    $apellido   = trim($_POST['apellido']);
    $sexo       = $_POST['sexo'];
    $celular    = trim($_POST['celular']);
    $correo     = trim($_POST['correo']);
    $nacimiento = $_POST['nacimiento'];
    $estado     = $_POST['estado'];

    // Validación básica en el servidor
    if (empty($cedula) || empty($nombre) || empty($apellido) || empty($sexo) || empty($celular) || empty($nacimiento)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=campos_vacios");
        exit();
    }

    // Cédula y celular: solo números y guiones (sin letras ni otros símbolos)
    if (!preg_match('/^[0-9-]+$/', $cedula)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=cedula_invalida");
        exit();
    }

    if (!preg_match('/^[0-9-]+$/', $celular)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=celular_invalido");
        exit();
    }

    // Nombre y apellido: solo letras y espacios (sin números)
    $regex_letras = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]+$/u';

    if (!preg_match($regex_letras, $nombre)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=nombre_invalido");
        exit();
    }

    if (!preg_match($regex_letras, $apellido)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=apellido_invalido");
        exit();
    }

    // Correo: opcional, pero si lo llenan debe tener formato válido
    if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=correo_invalido");
        exit();
    }

    // ============================================
    // Procesar la foto (si se subió alguna)
    // ============================================
    $nombre_foto = null;

    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

        $tipos_permitidos = ['image/jpeg', 'image/png', 'image/webp'];
        $tipo_real = mime_content_type($_FILES['foto']['tmp_name']);

        if (!in_array($tipo_real, $tipos_permitidos, true)) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=tipo_foto");
            exit();
        }

        // Límite: 3 MB
        if ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=tamano_foto");
            exit();
        }

        $extension   = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
        $nombre_foto = uniqid('cliente_') . '.' . strtolower($extension);
        $ruta_destino = '../recursos/imagenes/clientes/' . $nombre_foto;

        if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=subir_foto");
            exit();
        }
    }

    $sql = "INSERT INTO clientes (cedula, nombre, apellido, sexo, celular, correo, nacimiento, estado, foto)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conexion, $sql);

    if (!$stmt) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=preparar");
        exit();
    }

    mysqli_stmt_bind_param($stmt, "sssssssss", $cedula, $nombre, $apellido, $sexo, $celular, $correo, $nacimiento, $estado, $nombre_foto);

    if (mysqli_stmt_execute($stmt)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?exito=1");
    } else {
        // Ejemplo: cédula duplicada (UNIQUE) cae aquí
        header("Location: ../Mantenimientos/Clientes/listar.php?error=guardar");
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();

} else {
    header("Location: ../Mantenimientos/Clientes/listar.php");
    exit();
}