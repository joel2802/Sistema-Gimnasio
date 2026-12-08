<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

mysqli_set_charset($conexion, 'utf8mb4');
// Errores como valor de retorno (no excepciones), igual que en procesar_entrenador.php
mysqli_report(MYSQLI_REPORT_OFF);

$redirigir = '../Mantenimientos/Maquinas/listar.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirigir");
    exit();
}

$accion = $_POST['accion'] ?? '';

/**
 * ¿La máquina tiene mantenimientos abiertos (Pendiente o En_Proceso)?
 */
function tiene_mantenimiento_abierto($conexion, int $id_maquina): bool {
    $stmt = mysqli_prepare($conexion,
        "SELECT COUNT(*) AS total FROM mantenimientos
         WHERE id_maquina = ? AND estado IN ('Pendiente','En_Proceso')");
    mysqli_stmt_bind_param($stmt, "i", $id_maquina);
    mysqli_stmt_execute($stmt);
    $fila = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return ((int) ($fila['total'] ?? 0)) > 0;
}

// ============================================
// ACCIÓN: cambiar_estado (activar / desactivar)
// ============================================
if ($accion === 'cambiar_estado') {

    $id = (int) ($_POST['id'] ?? 0);
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    if ($id <= 0 || !in_array($nuevo_estado, ['Activo', 'Inactivo'], true)) {
        header("Location: $redirigir?error=id_invalido");
        exit();
    }

    // No se puede desactivar una máquina con mantenimientos en curso
    if ($nuevo_estado === 'Inactivo' && tiene_mantenimiento_abierto($conexion, $id)) {
        header("Location: $redirigir?error=mantenimiento_abierto");
        exit();
    }

    $estado_bd = strtolower($nuevo_estado); // enum: 'activo' | 'inactivo'

    $stmt = mysqli_prepare($conexion, "UPDATE maquinas SET estado = ? WHERE id_maquina = ? AND estado <> 'eliminado'");
    mysqli_stmt_bind_param($stmt, "si", $estado_bd, $id);

    if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) >= 0) {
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

$id               = $accion === 'actualizar' ? (int) ($_POST['id'] ?? 0) : 0;
$codigo           = strtoupper(trim($_POST['codigo'] ?? ''));
$nombre           = trim($_POST['nombre'] ?? '');
$marca            = trim($_POST['marca'] ?? '');
$modelo           = trim($_POST['modelo'] ?? '');
$numero_serie     = trim($_POST['numero_serie'] ?? '');
$ubicacion        = trim($_POST['ubicacion'] ?? '');
$fecha_adquisicion = trim($_POST['fecha_adquisicion'] ?? '');
$estado_operativo = $_POST['estado_operativo'] ?? '';
$estado           = $_POST['estado'] ?? 'Activo';

if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
    $estado = 'Activo';
}

$sufijo_editar = ($accion === 'actualizar') ? "&editar=$id" : '';

if ($accion === 'actualizar' && $id <= 0) {
    header("Location: $redirigir?error=id_invalido");
    exit();
}

// Campos obligatorios
if ($codigo === '' || $nombre === '' || $estado_operativo === '') {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

// Código: letras, números, guion y guion bajo (máx. 30)
if (!preg_match('/^[A-Z0-9_-]{1,30}$/', $codigo)) {
    header("Location: $redirigir?error=codigo_invalido$sufijo_editar");
    exit();
}

// Longitudes máximas según la tabla
if (mb_strlen($nombre) > 100 || mb_strlen($marca) > 60 || mb_strlen($modelo) > 60
    || mb_strlen($numero_serie) > 80 || mb_strlen($ubicacion) > 100) {
    header("Location: $redirigir?error=texto_largo$sufijo_editar");
    exit();
}

if (!in_array($estado_operativo, ['Operativa', 'En_Mantenimiento', 'Fuera_de_Servicio'], true)) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

// Fecha de adquisición: opcional, pero válida y no futura
if ($fecha_adquisicion !== '') {
    $fecha_obj = DateTime::createFromFormat('Y-m-d', $fecha_adquisicion);
    $fecha_ok  = $fecha_obj && $fecha_obj->format('Y-m-d') === $fecha_adquisicion;
    if (!$fecha_ok || $fecha_obj > new DateTime('today')) {
        header("Location: $redirigir?error=fecha_invalida$sufijo_editar");
        exit();
    }
}

// Opcionales vacíos -> NULL
$marca_bd        = $marca !== '' ? $marca : null;
$modelo_bd       = $modelo !== '' ? $modelo : null;
$serie_bd        = $numero_serie !== '' ? $numero_serie : null;
$ubicacion_bd    = $ubicacion !== '' ? $ubicacion : null;
$fecha_bd        = $fecha_adquisicion !== '' ? $fecha_adquisicion : null;
$estado_bd       = strtolower($estado); // enum: 'activo' | 'inactivo'

// ============================================
// Reglas de negocio
// ============================================

// Código único (la tabla tiene UNIQUE, pero así damos un mensaje claro)
$stmt_dup = mysqli_prepare($conexion, "SELECT id_maquina FROM maquinas WHERE codigo = ? AND id_maquina <> ?");
mysqli_stmt_bind_param($stmt_dup, "si", $codigo, $id);
mysqli_stmt_execute($stmt_dup);
$hay_duplicado = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_dup)) !== null;
mysqli_stmt_close($stmt_dup);

if ($hay_duplicado) {
    header("Location: $redirigir?error=codigo_duplicado$sufijo_editar");
    exit();
}

if ($accion === 'actualizar') {
    // La máquina debe existir y no estar eliminada
    $stmt_ex = mysqli_prepare($conexion, "SELECT estado, foto FROM maquinas WHERE id_maquina = ?");
    mysqli_stmt_bind_param($stmt_ex, "i", $id);
    mysqli_stmt_execute($stmt_ex);
    $actual = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ex));
    mysqli_stmt_close($stmt_ex);

    if (!$actual || $actual['estado'] === 'eliminado') {
        header("Location: $redirigir?error=id_invalido");
        exit();
    }

    // No inactivar desde el formulario una máquina con mantenimientos abiertos
    if ($estado === 'Inactivo' && $actual['estado'] !== 'inactivo' && tiene_mantenimiento_abierto($conexion, $id)) {
        header("Location: $redirigir?error=mantenimiento_abierto$sufijo_editar");
        exit();
    }
}

// ============================================
// Procesar la foto (opcional)
// ============================================
$carpeta_fotos = '../recursos/imagenes/maquinas/';

// Al actualizar se conserva la foto que ya tiene (leída de la BD, no del formulario)
$nombre_foto = ($accion === 'actualizar' && !empty($actual['foto'])) ? $actual['foto'] : null;
$nombre_foto_nueva      = null;
$foto_anterior_a_borrar = null;

if (isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {

    if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        header("Location: $redirigir?error=subir_foto$sufijo_editar");
        exit();
    }

    $tipos_permitidos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $tipo_real = mime_content_type($_FILES['foto']['tmp_name']);

    if (!isset($tipos_permitidos[$tipo_real])) {
        header("Location: $redirigir?error=tipo_foto$sufijo_editar");
        exit();
    }

    if ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
        header("Location: $redirigir?error=tamano_foto$sufijo_editar");
        exit();
    }

    if (!is_dir($carpeta_fotos)) {
        mkdir($carpeta_fotos, 0755, true);
    }

    // La extensión sale del tipo real del archivo, no del nombre que manda el usuario
    $nombre_foto_nueva = uniqid('maquina_') . '.' . $tipos_permitidos[$tipo_real];

    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $carpeta_fotos . $nombre_foto_nueva)) {
        header("Location: $redirigir?error=subir_foto$sufijo_editar");
        exit();
    }

    // La foto anterior se borra DESPUÉS de guardar con éxito (más abajo)
    $foto_anterior_a_borrar = $nombre_foto;
    $nombre_foto = $nombre_foto_nueva;
}

// ============================================
// Guardar en la base de datos
// ============================================
$guardado      = false;
$mensaje_exito = ($accion === 'guardar') ? 'exito=1' : 'exito=actualizado';

if ($accion === 'guardar') {
    $sql = "INSERT INTO maquinas (codigo, nombre, marca, modelo, numero_serie, ubicacion, fecha_adquisicion, estado_operativo, estado, foto)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conexion, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ssssssssss",
            $codigo, $nombre, $marca_bd, $modelo_bd, $serie_bd, $ubicacion_bd, $fecha_bd, $estado_operativo, $estado_bd, $nombre_foto);
    }
} else {
    $sql = "UPDATE maquinas
            SET codigo = ?, nombre = ?, marca = ?, modelo = ?, numero_serie = ?, ubicacion = ?,
                fecha_adquisicion = ?, estado_operativo = ?, estado = ?, foto = ?
            WHERE id_maquina = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ssssssssssi",
            $codigo, $nombre, $marca_bd, $modelo_bd, $serie_bd, $ubicacion_bd, $fecha_bd, $estado_operativo, $estado_bd, $nombre_foto, $id);
    }
}

if ($stmt) {
    $guardado = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

if ($guardado) {
    // Borrar la foto anterior para no acumular archivos huérfanos
    if ($foto_anterior_a_borrar && file_exists($carpeta_fotos . $foto_anterior_a_borrar)) {
        unlink($carpeta_fotos . $foto_anterior_a_borrar);
    }
    header("Location: $redirigir?$mensaje_exito");
} else {
    // No dejar la foto nueva si no se guardó
    if ($nombre_foto_nueva && file_exists($carpeta_fotos . $nombre_foto_nueva)) {
        unlink($carpeta_fotos . $nombre_foto_nueva);
    }
    header("Location: $redirigir?error=guardar$sufijo_editar");
}

mysqli_close($conexion);
exit();