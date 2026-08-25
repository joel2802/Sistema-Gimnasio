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

    $sql = "UPDATE servicios SET estado = ? WHERE id = ?";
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
    $sql_cliente = "SELECT estado FROM clientes WHERE id = ?";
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

    if ($fila_cliente['estado'] === 'Inactivo') {

        $cliente_ya_asignado = false;

        if ($es_actualizar) {
            $sql_original = "SELECT id_cliente FROM servicios WHERE id = ?";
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

        $sql_dup_servicio = "SELECT id FROM servicios WHERE id_cliente = ? AND estado = 'Activo'";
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

    if ($es_actualizar) {

        $sql = "UPDATE servicios 
                SET id_plan = ?, id_cliente = ?, fecha_inicio = ?, fecha_vencimiento = ?, metodo_pago = ?, cancelo = ?, estado = ? 
                WHERE id = ?";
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

    if (mysqli_stmt_execute($stmt)) {
        $id_nuevo_servicio = (int) mysqli_insert_id($conexion);
        $exito = $es_actualizar ? 'actualizado' : 'guardado';

        // ============================================
        // Obtener precio del plan (necesario en ambos casos)
        // ============================================
        $sql_precio = "SELECT precio FROM planes WHERE id = ?";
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
                mysqli_stmt_execute($stmt_cxc);
                mysqli_stmt_close($stmt_cxc);
            }
        }

        // ============================================
        // CASO B — ACTUALIZAR SERVICIO EXISTENTE
        //
        // Al editar fechas desde Mantenimiento de Servicios
        // (ej: renovación de 31 días), la CXC debe reflejar
        // el nuevo periodo y el saldo pendiente.
        //
        // Lógica:
        //  · Buscar la CXC más reciente del servicio.
        //  · Si está Pendiente o Parcial:
        //      → Actualizar fechas + monto_total.
        //      → Recalcular saldo (monto_total - lo ya pagado).
        //      → Si el saldo queda en 0 → marcarla Pagada.
        //  · Si está Pagada o no existe:
        //      → El ciclo anterior ya cerró. Crear CXC nueva
        //        con saldo_pendiente = precio del plan completo
        //        (estado Pendiente) para que aparezca en Cobros.
        // ============================================
        if ($es_actualizar && $id > 0) {

            // Buscar CXC más reciente de este servicio
            $stmt_buscar = mysqli_prepare($conexion,
                "SELECT id, estado, monto_pagado, saldo_pendiente
                   FROM cuentas_por_cobrar
                  WHERE id_servicio = ?
                  ORDER BY id DESC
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

            $estado_cxc_real    = (!empty($cxc_row['estado'])) ? $cxc_row['estado'] : 'Pendiente';
            $tiene_cxc_abierta  = $cxc_row && in_array($estado_cxc_real, ['Pendiente', 'Parcial', 'Vencida'], true);

            if ($tiene_cxc_abierta) {

                // ── Actualizar CXC existente con las nuevas fechas y monto ──
                $id_cxc_act   = (int)   $cxc_row['id'];
                $ya_pagado    = (float) $cxc_row['monto_pagado'];
                $nuevo_saldo  = round($monto_total_cxc - $ya_pagado, 2);
                if ($nuevo_saldo < 0) $nuevo_saldo = 0;
                $nuevo_estado_cxc = ($nuevo_saldo <= 0) ? 'Pagada' : $cxc_row['estado'];

                $stmt_upd = mysqli_prepare($conexion,
                    "UPDATE cuentas_por_cobrar
                        SET id_plan         = ?,
                            id_cliente      = ?,
                            monto_total     = ?,
                            saldo_pendiente = ?,
                            periodo_inicio  = ?,
                            periodo_fin     = ?,
                            estado          = ?
                      WHERE id = ?"
                );
                if ($stmt_upd) {
                    mysqli_stmt_bind_param($stmt_upd, "iiddsssi",
                        $id_plan,
                        $id_cliente,
                        $monto_total_cxc,
                        $nuevo_saldo,
                        $fecha_inicio,
                        $fecha_vencimiento,
                        $nuevo_estado_cxc,
                        $id_cxc_act
                    );
                    mysqli_stmt_execute($stmt_upd);
                    mysqli_stmt_close($stmt_upd);
                }

            } else {

                // ── Ciclo nuevo: crear CXC para el nuevo periodo ──
                // Antes de insertar, cerrar cualquier CXC anterior abierta
                // para este servicio (evita duplicados en la tabla de cobros).
                mysqli_query($conexion,
                    "UPDATE cuentas_por_cobrar
                        SET estado = 'Vencida'
                      WHERE id_servicio = {$id}
                        AND COALESCE(NULLIF(estado,''), 'Pendiente') IN ('Pendiente', 'Parcial', 'Vencida')"
                );

                $saldo_nuevo  = $monto_total_cxc;
                $stmt_ins_new = mysqli_prepare($conexion,
                    "INSERT INTO cuentas_por_cobrar
                         (id_servicio, id_plan, id_cliente, monto_total, monto_pagado,
                          saldo_pendiente, periodo_inicio, periodo_fin, estado, usuario)
                     VALUES (?, ?, ?, ?, 0, ?, ?, ?, 'Pendiente', ?)"
                );
                if ($stmt_ins_new) {
                    mysqli_stmt_bind_param($stmt_ins_new, "iiiddsss",
                        $id,
                        $id_plan,
                        $id_cliente,
                        $monto_total_cxc,
                        $saldo_nuevo,
                        $fecha_inicio,
                        $fecha_vencimiento,
                        $cajero_cxc
                    );
                    mysqli_stmt_execute($stmt_ins_new);
                    mysqli_stmt_close($stmt_ins_new);
                }
            }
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