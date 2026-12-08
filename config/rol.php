<?php

function rol_actual(mysqli $conexion): string
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = '';
    $login = $_SESSION['usuario'] ?? '';
    if ($login === '') {
        return $cache;
    }

    $st = mysqli_prepare($conexion, "SELECT rol FROM usuarios WHERE usuario = ? AND estado = 1 LIMIT 1");
    if ($st) {
        mysqli_stmt_bind_param($st, "s", $login);
        mysqli_stmt_execute($st);
        $fila = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
        if ($fila) {
            $cache = (string) $fila['rol'];
        }
    }

    return $cache;
}

function es_admin(mysqli $conexion): bool
{
    return strcasecmp(rol_actual($conexion), 'Administrador') === 0;
}

function es_recepcionista(mysqli $conexion): bool
{
    return strcasecmp(rol_actual($conexion), 'Recepcionista') === 0;
}

/** Texto que va antes del nombre en la barra superior. */
function etiqueta_usuario(mysqli $conexion): string
{
    return es_recepcionista($conexion) ? 'Recepcionista' : 'Usuario';
}


if (session_status() === PHP_SESSION_ACTIVE
    && !empty($_SESSION['usuario'])
    && isset($conexion) && $conexion instanceof mysqli
    && !defined('ROL_AUTO_APLICADO')) {

    define('ROL_AUTO_APLICADO', true);

    if (!es_admin($conexion)) {

        $__script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

        // 1) Bloqueo por dirección
        $__zona_usuarios = (stripos($__script, '/Mantenimientos/Usuarios/') !== false)
                        || (basename($__script) === 'procesar_usuario.php');

        if ($__zona_usuarios) {
            // Raíz del proyecto = lo que está antes de /Mantenimientos/ o /procesos/
            $__raiz = $__script;
            foreach (['/Mantenimientos/', '/procesos/'] as $__corte) {
                $__pos = stripos($__script, $__corte);
                if ($__pos !== false) {
                    $__raiz = substr($__script, 0, $__pos);
                    break;
                }
            }
            header('Location: ' . $__raiz . '/Menu/menu.php?error=sin_permiso');
            exit();
        }

        // 2) y 3) Ajustar el HTML de la página antes de enviarlo al navegador
        $__es_recep = es_recepcionista($conexion);

        ob_start(function (string $html) use ($__es_recep): string {
            // Solo páginas con menú lateral o barra de usuario (no JSON ni descargas)
            if (strpos($html, '<aside') === false && strpos($html, 'usuario-info') === false) {
                return $html;
            }

            // Quitar del menú el enlace a Usuarios
            $html = preg_replace(
                '~<li[^>]*>\s*<a[^>]*href="[^"]*Usuarios/listar\.php[^"]*"[^>]*>.*?</a>\s*</li>~si',
                '',
                $html
            );

            // Cambiar "Usuario:" por "Recepcionista:" en la barra superior
            if ($__es_recep) {
                $html = preg_replace('~Usuario:(\s*)<strong>~u', 'Recepcionista:$1<strong>', $html);
            }

            return $html;
        });
    }
}