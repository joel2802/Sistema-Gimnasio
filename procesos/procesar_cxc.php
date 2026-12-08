<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

$redirigir = '../Mantenimientos/CuentasPorCobrar/listar.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirigir");
    exit();
}

$accion  = $_POST['accion'] ?? '';
$cajero  = $_SESSION['usuario'];

// ============================================
// ACCIÓN: CREAR CUENTA POR COBRAR
// Origina la deuda y activa el servicio de inmediato.
// ============================================
if ($accion === 'crear') {

    $id_servicio   = (int) ($_POST['id_servicio']   ?? 0);
    $monto_total   = $_POST['monto_total']   ?? '';
    $monto_pagado  = $_POST['monto_pagado']  ?? '0';
    $periodo_inicio = trim($_POST['periodo_inicio'] ?? '');
    $periodo_fin    = trim($_POST['periodo_fin']    ?? '');
    $fecha_limite   = trim($_POST['fecha_limite']   ?? '');
    $observaciones  = trim($_POST['observaciones']  ?? '');

    // Validaciones básicas
    if ($id_servicio <= 0 || $monto_total === '' || $periodo_inicio === '' || $periodo_fin === '') {
        header("Location: $redirigir?error=campos_vacios");
        exit();
    }

    if (!is_numeric($monto_total) || (float) $monto_total <= 0) {
        header("Location: $redirigir?error=monto_invalido");
        exit();
    }

    $monto_total  = (float) $monto_total;
    $monto_pagado = is_numeric($monto_pagado) ? (float) $monto_pagado : 0.0;

    // El pago inicial no puede superar el monto total
    if ($monto_pagado < 0 || $monto_pagado >= $monto_total) {
        header("Location: $redirigir?error=monto_pagado_invalido");
        exit();
    }

    // Fechas válidas
    $fi_obj = DateTime::createFromFormat('Y-m-d', $periodo_inicio);
    $ff_obj = DateTime::createFromFormat('Y-m-d', $periodo_fin);
    if (!$fi_obj || !$ff_obj || $ff_obj < $fi_obj) {
        header("Location: $redirigir?error=fecha_invalida");
        exit();
    }

    $fecha_limite_sql = null;
    if ($fecha_limite !== '') {
        $fl_obj = DateTime::createFromFormat('Y-m-d', $fecha_limite);
        if (!$fl_obj) {
            header("Location: $redirigir?error=fecha_invalida");
            exit();
        }
        $fecha_limite_sql = $fecha_limite;
    }

    $observaciones_sql = $observaciones !== '' ? $observaciones : null;

    // Verificar que el servicio exista y el cliente esté Activo
    $sql_sv = "SELECT s.id_servicio, s.id_plan, s.id_cliente, c.estado AS estado_cliente
               FROM servicios s
               INNER JOIN clientes c ON s.id_cliente = c.id_cliente
               WHERE s.id_servicio = ?";
    $stmt_sv = mysqli_prepare($conexion, $sql_sv);
    mysqli_stmt_bind_param($stmt_sv, "i", $id_servicio);
    mysqli_stmt_execute($stmt_sv);
    $servicio = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_sv));
    mysqli_stmt_close($stmt_sv);

    if (!$servicio) {
        header("Location: $redirigir?error=servicio_invalido");
        exit();
    }

    if (strtolower($servicio['estado_cliente']) !== 'activo') {
        header("Location: $redirigir?error=cliente_inactivo");
        exit();
    }

    // Verificar que no exista ya una cuenta Pendiente para este servicio
    $sql_dup = "SELECT id FROM cuentas_por_cobrar WHERE id_servicio = ? AND estado = 'Pendiente'";
    $stmt_dup = mysqli_prepare($conexion, $sql_dup);
    mysqli_stmt_bind_param($stmt_dup, "i", $id_servicio);
    mysqli_stmt_execute($stmt_dup);
    $res_dup = mysqli_stmt_get_result($stmt_dup);
    if (mysqli_num_rows($res_dup) > 0) {
        mysqli_stmt_close($stmt_dup);
        header("Location: $redirigir?error=cuenta_duplicada");
        exit();
    }
    mysqli_stmt_close($stmt_dup);

    // Transacción: crear la cuenta + actualizar el servicio (activarlo y renovar periodo)
    mysqli_begin_transaction($conexion);

    try {

        // 1. Insertar la cuenta por cobrar
        $saldo_pendiente_inicial = $monto_total - $monto_pagado;

        $sql_ins = "INSERT INTO cuentas_por_cobrar
                        (id_servicio, id_plan, id_cliente, monto_total, monto_pagado, saldo_pendiente,
                         periodo_inicio, periodo_fin, fecha_limite, estado, observaciones, usuario)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pendiente', ?, ?)";
        $stmt_ins = mysqli_prepare($conexion, $sql_ins);
        mysqli_stmt_bind_param(
            $stmt_ins, "iiidddssss" . "s",
            $servicio['id_servicio'],
            $servicio['id_plan'],
            $servicio['id_cliente'],
            $monto_total,
            $monto_pagado,
            $saldo_pendiente_inicial,
            $periodo_inicio,
            $periodo_fin,
            $fecha_limite_sql,
            $observaciones_sql,
            $cajero
        );

        if (!mysqli_stmt_execute($stmt_ins)) {
            throw new Exception(mysqli_error($conexion));
        }
        $id_cuenta_nueva = (int) mysqli_insert_id($conexion);
        mysqli_stmt_close($stmt_ins);

        // 1b. Registrar el pago inicial (si lo hubo) en el historial de pagos
        if ($monto_pagado > 0) {
            $metodo_ini = trim($_POST['metodo_pago'] ?? 'Efectivo');
            if (!in_array($metodo_ini, ['Efectivo', 'Tarjeta', 'Transferencia'], true)) {
                $metodo_ini = 'Efectivo';
            }
            $fecha_hoy = date('Y-m-d');
            $stmt_pi = mysqli_prepare($conexion,
                "INSERT INTO cxc_pagos (id_cuenta, monto_pago, metodo_pago, fecha_pago, usuario)
                 VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt_pi, "idsss", $id_cuenta_nueva, $monto_pagado, $metodo_ini, $fecha_hoy, $cajero);
            if (!mysqli_stmt_execute($stmt_pi)) {
                throw new Exception(mysqli_error($conexion));
            }
            mysqli_stmt_close($stmt_pi);
        }

        // 2. Activar el servicio y actualizar el periodo aunque no haya pagado
        $sql_upd = "UPDATE servicios
                    SET fecha_inicio = ?, fecha_vencimiento = ?, estado = 'Activo'
                    WHERE id_servicio = ?";
        $stmt_upd = mysqli_prepare($conexion, $sql_upd);
        mysqli_stmt_bind_param($stmt_upd, "ssi", $periodo_inicio, $periodo_fin, $servicio['id_servicio']);

        if (!mysqli_stmt_execute($stmt_upd)) {
            throw new Exception(mysqli_error($conexion));
        }
        mysqli_stmt_close($stmt_upd);

        mysqli_commit($conexion);
        mysqli_close($conexion);

        header("Location: $redirigir?exito=creada");
        exit();

    } catch (Exception $e) {
        mysqli_rollback($conexion);
        mysqli_close($conexion);
        header("Location: $redirigir?error=guardar");
        exit();
    }
}

// ============================================
// ACCIÓN: REGISTRAR PAGO TOTAL
// Cancela la deuda completa y cierra la cuenta.
// ============================================
if ($accion === 'pagar') {

    $id_cuenta   = (int) ($_POST['id_cuenta']   ?? 0);
    $fecha_pago  = trim($_POST['fecha_pago']  ?? '');
    $metodo_pago = trim($_POST['metodo_pago'] ?? '');
    $monto_pago  = $_POST['monto_pago'] ?? '';

    if ($id_cuenta <= 0 || $fecha_pago === '' || empty($metodo_pago) || $monto_pago === '') {
        header("Location: $redirigir?error=campos_vacios");
        exit();
    }

    if (!DateTime::createFromFormat('Y-m-d', $fecha_pago)) {
        header("Location: $redirigir?error=fecha_invalida");
        exit();
    }

    if (!in_array($metodo_pago, ['Efectivo', 'Tarjeta', 'Transferencia'], true)) {
        header("Location: $redirigir?error=metodo_invalido");
        exit();
    }

    if (!is_numeric($monto_pago) || (float) $monto_pago <= 0) {
        header("Location: $redirigir?error=monto_invalido");
        exit();
    }
    $monto_pago = (float) $monto_pago;

    // Verificar que la cuenta exista y esté Pendiente
    $sql_cta = "SELECT * FROM cuentas_por_cobrar WHERE id_cuenta_por_cobrar = ? AND estado IN ('Pendiente','Vencida')";
    $stmt_cta = mysqli_prepare($conexion, $sql_cta);
    mysqli_stmt_bind_param($stmt_cta, "i", $id_cuenta);
    mysqli_stmt_execute($stmt_cta);
    $cuenta = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cta));
    mysqli_stmt_close($stmt_cta);

    if (!$cuenta) {
        header("Location: $redirigir?error=cuenta_invalida");
        exit();
    }

    $saldo = (float) $cuenta['monto_total'] - (float) $cuenta['monto_pagado'];

    // El monto del pago debe cubrir el saldo completo
    if (abs($monto_pago - $saldo) > 0.01) {
        header("Location: $redirigir?error=monto_no_cubre");
        exit();
    }

    mysqli_begin_transaction($conexion);

    try {

        // 1. Registrar el pago
        $sql_pago = "INSERT INTO cxc_pagos
                         (id_cuenta, monto_pago, metodo_pago, fecha_pago, usuario)
                     VALUES (?, ?, ?, ?, ?)";
        $stmt_pago = mysqli_prepare($conexion, $sql_pago);
        mysqli_stmt_bind_param(
            $stmt_pago, "idsss",
            $cuenta['id_cuenta_por_cobrar'],
            $monto_pago,
            $metodo_pago,
            $fecha_pago,
            $cajero
        );

        if (!mysqli_stmt_execute($stmt_pago)) {
            throw new Exception(mysqli_error($conexion));
        }
        mysqli_stmt_close($stmt_pago);

        // 2. Cerrar la cuenta: actualizar monto_pagado, saldo_pendiente = 0 y estado = Pagada
        $nuevo_pagado = (float) $cuenta['monto_pagado'] + $monto_pago;
        $sql_cierro = "UPDATE cuentas_por_cobrar
                       SET monto_pagado = ?, saldo_pendiente = 0, estado = 'Pagada'
                       WHERE id_cuenta_por_cobrar = ?";
        $stmt_cierro = mysqli_prepare($conexion, $sql_cierro);
        mysqli_stmt_bind_param($stmt_cierro, "di", $nuevo_pagado, $cuenta['id_cuenta_por_cobrar']);

        if (!mysqli_stmt_execute($stmt_cierro)) {
            throw new Exception(mysqli_error($conexion));
        }
        mysqli_stmt_close($stmt_cierro);

        mysqli_commit($conexion);
        mysqli_close($conexion);

        header("Location: $redirigir?exito=pagada");
        exit();

    } catch (Exception $e) {
        mysqli_rollback($conexion);
        mysqli_close($conexion);
        header("Location: $redirigir?error=guardar");
        exit();
    }
}

// ============================================
// ACCIÓN: MARCAR COMO VENCIDA (pasa el límite sin pagar)
// ============================================
if ($accion === 'vencer') {

    $id_cuenta = (int) ($_POST['id_cuenta'] ?? 0);

    if ($id_cuenta <= 0) {
        header("Location: $redirigir?error=cuenta_invalida");
        exit();
    }

    $sql_v = "UPDATE cuentas_por_cobrar SET estado = 'Vencida' WHERE id_cuenta_por_cobrar = ? AND estado = 'Pendiente'";
    $stmt_v = mysqli_prepare($conexion, $sql_v);
    mysqli_stmt_bind_param($stmt_v, "i", $id_cuenta);

    if (mysqli_stmt_execute($stmt_v) && mysqli_stmt_affected_rows($stmt_v) > 0) {
        header("Location: $redirigir?exito=vencida");
    } else {
        header("Location: $redirigir?error=cuenta_invalida");
    }

    mysqli_stmt_close($stmt_v);
    mysqli_close($conexion);
    exit();
}

header("Location: $redirigir?error=accion_invalida");
exit();