<?php
session_start();

$accion    = $_POST['accion'] ?? '';
$redirigir = '../Mantenimientos/MantenimientoMaquinas/listar.php';

// "detalle" es una llamada desde la pantalla (responde JSON); el resto son formularios (redirigen)
function json_salida(array $datos, int $codigo_http = 200): void
{
    http_response_code($codigo_http);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit();
}

if (!isset($_SESSION['usuario'])) {
    if ($accion === 'detalle') {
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

// Cualquier fallo de MySQL lanza una excepción: así se deshace la transacción completa
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const TIPOS          = ['Preventivo', 'Correctivo'];
const PRIORIDADES    = ['Baja', 'Media', 'Alta', 'Urgente'];
const TIPOS_TRABAJO  = ['Reparacion', 'Sustitucion_de_piezas', 'Lubricacion', 'Limpieza', 'Ajuste', 'Otro'];
const TIPOS_REPUESTO = ['Repuesto', 'Herramienta', 'Material'];

// Error esperado (validación del proceso): el mensaje es el código que muestra listar.php
class ErrorProceso extends Exception
{
}

// ============================================
// Utilidades de base de datos
// ============================================

// SELECT preparado: devuelve todas las filas
function consultar(mysqli $c, string $sql, string $tipos = '', array $params = []): array
{
    $stmt = mysqli_prepare($c, $sql);
    if ($tipos !== '') {
        mysqli_stmt_bind_param($stmt, $tipos, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $filas = [];
    while ($fila = mysqli_fetch_assoc($res)) {
        $filas[] = $fila;
    }
    mysqli_stmt_close($stmt);
    return $filas;
}

// INSERT / UPDATE / DELETE preparado: devuelve las filas afectadas
function ejecutar(mysqli $c, string $sql, string $tipos = '', array $params = []): int
{
    $stmt = mysqli_prepare($c, $sql);
    if ($tipos !== '') {
        mysqli_stmt_bind_param($stmt, $tipos, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $afectadas = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    return $afectadas;
}

// id_usuario de la sesión (la tabla mantenimientos guarda quién hizo cada paso)
function id_usuario_actual(mysqli $c): int
{
    if (isset($_SESSION['id_usuario'])) {
        return (int) $_SESSION['id_usuario'];
    }
    $f = consultar($c, "SELECT id_usuario FROM usuarios WHERE usuario = ? LIMIT 1", 's', [(string) $_SESSION['usuario']]);
    return $f ? (int) $f[0]['id_usuario'] : 0;
}

// ============================================
// Lectura de datos del formulario
// ============================================
function texto(string $campo, int $max, bool $obligatorio = false): ?string
{
    $v = trim((string) ($_POST[$campo] ?? ''));
    if ($v === '') {
        if ($obligatorio) {
            throw new ErrorProceso('datos_incompletos');
        }
        return null;
    }
    return mb_substr($v, 0, $max);
}

function numero(string $campo, float $max, bool $obligatorio = false, bool $mayor_que_cero = false): ?float
{
    $v = trim((string) ($_POST[$campo] ?? ''));
    if ($v === '') {
        if ($obligatorio) {
            throw new ErrorProceso('datos_incompletos');
        }
        return null;
    }
    $v = str_replace(',', '.', $v);
    if (!is_numeric($v)) {
        throw new ErrorProceso('monto_invalido');
    }
    $n = round((float) $v, 2);
    if ($n < 0 || $n > $max || ($mayor_que_cero && $n <= 0)) {
        throw new ErrorProceso('monto_invalido');
    }
    return $n;
}

function opcion(string $campo, array $validas, ?string $defecto = null): string
{
    $v = (string) ($_POST[$campo] ?? '');
    if (in_array($v, $validas, true)) {
        return $v;
    }
    if ($defecto !== null) {
        return $defecto;
    }
    throw new ErrorProceso('datos_incompletos');
}

function formato_cantidad(float $n): string
{
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

// ============================================
// Reglas del proceso
// ============================================

// Bloquea la orden mientras se procesa (evita que dos personas avancen la misma orden a la vez)
function mantenimiento_bloqueado(mysqli $c, int $id): array
{
    // Por si la orden se creó sin su fila de detalle
    ejecutar($c, "INSERT IGNORE INTO detalle_mantenimiento (id_mantenimiento)
                  SELECT id_mantenimiento FROM mantenimientos WHERE id_mantenimiento = ?", 'i', [$id]);

    $f = consultar($c, "SELECT m.id_mantenimiento, m.id_maquina, m.tipo, m.estado, m.id_persona_tecnico, m.tecnico_nombre,
                               d.diagnostico, d.fecha_inicio, d.fecha_finalizacion, d.resultado_prueba
                        FROM mantenimientos m
                        JOIN detalle_mantenimiento d ON d.id_mantenimiento = m.id_mantenimiento
                        WHERE m.id_mantenimiento = ?
                        FOR UPDATE", 'i', [$id]);
    if (!$f) {
        throw new ErrorProceso('mantenimiento_invalido');
    }
    return $f[0];
}

function exigir_abierto(array $m): void
{
    if (!in_array($m['estado'], ['Pendiente', 'En_Proceso'], true)) {
        throw new ErrorProceso('mantenimiento_cerrado');
    }
}

// Abierta y sin los trabajos terminados (después solo quedan pruebas y cierre)
function exigir_editable(array $m): void
{
    exigir_abierto($m);
    if ($m['fecha_finalizacion'] !== null) {
        throw new ErrorProceso('etapa_invalida');
    }
}

function exigir_tecnico(array $m): void
{
    // El técnico es un nombre escrito a mano (tecnico_nombre). id_persona_tecnico solo existe en órdenes antiguas.
    if (trim((string) $m['tecnico_nombre']) === '' && $m['id_persona_tecnico'] === null) {
        throw new ErrorProceso('sin_tecnico');
    }
}

function registrar_seguimiento(mysqli $c, int $id, string $etapa, string $detalle, int $id_usuario,
                               ?string $tipo_trabajo = null, ?float $horas = null): void
{
    ejecutar($c, "INSERT INTO mantenimiento_seguimiento (id_mantenimiento, etapa, tipo_trabajo, detalle, horas_trabajadas, id_usuario)
                  VALUES (?, ?, ?, ?, ?, ?)",
        'isssdi', [$id, $etapa, $tipo_trabajo, mb_substr(trim($detalle), 0, 255), $horas, $id_usuario]);
}

// Si la máquina sigue "En mantenimiento" y ya no hay otra orden con trabajos iniciados, se le da el estado indicado
function liberar_maquina(mysqli $c, int $id_maquina, int $id_excluir, string $nuevo_estado): void
{
    $otras = consultar($c, "SELECT 1 FROM mantenimientos m
                            JOIN detalle_mantenimiento d ON d.id_mantenimiento = m.id_mantenimiento
                            WHERE m.id_maquina = ? AND m.id_mantenimiento <> ? AND m.estado = 'En_Proceso'
                              AND d.fecha_inicio IS NOT NULL
                            LIMIT 1", 'ii', [$id_maquina, $id_excluir]);
    if (!$otras) {
        ejecutar($c, "UPDATE maquinas SET estado_operativo = ? WHERE id_maquina = ? AND estado_operativo = 'En_Mantenimiento'",
            'si', [$nuevo_estado, $id_maquina]);
    }
}

function costo_total(mysqli $c, int $id): float
{
    $f = consultar($c, "SELECT COALESCE(d.costo_mano_obra, 0)
                               + COALESCE((SELECT SUM(r.cantidad * r.costo_unitario)
                                           FROM mantenimiento_repuestos r
                                           WHERE r.id_mantenimiento = d.id_mantenimiento), 0) AS total
                        FROM detalle_mantenimiento d WHERE d.id_mantenimiento = ?", 'i', [$id]);
    return $f ? (float) $f[0]['total'] : 0.0;
}

// ============================================
// ACCIÓN: detalle (la pantalla pide una orden completa)
// ============================================
if ($accion === 'detalle') {
    try {
        $id = (int) ($_POST['id_mantenimiento'] ?? 0);

        $cab = consultar($conexion, "SELECT m.id_mantenimiento, m.codigo, m.tipo, m.prioridad, m.estado, m.fecha_solicitud,
                                            m.descripcion_problema, m.motivo_cancelacion, m.fecha_asignacion,
                                            mq.codigo AS maquina_codigo, mq.nombre AS maquina, mq.estado_operativo,
                                            us.usuario AS solicita, ua.usuario AS asigna, uc.usuario AS cierra,
                                            NULLIF(TRIM(COALESCE(NULLIF(TRIM(m.tecnico_nombre), ''),
                                                CONCAT_WS(' ', pt.nombre, pt.apellido_p, pt.apellido_m))), '') AS tecnico,
                                            d.diagnostico, d.fecha_diagnostico, d.costo_estimado, d.fecha_inicio,
                                            d.trabajo_realizado, d.fecha_finalizacion, d.resultado_prueba,
                                            d.detalle_prueba, d.fecha_prueba, d.costo_mano_obra, d.observaciones
                                     FROM mantenimientos m
                                     JOIN maquinas mq ON mq.id_maquina = m.id_maquina
                                     JOIN usuarios us ON us.id_usuario = m.id_usuario_solicita
                                     LEFT JOIN usuarios ua ON ua.id_usuario = m.id_usuario_asigna
                                     LEFT JOIN usuarios uc ON uc.id_usuario = m.id_usuario_cierra
                                     LEFT JOIN persona pt ON pt.id_persona = m.id_persona_tecnico
                                     LEFT JOIN detalle_mantenimiento d ON d.id_mantenimiento = m.id_mantenimiento
                                     WHERE m.id_mantenimiento = ?", 'i', [$id]);
        if (!$cab) {
            json_salida(['error' => 'mantenimiento_invalido'], 404);
        }

        $repuestos = consultar($conexion, "SELECT id_repuesto, tipo, descripcion, cantidad, costo_unitario,
                                                  (cantidad * costo_unitario) AS subtotal
                                           FROM mantenimiento_repuestos
                                           WHERE id_mantenimiento = ?
                                           ORDER BY id_repuesto", 'i', [$id]);

        $seguimiento = consultar($conexion, "SELECT s.etapa, s.tipo_trabajo, s.detalle, s.horas_trabajadas, s.fecha_hora, u.usuario
                                             FROM mantenimiento_seguimiento s
                                             JOIN usuarios u ON u.id_usuario = s.id_usuario
                                             WHERE s.id_mantenimiento = ?
                                             ORDER BY s.fecha_hora, s.id_seguimiento", 'i', [$id]);

        $costo_repuestos = 0.0;
        foreach ($repuestos as $r) {
            $costo_repuestos += (float) $r['subtotal'];
        }
        $mano_obra = (float) ($cab[0]['costo_mano_obra'] ?? 0);

        json_salida([
            'mantenimiento'   => $cab[0],
            'repuestos'       => $repuestos,
            'seguimiento'     => $seguimiento,
            'costo_repuestos' => round($costo_repuestos, 2),
            'costo_total'     => round($costo_repuestos + $mano_obra, 2),
        ]);
    } catch (Throwable $e) {
        error_log('procesar_mantenimiento (detalle): ' . $e->getMessage());
        json_salida(['error' => 'detalle'], 500);
    }
}

// ============================================
// ACCIONES DEL PROCESO
// Solicitud → Diagnóstico → Asignación → Repuestos → Ejecución → Pruebas → Cierre (o Cancelación)
// ============================================

function accion_solicitar(mysqli $c, int $id_usuario): int
{
    $id_maquina  = (int) ($_POST['id_maquina'] ?? 0);
    $tipo        = opcion('tipo', TIPOS);
    $prioridad   = opcion('prioridad', PRIORIDADES, 'Media');
    $descripcion = texto('descripcion_problema', 2000, true);

    $maq = consultar($c, "SELECT estado FROM maquinas WHERE id_maquina = ? FOR UPDATE", 'i', [$id_maquina]);
    if (!$maq || $maq[0]['estado'] !== 'activo') {
        throw new ErrorProceso('maquina_invalida');
    }

    // Evita duplicados (doble clic o dos solicitudes del mismo tipo para la misma máquina)
    $abierto = consultar($c, "SELECT 1 FROM mantenimientos
                              WHERE id_maquina = ? AND tipo = ? AND estado IN ('Pendiente','En_Proceso') LIMIT 1",
        'is', [$id_maquina, $tipo]);
    if ($abierto) {
        throw new ErrorProceso('mantenimiento_abierto');
    }

    ejecutar($c, "INSERT INTO mantenimientos (id_maquina, tipo, descripcion_problema, prioridad, id_usuario_solicita)
                  VALUES (?, ?, ?, ?, ?)", 'isssi', [$id_maquina, $tipo, $descripcion, $prioridad, $id_usuario]);
    $id = (int) mysqli_insert_id($c);

    ejecutar($c, "UPDATE mantenimientos SET codigo = ? WHERE id_mantenimiento = ?",
        'si', ['MAN-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT), $id]);
    ejecutar($c, "INSERT INTO detalle_mantenimiento (id_mantenimiento) VALUES (?)", 'i', [$id]);

    registrar_seguimiento($c, $id, 'Solicitud', "Solicitud registrada ($tipo, prioridad $prioridad)", $id_usuario);
    return $id;
}

function accion_diagnosticar(mysqli $c, array $m, int $u): string
{
    exigir_editable($m);
    $id    = (int) $m['id_mantenimiento'];
    $diag  = texto('diagnostico', 2000, true);
    $costo = numero('costo_estimado', 9999999999.99);

    ejecutar($c, "UPDATE detalle_mantenimiento SET diagnostico = ?, costo_estimado = ?, fecha_diagnostico = NOW()
                  WHERE id_mantenimiento = ?", 'sdi', [$diag, $costo, $id]);
    registrar_seguimiento($c, $id, 'Diagnostico', $diag, $u);
    return 'diagnosticado';
}

function accion_asignar(mysqli $c, array $m, int $u): string
{
    exigir_editable($m);
    $id = (int) $m['id_mantenimiento'];

    // El técnico se escribe a mano: no es un cliente ni una persona registrada
    $tecnico = texto('tecnico_nombre', 150);
    if ($tecnico === null) {
        throw new ErrorProceso('tecnico_vacio');
    }
    $tecnico = preg_replace('/\s+/u', ' ', $tecnico);

    // Qué se va a revisar o reparar (obligatorio en una reparación) y costo estimado
    $diag  = texto('diagnostico', 2000, $m['tipo'] === 'Correctivo');
    if ($diag === null && $m['tipo'] === 'Correctivo') {
        throw new ErrorProceso('falta_diagnostico');
    }
    $costo = numero('costo_estimado', 9999999999.99);

    $cambio = trim((string) $m['tecnico_nombre']) !== '' && $m['tecnico_nombre'] !== $tecnico;

    ejecutar($c, "UPDATE mantenimientos
                  SET tecnico_nombre = ?, id_persona_tecnico = NULL, id_usuario_asigna = ?,
                      fecha_asignacion = NOW(), estado = 'En_Proceso'
                  WHERE id_mantenimiento = ?", 'sii', [$tecnico, $u, $id]);
    ejecutar($c, "UPDATE detalle_mantenimiento
                  SET diagnostico = ?, costo_estimado = ?, fecha_diagnostico = IF(? IS NULL, fecha_diagnostico, NOW())
                  WHERE id_mantenimiento = ?", 'sdsi', [$diag, $costo, $diag, $id]);

    registrar_seguimiento($c, $id, 'Asignacion', ($cambio ? 'Técnico cambiado a: ' : 'Técnico asignado: ') . $tecnico, $u);
    if ($diag !== null && $diag !== $m['diagnostico']) {
        registrar_seguimiento($c, $id, 'Diagnostico', $diag, $u);
    }
    return 'asignado';
}

function accion_agregar_repuesto(mysqli $c, array $m, int $u): string
{
    exigir_editable($m);
    exigir_tecnico($m);
    $id    = (int) $m['id_mantenimiento'];
    $tipo  = opcion('tipo_item', TIPOS_REPUESTO, 'Repuesto');
    $desc  = texto('descripcion_item', 150, true);
    $cant  = numero('cantidad', 99999999.99, true, true);
    $costo = numero('costo_unitario', 9999999999.99) ?? 0.0;

    ejecutar($c, "INSERT INTO mantenimiento_repuestos (id_mantenimiento, tipo, descripcion, cantidad, costo_unitario)
                  VALUES (?, ?, ?, ?, ?)", 'issdd', [$id, $tipo, $desc, $cant, $costo]);
    registrar_seguimiento($c, $id, 'Repuestos', "Agregado ($tipo): " . formato_cantidad($cant) . ' x ' . $desc, $u);
    return 'repuesto_agregado';
}

function accion_eliminar_repuesto(mysqli $c, array $m, int $u): string
{
    exigir_editable($m);
    $id     = (int) $m['id_mantenimiento'];
    $id_rep = (int) ($_POST['id_repuesto'] ?? 0);

    $r = consultar($c, "SELECT descripcion FROM mantenimiento_repuestos WHERE id_repuesto = ? AND id_mantenimiento = ?",
        'ii', [$id_rep, $id]);
    if (!$r) {
        throw new ErrorProceso('repuesto_invalido');
    }

    ejecutar($c, "DELETE FROM mantenimiento_repuestos WHERE id_repuesto = ?", 'i', [$id_rep]);
    registrar_seguimiento($c, $id, 'Repuestos', 'Eliminado: ' . $r[0]['descripcion'], $u);
    return 'repuesto_eliminado';
}

function accion_iniciar_ejecucion(mysqli $c, array $m, int $u): string
{
    exigir_editable($m);
    exigir_tecnico($m);
    $id = (int) $m['id_mantenimiento'];

    if ($m['fecha_inicio'] !== null) {
        throw new ErrorProceso('ya_iniciado');
    }
    // Un correctivo no arranca sin saber qué se va a reparar
    if ($m['tipo'] === 'Correctivo' && trim((string) $m['diagnostico']) === '') {
        throw new ErrorProceso('falta_diagnostico');
    }

    ejecutar($c, "UPDATE detalle_mantenimiento SET fecha_inicio = NOW() WHERE id_mantenimiento = ?", 'i', [$id]);
    ejecutar($c, "UPDATE maquinas SET estado_operativo = 'En_Mantenimiento' WHERE id_maquina = ?", 'i', [(int) $m['id_maquina']]);
    registrar_seguimiento($c, $id, 'Ejecucion', 'Inicio de los trabajos', $u);
    return 'ejecucion_iniciada';
}

function accion_registrar_avance(mysqli $c, array $m, int $u): string
{
    exigir_editable($m);
    if ($m['fecha_inicio'] === null) {
        throw new ErrorProceso('etapa_invalida');
    }
    $id      = (int) $m['id_mantenimiento'];
    $tipo    = opcion('tipo_trabajo', TIPOS_TRABAJO);
    $detalle = texto('detalle', 255, true);
    $horas   = numero('horas_trabajadas', 9999.99);

    registrar_seguimiento($c, $id, 'Ejecucion', $detalle, $u, $tipo, $horas);
    return 'avance_registrado';
}

function accion_finalizar_ejecucion(mysqli $c, array $m, int $u): string
{
    exigir_editable($m);
    if ($m['fecha_inicio'] === null) {
        throw new ErrorProceso('etapa_invalida');
    }
    $id      = (int) $m['id_mantenimiento'];
    $trabajo = texto('trabajo_realizado', 2000, true);
    $mano    = numero('costo_mano_obra', 9999999999.99) ?? 0.0;

    // Al terminar los trabajos, las pruebas vuelven a quedar pendientes (también tras un reproceso)
    ejecutar($c, "UPDATE detalle_mantenimiento
                  SET trabajo_realizado = ?, costo_mano_obra = ?, fecha_finalizacion = NOW(),
                      resultado_prueba = 'Pendiente', detalle_prueba = NULL, fecha_prueba = NULL
                  WHERE id_mantenimiento = ?", 'sdi', [$trabajo, $mano, $id]);
    registrar_seguimiento($c, $id, 'Ejecucion', 'Trabajos finalizados, pendiente de pruebas', $u);
    return 'ejecucion_finalizada';
}

function accion_registrar_prueba(mysqli $c, array $m, int $u): string
{
    exigir_abierto($m);
    if ($m['fecha_finalizacion'] === null || $m['resultado_prueba'] !== 'Pendiente') {
        throw new ErrorProceso('etapa_invalida');
    }
    $id        = (int) $m['id_mantenimiento'];
    $resultado = opcion('resultado_prueba', ['Aprobada', 'Rechazada']);
    $detalle   = texto('detalle_prueba', 2000, $resultado === 'Rechazada');

    // Si la prueba se rechaza, la ejecución se reabre para corregir el trabajo
    ejecutar($c, "UPDATE detalle_mantenimiento
                  SET resultado_prueba = ?, detalle_prueba = ?, fecha_prueba = NOW(),
                      fecha_finalizacion = IF(? = 'Rechazada', NULL, fecha_finalizacion)
                  WHERE id_mantenimiento = ?", 'sssi', [$resultado, $detalle, $resultado, $id]);

    $msg = "Prueba $resultado" . ($detalle !== null ? ': ' . $detalle : '');
    if ($resultado === 'Rechazada') {
        $msg = mb_substr($msg, 0, 215) . ' (vuelve a ejecución)';
    }
    registrar_seguimiento($c, $id, 'Pruebas', $msg, $u);

    // "Sí, funciona. Cerrar orden": aprobar y cerrar en un solo paso (misma transacción)
    if ($resultado === 'Aprobada' && ($_POST['cerrar'] ?? '') === '1') {
        cerrar_orden($c, $m, $u);
        return 'cerrado';
    }
    return 'prueba_registrada';
}

// Cierra la orden: guarda observaciones, la marca Finalizada y libera la máquina
function cerrar_orden(mysqli $c, array $m, int $u): void
{
    $id  = (int) $m['id_mantenimiento'];
    $obs = texto('observaciones', 2000);

    ejecutar($c, "UPDATE detalle_mantenimiento SET observaciones = COALESCE(?, observaciones) WHERE id_mantenimiento = ?",
        'si', [$obs, $id]);
    ejecutar($c, "UPDATE mantenimientos SET estado = 'Finalizado', id_usuario_cierra = ? WHERE id_mantenimiento = ?",
        'ii', [$u, $id]);

    liberar_maquina($c, (int) $m['id_maquina'], $id, 'Operativa');

    registrar_seguimiento($c, $id, 'Cierre', 'Orden cerrada. Costo total: ' . number_format(costo_total($c, $id), 2), $u);
}

function accion_cerrar(mysqli $c, array $m, int $u): string
{
    exigir_abierto($m);
    if ($m['fecha_finalizacion'] === null || $m['resultado_prueba'] !== 'Aprobada') {
        throw new ErrorProceso('sin_aprobar');
    }
    cerrar_orden($c, $m, $u);
    return 'cerrado';
}

function accion_cancelar(mysqli $c, array $m, int $u): string
{
    exigir_abierto($m);
    $id     = (int) $m['id_mantenimiento'];
    $motivo = texto('motivo_cancelacion', 255, true);

    ejecutar($c, "UPDATE mantenimientos SET estado = 'Cancelado', motivo_cancelacion = ?, id_usuario_cierra = ?
                  WHERE id_mantenimiento = ?", 'sii', [$motivo, $u, $id]);

    // Solo si ya se había empezado a trabajar la máquina estaba "En mantenimiento":
    // un correctivo cancelado sigue dañado; un preventivo cancelado la deja operativa
    if ($m['fecha_inicio'] !== null) {
        liberar_maquina($c, (int) $m['id_maquina'], $id, $m['tipo'] === 'Correctivo' ? 'Fuera_de_Servicio' : 'Operativa');
    }

    registrar_seguimiento($c, $id, 'Cancelacion', $motivo, $u);
    return 'cancelado';
}

// ============================================
// Despacho
// ============================================
$acciones = ['solicitar', 'diagnosticar', 'asignar', 'agregar_repuesto', 'eliminar_repuesto', 'iniciar_ejecucion',
             'registrar_avance', 'finalizar_ejecucion', 'registrar_prueba', 'cerrar', 'cancelar'];

if (!in_array($accion, $acciones, true)) {
    header("Location: $redirigir?error=accion_invalida");
    exit();
}

$id_mant = (int) ($_POST['id_mantenimiento'] ?? 0);

try {
    $id_usuario = id_usuario_actual($conexion);
    if ($id_usuario <= 0) {
        throw new ErrorProceso('usuario_invalido');
    }

    // Toda acción se hace en una sola transacción: o se guarda completa o no se guarda nada
    mysqli_begin_transaction($conexion);

    if ($accion === 'solicitar') {
        $id_mant = accion_solicitar($conexion, $id_usuario);
        $exito   = 'solicitado';
    } else {
        if ($id_mant <= 0) {
            throw new ErrorProceso('mantenimiento_invalido');
        }
        $m = mantenimiento_bloqueado($conexion, $id_mant);

        $exito = match ($accion) {
            'diagnosticar'        => accion_diagnosticar($conexion, $m, $id_usuario),
            'asignar'             => accion_asignar($conexion, $m, $id_usuario),
            'agregar_repuesto'    => accion_agregar_repuesto($conexion, $m, $id_usuario),
            'eliminar_repuesto'   => accion_eliminar_repuesto($conexion, $m, $id_usuario),
            'iniciar_ejecucion'   => accion_iniciar_ejecucion($conexion, $m, $id_usuario),
            'registrar_avance'    => accion_registrar_avance($conexion, $m, $id_usuario),
            'finalizar_ejecucion' => accion_finalizar_ejecucion($conexion, $m, $id_usuario),
            'registrar_prueba'    => accion_registrar_prueba($conexion, $m, $id_usuario),
            'cerrar'              => accion_cerrar($conexion, $m, $id_usuario),
            'cancelar'            => accion_cancelar($conexion, $m, $id_usuario),
        };
    }

    mysqli_commit($conexion);
    header("Location: $redirigir?exito=$exito&ver=$id_mant");
    exit();

} catch (ErrorProceso $e) {
    try { mysqli_rollback($conexion); } catch (Throwable $ignorado) { }
    header("Location: $redirigir?error=" . $e->getMessage() . ($id_mant > 0 ? "&ver=$id_mant" : ''));
    exit();
} catch (Throwable $e) {
    try { mysqli_rollback($conexion); } catch (Throwable $ignorado) { }
    error_log('procesar_mantenimiento: ' . $e->getMessage());
    header("Location: $redirigir?error=guardar&detalle=" . urlencode(mb_substr($e->getMessage(), 0, 250)) . ($id_mant > 0 ? "&ver=$id_mant" : ''));
    exit();
}