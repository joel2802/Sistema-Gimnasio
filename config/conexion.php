<?php
mysqli_report(MYSQLI_REPORT_OFF);

$conexion = mysqli_connect("localhost", "root", "", "gimnasio");

if (!$conexion) {
    die("Error de conexión: " . mysqli_connect_error());
}
require_once __DIR__ . '/rol.php';
?>