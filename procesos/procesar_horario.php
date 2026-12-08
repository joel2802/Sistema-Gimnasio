<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$redirigir = '../Mantenimientos/Horarios/listar.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirigir");
    exit();
}

$accion = $_POST['accion'] ?? '';

// ============================================
// ACCION: cambiar_estado
// ============================================
if ($accion === 'cambiar_estado') {

    $id = (int) $_POST['id'];
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    $estados_validos = ['Activo', 'Inactivo', 'Cancelado'];

    if (empty($id) || !in_array($nuevo_estado, $estados_validos, true)) {
        header("Location: $redirigir?error=id_invalido");
        exit();
    }

    $sql  = "UPDATE horarios_clases SET estado = ? WHERE id_horario_clase = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "si", $nuevo_estado, $id);

    if (mysqli_stmt_execute($stmt)) {
        $exito = match($nuevo_estado) {
            'Inactivo'  => 'desactivado',
            'Cancelado' => 'cancelado',
            default     => 'reactivado',
        };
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

$id             = ($accion === 'actualizar') ? (int) $_POST['id'] : null;
$clase_id       = (int) $_POST['clase_id'];
$entrenador_id  = !empty($_POST['entrenador_id']) ? (int) $_POST['entrenador_id'] : null;
$dia_semana     = $_POST['dia_semana'];
$hora_inicio    = $_POST['hora_inicio'];
$hora_fin       = $_POST['hora_fin'];
$aula           = trim($_POST['aula'] ?? '');
$aula           = $aula !== '' ? $aula : null;
$cupos          = (int) $_POST['cupos_disponibles'];
$estado         = $_POST['estado'];

$sufijo_editar = ($accion === 'actualizar') ? "&editar=$id" : '';

// Validacion basica
$dias_validos   = ['Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo'];
$estados_validos = ['Activo','Inactivo','Cancelado'];

if (empty($clase_id) || empty($dia_semana) || empty($hora_inicio) || empty($hora_fin)
    || !in_array($dia_semana, $dias_validos, true)
    || !in_array($estado, $estados_validos, true)) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

// Hora fin mayor que hora inicio
if ($hora_fin <= $hora_inicio) {
    header("Location: $redirigir?error=hora_invalida$sufijo_editar");
    exit();
}

// Cupos valido
if ($cupos < 0) {
    header("Location: $redirigir?error=cupos_invalidos$sufijo_editar");
    exit();
}

// ============================================
// Conflictos: la tabla no tiene UNIQUE, así que se valida aquí.
// Un horario Activo no puede solaparse (mismo día y horas cruzadas)
// con otro Activo que use la misma aula o el mismo entrenador.
// ============================================
if ($estado === 'Activo') {

    $sql_conf = "SELECT id_horario_clase FROM horarios_clases
                 WHERE dia_semana = ? AND estado = 'Activo'
                   AND hora_inicio < ? AND hora_fin > ?
                   AND ((aula IS NOT NULL AND aula = ?) OR (entrenador_id IS NOT NULL AND entrenador_id = ?))"
              . ($accion === 'actualizar' ? " AND id_horario_clase != ?" : "");
    $stmt_conf = mysqli_prepare($conexion, $sql_conf);

    if ($accion === 'actualizar') {
        mysqli_stmt_bind_param($stmt_conf, "ssssii", $dia_semana, $hora_fin, $hora_inicio, $aula, $entrenador_id, $id);
    } else {
        mysqli_stmt_bind_param($stmt_conf, "ssssi", $dia_semana, $hora_fin, $hora_inicio, $aula, $entrenador_id);
    }
    mysqli_stmt_execute($stmt_conf);
    $hay_conflicto = mysqli_num_rows(mysqli_stmt_get_result($stmt_conf)) > 0;
    mysqli_stmt_close($stmt_conf);

    if ($hay_conflicto) {
        header("Location: $redirigir?error=horario_conflicto$sufijo_editar");
        exit();
    }
}

// ============================================
// Guardar en base de datos
// ============================================
if ($accion === 'guardar') {

    $sql = "INSERT INTO horarios_clases
                (clase_id, entrenador_id, dia_semana, hora_inicio, hora_fin, aula, cupos_disponibles, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param(
        $stmt, "iissssis",
        $clase_id, $entrenador_id, $dia_semana, $hora_inicio, $hora_fin, $aula, $cupos, $estado
    );

    $mensaje_exito = 'exito=1';

} else {

    $sql = "UPDATE horarios_clases
            SET clase_id = ?, entrenador_id = ?, dia_semana = ?, hora_inicio = ?,
                hora_fin = ?, aula = ?, cupos_disponibles = ?, estado = ?
            WHERE id_horario_clase = ?";

    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param(
        $stmt, "iissssisi",
        $clase_id, $entrenador_id, $dia_semana, $hora_inicio, $hora_fin, $aula, $cupos, $estado, $id
    );

    $mensaje_exito = 'exito=actualizado';
}

$guardado = false;
try {
    $guardado = mysqli_stmt_execute($stmt);
} catch (mysqli_sql_exception $e) {
    $guardado = false; // p. ej. clase o entrenador inexistente (llave foránea)
}

if ($guardado) {
    header("Location: $redirigir?$mensaje_exito");
} else {
    header("Location: $redirigir?error=guardar$sufijo_editar");
}

mysqli_stmt_close($stmt);
mysqli_close($conexion);
exit();