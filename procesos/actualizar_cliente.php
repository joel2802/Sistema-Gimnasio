<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id         = (int) $_POST['id'];
    $cedula     = trim($_POST['cedula']);
    $nombre     = trim($_POST['nombre']);
    $apellido   = trim($_POST['apellido']);
    $sexo       = $_POST['sexo'];
    $celular    = trim($_POST['celular']);
    $correo     = trim($_POST['correo']);
    $nacimiento = $_POST['nacimiento'];
    $estado     = $_POST['estado'];

    if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
        $estado = 'Activo';
    }

    // Validación básica en el servidor
    if (empty($id) || empty($cedula) || empty($nombre) || empty($apellido) || empty($sexo) || empty($celular) || empty($nacimiento)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=campos_vacios");
        exit();
    }

    // Cédula y celular: solo números y guiones (sin letras ni otros símbolos)
    if (!preg_match('/^[0-9-]+$/', $cedula)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=cedula_invalida&editar=$id");
        exit();
    }

    if (!preg_match('/^[0-9-]+$/', $celular)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=celular_invalido&editar=$id");
        exit();
    }

    // Nombre y apellido: solo letras y espacios (sin números)
    $regex_letras = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]+$/u';

    if (!preg_match($regex_letras, $nombre)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=nombre_invalido&editar=$id");
        exit();
    }

    if (!preg_match($regex_letras, $apellido)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=apellido_invalido&editar=$id");
        exit();
    }

    // Correo: opcional, pero si lo llenan debe tener formato válido
    if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=correo_invalido&editar=$id");
        exit();
    }

    // Teléfonos adicionales: opcionales (número + tipo). Solo números y guiones, sin repetir el celular principal
    $tipos_telefono_validos = ['Celular', 'Casa', 'Trabajo', 'Otro'];
    $telefonos = []; // lista de ['numero' => ..., 'tipo' => ...]
    $telefonos_vistos = [];
    $nums_post  = (array) ($_POST['telefonos'] ?? []);
    $tipos_post = (array) ($_POST['tipos_telefono'] ?? []);
    foreach ($nums_post as $i => $tel) {
        $tel = trim((string) $tel);
        if ($tel === '') continue;
        if (!preg_match('/^[0-9-]{7,15}$/', $tel)) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=telefono_invalido&editar=$id");
            exit();
        }
        $tipo_tel = (string) ($tipos_post[$i] ?? 'Celular');
        if (!in_array($tipo_tel, $tipos_telefono_validos, true)) {
            $tipo_tel = 'Celular';
        }
        if ($tel !== $celular && !isset($telefonos_vistos['n' . $tel])) {
            $telefonos_vistos['n' . $tel] = true;
            $telefonos[] = ['numero' => $tel, 'tipo' => $tipo_tel];
        }
    }

    // Teléfonos duplicados: un número no puede estar en dos clientes distintos
    // (se compara sin guiones; el primero de la lista es el celular principal)
    $numeros_a_revisar = [$celular];
    foreach ($telefonos as $t) {
        $numeros_a_revisar[] = $t['numero'];
    }

    foreach ($numeros_a_revisar as $pos => $numero) {
        $numero_limpio = str_replace('-', '', $numero);

        $sql_dup = "SELECT c.id_cliente FROM clientes c
                    WHERE REPLACE(c.celular, '-', '') = ? AND c.id_cliente <> ?
                    UNION
                    SELECT c.id_cliente FROM telefono t
                    JOIN clientes c ON c.id_persona = t.id_persona
                    WHERE REPLACE(t.numero, '-', '') = ? AND c.id_cliente <> ?";
        $stmt_dup = mysqli_prepare($conexion, $sql_dup);
        mysqli_stmt_bind_param($stmt_dup, "sisi", $numero_limpio, $id, $numero_limpio, $id);
        mysqli_stmt_execute($stmt_dup);
        $ya_existe = mysqli_stmt_get_result($stmt_dup)->num_rows > 0;
        mysqli_stmt_close($stmt_dup);

        if ($ya_existe) {
            $codigo_error = ($pos === 0) ? 'celular_duplicado' : 'telefono_duplicado';
            header("Location: ../Mantenimientos/Clientes/listar.php?error=$codigo_error&editar=$id");
            exit();
        }
    }

    // ============================================
    // Foto: si suben una nueva, la reemplazamos.
    // Si no, conservamos la que ya tenía (foto_actual).
    // ============================================
    $nombre_foto = trim($_POST['foto_actual'] ?? '');
    $nombre_foto = $nombre_foto !== '' ? $nombre_foto : null;
    $foto_anterior_a_borrar = null;

    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

        $tipos_permitidos = ['image/jpeg', 'image/png', 'image/webp'];
        $tipo_real = mime_content_type($_FILES['foto']['tmp_name']);

        if (!in_array($tipo_real, $tipos_permitidos, true)) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=tipo_foto&editar=$id");
            exit();
        }

        if ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=tamano_foto&editar=$id");
            exit();
        }

        $extension       = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
        $nombre_foto_nueva = uniqid('cliente_') . '.' . strtolower($extension);
        $ruta_destino    = '../recursos/imagenes/clientes/' . $nombre_foto_nueva;

        if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=subir_foto&editar=$id");
            exit();
        }

        // La foto anterior se borra DESPUÉS de guardar con éxito (más abajo)
        $foto_anterior_a_borrar = $nombre_foto;

        $nombre_foto = $nombre_foto_nueva;
    }

    // ============================================
    // Un cliente son DOS registros: persona (datos personales) y clientes
    // (celular, foto, estado). Se actualizan en una transacción.
    // ============================================
    $correo_bd = ($correo !== '') ? $correo : null;
    $guardado  = false;

    // Buscar la persona vinculada a este cliente
    $stmt_buscar = mysqli_prepare($conexion, "SELECT id_persona FROM clientes WHERE id_cliente = ?");
    mysqli_stmt_bind_param($stmt_buscar, "i", $id);
    mysqli_stmt_execute($stmt_buscar);
    $fila_persona = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_buscar));
    mysqli_stmt_close($stmt_buscar);

    if ($fila_persona) {
        $id_persona = (int) $fila_persona['id_persona'];

        mysqli_begin_transaction($conexion);

        $sql_persona = "UPDATE persona
                        SET cedula = ?, nombre = ?, apellido_p = ?, sexo = ?, email = ?, fecha_nacimiento = ?, estado = ?
                        WHERE id_persona = ?";
        $stmt_persona = mysqli_prepare($conexion, $sql_persona);

        if ($stmt_persona) {
            mysqli_stmt_bind_param($stmt_persona, "sssssssi", $cedula, $nombre, $apellido, $sexo, $correo_bd, $nacimiento, $estado, $id_persona);

            if (mysqli_stmt_execute($stmt_persona)) {
                $sql_cliente = "UPDATE clientes SET celular = ?, estado = ?, foto = ? WHERE id_cliente = ?";
                $stmt_cliente = mysqli_prepare($conexion, $sql_cliente);

                if ($stmt_cliente) {
                    mysqli_stmt_bind_param($stmt_cliente, "sssi", $celular, $estado, $nombre_foto, $id);
                    $guardado = mysqli_stmt_execute($stmt_cliente);
                    mysqli_stmt_close($stmt_cliente);

                    // Teléfonos adicionales: se borra lo quitado, se actualiza el tipo si cambió y se inserta lo nuevo.
                    // Los que no cambian conservan su id.
                    if ($guardado) {
                        $existentes = []; // id_telefono => ['numero' => ..., 'tipo' => ...]
                        $stmt_sel = mysqli_prepare($conexion, "SELECT id_telefono, numero, tipo FROM telefono WHERE id_persona = ?");
                        mysqli_stmt_bind_param($stmt_sel, "i", $id_persona);
                        mysqli_stmt_execute($stmt_sel);
                        $res_sel = mysqli_stmt_get_result($stmt_sel);
                        while ($f = mysqli_fetch_assoc($res_sel)) {
                            $existentes[(int) $f['id_telefono']] = ['numero' => $f['numero'], 'tipo' => $f['tipo']];
                        }
                        mysqli_stmt_close($stmt_sel);

                        $enviados = []; // 'n'.numero => tipo
                        foreach ($telefonos as $t) {
                            $enviados['n' . $t['numero']] = $t['tipo'];
                        }

                        $ya_existen = [];
                        $stmt_del = mysqli_prepare($conexion, "DELETE FROM telefono WHERE id_telefono = ?");
                        $stmt_upd = mysqli_prepare($conexion, "UPDATE telefono SET tipo = ? WHERE id_telefono = ?");
                        foreach ($existentes as $id_tel => $e) {
                            $clave = 'n' . $e['numero'];
                            if (!isset($enviados[$clave])) {
                                mysqli_stmt_bind_param($stmt_del, "i", $id_tel);
                                if (!mysqli_stmt_execute($stmt_del)) { $guardado = false; break; }
                            } else {
                                $ya_existen[$clave] = true;
                                if ($enviados[$clave] !== $e['tipo']) {
                                    mysqli_stmt_bind_param($stmt_upd, "si", $enviados[$clave], $id_tel);
                                    if (!mysqli_stmt_execute($stmt_upd)) { $guardado = false; break; }
                                }
                            }
                        }
                        mysqli_stmt_close($stmt_del);
                        mysqli_stmt_close($stmt_upd);

                        if ($guardado) {
                            $stmt_tel = mysqli_prepare($conexion, "INSERT INTO telefono (id_persona, numero, tipo, estado) VALUES (?, ?, ?, 'Activo')");
                            foreach ($telefonos as $t) {
                                if (isset($ya_existen['n' . $t['numero']])) continue;
                                mysqli_stmt_bind_param($stmt_tel, "iss", $id_persona, $t['numero'], $t['tipo']);
                                if (!mysqli_stmt_execute($stmt_tel)) { $guardado = false; break; }
                            }
                            mysqli_stmt_close($stmt_tel);
                        }
                    }
                }
            }
            mysqli_stmt_close($stmt_persona);
        }

        if ($guardado) {
            mysqli_commit($conexion);
        } else {
            mysqli_rollback($conexion);
        }
    }

    if ($guardado) {
        // Ahora sí: borrar la foto anterior para no acumular archivos huérfanos
        if ($foto_anterior_a_borrar && file_exists('../recursos/imagenes/clientes/' . $foto_anterior_a_borrar)) {
            unlink('../recursos/imagenes/clientes/' . $foto_anterior_a_borrar);
        }
        header("Location: ../Mantenimientos/Clientes/listar.php?exito=actualizado");
    } else {
        // No dejar la foto nueva si no se guardó
        if ($foto_anterior_a_borrar && isset($nombre_foto_nueva) && file_exists('../recursos/imagenes/clientes/' . $nombre_foto_nueva)) {
            unlink('../recursos/imagenes/clientes/' . $nombre_foto_nueva);
        }
        header("Location: ../Mantenimientos/Clientes/listar.php?error=guardar");
    }

    mysqli_close($conexion);
    exit();

} else {
    header("Location: ../Mantenimientos/Clientes/listar.php");
    exit();
}