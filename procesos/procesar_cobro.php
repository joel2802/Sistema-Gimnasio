<?php
// ============================================================
// procesos/procesar_cobro.php
// PROCESO UNIFICADO DE COBROS — Sistema de Gimnasio
//
// Acciones disponibles:
//   guardar_cobro    → Cobro directo: renueva membresía al instante
//   anular_cobro     → Anula un cobro (sin tocar fechas de servicio)
//   crear_cuenta     → Crea una Cuenta por Cobrar (pago en cuotas)
//   registrar_pago   → Abona sobre una Cuenta por Cobrar existente
// ============================================================

error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

mysqli_report(MYSQLI_REPORT_OFF);

$accion  = trim($_POST['accion'] ?? '');
$usuario = $_SESSION['usuario'];
$redir   = '../Mantenimientos/Cobros/listar.php';

// ============================================================
// HELPERS
// ============================================================

/**
 * Calcula fecha_fin dado un inicio y el nombre del plan.
 * Mensual=+1 mes, Trimestral=+3, Semestral=+6, Anual=+12.
 */
function mesesDelPlan(string $nombre_plan): int {
    $plan = strtolower($nombre_plan);
    if (str_contains($plan, 'trimestral') || str_contains($plan, 'trimestre')) return 3;
    if (str_contains($plan, 'semestral')  || str_contains($plan, 'semestre'))  return 6;
    if (str_contains($plan, 'anual')      || str_contains($plan, 'año')
     || str_contains($plan, 'ano'))                                            return 12;
    return 1; // Mensual por defecto
}

function calcularPeriodoFin(string $inicio, string $nombre_plan, int $meses_extra = 0): string {
    $meses = $meses_extra > 0 ? $meses_extra : mesesDelPlan($nombre_plan);
    $dt    = new DateTime($inicio);
    $dt->modify("+{$meses} months");
    return $dt->format('Y-m-d');
}

/**
 * Renueva las fechas del servicio en la tabla `servicios`.
 * Si el vencimiento actual es futuro, cuenta desde ese día.
 * Si ya venció (o es null), cuenta desde hoy.
 * También pone estado='Activo' y limpia 'cancelo'.
 */
function renovarServicio(mysqli $con, int $id_servicio, string $nombre_plan, int $meses_a_renovar = 0): array {
    $hoy = date('Y-m-d');

    // Leemos la fecha de vencimiento ANTES de modificar
    $rs = mysqli_query($con, "SELECT fecha_vencimiento FROM servicios WHERE id_servicio = {$id_servicio}");
    if (!$rs) return [false, '', ''];
    $sv = mysqli_fetch_assoc($rs);

    $venc_actual  = $sv['fecha_vencimiento'] ?? null;
    $inicio_nuevo = ($venc_actual && $venc_actual >= $hoy) ? $venc_actual : $hoy;

    // Si meses_a_renovar > 0 usamos ese valor (cliente pagó varios meses).
    // Si no, usamos la duración natural del plan (Mensual=1, Trimestral=3, etc.)
    $fin_nuevo = calcularPeriodoFin($inicio_nuevo, $nombre_plan, $meses_a_renovar);

    $stmt = mysqli_prepare($con,
        "UPDATE servicios
            SET fecha_inicio      = ?,
                fecha_vencimiento = ?,
                estado            = 'Activo'
          WHERE id_servicio = ?"
    );
    if (!$stmt) return [false, '', ''];

    mysqli_stmt_bind_param($stmt, 'ssi', $inicio_nuevo, $fin_nuevo, $id_servicio);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return [$ok, $inicio_nuevo, $fin_nuevo];
}

// ============================================================
// ACCIÓN 1: GUARDAR COBRO DIRECTO
// Renueva la membresía al instante e inserta en `cobros`.
// ============================================================
if ($accion === 'guardar_cobro') {

    $id_servicio = (int) ($_POST['id_servicio'] ?? 0);
    $fecha_cobro = trim($_POST['fecha_cobro'] ?? '');
    $metodo_pago = trim($_POST['metodo_pago'] ?? '');
    $monto       = (float) ($_POST['monto'] ?? 0);

    // --- Validaciones básicas ---
    if ($id_servicio <= 0) {
        header("Location: {$redir}?error=servicio_invalido");
        exit();
    }

    if ($monto <= 0) {
        header("Location: {$redir}?error=monto_invalido");
        exit();
    }

    if (empty($fecha_cobro) || !strtotime($fecha_cobro)) {
        header("Location: {$redir}?error=fecha_invalida");
        exit();
    }

    $metodos_validos = ['Efectivo', 'Tarjeta', 'Transferencia'];
    if (!in_array($metodo_pago, $metodos_validos, true)) {
        header("Location: {$redir}?error=metodo_invalido");
        exit();
    }

    // --- Verificar que el servicio existe y el cliente está Activo ---
    $rs_sv = mysqli_query($conexion,
        "SELECT s.id_servicio, s.id_plan, s.id_cliente, s.fecha_vencimiento, p.nombre AS nombre_plan, c.estado AS estado_cliente
           FROM servicios s
           INNER JOIN planes   p ON s.id_plan    = p.id_plan
           INNER JOIN clientes c ON s.id_cliente = c.id_cliente
          WHERE s.id_servicio = {$id_servicio}"
    );

    if (!$rs_sv || mysqli_num_rows($rs_sv) === 0) {
        header("Location: {$redir}?error=servicio_invalido");
        exit();
    }

    $sv_data = mysqli_fetch_assoc($rs_sv);

    if (strcasecmp($sv_data['estado_cliente'], 'activo') !== 0) {
        header("Location: {$redir}?error=cliente_inactivo");
        exit();
    }

    // Cobro directo solo si hay algo que cobrar: el periodo ya venció, o existe una
    // cuenta por cobrar abierta. Un servicio vigente y al día no se vuelve a cobrar.
    $rs_abierta = mysqli_query($conexion,
        "SELECT 1 FROM cuentas_por_cobrar
          WHERE id_servicio = {$id_servicio}
            AND estado IN ('Pendiente','Vencida') AND saldo_pendiente > 0
          LIMIT 1"
    );
    $tiene_cxc_abierta = $rs_abierta && mysqli_num_rows($rs_abierta) > 0;
    $periodo_vencido   = !empty($sv_data['fecha_vencimiento']) && $sv_data['fecha_vencimiento'] < date('Y-m-d');

    if (!$tiene_cxc_abierta && !$periodo_vencido) {
        header("Location: {$redir}?error=sin_saldo");
        exit();
    }

    $id_plan     = (int)    $sv_data['id_plan'];
    $id_cliente  = (int)    $sv_data['id_cliente'];
    $nombre_plan = $sv_data['nombre_plan'];

    // --- Obtener precio del plan ---
    $rs_precio_plan = mysqli_query($conexion, "SELECT precio FROM planes WHERE id_plan = {$id_plan}");
    $precio_plan    = $rs_precio_plan ? (float)(mysqli_fetch_assoc($rs_precio_plan)['precio'] ?? 0) : 0;
    if ($precio_plan <= 0) $precio_plan = $monto; // fallback

    // --- Calcular cuántos meses renovar ---
    // Si el formulario envía cantidad_meses explícito (campo numérico en el modal),
    // lo usamos directamente. Si no, calculamos por división monto/precio.
    $meses_por_periodo = mesesDelPlan($nombre_plan); // duración base: 1, 3, 6 o 12
    $cantidad_meses_post = (int) ($_POST['cantidad_meses'] ?? 0);

    if ($cantidad_meses_post >= 1) {
        // El cajero indicó explícitamente cuántos meses cobra
        $meses_a_renovar = $meses_por_periodo * $cantidad_meses_post;
    } else {
        // Fallback: calcular por monto (ej: RD$200 / RD$100 = 2 meses)
        $periodos_pagados = max(1, (int) round($monto / $precio_plan));
        $meses_a_renovar  = $meses_por_periodo * $periodos_pagados;
    }

    // --- Renovar servicio con la cantidad de meses correcta ---
    [$ok_reno, $periodo_inicio, $periodo_fin] = renovarServicio(
        $conexion, $id_servicio, $nombre_plan, $meses_a_renovar
    );

    if (!$ok_reno) {
        header("Location: {$redir}?error=guardar");
        exit();
    }

    // --- Insertar en tabla cobros ---
    $stmt2 = mysqli_prepare($conexion,
        "INSERT INTO cobros
            (id_servicio, id_cliente, id_plan, fecha_cobro, metodo_pago,
             monto, periodo_inicio, periodo_fin, usuario, estado)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aceptado')"
    );

    if (!$stmt2) {
        header("Location: {$redir}?error=guardar");
        exit();
    }

    mysqli_stmt_bind_param($stmt2, 'iiissdsss',
        $id_servicio,
        $id_cliente,
        $id_plan,
        $fecha_cobro,
        $metodo_pago,
        $monto,
        $periodo_inicio,
        $periodo_fin,
        $usuario
    );

    $ok_insert = mysqli_stmt_execute($stmt2);
    mysqli_stmt_close($stmt2);

    if (!$ok_insert) {
        header("Location: {$redir}?error=guardar");
        exit();
    }

    // ── Actualizar la tabla cuentas_por_cobrar ──
    // Buscamos la CXC más reciente de este servicio (Pendiente o Pagada).
    // NUNCA creamos fila nueva — solo actualizamos la existente con el
    // nuevo periodo y marcamos Pagada. Así no se duplican las filas.
    $stmt_buscar_cxc = mysqli_prepare($conexion,
        "SELECT id_cuenta_por_cobrar, saldo_pendiente, monto_pagado, estado
           FROM cuentas_por_cobrar
          WHERE id_servicio = ?
          ORDER BY id_cuenta_por_cobrar DESC
          LIMIT 1"
    );
    if ($stmt_buscar_cxc) {
        mysqli_stmt_bind_param($stmt_buscar_cxc, 'i', $id_servicio);
        mysqli_stmt_execute($stmt_buscar_cxc);
        $res_cxc       = mysqli_stmt_get_result($stmt_buscar_cxc);
        $cta_existente = $res_cxc ? mysqli_fetch_assoc($res_cxc) : null;
        mysqli_stmt_close($stmt_buscar_cxc);

        if ($cta_existente) {
            // Actualizar la fila existente con el nuevo periodo y estado Pagada
            $id_cta       = (int) $cta_existente['id_cuenta_por_cobrar'];
            $stmt_upd_cxc = mysqli_prepare($conexion,
                "UPDATE cuentas_por_cobrar
                    SET periodo_inicio  = ?,
                        periodo_fin     = ?,
                        monto_total     = ?,
                        monto_pagado    = ?,
                        saldo_pendiente = 0,
                        estado          = 'Pagada'
                  WHERE id_cuenta_por_cobrar = ?"
            );
            if ($stmt_upd_cxc) {
                mysqli_stmt_bind_param($stmt_upd_cxc, 'ssddi',
                    $periodo_inicio,
                    $periodo_fin,
                    $monto,
                    $monto,
                    $id_cta
                );
                mysqli_stmt_execute($stmt_upd_cxc);
                mysqli_stmt_close($stmt_upd_cxc);
            }
        }
        // Si no existe ninguna CXC para este servicio, no creamos una
        // (la CXC se crea únicamente al registrar el servicio en procesar_servicio.php)
    }

    header("Location: {$redir}?exito=cobro_registrado");
    exit();
}

// ============================================================
// ACCIÓN 2: ANULAR COBRO
// Solo cambia estado a 'Anulado'. No toca fechas de servicio.
// ============================================================
if ($accion === 'anular_cobro') {

    $id_cobro = (int) ($_POST['id'] ?? 0);

    if ($id_cobro <= 0) {
        header("Location: {$redir}?error=invalido");
        exit();
    }

    // Verificar que el cobro existe y está Aceptado
    $rs = mysqli_query($conexion, "SELECT id_cobro, estado FROM cobros WHERE id_cobro = {$id_cobro}");
    if (!$rs || mysqli_num_rows($rs) === 0) {
        header("Location: {$redir}?error=invalido");
        exit();
    }

    $cobro = mysqli_fetch_assoc($rs);
    if ($cobro['estado'] !== 'Aceptado') {
        header("Location: {$redir}?error=ya_anulado");
        exit();
    }

    $stmt = mysqli_prepare($conexion, "UPDATE cobros SET estado = 'Anulado' WHERE id_cobro = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id_cobro);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    header("Location: {$redir}?" . ($ok ? 'exito=cobro_anulado' : 'error=guardar'));
    exit();
}

// ============================================================
// ACCIÓN 3: CREAR CUENTA POR COBRAR
// Registra la membresía como "en cuotas / saldo pendiente".
// También renueva el servicio de inmediato (el cliente tiene
// acceso aunque no haya pagado todo).
// ============================================================
if ($accion === 'crear_cuenta') {

    $id_servicio    = (int)   ($_POST['id_servicio']    ?? 0);
    $monto_total    = (float) ($_POST['monto_total']    ?? 0);
    $monto_pagado   = (float) ($_POST['monto_pagado']   ?? 0);
    $fecha_limite   = trim($_POST['fecha_limite']   ?? '');
    $observaciones  = trim($_POST['observaciones']  ?? '');

    // --- Validaciones ---
    if ($id_servicio <= 0) {
        header("Location: {$redir}?error=servicio_invalido");
        exit();
    }

    if ($monto_total <= 0) {
        header("Location: {$redir}?error=monto_invalido");
        exit();
    }

    if ($monto_pagado < 0 || $monto_pagado > $monto_total) {
        header("Location: {$redir}?error=monto_invalido");
        exit();
    }

    // Fecha límite es opcional; si viene vacía la dejamos NULL
    $fecha_limite_val = (!empty($fecha_limite) && strtotime($fecha_limite)) ? $fecha_limite : null;

    // --- Verificar servicio y cliente ---
    $rs_sv = mysqli_query($conexion,
        "SELECT s.id_servicio, s.id_plan, s.id_cliente, p.nombre AS nombre_plan, c.estado AS estado_cliente
           FROM servicios s
           INNER JOIN planes   p ON s.id_plan    = p.id_plan
           INNER JOIN clientes c ON s.id_cliente = c.id_cliente
          WHERE s.id_servicio = {$id_servicio}"
    );

    if (!$rs_sv || mysqli_num_rows($rs_sv) === 0) {
        header("Location: {$redir}?error=servicio_invalido");
        exit();
    }

    $sv_data = mysqli_fetch_assoc($rs_sv);

    if (strcasecmp($sv_data['estado_cliente'], 'activo') !== 0) {
        header("Location: {$redir}?error=cliente_inactivo");
        exit();
    }

    $id_plan     = (int)    $sv_data['id_plan'];
    $id_cliente  = (int)    $sv_data['id_cliente'];
    $nombre_plan = $sv_data['nombre_plan'];

    // --- Renovar servicio (igual que cobro directo) ---
    [$ok_reno, $periodo_inicio, $periodo_fin] = renovarServicio($conexion, $id_servicio, $nombre_plan);

    if (!$ok_reno) {
        header("Location: {$redir}?error=guardar");
        exit();
    }

    $saldo_pendiente = round($monto_total - $monto_pagado, 2);
    $estado_inicial  = ($saldo_pendiente <= 0) ? 'Pagada' : 'Pendiente';

    // --- Insertar cuenta por cobrar ---
    $stmt = mysqli_prepare($conexion,
        "INSERT INTO cuentas_por_cobrar
            (id_servicio, id_cliente, id_plan, monto_total, monto_pagado,
             saldo_pendiente, periodo_inicio, periodo_fin, fecha_limite,
             observaciones, estado, usuario)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        header("Location: {$redir}?error=guardar");
        exit();
    }

    mysqli_stmt_bind_param($stmt, 'iiidddssssss',
        $id_servicio,
        $id_cliente,
        $id_plan,
        $monto_total,
        $monto_pagado,
        $saldo_pendiente,
        $periodo_inicio,
        $periodo_fin,
        $fecha_limite_val,
        $observaciones,
        $estado_inicial,
        $usuario
    );

    $ok_insert = mysqli_stmt_execute($stmt);
    $id_cuenta_nueva = (int) mysqli_insert_id($conexion);
    mysqli_stmt_close($stmt);

    if (!$ok_insert) {
        header("Location: {$redir}?error=guardar");
        exit();
    }

    // Si el cliente ya pagó algo al crear la cuenta, registrar ese abono inicial
    if ($monto_pagado > 0 && $id_cuenta_nueva > 0) {
        $metodo_inicial = 'Efectivo'; // default para pago inicial
        $fecha_hoy = date('Y-m-d');
        $stmt_pago = mysqli_prepare($conexion,
            "INSERT INTO cxc_pagos
                (id_cuenta, monto_pago, metodo_pago, fecha_pago, usuario)
             VALUES (?, ?, ?, ?, ?)"
        );
        if ($stmt_pago) {
            mysqli_stmt_bind_param($stmt_pago, 'idsss',
                $id_cuenta_nueva, $monto_pagado, $metodo_inicial, $fecha_hoy, $usuario
            );
            mysqli_stmt_execute($stmt_pago);
            mysqli_stmt_close($stmt_pago);
        }
    }

    header("Location: {$redir}?exito=cuenta_creada");
    exit();
}

// ============================================================
// ACCIÓN 4: REGISTRAR PAGO / ABONO SOBRE CUENTA POR COBRAR
// Abona parcial o total. Si saldo llega a 0 → estado='Pagada'.
// SIEMPRE inserta en `cobros` para reflejarse en "Cobrado este mes".
// ============================================================
if ($accion === 'registrar_pago') {

    $id_cuenta  = (int)   ($_POST['id_cuenta']   ?? 0);
    $monto_pago = (float) ($_POST['monto_pago']  ?? 0);
    $metodo     = trim($_POST['metodo_pago'] ?? '');
    $fecha_pago = trim($_POST['fecha_pago']  ?? '');

    // --- Validaciones ---
    if ($id_cuenta <= 0) {
        header("Location: {$redir}?error=invalido");
        exit();
    }

    if ($monto_pago <= 0) {
        header("Location: {$redir}?error=monto_invalido");
        exit();
    }

    $metodos_validos = ['Efectivo', 'Tarjeta', 'Transferencia'];
    if (!in_array($metodo, $metodos_validos, true)) {
        header("Location: {$redir}?error=metodo_invalido");
        exit();
    }

    if (empty($fecha_pago) || !strtotime($fecha_pago)) {
        header("Location: {$redir}?error=fecha_invalida");
        exit();
    }

    // --- Obtener cuenta con datos del servicio, plan y cliente ---
    $rs_cta = mysqli_query($conexion,
        "SELECT cxc.id_cuenta_por_cobrar, cxc.saldo_pendiente, cxc.monto_pagado, cxc.estado,
                cxc.id_servicio, cxc.id_cliente, cxc.id_plan,
                cxc.periodo_inicio, cxc.periodo_fin, cxc.fecha_limite
           FROM cuentas_por_cobrar cxc
          WHERE cxc.id_cuenta_por_cobrar = {$id_cuenta}"
    );

    if (!$rs_cta || mysqli_num_rows($rs_cta) === 0) {
        header("Location: {$redir}?error=invalido");
        exit();
    }

    $cta = mysqli_fetch_assoc($rs_cta);

    if ($cta['estado'] === 'Pagada') {
        header("Location: {$redir}?error=ya_pagada");
        exit();
    }

    // No permitir pagar más de lo que se debe
    $saldo_actual = (float) $cta['saldo_pendiente'];
    if ($monto_pago > $saldo_actual + 0.001) {
        header("Location: {$redir}?error=monto_excede");
        exit();
    }

    $nuevo_pagado = round((float) $cta['monto_pagado'] + $monto_pago, 2);
    $nuevo_saldo  = round($saldo_actual - $monto_pago, 2);
    if ($nuevo_saldo < 0) $nuevo_saldo = 0;

    // Estado correcto:
    //   Pagada  → saldo en 0 (pagó todo)
    //   Parcial → ya había abonado algo antes y todavía queda saldo
    //   Pendiente → primer abono pero no cubrió el total
    // Regla simple: si saldo > 0 y ya abonó algo → Parcial
    //               si saldo > 0 y no había abonado nada antes → Pendiente
    //               si saldo = 0 → Pagada
    if ($nuevo_saldo <= 0) {
        $nuevo_estado = 'Pagada';
    } elseif (!empty($cta['fecha_limite']) && $cta['fecha_limite'] < date('Y-m-d')) {
        $nuevo_estado = 'Vencida';   // sigue debiendo y ya pasó la fecha límite
    } else {
        $nuevo_estado = 'Pendiente'; // el ENUM solo permite Pendiente, Vencida o Pagada
    }
    // Nota: 'Pendiente' solo aplica cuando saldo_pendiente = monto_total (no se ha
    // pagado nada). En cuanto entra el primer abono el estado pasa a Parcial o Pagada.

    // --- 1. Actualizar cuenta por cobrar ---
    // IMPORTANTE: NO se tocan las fechas (periodo_inicio / periodo_fin) ni la tabla
    // `servicios`. Este pago cancela la DEUDA del periodo ya asignado al cliente.
    // Renovar fechas es responsabilidad exclusiva de `guardar_cobro` (cobro directo)
    // o de editar el servicio desde Mantenimiento.
    $stmt_upd = mysqli_prepare($conexion,
        "UPDATE cuentas_por_cobrar
            SET monto_pagado = ?, saldo_pendiente = ?, estado = ?
          WHERE id_cuenta_por_cobrar = ?"
    );
    mysqli_stmt_bind_param($stmt_upd, 'ddsi', $nuevo_pagado, $nuevo_saldo, $nuevo_estado, $id_cuenta);
    $ok_upd = mysqli_stmt_execute($stmt_upd);
    mysqli_stmt_close($stmt_upd);

    if (!$ok_upd) {
        header("Location: {$redir}?error=guardar");
        exit();
    }

    // --- 2. Registrar abono en cuentas_por_cobrar_pagos (historial de abonos) ---
    $stmt_abono = mysqli_prepare($conexion,
        "INSERT INTO cxc_pagos
            (id_cuenta, monto_pago, metodo_pago, fecha_pago, usuario)
         VALUES (?, ?, ?, ?, ?)"
    );
    if ($stmt_abono) {
        mysqli_stmt_bind_param($stmt_abono, 'idsss',
            $id_cuenta, $monto_pago, $metodo, $fecha_pago, $usuario
        );
        mysqli_stmt_execute($stmt_abono);
        mysqli_stmt_close($stmt_abono);
    }

    // --- 3. Insertar en cobros para que aparezca en "Cobrado este mes" ---
    // Cada pago/abono queda registrado en el historial de cobros con el
    // período que cubre la cuenta (no se renueva el servicio aquí; eso
    // ya se hizo cuando se creó el servicio originalmente).
    $id_sv_cxc  = (int) $cta['id_servicio'];
    $id_cli_cxc = (int) $cta['id_cliente'];
    $id_pln_cxc = (int) $cta['id_plan'];
    $per_inicio  = $cta['periodo_inicio'];
    $per_fin     = $cta['periodo_fin'];

    $stmt_cobro = mysqli_prepare($conexion,
        "INSERT INTO cobros
            (id_servicio, id_cliente, id_plan, fecha_cobro, metodo_pago,
             monto, periodo_inicio, periodo_fin, usuario, estado)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aceptado')"
    );
    if ($stmt_cobro) {
        mysqli_stmt_bind_param($stmt_cobro, 'iiissdsss',
            $id_sv_cxc,
            $id_cli_cxc,
            $id_pln_cxc,
            $fecha_pago,
            $metodo,
            $monto_pago,
            $per_inicio,
            $per_fin,
            $usuario
        );
        mysqli_stmt_execute($stmt_cobro);
        mysqli_stmt_close($stmt_cobro);
    }

    $exito_key = ($nuevo_estado === 'Pagada') ? 'cuenta_pagada_total' : 'pago_registrado';
    header("Location: {$redir}?exito={$exito_key}");
    exit();
}

// ============================================================
// Si no coincide ninguna acción conocida → redirigir
// ============================================================
header("Location: {$redir}?error=accion_invalida");
exit();