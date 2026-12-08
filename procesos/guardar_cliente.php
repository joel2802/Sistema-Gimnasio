<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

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
    if (empty($cedula) || empty($nombre) || empty($apellido) || empty($sexo) || empty($celular) || empty($nacimiento)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=campos_vacios");
        exit();
    }

    // Cédula y celular: solo números y guiones (sin letras ni otros símbolos)
    if (!preg_match('/^[0-9-]+$/', $cedula)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=cedula_invalida");
        exit();
    }

    if (!preg_match('/^[0-9-]+$/', $celular)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=celular_invalido");
        exit();
    }

    // Nombre y apellido: solo letras y espacios (sin números)
    $regex_letras = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]+$/u';

    if (!preg_match($regex_letras, $nombre)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=nombre_invalido");
        exit();
    }

    if (!preg_match($regex_letras, $apellido)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=apellido_invalido");
        exit();
    }

    // Correo: opcional, pero si lo llenan debe tener formato válido
    if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        header("Location: ../Mantenimientos/Clientes/listar.php?error=correo_invalido");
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
            header("Location: ../Mantenimientos/Clientes/listar.php?error=telefono_invalido");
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
                    WHERE REPLACE(c.celular, '-', '') = ?
                    UNION
                    SELECT c.id_cliente FROM telefono t
                    JOIN clientes c ON c.id_persona = t.id_persona
                    WHERE REPLACE(t.numero, '-', '') = ?";
        $stmt_dup = mysqli_prepare($conexion, $sql_dup);
        mysqli_stmt_bind_param($stmt_dup, "ss", $numero_limpio, $numero_limpio);
        mysqli_stmt_execute($stmt_dup);
        $ya_existe = mysqli_stmt_get_result($stmt_dup)->num_rows > 0;
        mysqli_stmt_close($stmt_dup);

        if ($ya_existe) {
            $codigo_error = ($pos === 0) ? 'celular_duplicado' : 'telefono_duplicado';
            header("Location: ../Mantenimientos/Clientes/listar.php?error=$codigo_error");
            exit();
        }
    }

    // ============================================
    // Procesar la foto (si se subió alguna)
    // ============================================
    $nombre_foto = null;

    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

        $tipos_permitidos = ['image/jpeg', 'image/png', 'image/webp'];
        $tipo_real = mime_content_type($_FILES['foto']['tmp_name']);

        if (!in_array($tipo_real, $tipos_permitidos, true)) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=tipo_foto");
            exit();
        }

        // Límite: 3 MB
        if ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=tamano_foto");
            exit();
        }

        $extension   = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
        $nombre_foto = uniqid('cliente_') . '.' . strtolower($extension);
        $ruta_destino = '../recursos/imagenes/clientes/' . $nombre_foto;

        if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
            header("Location: ../Mantenimientos/Clientes/listar.php?error=subir_foto");
            exit();
        }
    }

    // ============================================
    // Un cliente son DOS registros: primero la persona (datos personales)
    // y luego el cliente (celular, foto, estado). Van en una transacción:
    // si falla uno, no se guarda ninguno.
    // ============================================
    $correo_bd = ($correo !== '') ? $correo : null;
    $guardado  = false;

    mysqli_begin_transaction($conexion);

    $sql_persona = "INSERT INTO persona (nombre, apellido_p, sexo, cedula, email, fecha_nacimiento, estado)
                    VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt_persona = mysqli_prepare($conexion, $sql_persona);

    if ($stmt_persona) {
        mysqli_stmt_bind_param($stmt_persona, "sssssss", $nombre, $apellido, $sexo, $cedula, $correo_bd, $nacimiento, $estado);

        // Ejemplo: cédula duplicada (UNIQUE en persona) cae aquí
        if (mysqli_stmt_execute($stmt_persona)) {
            $id_persona = mysqli_insert_id($conexion);

            $sql_cliente = "INSERT INTO clientes (id_persona, celular, foto, estado) VALUES (?, ?, ?, ?)";
            $stmt_cliente = mysqli_prepare($conexion, $sql_cliente);

            if ($stmt_cliente) {
                mysqli_stmt_bind_param($stmt_cliente, "isss", $id_persona, $celular, $nombre_foto, $estado);
                $guardado = mysqli_stmt_execute($stmt_cliente);
                mysqli_stmt_close($stmt_cliente);

                // Teléfonos adicionales ligados a la persona (con su tipo)
                if ($guardado && $telefonos) {
                    $stmt_tel = mysqli_prepare($conexion, "INSERT INTO telefono (id_persona, numero, tipo, estado) VALUES (?, ?, ?, 'Activo')");
                    foreach ($telefonos as $t) {
                        mysqli_stmt_bind_param($stmt_tel, "iss", $id_persona, $t['numero'], $t['tipo']);
                        if (!mysqli_stmt_execute($stmt_tel)) { $guardado = false; break; }
                    }
                    mysqli_stmt_close($stmt_tel);
                }
            }
        }
        mysqli_stmt_close($stmt_persona);
    }

    if ($guardado) {
        mysqli_commit($conexion);
        header("Location: ../Mantenimientos/Clientes/listar.php?exito=1");
    } else {
        mysqli_rollback($conexion);

        // No dejar la foto subida si el cliente no se guardó
        if ($nombre_foto && file_exists('../recursos/imagenes/clientes/' . $nombre_foto)) {
            unlink('../recursos/imagenes/clientes/' . $nombre_foto);
        }

        header("Location: ../Mantenimientos/Clientes/listar.php?error=guardar");
    }

    mysqli_close($conexion);
    exit();

} else {
    header("Location: ../Mantenimientos/Clientes/listar.php");
    exit();
}