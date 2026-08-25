<style>
/* ── RESET CONTENIDO ── */
.reporte-wrap { padding: 24px; max-width: 100%; }

/* ── ENCABEZADO ── */
.rep-header { display:flex; align-items:center; gap:12px; margin-bottom:22px; }
.rep-header h1 { font-size:24px; font-weight:700; color:#1a1a2e; margin:0; display:flex; align-items:center; gap:10px; }
.rep-header h1 span.ico { font-size:28px; }

/* ── PANEL FILTROS ── */
.rep-filtros {
    background:#fff; border-radius:10px; padding:18px 20px;
    box-shadow:0 1px 6px rgba(0,0,0,.08); margin-bottom:22px;
    display:flex; flex-wrap:wrap; gap:16px; align-items:flex-end;
}
.rep-filtros .campo-filtro { display:flex; flex-direction:column; gap:5px; }
.rep-filtros label { font-size:12px; font-weight:600; color:#555; text-transform:uppercase; letter-spacing:.5px; }
.rep-filtros input[type=text],
.rep-filtros input[type=date],
.rep-filtros select {
    padding:8px 12px; border:1px solid #ddd; border-radius:7px;
    font-size:13px; color:#333; background:#fff; min-width:180px;
}
.rep-filtros input[type=text] { min-width:280px; }
.btn-buscar {
    padding:9px 22px; background:#2a9d8f; color:#fff; border:none;
    border-radius:7px; font-size:13px; font-weight:600; cursor:pointer;
    display:flex; align-items:center; gap:6px;
}
.btn-pdf {
    padding:9px 22px; background:#e63946; color:#fff; border:none;
    border-radius:7px; font-size:13px; font-weight:600; cursor:pointer;
    display:flex; align-items:center; gap:6px; text-decoration:none;
}
.btn-buscar:hover { background:#21867a; }
.btn-pdf:hover    { background:#c0392b; }

/* ── TARJETAS RESUMEN ── */
.rep-cards { display:flex; gap:14px; flex-wrap:wrap; margin-bottom:22px; }
.rep-card {
    background:#fff; border-radius:10px; padding:14px 20px; min-width:160px;
    box-shadow:0 1px 5px rgba(0,0,0,.09); border-left:4px solid #2a9d8f;
}
.rep-card.azul   { border-color:#2f6fed; }
.rep-card.rojo   { border-color:#e63946; }
.rep-card.verde  { border-color:#28a745; }
.rep-card.naranja{ border-color:#e67e22; }
.rep-card .etq   { font-size:11px; text-transform:uppercase; letter-spacing:.6px; color:#888; display:block; margin-bottom:4px; }
.rep-card .val   { font-size:22px; font-weight:700; color:#1a1a2e; }
.rep-card.azul   .val { color:#2f6fed; }
.rep-card.rojo   .val { color:#e63946; }
.rep-card.verde  .val { color:#28a745; }
.rep-card.naranja .val{ color:#e67e22; }

/* ── PANEL TABLA ── */
.rep-tabla-panel {
    background:#fff; border-radius:10px;
    box-shadow:0 1px 6px rgba(0,0,0,.08); overflow:hidden;
}
.rep-tabla-titulo {
    display:flex; align-items:center; justify-content:space-between;
    padding:16px 20px; border-bottom:1px solid #eee;
}
.rep-tabla-titulo h2 { font-size:16px; font-weight:700; color:#1a1a2e; margin:0; display:flex; align-items:center; gap:8px; }
.rep-tabla-titulo .conteo { font-size:13px; color:#888; }

/* ── TABLA ── */
.rep-tabla { width:100%; border-collapse:collapse; }
.rep-tabla thead tr { background:#0097a7; }
.rep-tabla thead th {
    padding:11px 14px; text-align:left; font-size:12px;
    font-weight:700; color:#fff; text-transform:uppercase; letter-spacing:.5px;
    white-space:nowrap;
}
.rep-tabla tbody tr { border-bottom:1px solid #f0f0f0; transition:background .12s; }
.rep-tabla tbody tr:hover { background:#f7fdfd; }
.rep-tabla tbody td { padding:10px 14px; font-size:13px; color:#333; }
.rep-tabla tfoot td {
    padding:11px 14px; font-weight:700; font-size:13px;
    background:#f8f8f8; border-top:2px solid #eee;
}

/* ── BADGES ── */
.badge { display:inline-block; padding:3px 12px; border-radius:20px; font-size:11px; font-weight:700; color:#fff; }
.badge-plan    { background:#2f6fed; }
.badge-verde   { background:#28a745; }
.badge-rojo    { background:#e63946; }
.badge-naranja { background:#e67e22; }
.badge-amarillo{ background:#f39c12; color:#fff; }
.badge-gris    { background:#6c757d; }

/* ── PAGINACIÓN ── */
.paginacion-contenedor { display:flex; align-items:center; justify-content:space-between; padding:14px 20px; border-top:1px solid #eee; }
.paginacion-lista { display:flex; list-style:none; margin:0; padding:0; gap:4px; }
.paginacion-lista li a, .paginacion-lista li span { display:inline-block; padding:6px 14px; border-radius:6px; border:1px solid #ddd; font-size:13px; color:#333; text-decoration:none; background:#fff; }
.paginacion-lista li a:hover { background:#e8f8f7; border-color:#2a9d8f; color:#2a9d8f; }
.paginacion-lista li.activo span { background:#e63946; color:#fff; border-color:#e63946; font-weight:700; }
.paginacion-lista li.deshabilitado span { color:#bbb; background:#f9f9f9; }

/* ── AVISO SIN DATOS ── */
.rep-vacio { text-align:center; padding:40px 20px; color:#aaa; font-size:14px; }
.rep-vacio .ico { font-size:36px; display:block; margin-bottom:10px; }
</style>