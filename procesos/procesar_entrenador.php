<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$redirigir = '../Mantenimientos/Entrenadores/listar.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirigir");
    exit();
}

$accion = $_POST['accion'] ?? '';

// ============================================
// ACCIÓN: cambiar_estado (activar / desactivar)
// ============================================
if ($accion === 'cambiar_estado') {

    $id = (int) $_POST['id'];
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    if (empty($id) || !in_array($nuevo_estado, ['Activo', 'Inactivo'], true)) {
        header("Location: $redirigir?error=id_invalido");
        exit();
    }

    $sql = "UPDATE entrenadores SET estado = ? WHERE id = ?";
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

$id                 = $accion === 'actualizar' ? (int) $_POST['id'] : null;
$cedula             = trim($_POST['cedula']);
$nombre             = trim($_POST['nombre']);
$apellido           = trim($_POST['apellido']);
$sexo               = $_POST['sexo'];
$especialidad       = trim($_POST['especialidad']);
$celular            = trim($_POST['celular']);
$correo             = trim($_POST['correo']);
$nacimiento         = $_POST['nacimiento'];
$fecha_contratacion = $_POST['fecha_contratacion'];
$horario            = $_POST['horario'];
$estado             = $_POST['estado'];

$sufijo_editar = ($accion === 'actualizar') ? "&editar=$id" : '';

// Validación básica
if (empty($cedula) || empty($nombre) || empty($apellido) || empty($sexo) || empty($especialidad)
    || empty($celular) || empty($nacimiento) || empty($fecha_contratacion) || empty($horario)) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

// Cédula y celular: solo números y guiones
if (!preg_match('/^[0-9-]+$/', $cedula)) {
    header("Location: $redirigir?error=cedula_invalida$sufijo_editar");
    exit();
}

if (!preg_match('/^[0-9-]+$/', $celular)) {
    header("Location: $redirigir?error=celular_invalido$sufijo_editar");
    exit();
}

// Nombre y apellido: solo letras y espacios
$regex_letras = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]+$/u';

if (!preg_match($regex_letras, $nombre)) {
    header("Location: $redirigir?error=nombre_invalido$sufijo_editar");
    exit();
}

if (!preg_match($regex_letras, $apellido)) {
    header("Location: $redirigir?error=apellido_invalido$sufijo_editar");
    exit();
}

// Correo: opcional, pero si lo llenan debe ser válido
if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    header("Location: $redirigir?error=correo_invalido$sufijo_editar");
    exit();
}

// ============================================
// Procesar la foto
// ============================================
if ($accion === 'actualizar') {
    $nombre_foto = trim($_POST['foto_actual'] ?? '');
    $nombre_foto = $nombre_foto !== '' ? $nombre_foto : null;
} else {
    $nombre_foto = null;
}

if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

    $tipos_permitidos = ['image/jpeg', 'image/png', 'image/webp'];
    $tipo_real = mime_content_type($_FILES['foto']['tmp_name']);

    if (!in_array($tipo_real, $tipos_permitidos, true)) {
        header("Location: $redirigir?error=tipo_foto$sufijo_editar");
        exit();
    }

    if ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
        header("Location: $redirigir?error=tamano_foto$sufijo_editar");
        exit();
    }

    $extension        = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
    $nombre_foto_nueva = uniqid('entrenador_') . '.' . strtolower($extension);
    $ruta_destino      = '../recursos/imagenes/entrenadores/' . $nombre_foto_nueva;

    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
        header("Location: $redirigir?error=subir_foto$sufijo_editar");
        exit();
    }

    if ($accion === 'actualizar' && $nombre_foto && file_exists('../recursos/imagenes/entrenadores/' . $nombre_foto)) {
        unlink('../recursos/imagenes/entrenadores/' . $nombre_foto);
    }

    $nombre_foto = $nombre_foto_nueva;
}

// ============================================
// Guardar en la base de datos
// ============================================
if ($accion === 'guardar') {

    $sql = "INSERT INTO entrenadores (cedula, nombre, apellido, sexo, celular, correo, nacimiento, especialidad, fecha_contratacion, horario, estado, foto)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "ssssssssssss",
        $cedula, $nombre, $apellido, $sexo, $celular, $correo, $nacimiento, $especialidad, $fecha_contratacion, $horario, $estado, $nombre_foto
    );

    $mensaje_exito = 'exito=1';

} else {

    $sql = "UPDATE entrenadores
            SET cedula = ?, nombre = ?, apellido = ?, sexo = ?, celular = ?, correo = ?, nacimiento = ?,
                especialidad = ?, fecha_contratacion = ?, horario = ?, estado = ?, foto = ?
            WHERE id = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "ssssssssssssi",
        $cedula, $nombre, $apellido, $sexo, $celular, $correo, $nacimiento, $especialidad, $fecha_contratacion, $horario, $estado, $nombre_foto, $id
    );

    $mensaje_exito = 'exito=actualizado';
}

if (mysqli_stmt_execute($stmt)) {
    header("Location: $redirigir?$mensaje_exito");
} else {
    header("Location: $redirigir?error=guardar$sufijo_editar");
}

mysqli_stmt_close($stmt);
mysqli_close($conexion);
exit();