<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../Mantenimientos/Reservas/listar.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$accion   = trim($_POST['accion']   ?? '');
$redir    = '../Mantenimientos/Reservas/listar.php';

// ============================================================
//  HELPERS
// ============================================================

/**
 * Devuelve las reservas activas (Pendiente|Confirmada|Asistio)
 * de un horario en una fecha, excluyendo opcionalmente un id.
 */
function contar_ocupados(mysqli $con, int $horario_id, string $fecha, int $excluir = 0): int {
    $st = mysqli_prepare($con,
        "SELECT COUNT(*) AS n FROM reservas_clases
         WHERE horario_id = ? AND fecha_reserva = ?
           AND estado IN ('Pendiente','Confirmada','Asistio')
           AND id_reserva_clase <> ?");
    mysqli_stmt_bind_param($st, 'isi', $horario_id, $fecha, $excluir);
    mysqli_stmt_execute($st);
    return (int) mysqli_fetch_assoc(mysqli_stmt_get_result($st))['n'];
}

/** Lee los cupos_disponibles de un horario. */
function cupos_del_horario(mysqli $con, int $horario_id): int {
    $st = mysqli_prepare($con, "SELECT cupos_disponibles FROM horarios_clases WHERE id_horario_clase = ?");
    mysqli_stmt_bind_param($st, 'i', $horario_id);
    mysqli_stmt_execute($st);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    return $row ? (int) $row['cupos_disponibles'] : 0;
}

// ============================================================
//  GUARDAR (nueva reserva)
// ============================================================
if ($accion === 'guardar') {

    $cliente_id    = (int) ($_POST['cliente_id']   ?? 0);
    $horario_id    = (int) ($_POST['horario_id']   ?? 0);
    $fecha_reserva = trim($_POST['fecha_reserva']  ?? '');
    $estado        = trim($_POST['estado']         ?? 'Pendiente');
    $observaciones = trim($_POST['observaciones']  ?? '');

    /* ── Validaciones ── */
    if (!$cliente_id || !$horario_id || !$fecha_reserva) {
        header("Location: $redir?error=campos_vacios");
        exit();
    }

    // Fecha no puede ser pasada (permitimos hoy)
    if ($fecha_reserva < date('Y-m-d')) {
        header("Location: $redir?error=fecha_pasada");
        exit();
    }

    // Cliente activo
    $st_cli = mysqli_prepare($conexion, "SELECT estado FROM clientes WHERE id_cliente = ?");
    mysqli_stmt_bind_param($st_cli, 'i', $cliente_id);
    mysqli_stmt_execute($st_cli);
    $cli_row = mysqli_fetch_assoc(mysqli_stmt_get_result($st_cli));
    if (!$cli_row || strcasecmp($cli_row['estado'], 'activo') !== 0) {
        header("Location: $redir?error=cliente_inactivo");
        exit();
    }

    // Cupos disponibles
    $cupos_max  = cupos_del_horario($conexion, $horario_id);
    $ocupados   = contar_ocupados($conexion, $horario_id, $fecha_reserva);
    if ($ocupados >= $cupos_max) {
        header("Location: $redir?error=sin_cupos");
        exit();
    }

    // Reserva duplicada
    $st_dup = mysqli_prepare($conexion,
        "SELECT id_reserva_clase FROM reservas_clases
         WHERE cliente_id = ? AND horario_id = ? AND fecha_reserva = ?
           AND estado IN ('Pendiente','Confirmada')");
    mysqli_stmt_bind_param($st_dup, 'iis', $cliente_id, $horario_id, $fecha_reserva);
    mysqli_stmt_execute($st_dup);
    if (mysqli_fetch_assoc(mysqli_stmt_get_result($st_dup))) {
        header("Location: $redir?error=duplicada");
        exit();
    }

    // Estado válido
    $estados_validos = ['Pendiente','Confirmada','Cancelada','Asistio','No_Asistio'];
    if (!in_array($estado, $estados_validos)) $estado = 'Pendiente';

    /* ── INSERT ── */
    $st_ins = mysqli_prepare($conexion,
        "INSERT INTO reservas_clases
            (cliente_id, horario_id, fecha_reserva, estado, observaciones)
         VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($st_ins, 'iisss',
        $cliente_id, $horario_id, $fecha_reserva, $estado, $observaciones);

    if (mysqli_stmt_execute($st_ins)) {
        header("Location: $redir?exito=guardado");
    } else {
        // Puede ser violación de clave única (race-condition)
        $errno = mysqli_errno($conexion);
        $param = ($errno === 1062) ? 'duplicada' : 'guardar';
        header("Location: $redir?error=$param");
    }
    exit();
}

// ============================================================
//  ACTUALIZAR (editar reserva existente)
// ============================================================
if ($accion === 'actualizar') {

    $id            = (int) ($_POST['id']           ?? 0);
    $cliente_id    = (int) ($_POST['cliente_id']   ?? 0);
    $horario_id    = (int) ($_POST['horario_id']   ?? 0);
    $fecha_reserva = trim($_POST['fecha_reserva']  ?? '');
    $estado        = trim($_POST['estado']         ?? 'Pendiente');
    $observaciones = trim($_POST['observaciones']  ?? '');

    if (!$id || !$cliente_id || !$horario_id || !$fecha_reserva) {
        header("Location: $redir?error=campos_vacios");
        exit();
    }

    // Cupos disponibles (excluye la propia reserva)
    $cupos_max = cupos_del_horario($conexion, $horario_id);
    $ocupados  = contar_ocupados($conexion, $horario_id, $fecha_reserva, $id);
    if (in_array($estado, ['Pendiente','Confirmada','Asistio']) && $ocupados >= $cupos_max) {
        header("Location: $redir?error=sin_cupos");
        exit();
    }

    // Duplicado (excluye la propia reserva)
    if (in_array($estado, ['Pendiente','Confirmada'])) {
        $st_dup = mysqli_prepare($conexion,
            "SELECT id_reserva_clase FROM reservas_clases
             WHERE cliente_id = ? AND horario_id = ? AND fecha_reserva = ?
               AND estado IN ('Pendiente','Confirmada') AND id_reserva_clase <> ?");
        mysqli_stmt_bind_param($st_dup, 'iisi', $cliente_id, $horario_id, $fecha_reserva, $id);
        mysqli_stmt_execute($st_dup);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($st_dup))) {
            header("Location: $redir?error=duplicada");
            exit();
        }
    }

    $estados_validos = ['Pendiente','Confirmada','Cancelada','Asistio','No_Asistio'];
    if (!in_array($estado, $estados_validos)) $estado = 'Pendiente';

    $st_upd = mysqli_prepare($conexion,
        "UPDATE reservas_clases
         SET cliente_id    = ?,
             horario_id    = ?,
             fecha_reserva = ?,
             estado        = ?,
             observaciones = ?
         WHERE id_reserva_clase = ?");
    mysqli_stmt_bind_param($st_upd, 'iisssi',
        $cliente_id, $horario_id, $fecha_reserva, $estado, $observaciones, $id);

    if (mysqli_stmt_execute($st_upd)) {
        header("Location: $redir?exito=actualizado");
    } else {
        $errno = mysqli_errno($conexion);
        $param = ($errno === 1062) ? 'duplicada' : 'guardar';
        header("Location: $redir?error=$param");
    }
    exit();
}

// ============================================================
//  CAMBIAR ESTADO (confirmar, cancelar, asistencia)
// ============================================================
if ($accion === 'cambiar_estado') {

    $id          = (int) ($_POST['id']           ?? 0);
    $nuevo_estado = trim($_POST['nuevo_estado']  ?? '');

    $estados_validos = ['Pendiente','Confirmada','Cancelada','Asistio','No_Asistio'];
    if (!$id || !in_array($nuevo_estado, $estados_validos)) {
        header("Location: $redir?error=estado_invalido");
        exit();
    }

    // Si se confirma, validar cupos (excluyendo la propia)
    if (in_array($nuevo_estado, ['Pendiente','Confirmada','Asistio'])) {
        // Obtener horario y fecha de esta reserva
        $st_r = mysqli_prepare($conexion,
            "SELECT horario_id, fecha_reserva FROM reservas_clases WHERE id_reserva_clase = ?");
        mysqli_stmt_bind_param($st_r, 'i', $id);
        mysqli_stmt_execute($st_r);
        $row_r = mysqli_fetch_assoc(mysqli_stmt_get_result($st_r));

        if ($row_r) {
            $cupos_max = cupos_del_horario($conexion, (int) $row_r['horario_id']);
            $ocupados  = contar_ocupados($conexion, (int) $row_r['horario_id'],
                                         $row_r['fecha_reserva'], $id);
            if ($ocupados >= $cupos_max) {
                header("Location: $redir?error=sin_cupos");
                exit();
            }
        }
    }

    $st_upd = mysqli_prepare($conexion,
        "UPDATE reservas_clases SET estado = ? WHERE id_reserva_clase = ?");
    mysqli_stmt_bind_param($st_upd, 'si', $nuevo_estado, $id);

    if (mysqli_stmt_execute($st_upd)) {
        $param_exito = match ($nuevo_estado) {
            'Confirmada' => 'confirmado',
            'Cancelada'  => 'cancelado',
            'Asistio'    => 'asistio',
            'No_Asistio' => 'no_asistio',
            default      => 'actualizado',
        };
        header("Location: $redir?exito=$param_exito");
    } else {
        header("Location: $redir?error=guardar");
    }
    exit();
}

// Acción no reconocida
header("Location: $redir");
exit();