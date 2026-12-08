<?php
session_start();
if (!isset($_SESSION['usuario'])) { header("Location: ../../login/login.php"); exit(); }
require_once __DIR__ . '/../../config/conexion.php';

// ── CONFIGURACIÓN DE PARÁMETROS Y PAGINACIÓN ──
$por_pagina   = 10; // Límite de 10 reportes por página
$pagina       = isset($_GET['p']) ? (int)$_GET['p'] : 1;
if ($pagina < 1) $pagina = 1;

$campo_filtro  = isset($_GET['campo']) ? $_GET['campo'] : 'Nombre';
$buscar        = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';
$filtro_estado = isset($_GET['estado']) ? $_GET['estado'] : 'Todos';

$campos_validos = ['Nombre', 'Cédula', 'Teléfono', 'Correo', 'Sexo', 'Estado'];
if (!in_array($campo_filtro, $campos_validos)) $campo_filtro = 'Nombre';

// ── CONSTRUCCIÓN DE CONSULTA CON FILTROS ──
$where = "WHERE 1=1 AND c.estado <> 'eliminado'";
if ($filtro_estado === 'Activo')   $where .= " AND c.estado = 'Activo'";
if ($filtro_estado === 'Inactivo') $where .= " AND c.estado = 'Inactivo'";

if ($buscar !== '') {
    $b = mysqli_real_escape_string($conexion, "%$buscar%");
    switch ($campo_filtro) {
        case 'Nombre':   $where .= " AND (CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) LIKE '$b' OR CONCAT_WS(' ', pe.apellido_p, pe.apellido_m, pe.nombre, pe.nombre_dos) LIKE '$b')"; break;
        case 'Cédula':   $where .= " AND pe.cedula LIKE '$b'"; break;
        case 'Teléfono': $where .= " AND c.celular LIKE '$b'"; break;
        case 'Correo':   $where .= " AND pe.email LIKE '$b'"; break;
        case 'Sexo':     $where .= " AND pe.sexo LIKE '$b'"; break;
        case 'Estado':   $where .= " AND c.estado LIKE '$b'"; break;
    }
}

// 1. Contar total de registros filtrados
$sql_count = "SELECT COUNT(DISTINCT c.id_cliente) AS total FROM clientes c INNER JOIN persona pe ON c.id_persona = pe.id_persona $where";
$res_count = mysqli_query($conexion, $sql_count);
$row_count = mysqli_fetch_assoc($res_count);
$total_registros = (int)($row_count['total'] ?? 0);

// Cálculo de páginas
$total_paginas = ceil($total_registros / $por_pagina);
if ($total_paginas < 1) $total_paginas = 1;
if ($pagina > $total_paginas) $pagina = $total_paginas;

$offset = ($pagina - 1) * $por_pagina;

// 2. Consulta de registros para la página actual
$sql = "SELECT c.id_cliente, c.celular, c.estado,
               CONCAT_WS(' ', pe.nombre, pe.nombre_dos) AS nombre,
               CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS apellido,
               pe.cedula, pe.email AS correo, pe.sexo,
               COUNT(DISTINCT s.id_servicio) AS total_servicios,
               MAX(s.fecha_vencimiento) AS ultima_membresia
        FROM clientes c
        INNER JOIN persona pe ON c.id_persona = pe.id_persona
        LEFT JOIN servicios s ON s.id_cliente = c.id_cliente
        $where
        GROUP BY c.id_cliente, pe.id_persona
        ORDER BY pe.apellido_p ASC, pe.nombre ASC
        LIMIT $offset, $por_pagina";

$res  = mysqli_query($conexion, $sql);
if (!$res) die('<pre style="color:red;padding:20px;">Error SQL: ' . mysqli_error($conexion) . '</pre>');
$rows = mysqli_fetch_all($res, MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Clientes</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <?php include __DIR__ . '/reporte_estilos.php'; ?>
    <style>
        /* ── ESTRUCTURA GLOBAL ── */
        .contenido {
            padding: 20px;
            background-color: #f5f6fa;
        }

        .rep-header-main {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 22px;
            font-weight: 700;
            color: #222;
            margin-bottom: 18px;
        }

        /* ── BARRA DE FILTROS ── */
        .filtro-card {
            background: #ffffff;
            border-radius: 10px;
            padding: 18px 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            margin-bottom: 24px;
            width: 100% !important;
            box-sizing: border-box !important;
        }

        .filtro-form {
            display: flex !important;
            flex-direction: row !important;
            align-items: flex-end !important;
            justify-content: flex-start !important;
            gap: 15px !important;
            width: 100% !important;
            flex-wrap: nowrap !important;
            box-sizing: border-box !important;
        }

        .filtro-grupo {
            display: flex !important;
            flex-direction: column !important;
            gap: 6px !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        .filtro-grupo.col-select {
            flex: 0 0 280px !important;
            max-width: 280px !important;
        }

        .filtro-grupo.col-input {
            flex: 1 1 auto !important;
        }

        .filtro-grupo label {
            font-size: 13px;
            font-weight: 600;
            color: #444;
            display: block;
        }

        .filtro-grupo select,
        .filtro-grupo input[type=text] {
            width: 100% !important;
            height: 40px !important;
            padding: 0 12px !important;
            border: 1px solid #e0e0e0 !important;
            border-radius: 5px !important;
            font-size: 14px !important;
            color: #000000 !important;
            background: #fafafa !important;
            box-sizing: border-box !important;
            outline: none !important;
            transition: all 0.2s ease;
        }

        .filtro-grupo input[type=text]:focus,
        .filtro-grupo select:focus {
            border-color: #00bcd4 !important;
            background: #fff !important;
        }

        .filtro-botones {
            display: flex !important;
            flex-direction: row !important;
            gap: 10px !important;
            align-items: flex-end !important;
            flex: 0 0 auto !important;
        }

        .btn-buscar-principal,
        .btn-pdf-principal {
            height: 40px !important;
            padding: 0 20px !important;
            border: none !important;
            border-radius: 5px !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            color: #fff !important;
            cursor: pointer;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 8px !important;
            white-space: nowrap !important;
            text-decoration: none !important;
            box-sizing: border-box !important;
            transition: opacity 0.2s;
        }

        .btn-buscar-principal { background: #00bcd4 !important; }
        .btn-pdf-principal { background: #e63946 !important; }

        .btn-buscar-principal:hover,
        .btn-pdf-principal:hover { opacity: 0.9; }

        /* ── TARJETA Y TABLA DE CLIENTES ── */
        .tabla-card {
            background: #ffffff;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            width: 100%;
            box-sizing: border-box;
        }

        .tabla-card-header {
            margin-bottom: 16px;
        }

        .tabla-titulo {
            font-size: 20px;
            font-weight: 700;
            color: #111;
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 0 6px 0;
        }

        .tabla-titulo .ico-list {
            color: #00bcd4;
            font-size: 22px;
        }

        .tabla-subtitulo {
            font-size: 13px;
            font-style: italic;
            color: #888;
            margin: 0;
        }

        .rep-tabla-container {
            width: 100%;
            overflow-x: auto;
        }

        .rep-tabla-ref {
            width: 100% !important;
            border-collapse: collapse !important;
            text-align: left;
            font-size: 14px;
        }

        .rep-tabla-ref thead tr {
            background-color: #e63946 !important;
        }

        .rep-tabla-ref th {
            color: #ffffff !important;
            padding: 12px 16px !important;
            font-weight: 700 !important;
            font-size: 12px !important;
            text-transform: uppercase !important;
            letter-spacing: 0.5px;
            white-space: nowrap;
            border: none !important;
        }

        .rep-tabla-ref td {
            padding: 14px 16px !important;
            color: #000000 !important;
            font-weight: 500 !important;
            border-bottom: 1px solid #f0f0f0 !important;
            white-space: nowrap;
        }

        .rep-tabla-ref td strong {
            color: #000000 !important;
            font-weight: 600 !important;
        }

        .rep-tabla-ref tbody tr:hover {
            background-color: #f9fbfd;
        }

        .badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        .badge-verde { background: #28a745; color: #fff; }
        .badge-rojo { background: #dc3545; color: #fff; }

        .rep-vacio {
            text-align: center;
            padding: 30px;
            color: #888;
            font-size: 14px;
        }

        /* ── ESTILOS DE PAGINACIÓN BLINDADOS HORIZONTALMENTE ── */
        .paginacion-container {
            display: flex !important;
            flex-direction: row !important;
            justify-content: space-between !important;
            align-items: center !important;
            margin-top: 20px !important;
            padding-top: 16px !important;
            border-top: 1px solid #eaeaea !important;
            font-size: 14px !important;
            color: #666 !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }

        .paginacion-info {
            font-size: 13.5px !important;
            color: #666 !important;
            white-space: nowrap !important;
        }

        .paginacion-botones {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            justify-content: flex-end !important;
            gap: 6px !important;
            margin: 0 !important;
            padding: 0 !important;
            width: auto !important;
        }

        .btn-pag {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            height: 36px !important;
            min-width: 36px !important;
            padding: 0 12px !important;
            margin: 0 !important;
            border: 1px solid #dcdcdc !important;
            background: #ffffff !important;
            color: #555 !important;
            border-radius: 6px !important;
            font-size: 13.5px !important;
            font-weight: 500 !important;
            cursor: pointer !important;
            transition: all 0.2s ease !important;
            outline: none !important;
            box-sizing: border-box !important;
            width: auto !important;
            float: none !important;
        }

        .btn-pag:hover:not(.deshabilitado):not(.activo) {
            border-color: #b0b0b0 !important;
            background-color: #f8f9fa !important;
            color: #222 !important;
        }

        /* Borde y texto rojo para la página activa */
        .btn-pag.activo {
            border-color: #e63946 !important;
            color: #e63946 !important;
            font-weight: 700 !important;
            background: #ffffff !important;
        }

        .btn-pag.deshabilitado {
            color: #ccc !important;
            border-color: #eee !important;
            background: #fafafa !important;
            cursor: not-allowed !important;
        }
    </style>
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <main class="contenido">
        
        <!-- TÍTULO PRINCIPAL -->
        <div class="rep-header-main">
            <span>👤</span> Reporte de Clientes
        </div>

        <!-- TARJETA 1: FILTROS DE BÚSQUEDA -->
        <div class="filtro-card">
            <form method="GET" id="formFiltro" class="filtro-form">
                <div class="filtro-grupo col-select">
                    <label>Filtrar por:</label>
                    <select name="campo" id="campoBuscar">
                        <option value="Nombre"   <?php echo $campo_filtro==='Nombre'   ? 'selected' : ''; ?>>Nombre / Apellido</option>
                        <option value="Cédula"   <?php echo $campo_filtro==='Cédula'   ? 'selected' : ''; ?>>Cédula</option>
                        <option value="Teléfono" <?php echo $campo_filtro==='Teléfono' ? 'selected' : ''; ?>>Teléfono</option>
                        <option value="Correo"   <?php echo $campo_filtro==='Correo'   ? 'selected' : ''; ?>>Correo</option>
                        <option value="Sexo"     <?php echo $campo_filtro==='Sexo'     ? 'selected' : ''; ?>>Sexo</option>
                        <option value="Estado"   <?php echo $campo_filtro==='Estado'   ? 'selected' : ''; ?>>Estado</option>
                    </select>
                </div>

                <div class="filtro-grupo col-input">
                    <label>Valor a buscar:</label>
                    <input type="text"
                           name="buscar"
                           id="inputBuscar"
                           value="<?php echo htmlspecialchars($buscar); ?>"
                           placeholder="Escribe para buscar..."
                           autocomplete="off">
                </div>

                <input type="hidden" name="estado" value="<?php echo htmlspecialchars($filtro_estado); ?>">
                <!-- Campo oculto para controlar la página actual -->
                <input type="hidden" name="p" id="inputPagina" value="<?php echo $pagina; ?>">

                <div class="filtro-botones">
                    <button type="submit" class="btn-buscar-principal">
                        🔍 Buscar
                    </button>
                    <a href="clientes_pdf.php?campo=<?php echo urlencode($campo_filtro); ?>&buscar=<?php echo urlencode($buscar); ?>&estado=<?php echo urlencode($filtro_estado); ?>&p=<?php echo $pagina; ?>"
                       id="btnPdf" class="btn-pdf-principal" target="_blank">
                        📄 Imprimir PDF
                    </a>
                </div>
            </form>
        </div>

        <!-- TARJETA 2: LISTADO, TABLA Y PAGINACIÓN -->
        <div class="tabla-card" id="tablaCard">
            <div class="tabla-card-header">
                <h2 class="tabla-titulo">
                    <span class="ico-list">☰</span> Listado de Clientes
                </h2>
                <p class="tabla-subtitulo" id="tablaSubtitulo">
                    Mostrando <?php echo count($rows); ?> de <?php echo $total_registros; ?> clientes
                </p>
            </div>

            <div class="rep-tabla-container" id="tablaContainer">
                <table class="rep-tabla-ref">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Cédula</th>
                            <th>Correo</th>
                            <th>Teléfono</th>
                            <th>Sexo</th>
                            <th>Membresías</th>
                            <th>Última Membresía</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="8">
                                    <div class="rep-vacio">
                                        🔍 No se encontraron clientes con ese criterio.
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($r['nombre'] . ' ' . $r['apellido']); ?></strong></td>
                                <td><?php echo htmlspecialchars($r['cedula'] ?? '—'); ?></td>
                                <td><?php echo htmlspecialchars($r['correo'] ?? '—'); ?></td>
                                <td><?php echo htmlspecialchars($r['celular'] ?? '—'); ?></td>
                                <td><?php echo htmlspecialchars($r['sexo'] ?? '—'); ?></td>
                                <td style="text-align:center;"><?php echo (int) $r['total_servicios']; ?></td>
                                <td><?php echo $r['ultima_membresia'] ?? '—'; ?></td>
                                <td>
                                    <span class="badge <?php echo strtolower($r['estado']) === 'activo' ? 'badge-verde' : 'badge-rojo'; ?>">
                                        <?php echo htmlspecialchars(ucfirst($r['estado'])); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- BARRA INFERIOR DE PAGINACIÓN -->
                <?php if ($total_registros > 0): ?>
                <div class="paginacion-container">
                    <div class="paginacion-info">
                        Página <?php echo $pagina; ?> de <?php echo $total_paginas; ?> (<?php echo $total_registros; ?> clientes en total)
                    </div>
                    <div class="paginacion-botones">
                        <!-- Botón Anterior -->
                        <?php if ($pagina > 1): ?>
                            <button type="button" class="btn-pag btn-pag-link" data-page="<?php echo $pagina - 1; ?>">‹ Anterior</button>
                        <?php else: ?>
                            <button type="button" class="btn-pag deshabilitado" disabled>‹ Anterior</button>
                        <?php endif; ?>

                        <!-- Números de Página -->
                        <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                            <button type="button" class="btn-pag btn-pag-link <?php echo $i === $pagina ? 'activo' : ''; ?>" data-page="<?php echo $i; ?>">
                                <?php echo $i; ?>
                            </button>
                        <?php endfor; ?>

                        <!-- Botón Siguiente -->
                        <?php if ($pagina < $total_paginas): ?>
                            <button type="button" class="btn-pag btn-pag-link" data-page="<?php echo $pagina + 1; ?>">Siguiente ›</button>
                        <?php else: ?>
                            <button type="button" class="btn-pag deshabilitado" disabled>Siguiente ›</button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </div>

    </main>
</div>

<script src="../../recursos/scripts/dashboard.js"></script>
<script>
    (function () {
        const input = document.getElementById('inputBuscar');
        const form  = document.getElementById('formFiltro');
        const selectCampo = document.getElementById('campoBuscar');
        const inputPagina = document.getElementById('inputPagina');
        const tablaCard   = document.getElementById('tablaCard');
        const btnPdf      = document.getElementById('btnPdf');
        let timer = null;

        function filtrarAJAX() {
            const formData = new FormData(form);
            const params = new URLSearchParams(formData).toString();
            const urlConParams = window.location.pathname + '?' + params;

            // Mantiene la URL sincronizada sin recargar página
            window.history.replaceState(null, '', urlConParams);

            // Sincroniza el botón de impresión en PDF
            if (btnPdf) {
                const campo = encodeURIComponent(selectCampo.value);
                const buscar = encodeURIComponent(input.value.trim());
                const estado = encodeURIComponent(form.querySelector('input[name="estado"]').value || 'Todos');
                const p = encodeURIComponent(inputPagina.value);
                btnPdf.href = `clientes_pdf.php?campo=${campo}&buscar=${buscar}&estado=${estado}&p=${p}`;
            }

            fetch(urlConParams)
                .then(res => res.text())
                .then(html => {
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');

                    const nuevaTablaCard = doc.getElementById('tablaCard');
                    if (nuevaTablaCard && tablaCard) {
                        tablaCard.innerHTML = nuevaTablaCard.innerHTML;
                    }
                })
                .catch(err => console.error('Error al actualizar paginación:', err));
        }

        // Búsqueda fluida (resetea a página 1 al escribir)
        input.addEventListener('input', function () {
            inputPagina.value = 1;
            clearTimeout(timer);
            timer = setTimeout(filtrarAJAX, 300);
        });

        // Cambio de select (resetea a página 1)
        selectCampo.addEventListener('change', function () {
            inputPagina.value = 1;
            filtrarAJAX();
        });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            inputPagina.value = 1;
            filtrarAJAX();
        });

        // Evento Delegado para clics en botones de paginación
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-pag-link');
            if (btn) {
                e.preventDefault();
                const pageTarget = btn.getAttribute('data-page');
                if (pageTarget) {
                    inputPagina.value = pageTarget;
                    filtrarAJAX();
                }
            }
        });
    })();
</script>
</body>
</html>