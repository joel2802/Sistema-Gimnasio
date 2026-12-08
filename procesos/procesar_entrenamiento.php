<?php


error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

// AJUSTA esta ruta si tu carpeta de la pantalla se llama distinto
const REDIR = '../Mantenimientos/Entrenamiento/listar.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . REDIR);
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

mysqli_report(MYSQLI_REPORT_OFF);

const DIAS_SEMANA      = ['Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado', 'Domingo'];
const TIPOS_OBJETIVO   = ['Perdida_Peso', 'Ganancia_Masa_Muscular', 'Reduccion_Grasa', 'Tonificacion', 'Resistencia', 'Rehabilitacion', 'Otro'];
const ESTADOS_OBJETIVO = ['En_Progreso', 'Cumplido', 'Parcial', 'No_Cumplido', 'Cancelado'];
const RESULTADOS       = ['En_Progreso', 'Cumplido', 'Parcial', 'No_Cumplido'];
const DECISIONES       = ['Continuar', 'Reajustar_Rutina', 'Renovar_Plan', 'Cerrar_Plan'];

// ============================================================
// HELPERS
// ============================================================

/** Redirige al listado (en la fase indicada) con ?exito=... o ?error=... */
function volver(int $fase, string $tipo, string $clave): void {
    header('Location: ' . REDIR . '?fase=' . $fase . '&' . $tipo . '=' . urlencode($clave));
    exit();
}

/** Valor de $_POST como texto recortado ('' si no existe o es un arreglo). */
function p(string $k): string {
    $v = $_POST[$k] ?? '';
    return is_string($v) ? trim($v) : '';
}

/** Valor numerico de $_POST, o null si viene vacio / no es numerico. */
function pn(string $k): ?float {
    $v = p($k);
    return ($v !== '' && is_numeric($v)) ? (float) $v : null;
}

/** Texto de $_POST limitado a $max caracteres, o null si viene vacio. */
function pt(string $k, int $max = 65535): ?string {
    $v = p($k);
    return $v === '' ? null : mb_substr($v, 0, $max);
}

function fecha_ok(string $f): bool {
    $d = DateTime::createFromFormat('Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

/** Acepta HH:MM o HH:MM:SS y devuelve HH:MM:SS (o null si es invalida). */
function hora_norm(string $h): ?string {
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $h)) return null;
    return strlen($h) === 5 ? $h . ':00' : $h;
}

/** SELECT que devuelve una sola fila (o null). */
function fila(mysqli $con, string $sql, string $tipos = '', array $params = []): ?array {
    $st = mysqli_prepare($con, $sql);
    if (!$st) return null;
    if ($tipos !== '') mysqli_stmt_bind_param($st, $tipos, ...$params);
    if (!mysqli_stmt_execute($st)) { mysqli_stmt_close($st); return null; }
    $rs  = mysqli_stmt_get_result($st);
    $row = $rs ? mysqli_fetch_assoc($rs) : null;
    mysqli_stmt_close($st);
    return $row ?: null;
}

/** INSERT / UPDATE. Devuelve ['ok','errno','id','filas']. */
function ejecutar(mysqli $con, string $sql, string $tipos = '', array $params = []): array {
    $res = ['ok' => false, 'errno' => 0, 'id' => 0, 'filas' => 0];
    $st  = mysqli_prepare($con, $sql);
    if (!$st) { $res['errno'] = mysqli_errno($con); return $res; }
    if ($tipos !== '') mysqli_stmt_bind_param($st, $tipos, ...$params);
    $res['ok'] = mysqli_stmt_execute($st);
    if ($res['ok']) {
        $res['id']    = (int) mysqli_insert_id($con);
        $res['filas'] = max(0, (int) mysqli_stmt_affected_rows($st));
    } else {
        $res['errno'] = mysqli_stmt_errno($st);
    }
    mysqli_stmt_close($st);
    return $res;
}

function entrenador_activo(mysqli $con, int $id): bool {
    return fila($con, "SELECT 1 AS ok FROM entrenadores WHERE id_entrenador = ? AND estado = 'activo'", 'i', [$id]) !== null;
}

/** El servicio (membresia) esta Activo, no vencido a la fecha dada y el cliente esta activo. */
function membresia_activa_servicio(mysqli $con, int $id_servicio, string $fecha): bool {
    return fila($con,
        "SELECT 1 AS ok
           FROM servicios s
           INNER JOIN clientes c ON c.id_cliente = s.id_cliente
          WHERE s.id_servicio = ? AND s.estado = 'Activo'
            AND s.fecha_vencimiento >= ? AND c.estado = 'activo'",
        'is', [$id_servicio, $fecha]) !== null;
}

/** El cliente tiene al menos una membresia activa y vigente a la fecha dada. */
function membresia_activa_cliente(mysqli $con, int $id_cliente, string $fecha): bool {
    return fila($con,
        "SELECT 1 AS ok
           FROM servicios s
           INNER JOIN clientes c ON c.id_cliente = s.id_cliente
          WHERE s.id_cliente = ? AND s.estado = 'Activo'
            AND s.fecha_vencimiento >= ? AND c.estado = 'activo'
          LIMIT 1",
        'is', [$id_cliente, $fecha]) !== null;
}

/** El cliente tiene una membresia en estado 'Activo' pero ya paso su fecha de vencimiento. */
function membresia_vencida_por_fecha(mysqli $con, int $id_cliente): bool {
    return fila($con,
        "SELECT 1 AS ok FROM servicios
          WHERE id_cliente = ? AND estado = 'Activo' LIMIT 1",
        'i', [$id_cliente]) !== null;
}

// ============================================================
// FASE 1 · VALORACION INICIAL
// ============================================================
function guardar_valoracion(mysqli $con): void {
    $fase = 1;
    $id_servicio   = (int) p('id_servicio');
    $id_entrenador = (int) p('id_entrenador');
    $fecha         = p('fecha_valoracion');
    $peso          = pn('peso_kg');
    $estatura      = pn('estatura_cm');
    $grasa         = pn('grasa_corporal');

    if ($id_servicio <= 0 || $id_entrenador <= 0 || $fecha === '' || $peso === null || $estatura === null) {
        volver($fase, 'error', 'campos_vacios');
    }
    if (!fecha_ok($fecha) || $fecha > date('Y-m-d')) {
        volver($fase, 'error', 'fecha_invalida');
    }
    if ($peso < 20 || $peso > 300 || $estatura < 100 || $estatura > 250
        || ($grasa !== null && ($grasa < 1 || $grasa > 70))) {
        volver($fase, 'error', 'valores_invalidos');
    }
    if (!entrenador_activo($con, $id_entrenador)) {
        volver($fase, 'error', 'entrenador_invalido');
    }
    if (!membresia_activa_servicio($con, $id_servicio, $fecha)) {
        volver($fase, 'error', 'sin_membresia');
    }

    mysqli_begin_transaction($con);

    // Solo puede haber una valoracion vigente por membresia: la anterior queda 'Reemplazada'
    $r1 = ejecutar($con,
        "UPDATE valoraciones_iniciales SET estado = 'Reemplazada'
          WHERE id_servicio = ? AND estado = 'Vigente'", 'i', [$id_servicio]);
    if (!$r1['ok']) {
        mysqli_rollback($con);
        volver($fase, 'error', 'guardar');
    }

    $r2 = ejecutar($con,
        "INSERT INTO valoraciones_iniciales
            (id_servicio, id_entrenador, fecha_valoracion, peso_kg, estatura_cm, grasa_corporal,
             lesiones, limitaciones_fisicas, condiciones_medicas, medicamentos, observaciones)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'iisdddsssss',
        [$id_servicio, $id_entrenador, $fecha, $peso, $estatura, $grasa,
         pt('lesiones'), pt('limitaciones_fisicas'), pt('condiciones_medicas'),
         pt('medicamentos'), pt('observaciones')]);

    if (!$r2['ok']) {
        mysqli_rollback($con);
        // 1644 = SIGNAL del trigger trg_valoracion_validar_membresia
        volver($fase, 'error', $r2['errno'] === 1644 ? 'sin_membresia' : 'guardar');
    }

    mysqli_commit($con);
    volver($fase, 'exito', 'guardado');
}

function actualizar_valoracion(mysqli $con): void {
    $fase = 1;
    $id            = (int) p('id_valoracion');
    $id_entrenador = (int) p('id_entrenador');
    $fecha         = p('fecha_valoracion');
    $peso          = pn('peso_kg');
    $estatura      = pn('estatura_cm');
    $grasa         = pn('grasa_corporal');

    if ($id <= 0) volver($fase, 'error', 'no_encontrado');
    if ($id_entrenador <= 0 || $fecha === '' || $peso === null || $estatura === null) {
        volver($fase, 'error', 'campos_vacios');
    }
    if (!fecha_ok($fecha) || $fecha > date('Y-m-d')) volver($fase, 'error', 'fecha_invalida');
    if ($peso < 20 || $peso > 300 || $estatura < 100 || $estatura > 250
        || ($grasa !== null && ($grasa < 1 || $grasa > 70))) {
        volver($fase, 'error', 'valores_invalidos');
    }

    $v = fila($con, "SELECT estado, id_entrenador FROM valoraciones_iniciales WHERE id_valoracion = ?", 'i', [$id]);
    if (!$v) volver($fase, 'error', 'no_encontrado');
    if ($v['estado'] !== 'Vigente') volver($fase, 'error', 'no_editable');
    // Solo se exige entrenador activo si se esta cambiando por otro
    if ($id_entrenador !== (int) $v['id_entrenador'] && !entrenador_activo($con, $id_entrenador)) {
        volver($fase, 'error', 'entrenador_invalido');
    }

    // La membresia (id_servicio) no se modifica al editar
    $r = ejecutar($con,
        "UPDATE valoraciones_iniciales
            SET id_entrenador = ?, fecha_valoracion = ?, peso_kg = ?, estatura_cm = ?, grasa_corporal = ?,
                lesiones = ?, limitaciones_fisicas = ?, condiciones_medicas = ?, medicamentos = ?, observaciones = ?
          WHERE id_valoracion = ?",
        'isdddsssssi',
        [$id_entrenador, $fecha, $peso, $estatura, $grasa,
         pt('lesiones'), pt('limitaciones_fisicas'), pt('condiciones_medicas'),
         pt('medicamentos'), pt('observaciones'), $id]);

    volver($fase, $r['ok'] ? 'exito' : 'error', $r['ok'] ? 'actualizado' : 'guardar');
}

function anular_valoracion(mysqli $con): void {
    $fase = 1;
    $id = (int) p('id');
    if ($id <= 0) volver($fase, 'error', 'no_encontrado');

    $v = fila($con, "SELECT estado FROM valoraciones_iniciales WHERE id_valoracion = ?", 'i', [$id]);
    if (!$v) volver($fase, 'error', 'no_encontrado');
    if ($v['estado'] === 'Anulada') volver($fase, 'error', 'ya_finalizado');

    // No se puede anular si todavia hay objetivos que dependen de ella
    $dep = fila($con,
        "SELECT COUNT(*) AS n FROM objetivos_cliente WHERE id_valoracion = ? AND estado <> 'Cancelado'",
        'i', [$id]);
    if ($dep && (int) $dep['n'] > 0) volver($fase, 'error', 'tiene_dependencias');

    $r = ejecutar($con, "UPDATE valoraciones_iniciales SET estado = 'Anulada' WHERE id_valoracion = ?", 'i', [$id]);
    volver($fase, $r['ok'] ? 'exito' : 'error', $r['ok'] ? 'anulado' : 'guardar');
}

// ============================================================
// FASE 2 · OBJETIVOS
// ============================================================

/** Valida y devuelve los campos comunes del objetivo (o redirige con error). */
function datos_objetivo(): array {
    $fase   = 2;
    $tipo   = p('tipo_objetivo');
    $peso   = pn('peso_meta_kg');
    $plazo  = (int) p('plazo_semanas');
    $inicio = p('fecha_inicio');
    $estado = p('estado') !== '' ? p('estado') : 'En_Progreso';

    if ($tipo === '' || $plazo <= 0 || $inicio === '') volver($fase, 'error', 'campos_vacios');
    if (!in_array($tipo, TIPOS_OBJETIVO, true) || !in_array($estado, ESTADOS_OBJETIVO, true)
        || $plazo > 104 || ($peso !== null && ($peso < 20 || $peso > 300))) {
        volver($fase, 'error', 'valores_invalidos');
    }
    if (!fecha_ok($inicio)) volver($fase, 'error', 'fecha_invalida');

    return [$tipo, $peso, $plazo, $inicio, $estado, pt('descripcion', 255)];
}

function guardar_objetivo(mysqli $con): void {
    $fase = 2;
    $id_valoracion = (int) p('id_valoracion');
    if ($id_valoracion <= 0) volver($fase, 'error', 'campos_vacios');
    [$tipo, $peso, $plazo, $inicio, $estado, $desc] = datos_objetivo();

    $v = fila($con, "SELECT estado FROM valoraciones_iniciales WHERE id_valoracion = ?", 'i', [$id_valoracion]);
    if (!$v) volver($fase, 'error', 'no_encontrado');
    if ($v['estado'] !== 'Vigente') volver($fase, 'error', 'valoracion_no_vigente');

    $r = ejecutar($con,
        "INSERT INTO objetivos_cliente
            (id_valoracion, tipo_objetivo, descripcion, peso_meta_kg, plazo_semanas, fecha_inicio, estado)
         VALUES (?, ?, ?, ?, ?, ?, ?)",
        'issdiss', [$id_valoracion, $tipo, $desc, $peso, $plazo, $inicio, $estado]);

    volver($fase, $r['ok'] ? 'exito' : 'error', $r['ok'] ? 'guardado' : 'guardar');
}

function actualizar_objetivo(mysqli $con): void {
    $fase = 2;
    $id = (int) p('id_objetivo');
    if ($id <= 0) volver($fase, 'error', 'no_encontrado');
    [$tipo, $peso, $plazo, $inicio, $estado, $desc] = datos_objetivo();

    if (!fila($con, "SELECT 1 AS ok FROM objetivos_cliente WHERE id_objetivo = ?", 'i', [$id])) {
        volver($fase, 'error', 'no_encontrado');
    }

    $r = ejecutar($con,
        "UPDATE objetivos_cliente
            SET tipo_objetivo = ?, descripcion = ?, peso_meta_kg = ?,
                plazo_semanas = ?, fecha_inicio = ?, estado = ?
          WHERE id_objetivo = ?",
        'ssdissi', [$tipo, $desc, $peso, $plazo, $inicio, $estado, $id]);

    volver($fase, $r['ok'] ? 'exito' : 'error', $r['ok'] ? 'actualizado' : 'guardar');
}

function cancelar_objetivo(mysqli $con): void {
    $fase = 2;
    $id = (int) p('id');
    if ($id <= 0) volver($fase, 'error', 'no_encontrado');

    $o = fila($con, "SELECT estado FROM objetivos_cliente WHERE id_objetivo = ?", 'i', [$id]);
    if (!$o) volver($fase, 'error', 'no_encontrado');
    if ($o['estado'] === 'Cancelado') volver($fase, 'error', 'ya_finalizado');

    // No se cancela un objetivo que todavia tiene rutinas en curso
    $dep = fila($con,
        "SELECT COUNT(*) AS n FROM rutinas WHERE id_objetivo = ? AND estado IN ('Activa','Ajustada')",
        'i', [$id]);
    if ($dep && (int) $dep['n'] > 0) volver($fase, 'error', 'tiene_dependencias');

    $r = ejecutar($con, "UPDATE objetivos_cliente SET estado = 'Cancelado' WHERE id_objetivo = ?", 'i', [$id]);
    volver($fase, $r['ok'] ? 'exito' : 'error', $r['ok'] ? 'cancelado' : 'guardar');
}

// ============================================================
// FASE 3 · RUTINAS (cabecera + detalle en una sola transaccion)
// ============================================================
/** Lee y valida detalle[] del formulario de rutina. Devuelve las filas listas para insertar. */
function leer_detalle_rutina(mysqli $con, int $fase): array {
    // ---- Detalle de ejercicios ----
    $crudo = $_POST['detalle'] ?? [];
    $filas = [];
    if (is_array($crudo)) {
        foreach ($crudo as $d) {
            if (!is_array($d)) continue;
            $id_ej  = (int) ($d['id_ejercicio'] ?? 0);
            $dia    = (string) ($d['dia_semana'] ?? '');
            $orden  = (int) ($d['orden'] ?? 1);
            $series = (int) ($d['series'] ?? 0);
            $reps   = (int) ($d['repeticiones'] ?? 0);
            $peso   = (isset($d['peso_kg']) && is_numeric($d['peso_kg']) && $d['peso_kg'] !== '') ? (float) $d['peso_kg'] : null;
            $desc   = (isset($d['descanso_segundos']) && is_numeric($d['descanso_segundos']) && $d['descanso_segundos'] !== '') ? (int) $d['descanso_segundos'] : null;

            if ($id_ej <= 0 || !in_array($dia, DIAS_SEMANA, true) || $orden < 1 || $series < 1 || $reps < 1
                || ($peso !== null && ($peso < 0 || $peso > 9999.99))
                || ($desc !== null && $desc < 0)) {
                volver($fase, 'error', 'valores_invalidos');
            }
            if (!fila($con, "SELECT 1 AS ok FROM ejercicios WHERE id_ejercicio = ? AND estado = 'activo'", 'i', [$id_ej])) {
                volver($fase, 'error', 'ejercicio_invalido');
            }
            $filas[] = [$id_ej, $dia, $orden, $series, $reps, $peso, $desc];
        }
    }
    if (!$filas) volver($fase, 'error', 'sin_ejercicios');
    return $filas;
}

function guardar_rutina(mysqli $con): void {
    $fase = 3;
    $id_objetivo   = (int) p('id_objetivo');
    $id_entrenador = (int) p('id_entrenador');
    $nombre        = mb_substr(p('nombre'), 0, 100);
    $inicio        = p('fecha_inicio');
    $fin           = p('fecha_fin') !== '' ? p('fecha_fin') : null;

    if ($id_objetivo <= 0 || $id_entrenador <= 0 || $nombre === '' || $inicio === '') {
        volver($fase, 'error', 'campos_vacios');
    }
    if (!fecha_ok($inicio) || ($fin !== null && (!fecha_ok($fin) || $fin < $inicio))) {
        volver($fase, 'error', 'fecha_invalida');
    }

    $obj = fila($con, "SELECT estado FROM objetivos_cliente WHERE id_objetivo = ?", 'i', [$id_objetivo]);
    if (!$obj) volver($fase, 'error', 'no_encontrado');
    if ($obj['estado'] !== 'En_Progreso') volver($fase, 'error', 'objetivo_no_vigente');
    if (!entrenador_activo($con, $id_entrenador)) volver($fase, 'error', 'entrenador_invalido');

    $filas = leer_detalle_rutina($con, $fase);

    mysqli_begin_transaction($con);

    $r = ejecutar($con,
        "INSERT INTO rutinas (id_objetivo, id_entrenador, nombre, fecha_inicio, fecha_fin, observaciones)
         VALUES (?, ?, ?, ?, ?, ?)",
        'iissss', [$id_objetivo, $id_entrenador, $nombre, $inicio, $fin, pt('observaciones')]);
    if (!$r['ok'] || $r['id'] <= 0) {
        mysqli_rollback($con);
        volver($fase, 'error', 'guardar');
    }
    $id_rutina = $r['id'];

    foreach ($filas as $f) {
        $rd = ejecutar($con,
            "INSERT INTO rutina_detalle
                (id_rutina, id_ejercicio, dia_semana, orden, series, repeticiones, peso_kg, descanso_segundos)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            'iisiiidi', [$id_rutina, $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6]]);
        if (!$rd['ok']) {
            mysqli_rollback($con);
            volver($fase, 'error', 'guardar');
        }
    }

    mysqli_commit($con);
    volver($fase, 'exito', 'guardado');
}

function actualizar_rutina(mysqli $con): void {
    $fase = 3;
    $id            = (int) p('id_rutina');
    $id_entrenador = (int) p('id_entrenador');
    $nombre        = mb_substr(p('nombre'), 0, 100);
    $inicio        = p('fecha_inicio');
    $fin           = p('fecha_fin') !== '' ? p('fecha_fin') : null;

    if ($id <= 0) volver($fase, 'error', 'no_encontrado');
    if ($id_entrenador <= 0 || $nombre === '' || $inicio === '') volver($fase, 'error', 'campos_vacios');
    if (!fecha_ok($inicio) || ($fin !== null && (!fecha_ok($fin) || $fin < $inicio))) {
        volver($fase, 'error', 'fecha_invalida');
    }

    $rut = fila($con, "SELECT estado, id_entrenador FROM rutinas WHERE id_rutina = ?", 'i', [$id]);
    if (!$rut) volver($fase, 'error', 'no_encontrado');
    if (!in_array($rut['estado'], ['Activa', 'Ajustada'], true)) volver($fase, 'error', 'no_editable');
    if ($id_entrenador !== (int) $rut['id_entrenador'] && !entrenador_activo($con, $id_entrenador)) {
        volver($fase, 'error', 'entrenador_invalido');
    }

    $filas = leer_detalle_rutina($con, $fase);

    // El objetivo de la rutina no se modifica. El estado tampoco (lo gobierna el seguimiento).
    mysqli_begin_transaction($con);

    $u = ejecutar($con,
        "UPDATE rutinas SET id_entrenador = ?, nombre = ?, fecha_inicio = ?, fecha_fin = ?, observaciones = ?
          WHERE id_rutina = ?",
        'issssi', [$id_entrenador, $nombre, $inicio, $fin, pt('observaciones'), $id]);
    if (!$u['ok']) {
        mysqli_rollback($con);
        volver($fase, 'error', 'guardar');
    }

    // El detalle se reemplaza completo con lo que llega del formulario
    $d = ejecutar($con, "DELETE FROM rutina_detalle WHERE id_rutina = ?", 'i', [$id]);
    if (!$d['ok']) {
        mysqli_rollback($con);
        volver($fase, 'error', 'guardar');
    }

    foreach ($filas as $f) {
        $rd = ejecutar($con,
            "INSERT INTO rutina_detalle
                (id_rutina, id_ejercicio, dia_semana, orden, series, repeticiones, peso_kg, descanso_segundos)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            'iisiiidi', [$id, $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6]]);
        if (!$rd['ok']) {
            mysqli_rollback($con);
            volver($fase, 'error', 'guardar');
        }
    }

    mysqli_commit($con);
    volver($fase, 'exito', 'actualizado');
}

function cancelar_rutina(mysqli $con): void {
    $fase = 3;
    $id = (int) p('id');
    if ($id <= 0) volver($fase, 'error', 'no_encontrado');

    $r = fila($con, "SELECT estado FROM rutinas WHERE id_rutina = ?", 'i', [$id]);
    if (!$r) volver($fase, 'error', 'no_encontrado');
    if (!in_array($r['estado'], ['Activa', 'Ajustada'], true)) volver($fase, 'error', 'ya_finalizado');

    $u = ejecutar($con, "UPDATE rutinas SET estado = 'Cancelada' WHERE id_rutina = ?", 'i', [$id]);
    volver($fase, $u['ok'] ? 'exito' : 'error', $u['ok'] ? 'cancelado' : 'guardar');
}

// ============================================================
// FASE 4 · SESIONES
// ============================================================
/** Si se indica una rutina, debe pertenecer al cliente y estar en curso (si no, redirige con error). */
function validar_rutina_cliente(mysqli $con, int $fase, int $id_rutina, int $id_cliente): void {
    // La rutina (si se indica) debe pertenecer al cliente y estar en curso
    if ($id_rutina > 0) {
        $rut = fila($con,
            "SELECT s.id_cliente, r.estado
               FROM rutinas r
               INNER JOIN objetivos_cliente o        ON o.id_objetivo  = r.id_objetivo
               INNER JOIN valoraciones_iniciales v   ON v.id_valoracion = o.id_valoracion
               INNER JOIN servicios s                ON s.id_servicio  = v.id_servicio
              WHERE r.id_rutina = ?", 'i', [$id_rutina]);
        if (!$rut || (int) $rut['id_cliente'] !== $id_cliente) volver($fase, 'error', 'rutina_invalida');
        if (!in_array($rut['estado'], ['Activa', 'Ajustada'], true)) volver($fase, 'error', 'rutina_inactiva');
    }
}

function guardar_sesion(mysqli $con): void {
    $fase = 4;
    $id_cliente    = (int) p('id_cliente');
    $id_entrenador = (int) p('id_entrenador');
    $id_rutina     = (int) p('id_rutina');           // 0 = sin rutina
    $fecha         = p('fecha_sesion');
    $ini           = hora_norm(p('hora_inicio'));
    $fin           = hora_norm(p('hora_fin'));
    $estado        = p('estado') !== '' ? p('estado') : 'Pendiente';

    if ($id_cliente <= 0 || $id_entrenador <= 0 || $fecha === '' || p('hora_inicio') === '' || p('hora_fin') === '') {
        volver($fase, 'error', 'campos_vacios');
    }
    if (!fecha_ok($fecha) || $ini === null || $fin === null || $fin <= $ini) {
        volver($fase, 'error', 'fecha_invalida');
    }
    if ($fecha < date('Y-m-d')) volver($fase, 'error', 'fecha_pasada');
    if (!in_array($estado, ['Pendiente', 'Confirmada'], true)) $estado = 'Pendiente';

    if (!entrenador_activo($con, $id_entrenador)) volver($fase, 'error', 'entrenador_invalido');
    // La membresia se valida contra HOY (igual que la pantalla), no contra la fecha de la sesion
    if (!membresia_activa_cliente($con, $id_cliente, date('Y-m-d'))) {
        volver($fase, 'error', membresia_vencida_por_fecha($con, $id_cliente) ? 'membresia_vencida' : 'sin_membresia');
    }

    validar_rutina_cliente($con, $fase, $id_rutina, $id_cliente);

    // Choque de horarios del entrenador (dos intervalos se solapan si ini < fin_existente y fin > ini_existente)
    $c1 = fila($con,
        "SELECT COUNT(*) AS n FROM sesiones_entrenamiento
          WHERE id_entrenador = ? AND fecha_sesion = ? AND estado <> 'Cancelada'
            AND hora_inicio < ? AND hora_fin > ?",
        'isss', [$id_entrenador, $fecha, $fin, $ini]);
    if ($c1 && (int) $c1['n'] > 0) volver($fase, 'error', 'choque');

    // Choque del propio cliente (no puede estar en dos sesiones a la vez)
    $c2 = fila($con,
        "SELECT COUNT(*) AS n FROM sesiones_entrenamiento
          WHERE id_cliente = ? AND fecha_sesion = ? AND estado <> 'Cancelada'
            AND hora_inicio < ? AND hora_fin > ?",
        'isss', [$id_cliente, $fecha, $fin, $ini]);
    if ($c2 && (int) $c2['n'] > 0) volver($fase, 'error', 'choque_cliente');

    $r = ejecutar($con,
        "INSERT INTO sesiones_entrenamiento
            (id_cliente, id_entrenador, id_rutina, fecha_sesion, hora_inicio, hora_fin,
             estado, ajuste_rutina, observaciones)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'iiissssss',
        [$id_cliente, $id_entrenador, $id_rutina > 0 ? $id_rutina : null, $fecha, $ini, $fin,
         $estado, pt('ajuste_rutina'), pt('observaciones')]);

    volver($fase, $r['ok'] ? 'exito' : 'error', $r['ok'] ? 'guardado' : 'guardar');
}

function actualizar_sesion(mysqli $con): void {
    $fase = 4;
    $id            = (int) p('id_sesion');
    $id_entrenador = (int) p('id_entrenador');
    $id_rutina     = (int) p('id_rutina');           // 0 = sin rutina
    $fecha         = p('fecha_sesion');
    $ini           = hora_norm(p('hora_inicio'));
    $fin           = hora_norm(p('hora_fin'));
    $estado        = p('estado') !== '' ? p('estado') : 'Pendiente';

    if ($id <= 0) volver($fase, 'error', 'no_encontrado');
    if ($id_entrenador <= 0 || $fecha === '' || p('hora_inicio') === '' || p('hora_fin') === '') {
        volver($fase, 'error', 'campos_vacios');
    }
    if (!fecha_ok($fecha) || $ini === null || $fin === null || $fin <= $ini) {
        volver($fase, 'error', 'fecha_invalida');
    }
    if (!in_array($estado, ['Pendiente', 'Confirmada'], true)) $estado = 'Pendiente';

    $s = fila($con,
        "SELECT id_cliente, id_entrenador, id_rutina, fecha_sesion, estado
           FROM sesiones_entrenamiento WHERE id_sesion = ?", 'i', [$id]);
    if (!$s) volver($fase, 'error', 'no_encontrado');
    if (!in_array($s['estado'], ['Pendiente', 'Confirmada'], true)) volver($fase, 'error', 'no_editable');
    $id_cliente = (int) $s['id_cliente'];   // el cliente no se modifica

    // Solo se re-valida lo que realmente cambio
    if ($fecha !== $s['fecha_sesion']) {
        if ($fecha < date('Y-m-d')) volver($fase, 'error', 'fecha_pasada');
        if (!membresia_activa_cliente($con, $id_cliente, date('Y-m-d'))) {
            volver($fase, 'error', membresia_vencida_por_fecha($con, $id_cliente) ? 'membresia_vencida' : 'sin_membresia');
        }
    }
    if ($id_entrenador !== (int) $s['id_entrenador'] && !entrenador_activo($con, $id_entrenador)) {
        volver($fase, 'error', 'entrenador_invalido');
    }
    if ($id_rutina > 0 && $id_rutina !== (int) $s['id_rutina']) {
        validar_rutina_cliente($con, $fase, $id_rutina, $id_cliente);
    }

    // Choques de horario (excluyendo esta misma sesion)
    $c1 = fila($con,
        "SELECT COUNT(*) AS n FROM sesiones_entrenamiento
          WHERE id_entrenador = ? AND fecha_sesion = ? AND estado <> 'Cancelada'
            AND hora_inicio < ? AND hora_fin > ? AND id_sesion <> ?",
        'isssi', [$id_entrenador, $fecha, $fin, $ini, $id]);
    if ($c1 && (int) $c1['n'] > 0) volver($fase, 'error', 'choque');

    $c2 = fila($con,
        "SELECT COUNT(*) AS n FROM sesiones_entrenamiento
          WHERE id_cliente = ? AND fecha_sesion = ? AND estado <> 'Cancelada'
            AND hora_inicio < ? AND hora_fin > ? AND id_sesion <> ?",
        'isssi', [$id_cliente, $fecha, $fin, $ini, $id]);
    if ($c2 && (int) $c2['n'] > 0) volver($fase, 'error', 'choque_cliente');

    $r = ejecutar($con,
        "UPDATE sesiones_entrenamiento
            SET id_entrenador = ?, id_rutina = ?, fecha_sesion = ?, hora_inicio = ?, hora_fin = ?,
                estado = ?, ajuste_rutina = ?, observaciones = ?
          WHERE id_sesion = ?",
        'iissssssi',
        [$id_entrenador, $id_rutina > 0 ? $id_rutina : null, $fecha, $ini, $fin,
         $estado, pt('ajuste_rutina'), pt('observaciones'), $id]);

    volver($fase, $r['ok'] ? 'exito' : 'error', $r['ok'] ? 'actualizado' : 'guardar');
}

function cambiar_estado_sesion(mysqli $con): void {
    $fase = 4;
    $id    = (int) p('id');
    $nuevo = p('nuevo_estado');

    if ($id <= 0 || !in_array($nuevo, ['Confirmada', 'Cancelada', 'Asistio', 'No_Asistio'], true)) {
        volver($fase, 'error', 'estado_invalido');
    }

    $s = fila($con, "SELECT estado, fecha_sesion FROM sesiones_entrenamiento WHERE id_sesion = ?", 'i', [$id]);
    if (!$s) volver($fase, 'error', 'no_encontrado');
    if (!in_array($s['estado'], ['Pendiente', 'Confirmada'], true)) volver($fase, 'error', 'ya_finalizado');

    // La asistencia solo se registra el dia de la sesion o despues
    if (in_array($nuevo, ['Asistio', 'No_Asistio'], true) && $s['fecha_sesion'] > date('Y-m-d')) {
        volver($fase, 'error', 'sesion_futura');
    }

    $r = ejecutar($con, "UPDATE sesiones_entrenamiento SET estado = ? WHERE id_sesion = ?", 'si', [$nuevo, $id]);
    volver($fase, $r['ok'] ? 'exito' : 'error', $r['ok'] ? 'estado' : 'guardar');
}

// ============================================================
// FASE 5 · SEGUIMIENTO Y CIERRE
// La decision se aplica al plan:
//   Reajustar_Rutina → rutina 'Ajustada'
//   Cerrar_Plan      → rutina 'Finalizada' y el objetivo toma el resultado
//   Continuar / Renovar_Plan → no cambia nada
// ============================================================
function guardar_seguimiento(mysqli $con): void {
    $fase = 5;
    $id_rutina     = (int) p('id_rutina');
    $id_entrenador = (int) p('id_entrenador');
    $fecha         = p('fecha_seguimiento');
    $peso          = pn('peso_actual_kg');
    $grasa         = pn('grasa_corporal');
    $resultado     = p('resultado');
    $decision      = p('decision');

    if ($id_rutina <= 0 || $id_entrenador <= 0 || $fecha === '' || $resultado === '' || $decision === '') {
        volver($fase, 'error', 'campos_vacios');
    }
    if (!fecha_ok($fecha) || $fecha > date('Y-m-d')) volver($fase, 'error', 'fecha_invalida');
    if (!in_array($resultado, RESULTADOS, true) || !in_array($decision, DECISIONES, true)
        || ($peso !== null && ($peso < 20 || $peso > 300))
        || ($grasa !== null && ($grasa < 1 || $grasa > 70))) {
        volver($fase, 'error', 'valores_invalidos');
    }

    $rut = fila($con, "SELECT estado, fecha_inicio, id_objetivo FROM rutinas WHERE id_rutina = ?", 'i', [$id_rutina]);
    if (!$rut) volver($fase, 'error', 'no_encontrado');
    if (!in_array($rut['estado'], ['Activa', 'Ajustada'], true)) volver($fase, 'error', 'rutina_inactiva');
    if ($fecha < $rut['fecha_inicio']) volver($fase, 'error', 'fecha_invalida');
    if (!entrenador_activo($con, $id_entrenador)) volver($fase, 'error', 'entrenador_invalido');

    mysqli_begin_transaction($con);

    $r = ejecutar($con,
        "INSERT INTO seguimientos
            (id_rutina, id_entrenador, fecha_seguimiento, peso_actual_kg, grasa_corporal,
             resultado, decision, observaciones)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        'iisddsss', [$id_rutina, $id_entrenador, $fecha, $peso, $grasa, $resultado, $decision, pt('observaciones')]);
    if (!$r['ok']) {
        mysqli_rollback($con);
        volver($fase, 'error', 'guardar');
    }

    $ok = true;
    if ($decision === 'Reajustar_Rutina') {
        $u  = ejecutar($con, "UPDATE rutinas SET estado = 'Ajustada' WHERE id_rutina = ?", 'i', [$id_rutina]);
        $ok = $u['ok'];
    } elseif ($decision === 'Cerrar_Plan') {
        $u  = ejecutar($con,
            "UPDATE rutinas SET estado = 'Finalizada', fecha_fin = COALESCE(fecha_fin, ?) WHERE id_rutina = ?",
            'si', [$fecha, $id_rutina]);
        $ok = $u['ok'];
        if ($ok && $resultado !== 'En_Progreso') {
            $u2 = ejecutar($con, "UPDATE objetivos_cliente SET estado = ? WHERE id_objetivo = ?",
                'si', [$resultado, (int) $rut['id_objetivo']]);
            $ok = $u2['ok'];
        }
    }

    if (!$ok) {
        mysqli_rollback($con);
        volver($fase, 'error', 'guardar');
    }

    mysqli_commit($con);
    volver($fase, 'exito', 'seguimiento');
}

// ============================================================
// DESPACHO
// ============================================================
switch (p('accion')) {
    case 'guardar_valoracion':     guardar_valoracion($conexion);     break;
    case 'actualizar_valoracion':  actualizar_valoracion($conexion);  break;
    case 'anular_valoracion':      anular_valoracion($conexion);      break;
    case 'guardar_objetivo':       guardar_objetivo($conexion);       break;
    case 'actualizar_objetivo':    actualizar_objetivo($conexion);    break;
    case 'cancelar_objetivo':      cancelar_objetivo($conexion);      break;
    case 'guardar_rutina':         guardar_rutina($conexion);         break;
    case 'actualizar_rutina':      actualizar_rutina($conexion);      break;
    case 'cancelar_rutina':        cancelar_rutina($conexion);        break;
    case 'guardar_sesion':         guardar_sesion($conexion);         break;
    case 'actualizar_sesion':      actualizar_sesion($conexion);      break;
    case 'cambiar_estado_sesion':  cambiar_estado_sesion($conexion);  break;
    case 'guardar_seguimiento':    guardar_seguimiento($conexion);    break;
    default:
        $f = (int) p('fase');
        volver(($f >= 1 && $f <= 5) ? $f : 1, 'error', 'accion_invalida');
}