<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

// Necesario para que los acentos y la ñ se lean y se guarden bien
mysqli_set_charset($conexion, 'utf8mb4');

function h(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES);
}

// Devuelve todas las filas de una consulta (o un arreglo vacío si falla)
function filas(mysqli $conexion, string $sql): array
{
    $filas = [];
    $res = mysqli_query($conexion, $sql);
    if ($res) {
        while ($fila = mysqli_fetch_assoc($res)) {
            $filas[] = $fila;
        }
    }
    return $filas;
}

// Si todavía no existe ningún punto de acceso, se crea la entrada principal
mysqli_query($conexion, "INSERT INTO puntos_acceso (nombre, ubicacion)
                         SELECT 'Entrada principal', 'Recepción' FROM DUAL
                         WHERE NOT EXISTS (SELECT 1 FROM puntos_acceso)");

$r_hoy = filas($conexion, "SELECT CURDATE() AS hoy");
$hoy   = $r_hoy ? $r_hoy[0]['hoy'] : date('Y-m-d');

$puntos = filas($conexion, "SELECT id_punto_acceso AS id, nombre
                            FROM puntos_acceso
                            WHERE estado = 'Activo'
                            ORDER BY id_punto_acceso");

// Una fila por membresía, con su código QR activo (si tiene)
$membresias = filas($conexion, "SELECT s.id_servicio, s.id_cliente,
                                       CONCAT_WS(' ', p.nombre, p.apellido_p, p.apellido_m) AS cliente,
                                       p.cedula, pl.nombre AS plan,
                                       s.fecha_inicio AS inicio, s.fecha_vencimiento AS vence, s.estado,
                                       (SELECT q.codigo FROM codigos_qr q
                                         WHERE q.id_servicio = s.id_servicio AND q.estado = 'Activo'
                                         ORDER BY q.id_codigo_qr DESC LIMIT 1) AS codigo
                                FROM servicios s
                                JOIN clientes c ON c.id_cliente = s.id_cliente
                                JOIN persona p  ON p.id_persona = c.id_persona
                                JOIN planes pl  ON pl.id_plan = s.id_plan
                                WHERE c.estado <> 'Eliminado'
                                ORDER BY s.id_servicio DESC
                                LIMIT 500");
foreach ($membresias as &$m) {
    $m['id_servicio'] = (int) $m['id_servicio'];
    $m['id_cliente']  = (int) $m['id_cliente'];
}
unset($m);

$accesos = filas($conexion, "SELECT a.id_acceso AS id, a.fecha_hora,
                                    CONCAT_WS(' ', p.nombre, p.apellido_p, p.apellido_m) AS cliente,
                                    pl.nombre AS plan, pa.nombre AS punto, a.resultado, a.motivo
                             FROM registro_accesos a
                             JOIN puntos_acceso pa ON pa.id_punto_acceso = a.id_punto_acceso
                             LEFT JOIN servicios s ON s.id_servicio = a.id_servicio
                             LEFT JOIN planes pl   ON pl.id_plan = s.id_plan
                             LEFT JOIN clientes c  ON c.id_cliente = a.id_cliente
                             LEFT JOIN persona p   ON p.id_persona = c.id_persona
                             ORDER BY a.id_acceso DESC
                             LIMIT 300");

$r_kpi = filas($conexion, "SELECT COALESCE(SUM(resultado = 'Permitido'), 0) AS permitidos,
                                  COALESCE(SUM(resultado = 'Rechazado'), 0) AS rechazados
                           FROM registro_accesos
                           WHERE DATE(fecha_hora) = CURDATE()");
$kpi_permitidos = $r_kpi ? (int) $r_kpi[0]['permitidos'] : 0;
$kpi_rechazados = $r_kpi ? (int) $r_kpi[0]['rechazados'] : 0;

$toast_mensaje = null;
$toast_tipo    = null;

if (isset($_GET['exito'])) {
    $toast_tipo = 'exito';
    switch ($_GET['exito']) {
        case 'generado':    $toast_mensaje = 'Código QR generado correctamente'; break;
        case 'regenerado':  $toast_mensaje = 'Código QR regenerado. El anterior ya no funciona'; break;
        case 'desactivado': $toast_mensaje = 'Código QR desactivado'; break;
        default:            $toast_mensaje = 'Operación realizada correctamente';
    }
} elseif (isset($_GET['error'])) {
    $toast_tipo = 'error';
    switch ($_GET['error']) {
        case 'qr_activo':        $toast_mensaje = 'Esta membresía ya tiene un código QR activo'; break;
        case 'servicio_invalido': $toast_mensaje = 'La membresía no existe'; break;
        default:                 $toast_mensaje = 'Ocurrió un error al procesar la solicitud';
    }
}

$tab_activa = isset($_GET['tab']) ? (int) $_GET['tab'] : 1;
if ($tab_activa < 1 || $tab_activa > 3) {
    $tab_activa = 1;
}
$ver_qr = isset($_GET['ver']) ? (int) $_GET['ver'] : 0;
if ($ver_qr > 0) {
    $tab_activa = 2;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acceso con Código QR - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* Solo estilos propios de esta pantalla */
        .tabs{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:22px}
        .tab{display:flex;align-items:center;gap:10px;padding:12px 16px;border:2px solid #e2e8f0;border-radius:12px;background:#fff;cursor:pointer;text-align:left;font:inherit;font-weight:600;color:#475569}
        .tab:hover{border-color:#cbd5e1}
        .tab .num{width:26px;height:26px;border-radius:50%;background:#e2e8f0;color:#475569;display:flex;align-items:center;justify-content:center;font-size:13px;flex:none}
        .tab.activo{border-color:#e63946;background:#fff5f5;color:#1f2937}
        .tab.activo .num{background:#e63946;color:#fff}
        .panel{display:none}.panel.activo{display:block}

        .kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:18px}
        .kpis div{background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 14px}
        .kpis span{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#94a3b8;font-weight:700}
        .kpis b{font-size:22px;color:#1f2937}

        .escaneo{display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:stretch}
        .tarjeta-escaneo{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:22px}
        .tarjeta-escaneo h3{margin:0 0 16px;font-size:16px;color:#1f2937}
        .acciones-escaneo{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:4px}
        /* Botones del escáner: tamaño fijo y propio, para que no hereden estilos de otros botones */
        #formEscaneo .acciones-escaneo button{box-sizing:border-box;flex:0 0 auto;width:auto;min-width:0;height:42px;margin:0;padding:0 22px;border:none;border-radius:8px;font:inherit;font-size:15px;font-weight:600;line-height:1;color:#fff;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;white-space:nowrap}
        #formEscaneo .acciones-escaneo .btn-validar{background:#28a745}
        #formEscaneo .acciones-escaneo .btn-validar:hover{background:#218838}
        #formEscaneo .acciones-escaneo .btn-camara{background:#e63946}
        #formEscaneo .acciones-escaneo .btn-camara:hover{background:#c92a37}
        .btn-secundario{padding:0 18px;height:42px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#374151;font:inherit;font-weight:600;cursor:pointer}
        .btn-secundario:hover{background:#f1f5f9}
        #lector{width:100%;max-width:340px;margin:14px auto 0;display:none}

        /* Respaldo de estilo de formulario: solo se aplica si style.css no define nada para estos campos */
        :where(#formEscaneo .campo){margin-bottom:16px}
        :where(#formEscaneo .campo label){display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:6px}
        :where(#formEscaneo .campo input, #formEscaneo .campo select){width:100%;box-sizing:border-box;height:42px;padding:0 12px;border:1px solid #d1d5db;border-radius:8px;font:inherit;font-size:15px;background:#fff;color:#1f2937}
        :where(#formEscaneo .campo input:focus, #formEscaneo .campo select:focus){outline:none;border-color:#e63946;box-shadow:0 0 0 3px rgba(230,57,70,.15)}

        .resultado{border-radius:14px;border:2px dashed #cbd5e1;color:#94a3b8;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center;padding:24px;min-height:230px}
        .resultado .estado-texto{font-size:15px}
        .resultado.ok{background:#ecfdf5;border:2px solid #34d399;color:#065f46}
        .resultado.no{background:#fef2f2;border:2px solid #f87171;color:#991b1b}
        .resultado h2{margin:0 0 8px;font-size:26px;letter-spacing:.02em}
        .resultado .socio{font-size:18px;font-weight:700;margin-bottom:4px}
        .resultado p{margin:2px 0;font-size:14px}

        .filtros{display:flex;gap:10px;margin-bottom:12px;flex-wrap:wrap}
        .filtros input,.filtros select{height:40px;padding:0 12px;border:1px solid #d1d5db;border-radius:8px;font:inherit;background:#fff}
        /* Botones del modal del QR: mismo tamaño, sin heredar estilos de otros botones */
        #mQR .modal-acciones{display:flex;flex-wrap:wrap;justify-content:flex-end;align-items:center;gap:10px}
        #mQR .modal-acciones button{box-sizing:border-box;flex:0 0 auto;width:auto;min-width:0;height:42px;margin:0;padding:0 22px;border-radius:8px;font:inherit;font-size:15px;font-weight:600;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;white-space:nowrap}
        #mQR .modal-acciones .q-sec{background:#fff;color:#374151;border:1px solid #cbd5e1}
        #mQR .modal-acciones .q-sec:hover{background:#f1f5f9}
        #mQR .modal-acciones .q-ok{background:#28a745;color:#fff;border:none}
        #mQR .modal-acciones .q-ok:hover{background:#218838}
        .qr-modal{text-align:center;padding:6px 0}
        #qrBox{display:inline-block;padding:14px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;margin:8px 0}
        .token{font-family:monospace;font-size:11px;color:#64748b;word-break:break-all;margin:6px 0 2px}
        @media(max-width:900px){.tabs,.escaneo,.kpis{grid-template-columns:1fr}}
    </style>
</head>
<body>

<div class="layout">

        <!-- SIDEBAR -->
        <aside class="sidebar">
            <div class="logo">
                <img src="../../recursos/imagenes/fondoP.jpeg" alt="Logo Gimnasio">
                <span>MI GIMNASIO</span>
            </div>
            <ul class="menu">
                <li><a href="../../Menu/menu.php"><i data-lucide="layout-dashboard"></i> Panel administrativo</a></li>
                <li><a href="../Ventas/listar.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                <li><a href="../Compras/listar.php"><i data-lucide="shopping-bag"></i> Compras</a></li>
                <li><a href="../Cobros/listar.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                <li><a href="../Reservas/listar.php"><i data-lucide="calendar-days"></i> Reservas de Clases</a></li>
                <li><a href="../Entrenamiento/listar.php"><i data-lucide="dumbbell"></i> Entrenamiento Personalizado</a></li>
                <li><a href="../AccesoQR/listar.php" class="activo"><i data-lucide="scan-qr-code"></i> Acceso con QR</a></li>
                <li><a href="../MantenimientoMaquinas/listar.php"><i data-lucide="wrench"></i> Reparación de Equipos</a></li>

                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="folder"></i> Mantenimientos</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../Clientes/listar.php"><i data-lucide="users"></i> Clientes</a></li>
                        <li><a href="../Entrenadores/listar.php"><i data-lucide="user-round"></i> Entrenadores</a></li>
                        <li><a href="../Planes/listar.php"><i data-lucide="clipboard-list"></i> Planes</a></li>
                        <li><a href="../Servicios/listar.php"><i data-lucide="wrench"></i> Servicios</a></li>
                        <li><a href="../Usuarios/listar.php"><i data-lucide="circle-user"></i> Usuarios</a></li>
                        <li><a href="../Productos/listar.php"><i data-lucide="package"></i> Productos</a></li>
                        <li><a href="../Categorias/listar.php"><i data-lucide="layers"></i> Categorías</a></li>
                        <li><a href="../Proveedores/listar.php"><i data-lucide="truck"></i> Proveedores</a></li>
                        <li><a href="../Horarios/listar.php"><i data-lucide="clock"></i> Horarios de Clases</a></li>
                        <li><a href="../Clases/listar.php"><i data-lucide="trophy"></i> Clases y Actividades</a></li>
                        <li><a href="../Maquinas/listar.php"><i data-lucide="cog"></i> Máquinas</a></li>
                    </ul>
                </li>

                <!-- ✅ REPORTES -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="trending-up"></i> Reportes</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../../Mantenimientos/Reportes/balance_pendiente.php"><i data-lucide="wallet"></i> Balance Pendiente</a></li>
                        <li><a href="../../Mantenimientos/Reportes/clientes.php"><i data-lucide="users"></i> Clientes</a></li>
                        <li><a href="../../Mantenimientos/Reportes/membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cobros_fecha.php"><i data-lucide="credit-card"></i> Cobros por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/ventas_fecha.php"><i data-lucide="shopping-cart"></i> Ventas por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/compras_fecha.php"><i data-lucide="package"></i> Compras por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cargos_pendientes.php"><i data-lucide="circle-alert"></i> Cargos Pendientes</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cobros_mes.php"><i data-lucide="chart-no-axes-combined"></i> Cobros por Mes</a></li>
                    </ul>
                </li>

                <!-- ✅ CONSULTAS -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="search"></i> Consultas</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../../consultas/ventas.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                        <li><a href="../../consultas/cobros.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                        <li><a href="../../consultas/compras.php"><i data-lucide="package"></i> Compras</a></li>
                        <li><a href="../../consultas/membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                        <li><a href="../../consultas/entrenadores.php"><i data-lucide="dumbbell"></i> Entrenadores</a></li>
                        <li><a href="../../consultas/productos.php"><i data-lucide="store"></i> Productos</a></li>
                        <li><a href="../../consultas/reservas.php"><i data-lucide="calendar-days"></i> Reservas</a></li>
                        <li><a href="../../consultas/clases.php"><i data-lucide="trophy"></i> Clases</a></li>
                        <li><a href="../../consultas/proveedores.php"><i data-lucide="truck"></i> Proveedores</a></li>
                    </ul>
                </li>

                <li><a href="../../login/login.php"><i data-lucide="log-out"></i> Cerrar sesión</a></li>
            </ul>
        </aside>

<!-- Iconos (librería local, funciona sin internet) -->
    <script src="../../recursos/scripts/lucide.min.js"></script>
    <script>lucide.createIcons();</script>


    <!-- CONTENIDO -->
    <main class="contenido">

        <div class="topbar">
            <h1>Control de Acceso con Código QR</h1>
            <div class="usuario-info">
                Usuario: <strong><?php echo h($_SESSION['usuario']); ?></strong>
            </div>
        </div>

        <div class="tabla-clientes">

            <div class="tabs">
                <button type="button" class="tab <?php echo $tab_activa === 1 ? 'activo' : ''; ?>" data-tab="1"><span class="num">1</span>Escaneo en entrada</button>
                <button type="button" class="tab <?php echo $tab_activa === 2 ? 'activo' : ''; ?>" data-tab="2"><span class="num">2</span>Códigos QR de socios</button>
                <button type="button" class="tab <?php echo $tab_activa === 3 ? 'activo' : ''; ?>" data-tab="3"><span class="num">3</span>Historial de accesos</button>
            </div>

            <!-- ============ TAB 1: ESCANEO ============ -->
            <section class="panel <?php echo $tab_activa === 1 ? 'activo' : ''; ?>" id="tab1">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Escaneo en la entrada</h2>
                    </div>
                </div>

                <div class="kpis">
                    <div><span>Permitidos hoy</span><b id="kPerm"><?php echo $kpi_permitidos; ?></b></div>
                    <div><span>Rechazados hoy</span><b id="kRech"><?php echo $kpi_rechazados; ?></b></div>
                    <div><span>Membresías al día</span><b id="kAlDia">0</b></div>
                </div>

                <div class="escaneo">
                    <div class="tarjeta-escaneo">
                        <h3>Validar acceso</h3>
                        <form id="formEscaneo" class="form-modal" onsubmit="return false;" autocomplete="off">
                            <div class="campo">
                                <label>Punto de acceso</label>
                                <select id="punto" <?php echo $puntos ? '' : 'disabled'; ?>>
                                    <?php foreach ($puntos as $p): ?>
                                        <option value="<?php echo (int) $p['id']; ?>"><?php echo h($p['nombre']); ?></option>
                                    <?php endforeach; ?>
                                    <?php if (!$puntos): ?><option value="">No hay puntos de acceso activos</option><?php endif; ?>
                                </select>
                            </div>
                            <div class="campo">
                                <label>Código del carnet</label>
                                <input type="text" id="inputCodigo" maxlength="64"
                                       placeholder="Escanee el QR o escriba el código y presione Enter" autofocus>
                            </div>
                            <div class="acciones-escaneo">
                                <button type="button" class="btn-validar" id="btnValidar">Validar acceso</button>
                                <button type="button" class="btn-camara" id="btnCamara">Usar cámara</button>
                            </div>
                            <div id="lector"></div>
                        </form>
                    </div>

                    <div class="resultado" id="resultado">
                        <span class="estado-texto">Esperando escaneo</span>
                    </div>
                </div>
            </section>

            <!-- ============ TAB 2: CODIGOS QR ============ -->
            <section class="panel <?php echo $tab_activa === 2 ? 'activo' : ''; ?>" id="tab2">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Códigos QR de los socios</h2>
                    </div>
                </div>
                <div class="filtros"><input type="text" id="buscarQR" placeholder="Buscar socio o cédula"></div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Socio</th><th>Cédula</th><th>Plan</th><th>Vigencia</th><th>Membresía</th><th>Código QR</th><th>Acciones</th></tr></thead>
                    <tbody id="tbodyQR"></tbody>
                </table>
            </section>

            <!-- ============ TAB 3: HISTORIAL ============ -->
            <section class="panel <?php echo $tab_activa === 3 ? 'activo' : ''; ?>" id="tab3">
                <div class="encabezado-tabla">
                    <div class="encabezado-texto">
                        <h2>Historial de accesos</h2>
                    </div>
                </div>
                <div class="filtros">
                    <input type="text" id="buscarAcc" placeholder="Buscar socio">
                    <select id="filtroRes"><option value="">Todos</option><option>Permitido</option><option>Rechazado</option></select>
                    <input type="date" id="filtroFecha">
                </div>
                <table class="tabla-estilizada">
                    <thead><tr><th>Fecha y hora</th><th>Socio</th><th>Plan</th><th>Punto</th><th>Resultado</th><th>Motivo</th></tr></thead>
                    <tbody id="tbodyAcc"></tbody>
                </table>
            </section>
        </div>

        <!-- MODAL QR -->
        <div class="modal-overlay" id="mQR">
            <div class="modal-caja">
                <div class="modal-header"><h2>Código QR del socio</h2><span class="modal-cerrar" onclick="cerrarM('mQR')">&times;</span></div>
                <div class="qr-modal">
                    <strong id="qrNombre"></strong>
                    <div style="font-size:13px;color:#64748b;" id="qrDetalle"></div>
                    <div id="qrBox"></div>
                    <div class="token" id="qrToken"></div>
                </div>
                <div class="modal-acciones">
                    <button type="button" class="q-sec" onclick="cerrarM('mQR')">Cerrar</button>
                    <button type="button" class="q-sec" id="btnDescargar">Descargar PDF</button>
                    <button type="button" class="q-ok" id="btnImprimir">Imprimir carnet</button>
                </div>
            </div>
        </div>

    </main>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script>
<script>
    const HOY        = <?php echo json_encode($hoy); ?>;
    const MEMBRESIAS = <?php echo json_encode($membresias); ?>;
    let   ACCESOS    = <?php echo json_encode($accesos); ?>;
    const VER_QR     = <?php echo (int) $ver_qr; ?>;

    const MOTIVOS = {
        Acceso_Valido: 'Acceso válido', Membresia_Vencida: 'Membresía vencida', Membresia_Inactiva: 'Membresía inactiva',
        Cliente_Inactivo: 'Socio inactivo', Codigo_Inactivo: 'Código QR desactivado', Codigo_Invalido: 'Código no registrado'
    };
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const badge = (t, col) => `<span style="background:${col};color:#fff;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;white-space:nowrap;">${esc(t)}</span>`;
    const $ = id => document.getElementById(id);

    document.querySelectorAll('.submenu-toggle').forEach(b => b.addEventListener('click', function (e) { e.preventDefault(); this.closest('.menu-item').classList.toggle('abierto'); }));

    // ===== Pestañas =====
    function irATab(n) {
        document.querySelectorAll('.tab').forEach(x => x.classList.toggle('activo', x.dataset.tab === String(n)));
        document.querySelectorAll('.panel').forEach(x => x.classList.toggle('activo', x.id === 'tab' + n));
        if (n === 1) $('inputCodigo').focus(); else detenerCamara();
    }
    document.querySelectorAll('.tab').forEach(t => t.addEventListener('click', () => irATab(parseInt(t.dataset.tab, 10))));

    function abrirM(id)  { $(id).classList.add('activo'); }
    function cerrarM(id) { $(id).classList.remove('activo'); }

    // ===== Estado real de la membresía =====
    function estadoReal(m) {
        if (m.estado === 'Inactivo') return 'Inactivo';
        if (m.estado === 'Vencido' || m.vence < HOY) return 'Vencido';
        return 'Activo';
    }
    const colorEstado = e => ({Activo:'#28a745', Vencido:'#d9435e', Inactivo:'#6c757d'}[e] || '#6c757d');

    // ===== Validar un código (la validación la hace el servidor) =====
    let validando = false;
    async function procesarCodigo(codigo) {
        codigo = codigo.trim();
        if (!codigo || validando) return;
        const punto = $('punto').value;
        if (!punto) return mostrarAlerta('No hay un punto de acceso activo.', 'error');

        validando = true;
        try {
            const fd = new FormData();
            fd.append('accion', 'validar'); fd.append('codigo', codigo); fd.append('id_punto', punto);
            const resp = await fetch('../../procesos/procesar_acceso.php', {method: 'POST', body: fd});
            const r = await resp.json();
            if (r.error) { mostrarAlerta('No se pudo validar el acceso (' + r.error + ').', 'error'); return; }

            mostrarResultado(r);
            ACCESOS.unshift({id: r.id, fecha_hora: r.fecha_hora, cliente: r.cliente || '', plan: r.plan || '',
                             punto: r.punto, resultado: r.resultado, motivo: r.motivo});
            renderAccesos();
            const k = r.resultado === 'Permitido' ? $('kPerm') : $('kRech');
            k.textContent = parseInt(k.textContent, 10) + 1;
        } catch (e) {
            mostrarAlerta('No se pudo contactar al servidor.', 'error');
        } finally {
            validando = false;
        }
    }

    let timerRes = null;
    function mostrarResultado(r) {
        const ok = r.resultado === 'Permitido', box = $('resultado');
        box.className = 'resultado ' + (ok ? 'ok' : 'no');
        box.innerHTML = `<h2>${ok ? 'ACCESO PERMITIDO' : 'ACCESO DENEGADO'}</h2>
            ${r.cliente ? `<div class="socio">${esc(r.cliente)}</div>` : ''}
            ${r.plan ? `<p>${esc(r.plan)}${r.vence ? ' · vence ' + esc(r.vence) : ''}</p>` : ''}
            <p>${esc(MOTIVOS[r.motivo] || r.motivo)}</p>`;
        clearTimeout(timerRes);
        timerRes = setTimeout(() => { box.className = 'resultado'; box.innerHTML = '<span class="estado-texto">Esperando escaneo</span>'; }, 7000);
    }

    $('inputCodigo').addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); procesarCodigo($('inputCodigo').value); $('inputCodigo').value = ''; }
    });
    $('btnValidar').addEventListener('click', () => { procesarCodigo($('inputCodigo').value); $('inputCodigo').value = ''; $('inputCodigo').focus(); });

    // ===== Cámara =====
    let lector = null, ultimo = '', ultimoT = 0;
    function detenerCamara() {
        if (lector) { lector.stop().catch(() => {}).finally(() => { lector = null; $('lector').style.display = 'none'; $('btnCamara').textContent = 'Usar cámara'; }); }
    }
    $('btnCamara').addEventListener('click', function () {
        if (lector) return detenerCamara();
        if (typeof Html5Qrcode === 'undefined') return mostrarAlerta('No se pudo cargar el lector de cámara (revise la conexión a internet).', 'error');
        $('lector').style.display = 'block';
        lector = new Html5Qrcode('lector');
        lector.start({facingMode: 'environment'}, {fps: 10, qrbox: 220}, function (txt) {
            if (txt === ultimo && Date.now() - ultimoT < 3000) return;
            ultimo = txt; ultimoT = Date.now(); procesarCodigo(txt);
        }).then(() => { $('btnCamara').textContent = 'Detener cámara'; })
          .catch(() => { lector = null; $('lector').style.display = 'none'; mostrarAlerta('No se pudo acceder a la cámara. Verifique el permiso del navegador (requiere localhost o https).', 'error'); });
    });

    // ===== Contador de membresías al día =====
    function actualizarAlDia() {
        $('kAlDia').textContent = MEMBRESIAS.filter(m => estadoReal(m) === 'Activo').length;
    }

    // ===== Tabla de códigos QR =====
    const SVG_INFO  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="11" x2="12" y2="16"/><circle cx="12" cy="7.5" r="0.6" fill="currentColor" stroke="none"/></svg>';
    const SVG_EDIT  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>';
    const SVG_CLOSE = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg>';

    function renderQR() {
        const q = $('buscarQR').value.toLowerCase();
        const filas = MEMBRESIAS.filter(m => ((m.cliente || '') + ' ' + (m.cedula || '')).toLowerCase().includes(q)).map(m => {
            const er = estadoReal(m);
            const acc = m.codigo
                ? `<a href="#" class="btn-circulo btn-info" title="Ver código QR" onclick="verQR(${m.id_servicio});return false;">${SVG_INFO}</a>
                   <a href="#" class="btn-circulo btn-editar" title="Regenerar código" onclick="confirmarAccion('Regenerar código','El QR actual de <strong>${esc(m.cliente)}</strong> dejará de funcionar y se creará uno nuevo.','Sí, regenerar',()=>enviarAccion('regenerar_qr',${m.id_servicio}));return false;">${SVG_EDIT}</a>
                   <a href="#" class="btn-circulo btn-eliminar" title="Desactivar código" onclick="confirmarAccion('Desactivar código','<strong>${esc(m.cliente)}</strong> no podrá entrar con su QR actual.','Sí, desactivar',()=>enviarAccion('desactivar_qr',${m.id_servicio}));return false;">${SVG_CLOSE}</a>`
                : `<a href="#" class="btn-nuevo" style="padding:6px 12px;font-size:13px;" onclick="enviarAccion('generar_qr',${m.id_servicio});return false;">Generar QR</a>`;
            return `<tr><td>${esc(m.cliente)}</td><td>${esc(m.cedula)}</td><td>${esc(m.plan)}</td>
                <td>${esc(m.inicio)} → ${esc(m.vence)}</td><td>${badge(er, colorEstado(er))}</td>
                <td>${m.codigo ? badge('Activo', '#28a745') : badge('Sin QR', '#6c757d')}</td><td>${acc}</td></tr>`;
        });
        $('tbodyQR').innerHTML = filas.join('') || '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">Sin resultados</td></tr>';
    }
    $('buscarQR').addEventListener('input', renderQR);

    // ===== Tabla de historial =====
    function renderAccesos() {
        const q = $('buscarAcc').value.toLowerCase(), r = $('filtroRes').value, f = $('filtroFecha').value;
        const filas = ACCESOS.filter(a => (!q || (a.cliente || '').toLowerCase().includes(q)) && (!r || a.resultado === r) && (!f || a.fecha_hora.startsWith(f)))
            .map(a => `<tr><td>${esc(a.fecha_hora)}</td><td>${esc(a.cliente || '—')}</td><td>${esc(a.plan || '—')}</td><td>${esc(a.punto)}</td>
                <td>${badge(a.resultado, a.resultado === 'Permitido' ? '#28a745' : '#d9435e')}</td><td>${esc(MOTIVOS[a.motivo] || a.motivo)}</td></tr>`);
        $('tbodyAcc').innerHTML = filas.join('') || '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">Sin registros</td></tr>';
    }
    ['buscarAcc', 'filtroRes', 'filtroFecha'].forEach(id => $(id).addEventListener('input', renderAccesos));

    // ===== Ver / descargar / imprimir QR =====
    let qrActual = null;
    function verQR(id) {
        const m = MEMBRESIAS.find(x => x.id_servicio === id); if (!m || !m.codigo) return;
        qrActual = m;
        $('qrNombre').textContent = m.cliente;
        $('qrDetalle').textContent = m.plan + ' · vence ' + m.vence;
        $('qrToken').textContent = m.codigo;
        $('qrBox').innerHTML = '';
        if (typeof QRCode === 'undefined') { $('qrBox').textContent = 'No se pudo cargar el generador de QR (revise la conexión a internet).'; }
        else { new QRCode($('qrBox'), {text: m.codigo, width: 220, height: 220}); }
        abrirM('mQR');
    }
    // Dibuja el carnet igual que se ve en el modal: nombre, plan y vencimiento, el QR dentro de
    // un cuadro redondeado y el código debajo. Se dibuja al doble de tamaño para que salga nítido.
    function componerCarnet(lienzo, qrLienzo, m) {
        const E = 2, ANCHO = 520, ALTO = 520;
        lienzo.width = ANCHO * E; lienzo.height = ALTO * E;
        const c = lienzo.getContext('2d');
        c.scale(E, E);
        c.fillStyle = '#ffffff'; c.fillRect(0, 0, ANCHO, ALTO);
        c.textAlign = 'center'; c.textBaseline = 'alphabetic';

        c.fillStyle = '#111827'; c.font = 'bold 28px Arial, Helvetica, sans-serif';
        c.fillText(m.cliente, ANCHO / 2, 62, ANCHO - 40);
        c.fillStyle = '#64748b'; c.font = '16px Arial, Helvetica, sans-serif';
        c.fillText(m.plan + ' · vence ' + m.vence, ANCHO / 2, 92, ANCHO - 40);

        const caja = 340, cx = (ANCHO - caja) / 2, cy = 116, r = 20;
        c.beginPath();
        c.moveTo(cx + r, cy); c.lineTo(cx + caja - r, cy); c.quadraticCurveTo(cx + caja, cy, cx + caja, cy + r);
        c.lineTo(cx + caja, cy + caja - r); c.quadraticCurveTo(cx + caja, cy + caja, cx + caja - r, cy + caja);
        c.lineTo(cx + r, cy + caja); c.quadraticCurveTo(cx, cy + caja, cx, cy + caja - r);
        c.lineTo(cx, cy + r); c.quadraticCurveTo(cx, cy, cx + r, cy); c.closePath();
        c.fillStyle = '#ffffff'; c.fill();
        c.lineWidth = 2; c.strokeStyle = '#e2e8f0'; c.stroke();

        c.imageSmoothingEnabled = false;
        c.drawImage(qrLienzo, cx + 20, cy + 20, caja - 40, caja - 40);

        c.fillStyle = '#64748b'; c.font = '13px "Courier New", monospace';
        c.fillText(m.codigo, ANCHO / 2, cy + caja + 34);
    }
    function imagenCarnet(m) {
        // QR grande aparte (560 px) para que la imagen descargada no salga borrosa
        const temp = document.createElement('div');
        new QRCode(temp, {text: m.codigo, width: 560, height: 560});
        const qrLienzo = temp.querySelector('canvas');
        const lienzo = document.createElement('canvas');
        componerCarnet(lienzo, qrLienzo, m);
        return lienzo.toDataURL('image/png');
    }
    // Descarga el carnet en PDF (hoja cuadrada de 100 x 100 mm con la misma imagen del modal)
    $('btnDescargar').addEventListener('click', () => {
        if (typeof QRCode === 'undefined' || !window.jspdf) {
            return mostrarAlerta('No se pudo cargar el generador de PDF (revise la conexión a internet).', 'error');
        }
        const pdf = new window.jspdf.jsPDF({orientation: 'portrait', unit: 'mm', format: [100, 100], compress: true});
        pdf.addImage(imagenCarnet(qrActual), 'PNG', 0, 0, 100, 100);
        pdf.save('carnet_' + qrActual.cliente.replace(/\s+/g, '_') + '.pdf');
    });
    $('btnImprimir').addEventListener('click', () => {
        if (typeof QRCode === 'undefined') return mostrarAlerta('No se pudo cargar el generador de QR (revise la conexión a internet).', 'error');
        const w = window.open('', '_blank', 'width=460,height=520');
        w.document.write('<html><body style="margin:0;text-align:center"><img src="' + imagenCarnet(qrActual) + '" style="width:400px"></body></html>');
        w.document.close(); w.focus(); setTimeout(() => w.print(), 300);
    });

    // ===== Generar / regenerar / desactivar (los hace procesar_acceso.php) =====
    function enviarAccion(accion, idServicio) {
        const f = document.createElement('form'); f.method = 'POST'; f.action = '../../procesos/procesar_acceso.php';
        [['accion', accion], ['id_servicio', idServicio]].forEach(([n, v]) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); });
        document.body.appendChild(f); f.submit();
    }

    // ===== Confirmación y alerta (mismo estilo que las demás pantallas) =====
    function confirmarAccion(titulo, texto, textoBoton, callback) {
        const ov = document.createElement('div');
        ov.className = 'modal-overlay'; ov.id = 'modalConfirm';
        ov.innerHTML = `<div class="modal-caja modal-alerta-caja">
            <div class="alerta-icono-contenedor"><svg class="alerta-icono-svg animar" viewBox="0 0 66 66">
              <circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="#d9435e"/>
              <path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round" stroke="#d9435e" d="M22 22l22 22"/>
              <path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round" stroke="#d9435e" d="M44 22l-22 22"/></svg></div>
            <h2 class="alerta-titulo">${titulo}</h2><p class="alerta-mensaje">${texto}</p>
            <div class="modal-acciones modal-acciones-centradas">
              <button type="button" class="btn-cancelar" id="cfNo">Cancelar</button>
              <button type="button" class="btn-desactivar" id="cfSi">${textoBoton}</button></div></div>`;
        document.body.appendChild(ov);
        ov.querySelector('#cfNo').onclick = () => ov.remove();
        ov.onclick = e => { if (e.target === ov) ov.remove(); };
        ov.querySelector('#cfSi').onclick = () => { ov.remove(); callback(); };
        requestAnimationFrame(() => ov.classList.add('activo'));
    }
    function mostrarAlerta(mensaje, tipo) {
        const ex = $('modalAlerta'); if (ex) ex.remove();
        const ok = (tipo === 'exito'), col = ok ? '#28a745' : '#d9435e';
        const icono = ok
            ? `<path class="alerta-check" fill="none" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" stroke="${col}" d="M18 34l10 10 20-20"/>`
            : `<path class="alerta-check alerta-x1" fill="none" stroke-width="4" stroke-linecap="round" stroke="${col}" d="M22 22l22 22"/><path class="alerta-check alerta-x2" fill="none" stroke-width="4" stroke-linecap="round" stroke="${col}" d="M44 22l-22 22"/>`;
        const ov = document.createElement('div');
        ov.className = 'modal-overlay'; ov.id = 'modalAlerta';
        ov.innerHTML = `<div class="modal-caja modal-alerta-caja">
            <div class="alerta-icono-contenedor"><svg class="alerta-icono-svg animar" viewBox="0 0 66 66"><circle class="alerta-circulo" cx="33" cy="33" r="30" fill="none" stroke-width="3" stroke="${col}"/>${icono}</svg></div>
            <h2 class="alerta-titulo">${ok ? '¡Listo!' : 'Ups, algo salió mal'}</h2><p class="alerta-mensaje">${esc(mensaje)}</p>
            <button type="button" class="btn-continuar-alerta ${ok ? 'btn-continuar-exito' : 'btn-continuar-error'}">Continuar</button></div>`;
        document.body.appendChild(ov);
        ov.querySelector('button').onclick = () => ov.remove();
        ov.onclick = e => { if (e.target === ov) ov.remove(); };
        requestAnimationFrame(() => ov.classList.add('activo'));
    }

    document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.remove('activo'); }));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('.modal-overlay.activo').forEach(m => m.classList.remove('activo')); });

    // ===== Inicio =====
    renderQR(); renderAccesos(); actualizarAlDia();
    if ($('tab1').classList.contains('activo')) $('inputCodigo').focus();
    if (VER_QR) verQR(VER_QR);

    <?php if ($toast_mensaje): ?>
    mostrarAlerta(<?php echo json_encode($toast_mensaje); ?>, <?php echo json_encode($toast_tipo); ?>);
    <?php endif; ?>
    (function () {
        const u = new URL(window.location);
        ['exito', 'error', 'ver', 'tab'].forEach(p => u.searchParams.delete(p));
        window.history.replaceState({}, '', u);
    })();
</script>

<!-- Modal Cerrar Sesión -->
<div id="modalCerrarSesion" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; justify-content:center; align-items:center;">
    <div style="background:#fff; border-radius:12px; padding:40px 30px; max-width:400px; width:90%; text-align:center; box-shadow:0 10px 30px rgba(0,0,0,0.2);">
        <div style="width:70px; height:70px; border-radius:50%; border:3px solid #2563eb; display:flex; align-items:center; justify-content:center; margin:0 auto 20px;">
            <span style="font-size:32px; color:#2563eb; font-weight:bold;">✕</span>
        </div>
        <h2 style="margin:0 0 10px; font-size:1.4rem; color:#1e293b;">Cerrar sesión</h2>
        <p style="color:#64748b; margin:0 0 30px;">¿Estás seguro de que deseas cerrar sesión del sistema?</p>
        <div style="display:flex; gap:12px; justify-content:center; align-items:center;">
            <a href="#" onclick="cerrarModalSesion(); return false;" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#e2e8f0; color:#1e293b; font-size:0.95rem; font-weight:600; text-decoration:none; display:inline-block;">Cancelar</a>
            <a href="../../login/login.php" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#2563eb; color:#fff; font-size:0.95rem; font-weight:600; text-decoration:none; display:inline-block;">Sí, cerrar sesión</a>
        </div>
    </div>
</div>
<script>
    document.querySelector('.menu a[href="../../login/login.php"]').addEventListener('click', function (e) {
        e.preventDefault(); document.getElementById('modalCerrarSesion').style.display = 'flex';
    });
    function cerrarModalSesion() { document.getElementById('modalCerrarSesion').style.display = 'none'; }
    document.getElementById('modalCerrarSesion').addEventListener('click', function (e) { if (e.target === this) cerrarModalSesion(); });
</script>

</body>
</html>