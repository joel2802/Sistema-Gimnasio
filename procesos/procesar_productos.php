<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$redirigir = '../Mantenimientos/Productos/listar.php';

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

    $sql = "UPDATE productos SET estado = ? WHERE id = ?";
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
$codigo      = trim($_POST['codigo'] ?? '');
$nombre      = trim($_POST['nombre'] ?? '');
$categoria   = trim($_POST['categoria'] ?? '');
$stock       = $_POST['stock'] ?? '';
$precio      = $_POST['precio'] ?? '';
$vencimiento = trim($_POST['vencimiento'] ?? '');
$estado      = $_POST['estado'] ?? 'Activo';

$sufijo_editar = ($accion === 'actualizar') ? "&editar=$id" : '';

// Validación básica (vencimiento es opcional, no se exige)
if ($codigo === '' || $nombre === '' || $categoria === '' || $stock === '' || $precio === '') {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

if ($accion === 'actualizar' && empty($id)) {
    header("Location: $redirigir?error=guardar");
    exit();
}

// Código: no puede repetirse en otro producto
$sql_dup = "SELECT id FROM productos WHERE codigo = ?" . ($accion === 'actualizar' ? " AND id != ?" : "");
$stmt_dup = mysqli_prepare($conexion, $sql_dup);
if ($accion === 'actualizar') {
    mysqli_stmt_bind_param($stmt_dup, "si", $codigo, $id);
} else {
    mysqli_stmt_bind_param($stmt_dup, "s", $codigo);
}
mysqli_stmt_execute($stmt_dup);
$res_dup = mysqli_stmt_get_result($stmt_dup);

if (mysqli_num_rows($res_dup) > 0) {
    mysqli_stmt_close($stmt_dup);
    header("Location: $redirigir?error=codigo_duplicado$sufijo_editar");
    exit();
}
mysqli_stmt_close($stmt_dup);

// Stock: entero, mayor o igual a 0
if (!ctype_digit((string) $stock) || (int) $stock < 0) {
    header("Location: $redirigir?error=stock_invalido$sufijo_editar");
    exit();
}
$stock = (int) $stock;

// Precio: numérico, mayor a 0
if (!is_numeric($precio) || (float) $precio <= 0) {
    header("Location: $redirigir?error=precio_invalido$sufijo_editar");
    exit();
}
$precio = (float) $precio;

// Vencimiento: si viene, debe ser una fecha válida
$vencimiento_sql = null;
if ($vencimiento !== '') {
    $fecha_obj = DateTime::createFromFormat('Y-m-d', $vencimiento);
    if (!$fecha_obj) {
        header("Location: $redirigir?error=campos_vacios$sufijo_editar");
        exit();
    }
    $vencimiento_sql = $vencimiento;
}

if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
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
    $nombre_foto_nueva = uniqid('producto_') . '.' . strtolower($extension);
    $ruta_destino      = '../recursos/imagenes/productos/' . $nombre_foto_nueva;

    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
        header("Location: $redirigir?error=subir_foto$sufijo_editar");
        exit();
    }

    if ($accion === 'actualizar' && $nombre_foto && file_exists('../recursos/imagenes/productos/' . $nombre_foto)) {
        unlink('../recursos/imagenes/productos/' . $nombre_foto);
    }

    $nombre_foto = $nombre_foto_nueva;
}

// ============================================
// Guardar en la base de datos
// ============================================
if ($accion === 'guardar') {

    $sql = "INSERT INTO productos (codigo, nombre, categoria, stock, precio, vencimiento, estado, foto)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "sssidsss", $codigo, $nombre, $categoria, $stock, $precio, $vencimiento_sql, $estado, $nombre_foto);

    $mensaje_exito = 'exito=1';

} else {

    $sql = "UPDATE productos
            SET codigo = ?, nombre = ?, categoria = ?, stock = ?, precio = ?, vencimiento = ?, estado = ?, foto = ?
            WHERE id = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "sssidsssi", $codigo, $nombre, $categoria, $stock, $precio, $vencimiento_sql, $estado, $nombre_foto, $id);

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