<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../Mantenimientos/Servicios/listar.php");
    exit();
}

/**
 * Crea (o reutiliza) el cobro del pago inicial de un servicio y su factura
 * en `facturas` + `factura_detalle`. Es idempotente: si el servicio ya fue
 * facturado devuelve la misma factura, no crea otra.
 *
 * @param mysqli $conexion
 * @param int    $id_servicio
 * @param string $usuario  Usuario de la sesión que factura
 * @param float|null $monto_forzado  Si se indica, se factura ese monto (un pago adicional) en vez del total pagado del servicio
 * @param bool   $cobro_nuevo  true = siempre crea un cobro nuevo (pago adicional al editar), sin reutilizar uno existente
 * @return array{ok: bool, mensaje?: string, nueva?: bool, numero?: string, fecha_emision?: string, monto?: float}
 */
function facturar_servicio($conexion, int $id_servicio, string $usuario, ?float $monto_forzado = null, bool $cobro_nuevo = false): array
{
    $en_transaccion = false;

    $preparar = function (string $sql) use ($conexion) {
        $st = mysqli_prepare($conexion, $sql);
        if (!$st) {
            throw new RuntimeException('preparar');
        }
        return $st;
    };
    $ejecutar = function ($st) {
        if (!mysqli_stmt_execute($st)) {
            throw new RuntimeException('ejecutar');
        }
    };

    try {
        // ---- Datos del servicio, plan y cliente ----
        $st = $preparar(
            "SELECT s.id_plan, s.id_cliente, s.fecha_inicio, s.fecha_vencimiento, s.metodo_pago, s.cancelo,
                    pl.nombre AS nombre_plan,
                    CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
                    pe.cedula
               FROM servicios s
               INNER JOIN planes pl ON pl.id_plan = s.id_plan
               INNER JOIN clientes c ON c.id_cliente = s.id_cliente
               INNER JOIN persona pe ON pe.id_persona = c.id_persona
              WHERE s.id_servicio = ?");
        mysqli_stmt_bind_param($st, "i", $id_servicio);
        $ejecutar($st);
        $srv = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);

        if (!$srv) {
            return ['ok' => false, 'mensaje' => 'El servicio no existe'];
        }

        $monto_servicio = round((float) $srv['cancelo'], 2);
        $monto = $monto_servicio;

        if ($monto_forzado !== null) {
            // Pago adicional (al editar el servicio): se factura solo esa diferencia
            $monto = round($monto_forzado, 2);
        } else {
            // ¿Cuánto de este periodo ya fue facturado (facturas no anuladas)?
            $st = $preparar(
                "SELECT COALESCE(SUM(f.total), 0) AS facturado
                   FROM cobros co
                   INNER JOIN facturas f ON f.id_cobro = co.id_cobro AND f.estado <> 'Anulada'
                  WHERE co.id_servicio = ? AND co.periodo_inicio = ? AND co.periodo_fin = ?
                    AND co.estado = 'Aceptado'");
            mysqli_stmt_bind_param($st, "iss", $id_servicio, $srv['fecha_inicio'], $srv['fecha_vencimiento']);
            $ejecutar($st);
            $facturado = (float) (mysqli_fetch_assoc(mysqli_stmt_get_result($st))['facturado'] ?? 0);
            mysqli_stmt_close($st);

            if ($facturado > 0 && $facturado + 0.009 >= $monto_servicio && $monto_servicio > 0) {
                // Todo lo pagado ya está facturado: se devuelve la última factura del periodo
                $st = $preparar(
                    "SELECT f.numero, f.fecha_emision, f.total
                       FROM cobros co
                       INNER JOIN facturas f ON f.id_cobro = co.id_cobro AND f.estado <> 'Anulada'
                      WHERE co.id_servicio = ? AND co.periodo_inicio = ? AND co.periodo_fin = ?
                        AND co.estado = 'Aceptado'
                      ORDER BY f.id_factura DESC LIMIT 1");
                mysqli_stmt_bind_param($st, "iss", $id_servicio, $srv['fecha_inicio'], $srv['fecha_vencimiento']);
                $ejecutar($st);
                $ult = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
                mysqli_stmt_close($st);

                if ($ult) {
                    return [
                        'ok'            => true,
                        'nueva'         => false,
                        'numero'        => $ult['numero'],
                        'fecha_emision' => $ult['fecha_emision'],
                        'monto'         => (float) $ult['total']
                    ];
                }
            } elseif ($facturado > 0) {
                // Se pagó más después de la primera factura: solo se factura la diferencia
                $monto = round($monto_servicio - $facturado, 2);
            }
        }

        if ($monto <= 0) {
            return ['ok' => false, 'mensaje' => 'Este servicio no tiene un pago registrado para facturar'];
        }
        $monto_txt = number_format($monto, 2, '.', '');

        $metodo = in_array($srv['metodo_pago'], ['Efectivo', 'Tarjeta', 'Transferencia'], true)
            ? $srv['metodo_pago'] : 'Efectivo';

        mysqli_begin_transaction($conexion);
        $en_transaccion = true;

        // ---- 1) Cobro del pago inicial (se reutiliza si ya existe) ----
        $fila_cobro = null;
        if (!$cobro_nuevo) {
            $st = $preparar(
                "SELECT id_cobro FROM cobros
                  WHERE id_servicio = ? AND periodo_inicio = ? AND periodo_fin = ?
                    AND monto = ? AND estado = 'Aceptado'
                  ORDER BY id_cobro DESC LIMIT 1");
            mysqli_stmt_bind_param($st, "isss", $id_servicio, $srv['fecha_inicio'], $srv['fecha_vencimiento'], $monto_txt);
            $ejecutar($st);
            $fila_cobro = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
            mysqli_stmt_close($st);

        }

        if ($fila_cobro) {
            $id_cobro = (int) $fila_cobro['id_cobro'];
        } else {
            $st = $preparar(
                "INSERT INTO cobros (id_servicio, id_cliente, id_plan, fecha_cobro, metodo_pago, monto, periodo_inicio, periodo_fin, usuario)
                 VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($st, "iiisssss",
                $id_servicio, $srv['id_cliente'], $srv['id_plan'], $metodo,
                $monto_txt, $srv['fecha_inicio'], $srv['fecha_vencimiento'], $usuario);
            $ejecutar($st);
            $id_cobro = (int) mysqli_insert_id($conexion);
            mysqli_stmt_close($st);
        }

        // ---- 2) ¿Ya existe la factura de ese cobro? ----
        $st = $preparar("SELECT id_factura, numero, estado, fecha_emision FROM facturas WHERE id_cobro = ?");
        mysqli_stmt_bind_param($st, "i", $id_cobro);
        $ejecutar($st);
        $fac = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);

        if ($fac) {
            mysqli_commit($conexion);
            $en_transaccion = false;

            if ($fac['estado'] === 'Anulada') {
                return ['ok' => false, 'mensaje' => 'La factura ' . $fac['numero'] . ' de este servicio está anulada'];
            }
            return [
                'ok'            => true,
                'nueva'         => false,
                'numero'        => $fac['numero'],
                'fecha_emision' => $fac['fecha_emision'],
                'monto'         => $monto
            ];
        }

        // ---- 3) Crear la factura + su detalle ----
        $documento = ($srv['cedula'] !== null && $srv['cedula'] !== '') ? $srv['cedula'] : null;

        $st = $preparar(
            "INSERT INTO facturas (id_cliente, nombre_cliente, documento_cliente, id_cobro, subtotal, impuesto, total, metodo_pago, estado, usuario)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?, 'Emitida', ?)");
        mysqli_stmt_bind_param($st, "ississss",
            $srv['id_cliente'], $srv['nombre_cliente'], $documento, $id_cobro,
            $monto_txt, $monto_txt, $metodo, $usuario);
        $ejecutar($st);
        $id_factura = (int) mysqli_insert_id($conexion);
        mysqli_stmt_close($st);

        // Número de factura legible: F00000001
        $numero = 'F' . str_pad((string) $id_factura, 8, '0', STR_PAD_LEFT);
        $st = $preparar("UPDATE facturas SET numero = ? WHERE id_factura = ?");
        mysqli_stmt_bind_param($st, "si", $numero, $id_factura);
        $ejecutar($st);
        mysqli_stmt_close($st);

        $descripcion = mb_substr($srv['nombre_plan'] . ' (' . $srv['fecha_inicio'] . ' al ' . $srv['fecha_vencimiento'] . ')', 0, 200);
        $st = $preparar(
            "INSERT INTO factura_detalle (id_factura, id_plan, descripcion, cantidad, precio_unitario, subtotal)
             VALUES (?, ?, ?, 1, ?, ?)");
        mysqli_stmt_bind_param($st, "iisss", $id_factura, $srv['id_plan'], $descripcion, $monto_txt, $monto_txt);
        $ejecutar($st);
        mysqli_stmt_close($st);

        $st = $preparar("SELECT fecha_emision FROM facturas WHERE id_factura = ?");
        mysqli_stmt_bind_param($st, "i", $id_factura);
        $ejecutar($st);
        $fila_fecha = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);

        mysqli_commit($conexion);
        $en_transaccion = false;

        return [
            'ok'            => true,
            'nueva'         => true,
            'numero'        => $numero,
            'fecha_emision' => $fila_fecha['fecha_emision'] ?? date('Y-m-d H:i:s'),
            'monto'         => $monto
        ];

    } catch (Throwable $e) {
        if ($en_transaccion) {
            mysqli_rollback($conexion);
        }
        return ['ok' => false, 'mensaje' => 'No se pudo generar la factura. Intenta de nuevo'];
    }
}

$accion = $_POST['accion'] ?? '';

// ============================================
// ACCIÓN: CAMBIAR ESTADO (activar / desactivar)
// ============================================
if ($accion === 'cambiar_estado') {

    $id           = (int) ($_POST['id'] ?? 0);
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    if (!in_array($nuevo_estado, ['Activo', 'Inactivo'], true)) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=estado_invalido");
        exit();
    }

    if (empty($id)) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=id_invalido");
        exit();
    }

    $sql = "UPDATE servicios SET estado = ? WHERE id_servicio = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "si", $nuevo_estado, $id);

    if (mysqli_stmt_execute($stmt)) {
        $mensaje = ($nuevo_estado === 'Inactivo') ? 'desactivado' : 'reactivado';
        header("Location: ../Mantenimientos/Servicios/listar.php?exito=" . $mensaje);
    } else {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=guardar");
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();
}

// ============================================
// ACCIÓN: FACTURAR (imprimir factura de un servicio)
// Responde JSON (lo consume el botón "Imprimir" del listado).
// Si el servicio ya fue facturado al guardarse, devuelve esa misma factura.
// ============================================
if ($accion === 'facturar') {

    header('Content-Type: application/json; charset=utf-8');

    $id_servicio_f = (int) ($_POST['id'] ?? 0);
    if ($id_servicio_f <= 0) {
        echo json_encode(['ok' => false, 'mensaje' => 'Servicio inválido'], JSON_UNESCAPED_UNICODE);
        exit();
    }

    echo json_encode(facturar_servicio($conexion, $id_servicio_f, (string) $_SESSION['usuario']), JSON_UNESCAPED_UNICODE);
    exit();
}

// ============================================
// ACCIÓN: GUARDAR (nuevo servicio) o ACTUALIZAR (editar servicio)
// ============================================
if ($accion === 'guardar' || $accion === 'actualizar') {

    $es_actualizar = ($accion === 'actualizar');
    $id            = $es_actualizar ? (int) ($_POST['id'] ?? 0) : null;

    $id_plan           = (int) ($_POST['id_plan'] ?? 0);
    $id_cliente        = (int) ($_POST['id_cliente'] ?? 0);
    $fecha_inicio      = trim($_POST['fecha_inicio'] ?? '');
    $fecha_vencimiento = trim($_POST['fecha_vencimiento'] ?? '');
    $metodo_pago       = trim($_POST['metodo_pago'] ?? '');
    $cancelo           = $_POST['cancelo'] ?? '';
    $estado            = $_POST['estado'] ?? 'Activo';

    $redir_extra = $es_actualizar ? ('&editar=' . $id) : '';

    // Validación básica: nada vacío
    if (empty($id_plan) || empty($id_cliente) || $fecha_inicio === '' || $fecha_vencimiento === '' || empty($metodo_pago) || $cancelo === '') {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=campos_vacios" . $redir_extra);
        exit();
    }

    if ($es_actualizar && empty($id)) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=id_invalido");
        exit();
    }

    // Plan y cliente deben existir
    if ($id_plan <= 0) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=plan_invalido" . $redir_extra);
        exit();
    }

    if ($id_cliente <= 0) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=cliente_invalido" . $redir_extra);
        exit();
    }

    // ============================================
    // Verificar que el cliente exista y, si está Inactivo,
    // solo permitirlo cuando ya era el cliente asignado a este
    // mismo servicio antes de la edición (para no romper historial).
    // ============================================
    $sql_cliente = "SELECT estado FROM clientes WHERE id_cliente = ?";
    $stmt_cliente = mysqli_prepare($conexion, $sql_cliente);
    mysqli_stmt_bind_param($stmt_cliente, "i", $id_cliente);
    mysqli_stmt_execute($stmt_cliente);
    $res_cliente = mysqli_stmt_get_result($stmt_cliente);
    $fila_cliente = mysqli_fetch_assoc($res_cliente);
    mysqli_stmt_close($stmt_cliente);

    if (!$fila_cliente) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=cliente_invalido" . $redir_extra);
        exit();
    }

    // El ENUM de clientes.estado está en minúscula en la BD: se compara sin distinguir mayúsculas
    if (strtolower(trim((string) $fila_cliente['estado'])) !== 'activo') {

        $cliente_ya_asignado = false;

        if ($es_actualizar) {
            $sql_original = "SELECT id_cliente FROM servicios WHERE id_servicio = ?";
            $stmt_original = mysqli_prepare($conexion, $sql_original);
            mysqli_stmt_bind_param($stmt_original, "i", $id);
            mysqli_stmt_execute($stmt_original);
            $res_original = mysqli_stmt_get_result($stmt_original);
            $fila_original = mysqli_fetch_assoc($res_original);
            mysqli_stmt_close($stmt_original);

            if ($fila_original && (int) $fila_original['id_cliente'] === $id_cliente) {
                $cliente_ya_asignado = true;
            }
        }

        if (!$cliente_ya_asignado) {
            header("Location: ../Mantenimientos/Servicios/listar.php?error=cliente_inactivo" . $redir_extra);
            exit();
        }
    }

    // ============================================
    // Un cliente no puede tener 2 servicios Activos al mismo tiempo.
    // Esta validación SOLO aplica al crear un servicio nuevo: al editar
    // (actualizar) uno ya existente, el propio servicio no cuenta contra
    // sí mismo, así que no hace falta excluirlo con un "AND id != ?".
    // ============================================
    if (!$es_actualizar) {

        $sql_dup_servicio = "SELECT id_servicio FROM servicios WHERE id_cliente = ? AND estado = 'Activo'";
        $stmt_dup_servicio = mysqli_prepare($conexion, $sql_dup_servicio);
        mysqli_stmt_bind_param($stmt_dup_servicio, "i", $id_cliente);
        mysqli_stmt_execute($stmt_dup_servicio);
        $res_dup_servicio = mysqli_stmt_get_result($stmt_dup_servicio);

        if (mysqli_num_rows($res_dup_servicio) > 0) {
            mysqli_stmt_close($stmt_dup_servicio);
            header("Location: ../Mantenimientos/Servicios/listar.php?error=servicio_duplicado" . $redir_extra);
            exit();
        }
        mysqli_stmt_close($stmt_dup_servicio);
    }

    // Fechas: formato válido y vencimiento no puede ser anterior al inicio
    $fecha_inicio_obj = DateTime::createFromFormat('Y-m-d', $fecha_inicio);
    $fecha_venc_obj   = DateTime::createFromFormat('Y-m-d', $fecha_vencimiento);

    if (!$fecha_inicio_obj || !$fecha_venc_obj || $fecha_venc_obj < $fecha_inicio_obj) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=fecha_invalida" . $redir_extra);
        exit();
    }

    // Método de pago: solo los permitidos
    if (!in_array($metodo_pago, ['Efectivo', 'Tarjeta', 'Transferencia'], true)) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=metodo_invalido" . $redir_extra);
        exit();
    }

    // Monto pagado hoy: debe ser numérico y >= 0 (puede ser 0 si el cliente no pagó nada todavía)
    if (!is_numeric($cancelo) || (float) $cancelo < 0) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=cancelo_invalido" . $redir_extra);
        exit();
    }
    $cancelo = (float) $cancelo;

    // Estado: solo los permitidos desde el formulario
    if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=estado_invalido" . $redir_extra);
        exit();
    }

    // ============================================
    // El monto pagado NO puede ser mayor que el precio del plan elegido.
    // Se valida en el servidor (aunque el formulario también lo limita)
    // para que nadie pueda saltarse la regla manipulando el HTML.
    // ============================================
    $stmt_precio_val = mysqli_prepare($conexion, "SELECT precio FROM planes WHERE id_plan = ?");
    mysqli_stmt_bind_param($stmt_precio_val, "i", $id_plan);
    mysqli_stmt_execute($stmt_precio_val);
    $fila_precio_val = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_precio_val));
    mysqli_stmt_close($stmt_precio_val);

    if (!$fila_precio_val) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=plan_invalido" . $redir_extra);
        exit();
    }

    $precio_plan_val = round((float) $fila_precio_val['precio'], 2);

    // Tope del monto pagado = lo que cuesta el periodo. Si se edita un servicio que
    // conserva su plan y ya tiene cuenta por cobrar, el tope es el total de esa cuenta
    // (así se respeta, por ejemplo, un cobro de varios meses ya registrado).
    $tope_pagado = $precio_plan_val;
    $ya_pagado_periodo = 0.0;

    // ¿Es una RENOVACIÓN? (el servicio venció o el periodo nuevo empieza donde terminaba el anterior)
    // En una renovación se paga un periodo NUEVO: el tope es el precio del plan completo.
    $es_renovacion = false;
    if ($es_actualizar) {
        $stmt_ren = mysqli_prepare($conexion,
            "SELECT fecha_inicio, fecha_vencimiento FROM servicios WHERE id_servicio = ?");
        mysqli_stmt_bind_param($stmt_ren, "i", $id);
        mysqli_stmt_execute($stmt_ren);
        $fila_ren = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ren));
        mysqli_stmt_close($stmt_ren);

        if ($fila_ren) {
            $cambio_periodo = ($fila_ren['fecha_inicio'] !== $fecha_inicio || $fila_ren['fecha_vencimiento'] !== $fecha_vencimiento);
            $ya_vencido     = ($fila_ren['fecha_vencimiento'] < date('Y-m-d'));
            $es_renovacion  = $cambio_periodo && (
                $fecha_inicio >= $fila_ren['fecha_vencimiento'] ||
                ($ya_vencido && $fecha_vencimiento > $fila_ren['fecha_vencimiento'])
            );
        }
    }

    if ($es_actualizar && !$es_renovacion) {
        $stmt_tope = mysqli_prepare($conexion,
            "SELECT s.id_plan AS plan_ant, cxc.monto_total, cxc.monto_pagado
               FROM servicios s
               LEFT JOIN cuentas_por_cobrar cxc
                      ON cxc.id_cuenta_por_cobrar = (SELECT MAX(c2.id_cuenta_por_cobrar)
                                                       FROM cuentas_por_cobrar c2
                                                      WHERE c2.id_servicio = s.id_servicio)
              WHERE s.id_servicio = ?");
        if ($stmt_tope) {
            mysqli_stmt_bind_param($stmt_tope, "i", $id);
            mysqli_stmt_execute($stmt_tope);
            $fila_tope = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_tope));
            mysqli_stmt_close($stmt_tope);
            if ($fila_tope && (int) $fila_tope['plan_ant'] === $id_plan && $fila_tope['monto_total'] !== null) {
                $tope_pagado = max($tope_pagado, round((float) $fila_tope['monto_total'], 2));
            }
            // Lo ya pagado del periodo actual (viene de la cuenta por cobrar)
            if ($fila_tope && $fila_tope['monto_pagado'] !== null) {
                $ya_pagado_periodo = round((float) $fila_tope['monto_pagado'], 2);
            }
        }
    }

    // En el formulario, "Monto pagado hoy" es un ABONO NUEVO (no el acumulado).
    // Al editar el mismo periodo, lo máximo que se puede abonar es lo que falta por pagar.
    // En una renovación o servicio nuevo, el tope es el precio completo del plan.
    $abono_maximo = $tope_pagado;
    if ($es_actualizar && !$es_renovacion) {
        $abono_maximo = max(0, round($tope_pagado - $ya_pagado_periodo, 2));
    }

    if ($precio_plan_val > 0 && round($cancelo, 2) > $abono_maximo + 0.001) {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=cancelo_excede" . $redir_extra);
        exit();
    }

    // Al editar el mismo periodo, servicios.cancelo guarda el TOTAL pagado (lo ya pagado + el abono de hoy)
    if ($es_actualizar && !$es_renovacion) {
        $cancelo = round($ya_pagado_periodo + $cancelo, 2);
    }

    // Valores del servicio ANTES de editarlo (para saber si cambió plan, fechas o pago)
    $srv_antes = null;
    if ($es_actualizar) {
        $stmt_antes = mysqli_prepare($conexion,
            "SELECT id_plan, fecha_inicio, fecha_vencimiento, cancelo FROM servicios WHERE id_servicio = ?");
        mysqli_stmt_bind_param($stmt_antes, "i", $id);
        mysqli_stmt_execute($stmt_antes);
        $srv_antes = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_antes));
        mysqli_stmt_close($stmt_antes);
    }

    if ($es_actualizar) {

        $sql = "UPDATE servicios 
                SET id_plan = ?, id_cliente = ?, fecha_inicio = ?, fecha_vencimiento = ?, metodo_pago = ?, cancelo = ?, estado = ? 
                WHERE id_servicio = ?";
        $stmt = mysqli_prepare($conexion, $sql);

        if (!$stmt) {
            header("Location: ../Mantenimientos/Servicios/listar.php?error=preparar");
            exit();
        }

        mysqli_stmt_bind_param($stmt, "iisssdsi", $id_plan, $id_cliente, $fecha_inicio, $fecha_vencimiento, $metodo_pago, $cancelo, $estado, $id);

    } else {

        $sql = "INSERT INTO servicios (id_plan, id_cliente, fecha_inicio, fecha_vencimiento, metodo_pago, cancelo, estado) 
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conexion, $sql);

        if (!$stmt) {
            header("Location: ../Mantenimientos/Servicios/listar.php?error=preparar");
            exit();
        }

        mysqli_stmt_bind_param($stmt, "iisssds", $id_plan, $id_cliente, $fecha_inicio, $fecha_vencimiento, $metodo_pago, $cancelo, $estado);
    }

    $ok_servicio = false;
    try {
        $ok_servicio = mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $e) {
        $ok_servicio = false;
    }

    if ($ok_servicio) {
        $id_nuevo_servicio = (int) mysqli_insert_id($conexion);
        $exito = $es_actualizar ? 'actualizado' : 'guardado';

        // ============================================
        // Obtener precio del plan (necesario en ambos casos)
        // ============================================
        $sql_precio = "SELECT precio FROM planes WHERE id_plan = ?";
        $stmt_precio = mysqli_prepare($conexion, $sql_precio);
        mysqli_stmt_bind_param($stmt_precio, "i", $id_plan);
        mysqli_stmt_execute($stmt_precio);
        $res_precio  = mysqli_stmt_get_result($stmt_precio);
        $fila_precio = mysqli_fetch_assoc($res_precio);
        mysqli_stmt_close($stmt_precio);

        $precio_plan     = $fila_precio ? (float) $fila_precio['precio'] : max((float)$cancelo, 0);
        $monto_total_cxc = $precio_plan > 0 ? $precio_plan : (float)$cancelo;
        $cajero_cxc      = $_SESSION['usuario'];

        // ============================================
        // CASO A — NUEVO SERVICIO
        // Crear CXC automáticamente con el monto que el
        // cliente ya pagó en el campo "cancelo".
        // ============================================
        if (!$es_actualizar && $id_nuevo_servicio > 0) {

            $monto_pagado_cxc = (float) $cancelo;
            $saldo_cxc        = round($monto_total_cxc - $monto_pagado_cxc, 2);
            if ($saldo_cxc < 0) $saldo_cxc = 0;
            $estado_cxc = ($saldo_cxc <= 0) ? 'Pagada' : 'Pendiente';

            $sql_cxc  = "INSERT INTO cuentas_por_cobrar
                             (id_servicio, id_plan, id_cliente, monto_total, monto_pagado,
                              saldo_pendiente, periodo_inicio, periodo_fin, estado, usuario)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_cxc = mysqli_prepare($conexion, $sql_cxc);
            if ($stmt_cxc) {
                mysqli_stmt_bind_param($stmt_cxc, "iiidddssss",
                    $id_nuevo_servicio,
                    $id_plan,
                    $id_cliente,
                    $monto_total_cxc,
                    $monto_pagado_cxc,
                    $saldo_cxc,
                    $fecha_inicio,
                    $fecha_vencimiento,
                    $estado_cxc,
                    $cajero_cxc
                );
                $ok_cxc_nueva = mysqli_stmt_execute($stmt_cxc);
                $id_cxc_nueva = $ok_cxc_nueva ? (int) mysqli_insert_id($conexion) : 0;
                mysqli_stmt_close($stmt_cxc);

                // Historial de abonos de la CXC (igual que en Cobros / Cuentas por cobrar)
                if ($id_cxc_nueva > 0 && $monto_pagado_cxc > 0) {
                    $fecha_hoy_pago = date('Y-m-d');
                    $stmt_hist = mysqli_prepare($conexion,
                        "INSERT INTO cxc_pagos (id_cuenta, monto_pago, metodo_pago, fecha_pago, usuario)
                         VALUES (?, ?, ?, ?, ?)");
                    if ($stmt_hist) {
                        mysqli_stmt_bind_param($stmt_hist, "idsss", $id_cxc_nueva, $monto_pagado_cxc, $metodo_pago, $fecha_hoy_pago, $cajero_cxc);
                        mysqli_stmt_execute($stmt_hist);
                        mysqli_stmt_close($stmt_hist);
                    }
                }
            }

            // Factura automática: si el cliente pagó algo hoy, se crea el cobro y la factura.
            // Si fallara, el servicio igual queda guardado y la factura se genera al imprimir.
            if ($cancelo > 0) {
                facturar_servicio($conexion, $id_nuevo_servicio, (string) $_SESSION['usuario']);
            }
        }

        // ============================================
        // CASO B — ACTUALIZAR SERVICIO EXISTENTE
        //
        // Debe coincidir con el proceso de Cobros: el monto pagado de la CXC
        // nunca supera su monto_total y el saldo = monto_total - monto_pagado.
        // Los abonos hechos desde Cobros (registrar_pago) viven en la CXC y NO
        // en servicios.cancelo, por eso aquí NUNCA se pisa monto_pagado con
        // "cancelo": solo se suma lo que el cajero aumentó en este formulario.
        //
        //  · CXC abierta (Pendiente/Vencida): se actualiza con el plan y
        //    fechas nuevos, recalculando saldo.
        //  · CXC Pagada y SIN cambio de fechas: si cambió de plan (o subió el
        //    monto pagado) se reabre/ajusta la MISMA CXC; si no cambió nada,
        //    no se toca.
        //  · CXC Pagada y renovación (el periodo nuevo empieza donde terminaba el
        //    anterior o después) o sin CXC: se crea una CXC nueva con el precio
        //    completo del plan.
        //  · CXC Pagada y fechas corregidas hacia atrás / solapadas: solo se
        //    alinean las fechas de la CXC, sin deuda nueva.
        // ============================================
        if ($es_actualizar && $id > 0) {

            $cancelo_antes  = $srv_antes ? (float) $srv_antes['cancelo'] : 0.0;
            $delta_cancelo  = round($cancelo - $cancelo_antes, 2);
            $plan_cambio    = $srv_antes && ((int) $srv_antes['id_plan'] !== $id_plan);
            $periodo_cambio = $srv_antes && (
                $srv_antes['fecha_inicio'] !== $fecha_inicio ||
                $srv_antes['fecha_vencimiento'] !== $fecha_vencimiento
            );

            // Renovación = el periodo nuevo EMPIEZA donde terminaba el anterior (o después).
            // Si las fechas solo se mueven hacia atrás o se solapan, es una corrección del
            // periodo actual y NO debe generar una deuda nueva.
            // ($es_renovacion ya se calculó arriba, al validar el tope del pago)

            // Buscar CXC más reciente de este servicio
            $stmt_buscar = mysqli_prepare($conexion,
                "SELECT id_cuenta_por_cobrar AS id, estado, monto_pagado, saldo_pendiente, fecha_limite
                   FROM cuentas_por_cobrar
                  WHERE id_servicio = ?
                  ORDER BY id_cuenta_por_cobrar DESC
                  LIMIT 1"
            );

            $cxc_row = null;
            if ($stmt_buscar) {
                mysqli_stmt_bind_param($stmt_buscar, "i", $id);
                mysqli_stmt_execute($stmt_buscar);
                $res_buscar = mysqli_stmt_get_result($stmt_buscar);
                $cxc_row    = $res_buscar ? mysqli_fetch_assoc($res_buscar) : null;
                mysqli_stmt_close($stmt_buscar);
            }

            $estado_cxc_real   = (!empty($cxc_row['estado'])) ? $cxc_row['estado'] : 'Pendiente';
            $tiene_cxc_abierta = $cxc_row && in_array($estado_cxc_real, ['Pendiente', 'Parcial', 'Vencida'], true);
            // "cancelo" en el formulario = total pagado del periodo (se precarga con lo que
            // dice la CXC). Lo nuevo es solo lo que supera lo ya pagado en la CXC.
            $cxc_pagado_actual = $cxc_row ? (float) $cxc_row['monto_pagado'] : 0.0;
            $sube_pago         = $cancelo > $cxc_pagado_actual + 0.001;
            $es_renovacion     = $es_renovacion && $periodo_cambio;
            $cxc_pagada_mismo_periodo = $cxc_row && !$tiene_cxc_abierta && !$es_renovacion
                                        && ($plan_cambio || $sube_pago);

            // Renovación: siempre es un periodo nuevo, aunque la CXC anterior siga abierta/vencida
            if ($tiene_cxc_abierta && $es_renovacion) {
                $tiene_cxc_abierta = false;
            }

            if ($tiene_cxc_abierta || $cxc_pagada_mismo_periodo) {

                // ── Ajustar la CXC existente (plan / fechas / monto) ──
                $id_cxc_act  = (int)   $cxc_row['id'];
                $ya_pagado   = (float) $cxc_row['monto_pagado'];

                // Si el cajero subió el monto pagado, la CXC pasa a ese total
                $nuevo_pagado = max($ya_pagado, $cancelo);
                // Nunca puede haberse pagado más que el precio del plan
                if ($nuevo_pagado > $monto_total_cxc) $nuevo_pagado = $monto_total_cxc;
                $nuevo_pagado = round($nuevo_pagado, 2);

                $nuevo_saldo = round($monto_total_cxc - $nuevo_pagado, 2);
                if ($nuevo_saldo < 0) $nuevo_saldo = 0;

                if ($nuevo_saldo <= 0) {
                    $nuevo_estado_cxc = 'Pagada';
                } elseif ($estado_cxc_real === 'Vencida'
                          || (!empty($cxc_row['fecha_limite']) && $cxc_row['fecha_limite'] < date('Y-m-d'))) {
                    $nuevo_estado_cxc = 'Vencida';
                } else {
                    $nuevo_estado_cxc = 'Pendiente';
                }

                $stmt_upd = mysqli_prepare($conexion,
                    "UPDATE cuentas_por_cobrar
                        SET id_plan         = ?,
                            id_cliente      = ?,
                            monto_total     = ?,
                            monto_pagado    = ?,
                            saldo_pendiente = ?,
                            periodo_inicio  = ?,
                            periodo_fin     = ?,
                            estado          = ?
                      WHERE id_cuenta_por_cobrar = ?"
                );
                if ($stmt_upd) {
                    mysqli_stmt_bind_param($stmt_upd, "iidddsssi",
                        $id_plan,
                        $id_cliente,
                        $monto_total_cxc,
                        $nuevo_pagado,
                        $nuevo_saldo,
                        $fecha_inicio,
                        $fecha_vencimiento,
                        $nuevo_estado_cxc,
                        $id_cxc_act
                    );
                    mysqli_stmt_execute($stmt_upd);
                    mysqli_stmt_close($stmt_upd);
                }

                // ── Pago adicional escrito al editar: se registra igual que un abono en Cobros ──
                // (historial de abonos + cobro + factura) para que salga en "Cobrado este mes"
                $aplicado = round($nuevo_pagado - $ya_pagado, 2);
                if ($aplicado > 0) {
                    $fecha_hoy_pago = date('Y-m-d');
                    $stmt_hist = mysqli_prepare($conexion,
                        "INSERT INTO cxc_pagos (id_cuenta, monto_pago, metodo_pago, fecha_pago, usuario)
                         VALUES (?, ?, ?, ?, ?)");
                    if ($stmt_hist) {
                        mysqli_stmt_bind_param($stmt_hist, "idsss", $id_cxc_act, $aplicado, $metodo_pago, $fecha_hoy_pago, $cajero_cxc);
                        mysqli_stmt_execute($stmt_hist);
                        mysqli_stmt_close($stmt_hist);
                    }
                    facturar_servicio($conexion, $id, (string) $_SESSION['usuario'], $aplicado, true);
                }

            } elseif ($cxc_row && !$tiene_cxc_abierta && $periodo_cambio && !$es_renovacion) {

                // ── Corrección de fechas con la cuenta ya pagada: solo se alinean las
                //    fechas de la CXC. No cambia montos ni crea deuda nueva. ──
                $stmt_fechas = mysqli_prepare($conexion,
                    "UPDATE cuentas_por_cobrar SET periodo_inicio = ?, periodo_fin = ? WHERE id_cuenta_por_cobrar = ?");
                if ($stmt_fechas) {
                    $id_cxc_fechas = (int) $cxc_row['id'];
                    mysqli_stmt_bind_param($stmt_fechas, "ssi", $fecha_inicio, $fecha_vencimiento, $id_cxc_fechas);
                    mysqli_stmt_execute($stmt_fechas);
                    mysqli_stmt_close($stmt_fechas);
                }

            } elseif (!$cxc_row || $es_renovacion) {

                // ── Ciclo nuevo: crear CXC para el nuevo periodo ──
                // Antes de insertar, cerrar cualquier CXC anterior abierta
                // para este servicio (evita duplicados en la tabla de cobros).
                mysqli_query($conexion,
                    "UPDATE cuentas_por_cobrar
                        SET estado = 'Vencida'
                      WHERE id_servicio = {$id}
                        AND COALESCE(NULLIF(estado,''), 'Pendiente') IN ('Pendiente', 'Parcial', 'Vencida')"
                );

                // El pago escrito en el formulario se aplica al periodo NUEVO
                $pagado_ren = round(min($cancelo, $monto_total_cxc), 2);
                $saldo_nuevo = round($monto_total_cxc - $pagado_ren, 2);
                if ($saldo_nuevo < 0) $saldo_nuevo = 0;
                $estado_ren = ($saldo_nuevo <= 0) ? 'Pagada' : 'Pendiente';

                $stmt_ins_new = mysqli_prepare($conexion,
                    "INSERT INTO cuentas_por_cobrar
                         (id_servicio, id_plan, id_cliente, monto_total, monto_pagado,
                          saldo_pendiente, periodo_inicio, periodo_fin, estado, usuario)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if ($stmt_ins_new) {
                    mysqli_stmt_bind_param($stmt_ins_new, "iiidddssss",
                        $id,
                        $id_plan,
                        $id_cliente,
                        $monto_total_cxc,
                        $pagado_ren,
                        $saldo_nuevo,
                        $fecha_inicio,
                        $fecha_vencimiento,
                        $estado_ren,
                        $cajero_cxc
                    );
                    mysqli_stmt_execute($stmt_ins_new);
                    $id_cxc_ren = (int) mysqli_insert_id($conexion);
                    mysqli_stmt_close($stmt_ins_new);

                    if ($id_cxc_ren > 0 && $pagado_ren > 0) {
                        $fecha_hoy_pago = date('Y-m-d');
                        $stmt_hist = mysqli_prepare($conexion,
                            "INSERT INTO cxc_pagos (id_cuenta, monto_pago, metodo_pago, fecha_pago, usuario)
                             VALUES (?, ?, ?, ?, ?)");
                        if ($stmt_hist) {
                            mysqli_stmt_bind_param($stmt_hist, "idsss", $id_cxc_ren, $pagado_ren, $metodo_pago, $fecha_hoy_pago, $cajero_cxc);
                            mysqli_stmt_execute($stmt_hist);
                            mysqli_stmt_close($stmt_hist);
                        }
                        // Factura del pago de la renovación
                        facturar_servicio($conexion, $id, (string) $_SESSION['usuario'], $pagado_ren, true);
                    }
                }
            }
            // CXC Pagada, mismas fechas y sin cambio de plan ni de monto: no se toca nada.
        }

        header("Location: ../Mantenimientos/Servicios/listar.php?exito=" . $exito);
    } else {
        header("Location: ../Mantenimientos/Servicios/listar.php?error=guardar" . $redir_extra);
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();
}

// ============================================
// Si llega una acción que no reconocemos
// ============================================
header("Location: ../Mantenimientos/Servicios/listar.php?error=accion_invalida");
exit();