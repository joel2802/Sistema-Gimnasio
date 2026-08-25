<?php
session_start();

$conexion = mysqli_connect("localhost", "root", "", "gimnasio");

if (!$conexion) {
    die("Error de conexión");
}

if (isset($_POST['ingresar'])) {

    $usuario    = trim($_POST['usuario']);
    $contrasena = trim($_POST['contrasena']);

    if (empty($usuario) || empty($contrasena)) {
        echo "<script>alert('Todos los campos son obligatorios');</script>";
    } else {

        $sql = "SELECT * FROM usuarios WHERE usuario = ? AND estado = 1";
        $stmt = mysqli_prepare($conexion, $sql);
        mysqli_stmt_bind_param($stmt, "s", $usuario);
        mysqli_stmt_execute($stmt);
        $resultado = mysqli_stmt_get_result($stmt);

        $fila = mysqli_fetch_assoc($resultado);

        $login_correcto = false;

        if ($fila) {
            $hash_guardado = $fila['contraseña'];

            // Caso 1: la contraseña ya está encriptada (usuarios nuevos o editados)
            if (password_verify($contrasena, $hash_guardado)) {
                $login_correcto = true;

            // Caso 2: contraseña heredada en texto plano (usuarios viejos, ej. admin01)
            } elseif ($contrasena === $hash_guardado) {
                $login_correcto = true;

                // Aprovechamos este login exitoso para migrar la contraseña a hash
                // automáticamente, sin que el usuario tenga que hacer nada.
                $nuevo_hash = password_hash($contrasena, PASSWORD_DEFAULT);
                $sql_migrar = "UPDATE usuarios SET `contraseña` = ? WHERE id_usuario = ?";
                $stmt_migrar = mysqli_prepare($conexion, $sql_migrar);
                mysqli_stmt_bind_param($stmt_migrar, "si", $nuevo_hash, $fila['id_usuario']);
                mysqli_stmt_execute($stmt_migrar);
                mysqli_stmt_close($stmt_migrar);
            }
        }

        mysqli_stmt_close($stmt);

        if ($login_correcto) {

            $_SESSION['usuario'] = $usuario;

            header("Location: ../Menu/menu.php");
            exit();

        } else {

            echo "<script>alert('Usuario o contraseña incorrectos');</script>";

        }
    }
}
?>



<!DOCTYPE html>
<!-- Coding By CodingNepal - www.codingnepalweb.com -->
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sistema del Gimnasio | CodingNepal</title>
  <link rel="stylesheet" href="../recursos/estilo/style.css">
  
</head>
<body>
  <div class="wrapper">
    <form action="" method="POST" id="loginForm">
      <h2>Login</h2>
        <div class="input-field">
        <input type="text" id="usuario" name="usuario">
        <label>Usuario</label>
      </div>
      <div class="input-field">
        <input type="password" id="contrasena" name="contrasena">
        <label>Contraseña</label>
      </div>
     
      <button type="submit" name="ingresar">Ingresar</button>
      
    </form>
  </div>
  