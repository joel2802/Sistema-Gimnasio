<?php
session_start();

$accion    = $_POST['accion'] ?? '';
$redirigir = '../Mantenimientos/AccesoQR/listar.php';

// "validar" es una llamada desde el escáner (responde JSON); el resto son formularios (redirigen)
function json_salida(array $datos, int $codigo_http = 200): void
{
    http_response_code($codigo_http);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit();
}

if (!isset($_SESSION['usuario'])) {
    if ($accion === 'validar') {
        json_salida(['error' => 'sin_sesion'], 401);
    }
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

// Necesario para que los acentos y la ñ se lean y se guarden bien
mysqli_set_charset($conexion, 'utf8mb4');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirigir");
    exit();
}

// ============================================
// Crea un código QR nuevo para una membresía.
// El código es un token aleatorio de 32 caracteres (no lleva datos del socio).
// ============================================
function crear_qr(mysqli $conexion, int $id_servicio): bool
{
    for ($intento = 0; $intento < 3; $intento++) {
        $codigo = bin2hex(random_bytes(16));
        $stmt = mysqli_prepare($conexion, "INSERT INTO codigos_qr (id_servicio, codigo) VALUES (?, ?)");
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, "is", $id_servicio, $codigo);
        $ok = mysqli_stmt_execute($stmt);
        $errno = mysqli_errno($conexion);
        mysqli_stmt_close($stmt);

        if ($ok) {
            return true;
        }
        // 1062 = código repetido (casi imposible); se vuelve a intentar con otro
        if ($errno !== 1062) {
            return false;
        }
    }
    return false;
}

function servicio_existe(mysqli $conexion, int $id_servicio): bool
{
    $stmt = mysqli_prepare($conexion, "SELECT id_servicio FROM servicios WHERE id_servicio = ?");
    mysqli_stmt_bind_param($stmt, "i", $id_servicio);
    mysqli_stmt_execute($stmt);
    $existe = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) !== null;
    mysqli_stmt_close($stmt);
    return $existe;
}

function tiene_qr_activo(mysqli $conexion, int $id_servicio): bool
{
    $stmt = mysqli_prepare($conexion, "SELECT id_codigo_qr FROM codigos_qr WHERE id_servicio = ? AND estado = 'Activo' LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id_servicio);
    mysqli_stmt_execute($stmt);
    $tiene = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) !== null;
    mysqli_stmt_close($stmt);
    return $tiene;
}

// ============================================
// ACCIÓN: validar (escaneo en la entrada)
// ============================================
if ($accion === 'validar') {

    $codigo   = trim($_POST['codigo'] ?? '');
    $id_punto = (int) ($_POST['id_punto'] ?? 0);

    if ($codigo === '') {
        json_salida(['error' => 'codigo_vacio'], 400);
    }
    $codigo = substr($codigo, 0, 64);

    // El punto de acceso debe existir y estar activo
    $stmt = mysqli_prepare($conexion, "SELECT nombre FROM puntos_acceso WHERE id_punto_acceso = ? AND estado = 'Activo'");
    mysqli_stmt_bind_param($stmt, "i", $id_punto);
    mysqli_stmt_execute($stmt);
    $punto = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$punto) {
        json_salida(['error' => 'punto_invalido'], 400);
    }

    // Se busca el código con coincidencia exacta (mayúsculas y minúsculas importan)
    $sql = "SELECT q.id_codigo_qr, q.estado AS qr_estado, q.id_servicio,
                   s.id_cliente, s.estado AS serv_estado, s.fecha_vencimiento,
                   (s.fecha_inicio > CURDATE()) AS no_inicia,
                   (s.fecha_vencimiento < CURDATE()) AS vencida,
                   c.estado AS cliente_estado, pl.nombre AS plan,
                   CONCAT_WS(' ', p.nombre, p.apellido_p, p.apellido_m) AS cliente
            FROM codigos_qr q
            JOIN servicios s ON s.id_servicio = q.id_servicio
            JOIN clientes c  ON c.id_cliente = s.id_cliente
            JOIN persona p   ON p.id_persona = c.id_persona
            JOIN planes pl   ON pl.id_plan = s.id_plan
            WHERE q.codigo = ? AND BINARY q.codigo = ?
            LIMIT 1";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $codigo, $codigo);
    mysqli_stmt_execute($stmt);
    $qr = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    // Misma lógica de decisión, en este orden
    if (!$qr) {
        $resultado = 'Rechazado'; $motivo = 'Codigo_Invalido';
    } elseif (strtolower($qr['qr_estado']) !== 'activo') {
        $resultado = 'Rechazado'; $motivo = 'Codigo_Inactivo';
    } elseif (strtolower($qr['cliente_estado']) !== 'activo') {
        $resultado = 'Rechazado'; $motivo = 'Cliente_Inactivo';
    } elseif (strtolower($qr['serv_estado']) === 'inactivo' || (int) $qr['no_inicia'] === 1) {
        $resultado = 'Rechazado'; $motivo = 'Membresia_Inactiva';
    } elseif (strtolower($qr['serv_estado']) === 'vencido' || (int) $qr['vencida'] === 1) {
        $resultado = 'Rechazado'; $motivo = 'Membresia_Vencida';
    } else {
        $resultado = 'Permitido'; $motivo = 'Acceso_Valido';
    }

    // Cada intento queda registrado (permitido o rechazado), incluso con códigos que no existen
    $id_qr       = $qr ? (int) $qr['id_codigo_qr'] : null;
    $id_servicio = $qr ? (int) $qr['id_servicio'] : null;
    $id_cliente  = $qr ? (int) $qr['id_cliente'] : null;

    $sql = "INSERT INTO registro_accesos (id_codigo_qr, codigo_leido, id_servicio, id_cliente, id_punto_acceso, resultado, motivo)
            VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "isiiiss", $id_qr, $codigo, $id_servicio, $id_cliente, $id_punto, $resultado, $motivo);

    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        json_salida(['error' => 'guardar'], 500);
    }
    $id_acceso = mysqli_insert_id($conexion);
    mysqli_stmt_close($stmt);

    $r = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT fecha_hora FROM registro_accesos WHERE id_acceso = " . (int) $id_acceso));

    json_salida([
        'id'         => $id_acceso,
        'fecha_hora' => $r ? $r['fecha_hora'] : date('Y-m-d H:i:s'),
        'resultado'  => $resultado,
        'motivo'     => $motivo,
        'cliente'    => $qr ? $qr['cliente'] : '',
        'plan'       => $qr ? $qr['plan'] : '',
        'vence'      => $qr ? $qr['fecha_vencimiento'] : '',
        'punto'      => $punto['nombre'],
    ]);
}

// ============================================
// ACCIONES DE CÓDIGOS: generar / regenerar / desactivar
// ============================================
$id_servicio = (int) ($_POST['id_servicio'] ?? 0);

if (in_array($accion, ['generar_qr', 'regenerar_qr', 'desactivar_qr'], true)) {

    if ($id_servicio <= 0 || !servicio_existe($conexion, $id_servicio)) {
        header("Location: $redirigir?tab=2&error=servicio_invalido");
        exit();
    }

    if ($accion === 'generar_qr') {

        if (tiene_qr_activo($conexion, $id_servicio)) {
            header("Location: $redirigir?tab=2&error=qr_activo");
            exit();
        }
        if (crear_qr($conexion, $id_servicio)) {
            header("Location: $redirigir?tab=2&exito=generado&ver=$id_servicio");
        } else {
            header("Location: $redirigir?tab=2&error=guardar");
        }
        exit();
    }

    if ($accion === 'regenerar_qr') {

        // Se desactiva el código anterior y se crea el nuevo en una sola transacción
        mysqli_begin_transaction($conexion);

        $stmt = mysqli_prepare($conexion, "UPDATE codigos_qr SET estado = 'Inactivo', fecha_desactivacion = NOW()
                                           WHERE id_servicio = ? AND estado = 'Activo'");
        mysqli_stmt_bind_param($stmt, "i", $id_servicio);
        $desactivado = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($desactivado && crear_qr($conexion, $id_servicio)) {
            mysqli_commit($conexion);
            header("Location: $redirigir?tab=2&exito=regenerado&ver=$id_servicio");
        } else {
            mysqli_rollback($conexion);
            header("Location: $redirigir?tab=2&error=guardar");
        }
        exit();
    }

    // desactivar_qr
    $stmt = mysqli_prepare($conexion, "UPDATE codigos_qr SET estado = 'Inactivo', fecha_desactivacion = NOW()
                                       WHERE id_servicio = ? AND estado = 'Activo'");
    mysqli_stmt_bind_param($stmt, "i", $id_servicio);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    header("Location: $redirigir?tab=2&" . ($ok ? 'exito=desactivado' : 'error=guardar'));
    exit();
}

header("Location: $redirigir?error=accion_invalida");
exit();