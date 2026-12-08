<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$redirigir = '../Mantenimientos/Proveedores/listar.php';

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

    $sql = "UPDATE proveedores SET estado = ? WHERE id_proveedor = ?";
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

$es_actualizar = ($accion === 'actualizar');
$id            = $es_actualizar ? (int) ($_POST['id'] ?? 0) : null;

$rnc            = trim($_POST['rnc'] ?? '');
$nombre_empresa = trim($_POST['nombre_empresa'] ?? '');
$categoria      = trim($_POST['categoria'] ?? '');
$contacto       = trim($_POST['contacto'] ?? '');
$telefono       = trim($_POST['telefono'] ?? '');
$correo         = trim($_POST['correo'] ?? '');
$direccion      = trim($_POST['direccion'] ?? '');
$estado         = $_POST['estado'] ?? 'Activo';

$sufijo_editar = $es_actualizar ? "&editar=$id" : '';

// Validación básica (correo y dirección son opcionales)
if ($rnc === '' || $nombre_empresa === '' || $categoria === '' || $contacto === '' || $telefono === '') {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

if ($es_actualizar && empty($id)) {
    header("Location: $redirigir?error=id_invalido");
    exit();
}

// Categoría: debe existir en el mantenimiento de categorías y estar Activa
// (o ser la que este proveedor ya tenía al editarlo)
$sql_cat = "SELECT estado FROM categorias WHERE nombre = ?";
$stmt_cat = mysqli_prepare($conexion, $sql_cat);
mysqli_stmt_bind_param($stmt_cat, "s", $categoria);
mysqli_stmt_execute($stmt_cat);
$fila_cat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cat));
mysqli_stmt_close($stmt_cat);

if (!$fila_cat) {
    header("Location: $redirigir?error=categoria_invalida$sufijo_editar");
    exit();
}

if (strtolower(trim((string) $fila_cat['estado'])) !== 'activo') {
    $categoria_ya_asignada = false;

    if ($es_actualizar) {
        $stmt_prov = mysqli_prepare($conexion, "SELECT categoria FROM proveedores WHERE id_proveedor = ?");
        mysqli_stmt_bind_param($stmt_prov, "i", $id);
        mysqli_stmt_execute($stmt_prov);
        $fila_prov = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_prov));
        mysqli_stmt_close($stmt_prov);

        $categoria_ya_asignada = $fila_prov && strcasecmp($fila_prov['categoria'], $categoria) === 0;
    }

    if (!$categoria_ya_asignada) {
        header("Location: $redirigir?error=categoria_invalida$sufijo_editar");
        exit();
    }
}

// Correo: si viene, debe tener formato válido
if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    header("Location: $redirigir?error=correo_invalido$sufijo_editar");
    exit();
}
$correo_sql = $correo !== '' ? $correo : null;
$direccion_sql = $direccion !== '' ? $direccion : null;

if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
    header("Location: $redirigir?error=estado_invalido$sufijo_editar");
    exit();
}

// RNC: no puede repetirse en otro proveedor
$sql_dup = "SELECT id_proveedor FROM proveedores WHERE rnc = ?" . ($es_actualizar ? " AND id_proveedor != ?" : "");
$stmt_dup = mysqli_prepare($conexion, $sql_dup);
if ($es_actualizar) {
    mysqli_stmt_bind_param($stmt_dup, "si", $rnc, $id);
} else {
    mysqli_stmt_bind_param($stmt_dup, "s", $rnc);
}
mysqli_stmt_execute($stmt_dup);
$res_dup = mysqli_stmt_get_result($stmt_dup);

if (mysqli_num_rows($res_dup) > 0) {
    mysqli_stmt_close($stmt_dup);
    header("Location: $redirigir?error=rnc_duplicado$sufijo_editar");
    exit();
}
mysqli_stmt_close($stmt_dup);

// ============================================
// Procesar el logo
// ============================================
if ($es_actualizar) {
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
    $nombre_foto_nueva = uniqid('proveedor_') . '.' . strtolower($extension);
    $ruta_destino      = '../recursos/imagenes/proveedores/' . $nombre_foto_nueva;

    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
        header("Location: $redirigir?error=subir_foto$sufijo_editar");
        exit();
    }

    // El logo anterior se borra DESPUÉS de guardar con éxito (más abajo)
    $foto_anterior_a_borrar = $es_actualizar ? $nombre_foto : null;

    $nombre_foto = $nombre_foto_nueva;
}

// ============================================
// Guardar en la base de datos
// ============================================
if (!$es_actualizar) {

    $sql = "INSERT INTO proveedores (rnc, nombre_empresa, categoria, contacto, telefono, correo, direccion, estado, foto)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "sssssssss",
        $rnc, $nombre_empresa, $categoria, $contacto, $telefono, $correo_sql, $direccion_sql, $estado, $nombre_foto
    );

    $mensaje_exito = 'exito=guardado';

} else {

    $sql = "UPDATE proveedores
            SET rnc = ?, nombre_empresa = ?, categoria = ?, contacto = ?, telefono = ?, correo = ?, direccion = ?, estado = ?, foto = ?
            WHERE id_proveedor = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "sssssssssi",
        $rnc, $nombre_empresa, $categoria, $contacto, $telefono, $correo_sql, $direccion_sql, $estado, $nombre_foto, $id
    );

    $mensaje_exito = 'exito=actualizado';
}

$guardado = false;
try {
    $guardado = mysqli_stmt_execute($stmt);
} catch (mysqli_sql_exception $e) {
    $guardado = false; // p. ej. RNC duplicado (UNIQUE)
}

if ($guardado) {
    // Ahora sí: borrar el logo anterior para no acumular archivos huérfanos
    if ($foto_anterior_a_borrar && file_exists('../recursos/imagenes/proveedores/' . $foto_anterior_a_borrar)) {
        unlink('../recursos/imagenes/proveedores/' . $foto_anterior_a_borrar);
    }
    header("Location: $redirigir?$mensaje_exito");
} else {
    // No dejar el logo nuevo si no se guardó
    if ($nombre_foto_nueva && file_exists('../recursos/imagenes/proveedores/' . $nombre_foto_nueva)) {
        unlink('../recursos/imagenes/proveedores/' . $nombre_foto_nueva);
    }
    header("Location: $redirigir?error=guardar$sufijo_editar");
}

mysqli_stmt_close($stmt);
mysqli_close($conexion);
exit();