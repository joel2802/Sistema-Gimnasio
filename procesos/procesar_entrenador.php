<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../login/login.php");
    exit();
}

require_once '../config/conexion.php';
/** @var mysqli $conexion */

// Necesario para que la ñ de "Mañana" y los acentos se lean y se guarden bien
mysqli_set_charset($conexion, 'utf8mb4');

$redirigir = '../Mantenimientos/Entrenadores/listar.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirigir");
    exit();
}

$accion = $_POST['accion'] ?? '';

// ============================================
// ACCIÓN: cambiar_estado (activar / desactivar)
// ============================================
if ($accion === 'cambiar_estado') {

    $id = (int) $_POST['id'];
    $nuevo_estado = $_POST['nuevo_estado'] ?? '';

    if (empty($id) || !in_array($nuevo_estado, ['Activo', 'Inactivo'], true)) {
        header("Location: $redirigir?error=id_invalido");
        exit();
    }

    // El estado vive en entrenadores y también en persona: se cambian los dos a la vez
    $sql = "UPDATE entrenadores e
            JOIN persona p ON p.id_persona = e.id_persona
            SET e.estado = ?, p.estado = ?
            WHERE e.id_entrenador = ?";
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "ssi", $nuevo_estado, $nuevo_estado, $id);

    if (mysqli_stmt_execute($stmt)) {
        $exito = ($nuevo_estado === 'Inactivo') ? 'desactivado' : 'reactivado';
        header("Location: $redirigir?exito=$exito");
    } else {
        header("Location: $redirigir?error=guardar");
    }

    mysqli_stmt_close($stmt);
    mysqli_close($conexion);
    exit();
}

// ============================================
// ACCIÓN: guardar (crear) o actualizar (editar)
// ============================================
if ($accion !== 'guardar' && $accion !== 'actualizar') {
    header("Location: $redirigir");
    exit();
}

$id                 = $accion === 'actualizar' ? (int) $_POST['id'] : null;
$cedula             = trim($_POST['cedula']);
$nombre             = trim($_POST['nombre']);
$apellido           = trim($_POST['apellido']);
$sexo               = $_POST['sexo'];
$especialidad       = trim($_POST['especialidad']);
$celular            = trim($_POST['celular']);
$correo             = trim($_POST['correo']);
$nacimiento         = $_POST['nacimiento'];
$fecha_contratacion = $_POST['fecha_contratacion'];
$horario            = $_POST['horario'];
$estado             = $_POST['estado'];

if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
    $estado = 'Activo';
}

$sufijo_editar = ($accion === 'actualizar') ? "&editar=$id" : '';

// Validación básica
if (empty($cedula) || empty($nombre) || empty($apellido) || empty($sexo) || empty($especialidad)
    || empty($celular) || empty($nacimiento) || empty($fecha_contratacion) || empty($horario)) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

// Cédula y celular: solo números y guiones
if (!preg_match('/^[0-9-]+$/', $cedula)) {
    header("Location: $redirigir?error=cedula_invalida$sufijo_editar");
    exit();
}

if (!preg_match('/^[0-9-]+$/', $celular)) {
    header("Location: $redirigir?error=celular_invalido$sufijo_editar");
    exit();
}

// Nombre y apellido: solo letras y espacios
$regex_letras = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]+$/u';

if (!preg_match($regex_letras, $nombre)) {
    header("Location: $redirigir?error=nombre_invalido$sufijo_editar");
    exit();
}

if (!preg_match($regex_letras, $apellido)) {
    header("Location: $redirigir?error=apellido_invalido$sufijo_editar");
    exit();
}

if (!in_array($horario, ['Mañana', 'Tarde', 'Noche'], true)) {
    header("Location: $redirigir?error=campos_vacios$sufijo_editar");
    exit();
}

// Correo: opcional, pero si lo llenan debe ser válido
if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    header("Location: $redirigir?error=correo_invalido$sufijo_editar");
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
        header("Location: $redirigir?error=telefono_invalido$sufijo_editar");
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

// Teléfonos duplicados: un número no puede estar en dos entrenadores distintos
// (se compara sin guiones; el primero de la lista es el celular principal)
$id_excluir = (int) $id; // al crear es 0, al editar se ignora el propio entrenador
$numeros_a_revisar = [$celular];
foreach ($telefonos as $t) {
    $numeros_a_revisar[] = $t['numero'];
}

foreach ($numeros_a_revisar as $pos => $numero) {
    $numero_limpio = str_replace('-', '', $numero);

    $sql_dup = "SELECT e.id_entrenador FROM entrenadores e
                WHERE REPLACE(e.celular, '-', '') = ? AND e.id_entrenador <> ?
                UNION
                SELECT e.id_entrenador FROM telefono t
                JOIN entrenadores e ON e.id_persona = t.id_persona
                WHERE REPLACE(t.numero, '-', '') = ? AND e.id_entrenador <> ?";
    $stmt_dup = mysqli_prepare($conexion, $sql_dup);
    mysqli_stmt_bind_param($stmt_dup, "sisi", $numero_limpio, $id_excluir, $numero_limpio, $id_excluir);
    mysqli_stmt_execute($stmt_dup);
    $ya_existe = mysqli_stmt_get_result($stmt_dup)->num_rows > 0;
    mysqli_stmt_close($stmt_dup);

    if ($ya_existe) {
        $codigo_error = ($pos === 0) ? 'celular_duplicado' : 'telefono_duplicado';
        header("Location: $redirigir?error=$codigo_error$sufijo_editar");
        exit();
    }
}

// ============================================
// Procesar la foto
// ============================================
if ($accion === 'actualizar') {
    $nombre_foto = trim($_POST['foto_actual'] ?? '');
    $nombre_foto = $nombre_foto !== '' ? $nombre_foto : null;
} else {
    $nombre_foto = null;
}
$nombre_foto_nueva      = null;
$foto_anterior_a_borrar = null;

if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

    $tipos_permitidos = ['image/jpeg', 'image/png', 'image/webp'];
    $tipo_real = mime_content_type($_FILES['foto']['tmp_name']);

    if (!in_array($tipo_real, $tipos_permitidos, true)) {
        header("Location: $redirigir?error=tipo_foto$sufijo_editar");
        exit();
    }

    if ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
        header("Location: $redirigir?error=tamano_foto$sufijo_editar");
        exit();
    }

    $extension        = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
    $nombre_foto_nueva = uniqid('entrenador_') . '.' . strtolower($extension);
    $ruta_destino      = '../recursos/imagenes/entrenadores/' . $nombre_foto_nueva;

    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
        header("Location: $redirigir?error=subir_foto$sufijo_editar");
        exit();
    }

    // La foto anterior se borra DESPUÉS de guardar con éxito (más abajo)
    $foto_anterior_a_borrar = ($accion === 'actualizar') ? $nombre_foto : null;

    $nombre_foto = $nombre_foto_nueva;
}

// ============================================
// Guardar en la base de datos
// Un entrenador son DOS registros: persona (datos personales) y entrenadores
// (celular, especialidad, contratación, horario, foto, estado).
// Van en una transacción: si falla uno, no se guarda ninguno.
// ============================================
$correo_bd = ($correo !== '') ? $correo : null;
$guardado  = false;
$mensaje_exito = ($accion === 'guardar') ? 'exito=1' : 'exito=actualizado';

if ($accion === 'actualizar') {
    $stmt_buscar = mysqli_prepare($conexion, "SELECT id_persona FROM entrenadores WHERE id_entrenador = ?");
    mysqli_stmt_bind_param($stmt_buscar, "i", $id);
    mysqli_stmt_execute($stmt_buscar);
    $fila_persona = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_buscar));
    mysqli_stmt_close($stmt_buscar);
    $id_persona = $fila_persona ? (int) $fila_persona['id_persona'] : 0;
}

if ($accion === 'guardar' || !empty($id_persona)) {

    mysqli_begin_transaction($conexion);

    if ($accion === 'guardar') {
        // Si esa persona ya es entrenador, el INSERT de entrenadores falla (id_persona único) y se cancela todo
        $sql_persona = "INSERT INTO persona (nombre, apellido_p, sexo, cedula, email, fecha_nacimiento, estado)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE id_persona = LAST_INSERT_ID(id_persona)";
        // Si la cédula ya existe (ej. un cliente que también es entrenador) se reutiliza esa persona
        $stmt_persona = mysqli_prepare($conexion, $sql_persona);
        if ($stmt_persona) {
            mysqli_stmt_bind_param($stmt_persona, "sssssss", $nombre, $apellido, $sexo, $cedula, $correo_bd, $nacimiento, $estado);
        }
    } else {
        $sql_persona = "UPDATE persona
                        SET cedula = ?, nombre = ?, apellido_p = ?, sexo = ?, email = ?, fecha_nacimiento = ?, estado = ?
                        WHERE id_persona = ?";
        $stmt_persona = mysqli_prepare($conexion, $sql_persona);
        if ($stmt_persona) {
            mysqli_stmt_bind_param($stmt_persona, "sssssssi", $cedula, $nombre, $apellido, $sexo, $correo_bd, $nacimiento, $estado, $id_persona);
        }
    }

    if ($stmt_persona && mysqli_stmt_execute($stmt_persona)) {

        if ($accion === 'guardar') {
            $id_persona_nueva = mysqli_insert_id($conexion);
            $sql_ent = "INSERT INTO entrenadores (id_persona, celular, especialidad, fecha_contratacion, horario, estado, foto)
                        VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt_ent = mysqli_prepare($conexion, $sql_ent);
            if ($stmt_ent) {
                mysqli_stmt_bind_param($stmt_ent, "issssss", $id_persona_nueva, $celular, $especialidad, $fecha_contratacion, $horario, $estado, $nombre_foto);
            }
        } else {
            $sql_ent = "UPDATE entrenadores
                        SET celular = ?, especialidad = ?, fecha_contratacion = ?, horario = ?, estado = ?, foto = ?
                        WHERE id_entrenador = ?";
            $stmt_ent = mysqli_prepare($conexion, $sql_ent);
            if ($stmt_ent) {
                mysqli_stmt_bind_param($stmt_ent, "ssssssi", $celular, $especialidad, $fecha_contratacion, $horario, $estado, $nombre_foto, $id);
            }
        }

        if ($stmt_ent) {
            $guardado = mysqli_stmt_execute($stmt_ent);
            mysqli_stmt_close($stmt_ent);
        }

        $id_persona_tel = ($accion === 'guardar') ? $id_persona_nueva : $id_persona;

        if ($accion === 'guardar') {
            // Teléfonos adicionales ligados a la persona (con su tipo)
            if ($guardado && $telefonos) {
                $stmt_tel = mysqli_prepare($conexion, "INSERT INTO telefono (id_persona, numero, tipo, estado) VALUES (?, ?, ?, 'Activo')");
                foreach ($telefonos as $t) {
                    mysqli_stmt_bind_param($stmt_tel, "iss", $id_persona_tel, $t['numero'], $t['tipo']);
                    if (!mysqli_stmt_execute($stmt_tel)) { $guardado = false; break; }
                }
                mysqli_stmt_close($stmt_tel);
            }
        } else {
            // Teléfonos adicionales: se borra lo quitado, se actualiza el tipo si cambió y se inserta lo nuevo.
            // Los que no cambian conservan su id.
            if ($guardado) {
                $existentes = []; // id_telefono => ['numero' => ..., 'tipo' => ...]
                $stmt_sel = mysqli_prepare($conexion, "SELECT id_telefono, numero, tipo FROM telefono WHERE id_persona = ?");
                mysqli_stmt_bind_param($stmt_sel, "i", $id_persona_tel);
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
                        mysqli_stmt_bind_param($stmt_tel, "iss", $id_persona_tel, $t['numero'], $t['tipo']);
                        if (!mysqli_stmt_execute($stmt_tel)) { $guardado = false; break; }
                    }
                    mysqli_stmt_close($stmt_tel);
                }
            }
        }
    }

    if ($stmt_persona) {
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
    if ($foto_anterior_a_borrar && file_exists('../recursos/imagenes/entrenadores/' . $foto_anterior_a_borrar)) {
        unlink('../recursos/imagenes/entrenadores/' . $foto_anterior_a_borrar);
    }
    header("Location: $redirigir?$mensaje_exito");
} else {
    // No dejar la foto nueva si no se guardó
    if ($nombre_foto_nueva && file_exists('../recursos/imagenes/entrenadores/' . $nombre_foto_nueva)) {
        unlink('../recursos/imagenes/entrenadores/' . $nombre_foto_nueva);
    }
    header("Location: $redirigir?error=guardar$sufijo_editar");
}

mysqli_close($conexion);
exit();