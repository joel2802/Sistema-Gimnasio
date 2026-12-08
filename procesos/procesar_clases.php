<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$redirigir = '../Mantenimientos/Clases/listar.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirigir");
    exit();
}

$accion = $_POST['accion'] ?? '';

// ============================================
// ACCION: cambiar_estado (activar / desactivar)
// ============================================
if ($accion === 'cambiar_estado') {

    $id = (int) $_POST['id'];
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    if (empty($id) || !in_array($nuevo_estado, ['Activo', 'Inactivo'], true)) {
        header("Location: $redirigir?error=id_invalido");
        exit();
    }

    $sql  = "UPDATE clases_actividades SET estado = ? WHERE id_clase_actividad = ?";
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
// ACCION: guardar (crear) o actualizar (editar)
// ============================================
if ($accion !== 'guardar' && $accion !== 'actualizar') {
    header("Location: $redirigir");
    exit();
}

$id               = ($accion === 'actualizar') ? (int) $_POST['id'] : null;
$nombre           = trim($_POST['nombre']);
$categoria        = trim($_POST['categoria']);
$nivel            = $_POST['nivel'];
$duracion         = (int) $_POST['duracion_minutos'];
$capacidad        = (int) $_POST['capacidad_maxima'];
$entrenador_id    = !empty($_POST['entrenador_id']) ? (int) $_POST['entrenador_id'] : null;
$costo_extra      = isset($_POST['costo_extra']) && $_POST['costo_extra'] !== '' ? (float) $_POST['costo_extra'] : 0.00;
$descripcion      = trim($_POST['descripcion'] ?? '');
$estado           = $_POST['estado'];

$sufijo_editar = ($accion === 'actualizar') ? "&editar=$id" : '';

// Validacion basica
if (empty($nombre) || empty($categoria) || empty($nivel) || empty($estado)
    || $duracion <= 0 || $capacidad <= 0) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

// Duracion y capacidad positivos
if ($duracion <= 0) {
    header("Location: $redirigir?error=duracion_invalida$sufijo_editar");
    exit();
}

if ($capacidad <= 0) {
    header("Location: $redirigir?error=capacidad_invalida$sufijo_editar");
    exit();
}

// Estado valido
if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

// Nivel valido
$niveles_validos = ['Todos', 'Basico', 'Intermedio', 'Avanzado'];
if (!in_array($nivel, $niveles_validos, true)) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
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

$nombre_foto_nueva      = null;
$foto_anterior_a_borrar = null;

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

    $extension         = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
    $nombre_foto_nueva = uniqid('clase_') . '.' . strtolower($extension);
    $ruta_destino      = '../recursos/imagenes/clases/' . $nombre_foto_nueva;

    // Crear directorio si no existe
    if (!is_dir('../recursos/imagenes/clases/')) {
        mkdir('../recursos/imagenes/clases/', 0755, true);
    }

    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
        header("Location: $redirigir?error=subir_foto$sufijo_editar");
        exit();
    }

    // La foto anterior se borra DESPUÉS de guardar con éxito (más abajo)
    $foto_anterior_a_borrar = ($accion === 'actualizar') ? $nombre_foto : null;

    $nombre_foto = $nombre_foto_nueva;
}

// ============================================
// Guardar en la base de datos
// ============================================
if ($accion === 'guardar') {

    $sql = "INSERT INTO clases_actividades
                (nombre, descripcion, categoria, duracion_minutos, capacidad_maxima, nivel,
                 id_entrenador, costo_extra, foto, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param(
        $stmt, "sssiisidss",
        $nombre, $descripcion, $categoria, $duracion, $capacidad, $nivel,
        $entrenador_id, $costo_extra, $nombre_foto, $estado
    );

    $mensaje_exito = 'exito=1';

} else {

    $sql = "UPDATE clases_actividades
            SET nombre = ?, descripcion = ?, categoria = ?, duracion_minutos = ?,
                capacidad_maxima = ?, nivel = ?, id_entrenador = ?, costo_extra = ?,
                foto = ?, estado = ?
            WHERE id_clase_actividad = ?";

    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param(
        $stmt, "sssiisidss" . "i",
        $nombre, $descripcion, $categoria, $duracion, $capacidad, $nivel,
        $entrenador_id, $costo_extra, $nombre_foto, $estado, $id
    );

    $mensaje_exito = 'exito=actualizado';
}

$guardado = false;
try {
    $guardado = mysqli_stmt_execute($stmt);
} catch (mysqli_sql_exception $e) {
    $guardado = false; // p. ej. entrenador inexistente (llave foránea)
}

if ($guardado) {
    // Ahora sí: borrar la foto anterior para no acumular archivos huérfanos
    if ($foto_anterior_a_borrar && file_exists('../recursos/imagenes/clases/' . $foto_anterior_a_borrar)) {
        unlink('../recursos/imagenes/clases/' . $foto_anterior_a_borrar);
    }
    header("Location: $redirigir?$mensaje_exito");
} else {
    // No dejar la foto nueva si no se guardó
    if ($nombre_foto_nueva && file_exists('../recursos/imagenes/clases/' . $nombre_foto_nueva)) {
        unlink('../recursos/imagenes/clases/' . $nombre_foto_nueva);
    }
    header("Location: $redirigir?error=guardar$sufijo_editar");
}

mysqli_stmt_close($stmt);
mysqli_close($conexion);
exit();