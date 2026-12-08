CREATE DATABASE IF NOT EXISTS gimnasio;
USE gimnasio;

CREATE TABLE pais (
    id_pais INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(75) NOT NULL,
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo'
);

CREATE TABLE provincia (
    id_provincia INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(75) NOT NULL,
    codigo_postal VARCHAR(25) NOT NULL,
    id_pais INT NOT NULL,
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo',
    CONSTRAINT fk_provincia_pais FOREIGN KEY (id_pais) REFERENCES pais(id_pais)
);

CREATE TABLE ciudad (
    id_ciudad INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    id_provincia INT NOT NULL,
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo',
    CONSTRAINT fk_ciudad_provincia FOREIGN KEY (id_provincia) REFERENCES provincia(id_provincia)
);

CREATE TABLE direccion (
    id_direccion INT PRIMARY KEY AUTO_INCREMENT,
    id_ciudad INT NOT NULL,
    descripcion VARCHAR(150),
    referencia VARCHAR(75),
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo',
    CONSTRAINT fk_direccion_ciudad FOREIGN KEY (id_ciudad) REFERENCES ciudad(id_ciudad)
);

CREATE TABLE persona (
    id_persona INT PRIMARY KEY AUTO_INCREMENT,
    tipo_persona ENUM('Fisica','Juridica') NOT NULL DEFAULT 'Fisica',
    nombre VARCHAR(100) NOT NULL,
    nombre_dos VARCHAR(50) DEFAULT NULL,
    apellido_p VARCHAR(50) DEFAULT NULL,
    apellido_m VARCHAR(50) DEFAULT NULL,
    sexo ENUM('Masculino','Femenino') DEFAULT NULL,
    cedula VARCHAR(15) UNIQUE DEFAULT NULL,
    email VARCHAR(75) DEFAULT NULL,
    fecha_nacimiento DATE DEFAULT NULL,
    id_direccion INT DEFAULT NULL,
    nacionalidad INT DEFAULT NULL,
    estado ENUM('Activo','Inactivo','Eliminado') NOT NULL DEFAULT 'Activo',
    fecha_creacion TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_persona_direccion FOREIGN KEY (id_direccion) REFERENCES direccion(id_direccion),
    CONSTRAINT fk_persona_pais FOREIGN KEY (nacionalidad) REFERENCES pais(id_pais)
);

CREATE TABLE telefono (
    id_telefono INT PRIMARY KEY AUTO_INCREMENT,
    id_persona INT NOT NULL,
    numero VARCHAR(15) NOT NULL,
    tipo ENUM('Celular','Casa','Trabajo','Otro') NOT NULL DEFAULT 'Celular',
    estado ENUM('Activo','Inactivo','Eliminado') NOT NULL DEFAULT 'Activo',
    CONSTRAINT fk_telefono_persona FOREIGN KEY (id_persona) REFERENCES persona(id_persona)
);

CREATE TABLE clientes (
    id_cliente INT PRIMARY KEY AUTO_INCREMENT,
    id_persona INT NOT NULL UNIQUE,
    celular VARCHAR(20) NOT NULL,
    foto VARCHAR(255) DEFAULT NULL,
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_cliente_persona FOREIGN KEY (id_persona) REFERENCES persona(id_persona)
);

CREATE TABLE entrenadores (
    id_entrenador INT PRIMARY KEY AUTO_INCREMENT,
    id_persona INT NOT NULL UNIQUE,
    celular VARCHAR(20) NOT NULL,
    especialidad VARCHAR(100) NOT NULL,
    fecha_contratacion DATE NOT NULL,
    horario ENUM('Mañana','Tarde','Noche') NOT NULL,
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo',
    foto VARCHAR(255) DEFAULT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_entrenador_persona FOREIGN KEY (id_persona) REFERENCES persona(id_persona)
);

CREATE TABLE usuarios (
    id_usuario INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    apellido VARCHAR(100) NOT NULL,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    correo VARCHAR(150) DEFAULT NULL,
    contraseña VARCHAR(255) NOT NULL,
    rol ENUM('Administrador','Recepcionista') NOT NULL,
    estado TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE planes (
    id_plan INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255) DEFAULT NULL,
    precio DECIMAL(10,2) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'Activo',
    foto VARCHAR(255) DEFAULT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp()
);

CREATE TABLE servicios (
    id_servicio INT PRIMARY KEY AUTO_INCREMENT,
    id_plan INT NOT NULL,
    id_cliente INT NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_vencimiento DATE NOT NULL,
    metodo_pago VARCHAR(50) NOT NULL,
    cancelo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    estado ENUM('Activo','Inactivo','Vencido') NOT NULL DEFAULT 'Activo',
    foto VARCHAR(255) DEFAULT NULL,
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_servicio_plan FOREIGN KEY (id_plan) REFERENCES planes(id_plan),
    CONSTRAINT fk_servicio_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente),
    INDEX idx_servicio_cliente_estado (id_cliente, estado),
    INDEX idx_servicio_vencimiento (fecha_vencimiento)
);

CREATE TABLE cuentas_por_cobrar (
    id_cuenta_por_cobrar INT PRIMARY KEY AUTO_INCREMENT,
    id_servicio INT NOT NULL,
    id_cliente INT NOT NULL,
    id_plan INT NOT NULL,
    monto_total DECIMAL(10,2) NOT NULL,
    monto_pagado DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    saldo_pendiente DECIMAL(10,2) NOT NULL,
    periodo_inicio DATE NOT NULL,
    periodo_fin DATE NOT NULL,
    fecha_limite DATE DEFAULT NULL,
    observaciones VARCHAR(255) DEFAULT NULL,
    estado ENUM('Pendiente','Vencida','Pagada') NOT NULL DEFAULT 'Pendiente',
    usuario VARCHAR(100) NOT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cuentas_cobrar_servicio FOREIGN KEY (id_servicio) REFERENCES servicios(id_servicio),
    CONSTRAINT fk_cuentas_cobrar_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente),
    CONSTRAINT fk_cuentas_cobrar_plan FOREIGN KEY (id_plan) REFERENCES planes(id_plan),
    INDEX idx_cxc_servicio (id_servicio)
);

CREATE TABLE cobros (
    id_cobro INT PRIMARY KEY AUTO_INCREMENT,
    id_servicio INT NOT NULL,
    id_cliente INT NOT NULL,
    id_plan INT NOT NULL,
    fecha_cobro DATE NOT NULL,
    metodo_pago ENUM('Efectivo','Tarjeta','Transferencia') NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    periodo_inicio DATE NOT NULL,
    periodo_fin DATE NOT NULL,
    id_cuenta_por_cobrar INT DEFAULT NULL,
    usuario VARCHAR(100) NOT NULL,
    estado ENUM('Aceptado','Anulado') NOT NULL DEFAULT 'Aceptado',
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_cobro_servicio FOREIGN KEY (id_servicio) REFERENCES servicios(id_servicio),
    CONSTRAINT fk_cobro_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente),
    CONSTRAINT fk_cobro_plan FOREIGN KEY (id_plan) REFERENCES planes(id_plan),
    CONSTRAINT fk_cobro_cxc FOREIGN KEY (id_cuenta_por_cobrar) REFERENCES cuentas_por_cobrar(id_cuenta_por_cobrar),
    INDEX idx_cobro_servicio_periodo (id_servicio, periodo_inicio, periodo_fin)
);

CREATE TABLE cxc_pagos (
    id_cxc_pago INT PRIMARY KEY AUTO_INCREMENT,
    id_cuenta INT NOT NULL,
    monto_pago DECIMAL(10,2) NOT NULL,
    metodo_pago ENUM('Efectivo','Tarjeta','Transferencia') NOT NULL,
    fecha_pago DATE NOT NULL,
    id_cobro INT DEFAULT NULL,
    usuario VARCHAR(100) NOT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_cxc_pago_cuenta FOREIGN KEY (id_cuenta) REFERENCES cuentas_por_cobrar(id_cuenta_por_cobrar),
    CONSTRAINT fk_cxc_pago_cobro FOREIGN KEY (id_cobro) REFERENCES cobros(id_cobro),
    INDEX idx_cxc_pago_cuenta (id_cuenta)
);

CREATE TABLE categorias (
    id_categoria INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255),
    estado ENUM('Activo','Inactivo','Eliminado') NOT NULL DEFAULT 'Activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE proveedores (
    id_proveedor INT PRIMARY KEY AUTO_INCREMENT,
    rnc VARCHAR(20) NOT NULL UNIQUE,
    nombre_empresa VARCHAR(150) NOT NULL,
    categoria VARCHAR(50) NOT NULL,
    contacto VARCHAR(100) NOT NULL,
    telefono VARCHAR(20) NOT NULL,
    correo VARCHAR(150) DEFAULT NULL,
    direccion VARCHAR(255) DEFAULT NULL,
    estado ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
    foto VARCHAR(255) DEFAULT NULL,
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp()
);

CREATE TABLE productos (
    id_producto INT PRIMARY KEY AUTO_INCREMENT,
    codigo VARCHAR(50) NOT NULL UNIQUE,
    nombre VARCHAR(150) NOT NULL,
    id_categoria INT NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    precio DECIMAL(10,2) NOT NULL,
    vencimiento DATE DEFAULT NULL,
    estado ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
    foto VARCHAR(255) DEFAULT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_producto_categoria FOREIGN KEY (id_categoria) REFERENCES categorias(id_categoria)
);

CREATE TABLE compras (
    id_compra INT PRIMARY KEY AUTO_INCREMENT,
    id_proveedor INT NOT NULL,
    comprobante VARCHAR(20) NOT NULL,
    tipo_pago VARCHAR(20) NOT NULL,
    fecha DATE NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'Aceptado',
    fecha_reg DATETIME NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_compra_proveedor FOREIGN KEY (id_proveedor) REFERENCES proveedores(id_proveedor)
);

CREATE TABLE compra_detalle (
    id_compra_detalle INT PRIMARY KEY AUTO_INCREMENT,
    id_compra INT NOT NULL,
    id_producto INT NOT NULL,
    nombre_producto VARCHAR(150) NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    cantidad INT NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_compra_detalle_compra FOREIGN KEY (id_compra) REFERENCES compras(id_compra),
    CONSTRAINT fk_compra_detalle_producto FOREIGN KEY (id_producto) REFERENCES productos(id_producto)
);

CREATE TABLE ventas (
    id_venta INT PRIMARY KEY AUTO_INCREMENT,
    id_cliente INT NOT NULL,
    comprobante VARCHAR(20) NOT NULL,
    tipo_pago VARCHAR(30) NOT NULL,
    fecha DATE NOT NULL,
    total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    estado VARCHAR(20) NOT NULL DEFAULT 'Aceptado',
    fecha_registro DATETIME DEFAULT current_timestamp(),
    CONSTRAINT fk_venta_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente)
);

CREATE TABLE venta_detalle (
    id_venta_detalle INT PRIMARY KEY AUTO_INCREMENT,
    id_venta INT NOT NULL,
    id_producto INT NOT NULL,
    nombre_producto VARCHAR(150) NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    cantidad INT NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_venta_detalle_venta FOREIGN KEY (id_venta) REFERENCES ventas(id_venta),
    CONSTRAINT fk_venta_detalle_producto FOREIGN KEY (id_producto) REFERENCES productos(id_producto)
);

CREATE TABLE facturas (
    id_factura INT PRIMARY KEY AUTO_INCREMENT,
    numero VARCHAR(12) UNIQUE DEFAULT NULL,
    id_cliente INT NOT NULL,
    nombre_cliente VARCHAR(200) NOT NULL,
    documento_cliente VARCHAR(20) DEFAULT NULL,
    id_venta INT DEFAULT NULL UNIQUE,
    id_cobro INT DEFAULT NULL UNIQUE,
    fecha_emision DATETIME NOT NULL DEFAULT current_timestamp(),
    subtotal DECIMAL(10,2) NOT NULL,
    impuesto DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(10,2) NOT NULL,
    metodo_pago ENUM('Efectivo','Tarjeta','Transferencia') NOT NULL,
    estado ENUM('Emitida','Anulada') NOT NULL DEFAULT 'Emitida',
    motivo_anulacion VARCHAR(255) DEFAULT NULL,
    fecha_anulacion DATETIME DEFAULT NULL,
    usuario VARCHAR(100) NOT NULL,
    CONSTRAINT fk_factura_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente),
    CONSTRAINT fk_factura_venta FOREIGN KEY (id_venta) REFERENCES ventas(id_venta),
    CONSTRAINT fk_factura_cobro FOREIGN KEY (id_cobro) REFERENCES cobros(id_cobro),
    CONSTRAINT chk_factura_origen CHECK ((id_venta IS NOT NULL) + (id_cobro IS NOT NULL) = 1),
    CONSTRAINT chk_factura_total CHECK (total = subtotal + impuesto),
    INDEX idx_factura_cliente (id_cliente),
    INDEX idx_factura_fecha (fecha_emision)
);

CREATE TABLE factura_detalle (
    id_factura_detalle INT PRIMARY KEY AUTO_INCREMENT,
    id_factura INT NOT NULL,
    id_producto INT DEFAULT NULL,
    id_plan INT DEFAULT NULL,
    descripcion VARCHAR(200) NOT NULL,
    cantidad INT NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_fdetalle_factura FOREIGN KEY (id_factura) REFERENCES facturas(id_factura),
    CONSTRAINT fk_fdetalle_producto FOREIGN KEY (id_producto) REFERENCES productos(id_producto),
    CONSTRAINT fk_fdetalle_plan FOREIGN KEY (id_plan) REFERENCES planes(id_plan),
    CONSTRAINT chk_fdetalle_valores CHECK (cantidad > 0 AND precio_unitario >= 0)
);

CREATE TABLE clases_actividades (
    id_clase_actividad INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    descripcion TEXT,
    categoria VARCHAR(60) NOT NULL,
    duracion_minutos INT NOT NULL DEFAULT 60,
    capacidad_maxima INT NOT NULL DEFAULT 20,
    nivel ENUM('Basico','Intermedio','Avanzado','Todos') NOT NULL DEFAULT 'Todos',
    id_entrenador INT DEFAULT NULL,
    costo_extra DECIMAL(10,2) DEFAULT 0.00,
    foto VARCHAR(255),
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo',
    fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_clases_actividades_entrenador FOREIGN KEY (id_entrenador) REFERENCES entrenadores(id_entrenador)
);

CREATE TABLE horarios_clases (
    id_horario_clase INT PRIMARY KEY AUTO_INCREMENT,
    clase_id INT NOT NULL,
    entrenador_id INT DEFAULT NULL,
    dia_semana ENUM('Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo') NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fin TIME NOT NULL,
    aula VARCHAR(60) DEFAULT NULL,
    cupos_disponibles INT NOT NULL DEFAULT 0,
    estado ENUM('Activo','Inactivo','Cancelado') NOT NULL DEFAULT 'Activo',
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_horario_clase_clase FOREIGN KEY (clase_id) REFERENCES clases_actividades(id_clase_actividad),
    CONSTRAINT fk_horario_clase_entrenador FOREIGN KEY (entrenador_id) REFERENCES entrenadores(id_entrenador)
);

CREATE TABLE reservas_clases (
    id_reserva_clase INT PRIMARY KEY AUTO_INCREMENT,
    cliente_id INT NOT NULL,
    horario_id INT NOT NULL,
    fecha_reserva DATE NOT NULL COMMENT 'Fecha en que el cliente asistira',
    estado ENUM('Pendiente','Confirmada','Cancelada','Asistio','No_Asistio') NOT NULL DEFAULT 'Pendiente',
    observaciones TEXT DEFAULT NULL,
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp(),
    fecha_actualizacion DATETIME NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    CONSTRAINT fk_reserva_clase_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id_cliente),
    CONSTRAINT fk_reserva_clase_horario FOREIGN KEY (horario_id) REFERENCES horarios_clases(id_horario_clase),
    UNIQUE KEY uq_reserva_cliente_horario_fecha (cliente_id, horario_id, fecha_reserva)
) COMMENT='Reservas de clientes a horarios de clases';

CREATE TABLE ejercicios (
    id_ejercicio INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    grupo_muscular ENUM('Pecho','Espalda','Hombros','Biceps','Triceps','Piernas','Gluteos','Abdomen','Cardio','Cuerpo_Completo') NOT NULL,
    descripcion VARCHAR(255) DEFAULT NULL,
    equipo VARCHAR(100) DEFAULT NULL,
    foto VARCHAR(255) DEFAULT NULL,
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp()
);

CREATE TABLE valoraciones_iniciales (
    id_valoracion INT PRIMARY KEY AUTO_INCREMENT,
    id_servicio INT NOT NULL COMMENT 'Membresia del cliente; de aqui se obtiene el cliente',
    id_entrenador INT NOT NULL,
    fecha_valoracion DATE NOT NULL,
    peso_kg DECIMAL(5,2) NOT NULL,
    estatura_cm DECIMAL(5,2) NOT NULL,
    grasa_corporal DECIMAL(4,2) DEFAULT NULL COMMENT 'Porcentaje',
    lesiones TEXT DEFAULT NULL,
    limitaciones_fisicas TEXT DEFAULT NULL,
    condiciones_medicas TEXT DEFAULT NULL,
    medicamentos TEXT DEFAULT NULL,
    observaciones TEXT DEFAULT NULL,
    estado ENUM('Vigente','Reemplazada','Anulada') NOT NULL DEFAULT 'Vigente',
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_valoracion_servicio FOREIGN KEY (id_servicio) REFERENCES servicios(id_servicio),
    CONSTRAINT fk_valoracion_entrenador FOREIGN KEY (id_entrenador) REFERENCES entrenadores(id_entrenador)
);

CREATE TABLE objetivos_cliente (
    id_objetivo INT PRIMARY KEY AUTO_INCREMENT,
    id_valoracion INT NOT NULL,
    tipo_objetivo ENUM('Perdida_Peso','Ganancia_Masa_Muscular','Reduccion_Grasa','Tonificacion','Resistencia','Rehabilitacion','Otro') NOT NULL,
    descripcion VARCHAR(255) DEFAULT NULL,
    peso_meta_kg DECIMAL(5,2) DEFAULT NULL,
    plazo_semanas INT NOT NULL,
    fecha_inicio DATE NOT NULL,
    estado ENUM('En_Progreso','Cumplido','Parcial','No_Cumplido','Cancelado') NOT NULL DEFAULT 'En_Progreso',
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_objetivo_valoracion FOREIGN KEY (id_valoracion) REFERENCES valoraciones_iniciales(id_valoracion)
);

CREATE TABLE rutinas (
    id_rutina INT PRIMARY KEY AUTO_INCREMENT,
    id_objetivo INT NOT NULL,
    id_entrenador INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE DEFAULT NULL,
    observaciones TEXT DEFAULT NULL,
    estado ENUM('Activa','Ajustada','Finalizada','Cancelada') NOT NULL DEFAULT 'Activa',
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp(),
    fecha_actualizacion DATETIME NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    CONSTRAINT fk_rutina_objetivo FOREIGN KEY (id_objetivo) REFERENCES objetivos_cliente(id_objetivo),
    CONSTRAINT fk_rutina_entrenador FOREIGN KEY (id_entrenador) REFERENCES entrenadores(id_entrenador)
);

CREATE TABLE rutina_detalle (
    id_rutina_detalle INT PRIMARY KEY AUTO_INCREMENT,
    id_rutina INT NOT NULL,
    id_ejercicio INT NOT NULL,
    dia_semana ENUM('Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo') NOT NULL,
    orden INT NOT NULL DEFAULT 1,
    series INT NOT NULL,
    repeticiones INT NOT NULL,
    peso_kg DECIMAL(6,2) DEFAULT NULL,
    descanso_segundos INT DEFAULT NULL,
    observaciones VARCHAR(255) DEFAULT NULL,
    CONSTRAINT fk_rutina_detalle_rutina FOREIGN KEY (id_rutina) REFERENCES rutinas(id_rutina),
    CONSTRAINT fk_rutina_detalle_ejercicio FOREIGN KEY (id_ejercicio) REFERENCES ejercicios(id_ejercicio)
);

CREATE TABLE sesiones_entrenamiento (
    id_sesion INT PRIMARY KEY AUTO_INCREMENT,
    id_cliente INT NOT NULL,
    id_entrenador INT NOT NULL,
    id_rutina INT DEFAULT NULL,
    fecha_sesion DATE NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fin TIME NOT NULL,
    estado ENUM('Pendiente','Confirmada','Cancelada','Asistio','No_Asistio') NOT NULL DEFAULT 'Pendiente',
    ajuste_rutina TEXT DEFAULT NULL COMMENT 'Cambios hechos a la rutina durante la sesion',
    observaciones TEXT DEFAULT NULL,
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp(),
    fecha_actualizacion DATETIME NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    CONSTRAINT fk_sesion_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente),
    CONSTRAINT fk_sesion_entrenador FOREIGN KEY (id_entrenador) REFERENCES entrenadores(id_entrenador),
    CONSTRAINT fk_sesion_rutina FOREIGN KEY (id_rutina) REFERENCES rutinas(id_rutina),
    CONSTRAINT chk_sesion_horas CHECK (hora_fin > hora_inicio),
    INDEX idx_sesion_entrenador_fecha (id_entrenador, fecha_sesion),
    INDEX idx_sesion_cliente_fecha (id_cliente, fecha_sesion)
) COMMENT='Sesiones de entrenamiento personalizado entre un entrenador y un socio';

CREATE TABLE seguimientos (
    id_seguimiento INT PRIMARY KEY AUTO_INCREMENT,
    id_rutina INT NOT NULL COMMENT 'De la rutina se obtiene el objetivo y el cliente',
    id_entrenador INT NOT NULL,
    fecha_seguimiento DATE NOT NULL,
    peso_actual_kg DECIMAL(5,2) DEFAULT NULL,
    grasa_corporal DECIMAL(4,2) DEFAULT NULL COMMENT 'Porcentaje',
    resultado ENUM('En_Progreso','Cumplido','Parcial','No_Cumplido') NOT NULL DEFAULT 'En_Progreso',
    decision ENUM('Continuar','Reajustar_Rutina','Renovar_Plan','Cerrar_Plan') NOT NULL DEFAULT 'Continuar',
    observaciones TEXT DEFAULT NULL,
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_seguimiento_rutina FOREIGN KEY (id_rutina) REFERENCES rutinas(id_rutina),
    CONSTRAINT fk_seguimiento_entrenador FOREIGN KEY (id_entrenador) REFERENCES entrenadores(id_entrenador)
);

CREATE TABLE puntos_acceso (
    id_punto_acceso INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(75) NOT NULL,
    ubicacion VARCHAR(150) DEFAULT NULL,
    estado ENUM('Activo','Inactivo','Eliminado') NOT NULL DEFAULT 'Activo',
    fecha_registro DATETIME NOT NULL DEFAULT current_timestamp()
);

CREATE TABLE codigos_qr (
    id_codigo_qr INT PRIMARY KEY AUTO_INCREMENT,
    id_servicio INT NOT NULL,
    codigo VARCHAR(64) NOT NULL UNIQUE,
    estado ENUM('Activo','Inactivo','Eliminado') NOT NULL DEFAULT 'Activo',
    fecha_generacion DATETIME NOT NULL DEFAULT current_timestamp(),
    fecha_desactivacion DATETIME DEFAULT NULL,
    CONSTRAINT fk_qr_servicio FOREIGN KEY (id_servicio) REFERENCES servicios(id_servicio),
    INDEX idx_qr_servicio (id_servicio)
);

CREATE TABLE registro_accesos (
    id_acceso INT PRIMARY KEY AUTO_INCREMENT,
    id_codigo_qr INT DEFAULT NULL,
    codigo_leido VARCHAR(64) NOT NULL,
    id_servicio INT DEFAULT NULL,
    id_cliente INT DEFAULT NULL,
    id_punto_acceso INT NOT NULL,
    resultado ENUM('Permitido','Rechazado') NOT NULL,
    motivo ENUM('Acceso_Valido','Membresia_Vencida','Membresia_Inactiva','Cliente_Inactivo','Codigo_Inactivo','Codigo_Invalido') NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT current_timestamp(),
    CONSTRAINT fk_acceso_qr FOREIGN KEY (id_codigo_qr) REFERENCES codigos_qr(id_codigo_qr),
    CONSTRAINT fk_acceso_servicio FOREIGN KEY (id_servicio) REFERENCES servicios(id_servicio),
    CONSTRAINT fk_acceso_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente),
    CONSTRAINT fk_acceso_punto FOREIGN KEY (id_punto_acceso) REFERENCES puntos_acceso(id_punto_acceso),
    INDEX idx_acceso_cliente_fecha (id_cliente, fecha_hora),
    INDEX idx_acceso_fecha (fecha_hora)
);

CREATE TABLE maquinas (
    id_maquina INT PRIMARY KEY AUTO_INCREMENT,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(100) NOT NULL,
    marca VARCHAR(60) DEFAULT NULL,
    modelo VARCHAR(60) DEFAULT NULL,
    numero_serie VARCHAR(80) DEFAULT NULL,
    ubicacion VARCHAR(100) DEFAULT NULL,
    foto VARCHAR(255) DEFAULT NULL,
    fecha_adquisicion DATE DEFAULT NULL,
    estado_operativo ENUM('Operativa','En_Mantenimiento','Fuera_de_Servicio') NOT NULL DEFAULT 'Operativa',
    estado ENUM('activo','inactivo','eliminado') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    INDEX idx_maquina_operativo (estado_operativo)
);

CREATE TABLE mantenimientos (
    id_mantenimiento INT PRIMARY KEY AUTO_INCREMENT,
    codigo VARCHAR(20) UNIQUE DEFAULT NULL,
    id_maquina INT NOT NULL,
    tipo ENUM('Preventivo','Correctivo') NOT NULL,
    fecha_solicitud DATETIME NOT NULL DEFAULT current_timestamp(),
    descripcion_problema TEXT NOT NULL,
    prioridad ENUM('Baja','Media','Alta','Urgente') NOT NULL DEFAULT 'Media',
    estado ENUM('Pendiente','En_Proceso','Finalizado','Cancelado') NOT NULL DEFAULT 'Pendiente',
    id_usuario_solicita INT NOT NULL,
    id_usuario_asigna INT DEFAULT NULL,
    id_persona_tecnico INT DEFAULT NULL,
    tecnico_nombre VARCHAR(150) NULL,
    fecha_asignacion DATETIME DEFAULT NULL,
    id_usuario_cierra INT DEFAULT NULL,
    motivo_cancelacion VARCHAR(255) DEFAULT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    fecha_actualizacion TIMESTAMP NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    INDEX idx_mant_maquina (id_maquina),
    INDEX idx_mant_estado (estado),
    CONSTRAINT fk_mant_maquina  FOREIGN KEY (id_maquina)          REFERENCES maquinas(id_maquina),
    CONSTRAINT fk_mant_solicita FOREIGN KEY (id_usuario_solicita) REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_mant_asigna   FOREIGN KEY (id_usuario_asigna)   REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_mant_cierra   FOREIGN KEY (id_usuario_cierra)   REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_mant_tecnico  FOREIGN KEY (id_persona_tecnico)  REFERENCES persona(id_persona)
);

CREATE TABLE detalle_mantenimiento (
    id_mantenimiento INT PRIMARY KEY,

    diagnostico TEXT DEFAULT NULL,
    fecha_diagnostico DATETIME DEFAULT NULL,
    costo_estimado DECIMAL(12,2) DEFAULT NULL,

    fecha_inicio DATETIME DEFAULT NULL,
    trabajo_realizado TEXT DEFAULT NULL,
    fecha_finalizacion DATETIME DEFAULT NULL,

    resultado_prueba ENUM('Pendiente','Aprobada','Rechazada') NOT NULL DEFAULT 'Pendiente',
    detalle_prueba TEXT DEFAULT NULL,
    fecha_prueba DATETIME DEFAULT NULL,

    costo_mano_obra DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    observaciones TEXT DEFAULT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    fecha_actualizacion TIMESTAMP NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    CONSTRAINT fk_detmant_mantenimiento FOREIGN KEY (id_mantenimiento)
        REFERENCES mantenimientos(id_mantenimiento) ON DELETE CASCADE
);

CREATE TABLE mantenimiento_repuestos (
    id_repuesto INT PRIMARY KEY AUTO_INCREMENT,
    id_mantenimiento INT NOT NULL,
    tipo ENUM('Repuesto','Herramienta','Material') NOT NULL DEFAULT 'Repuesto',
    descripcion VARCHAR(150) NOT NULL,
    cantidad DECIMAL(10,2) NOT NULL DEFAULT 1,
    costo_unitario DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    fecha_registro TIMESTAMP NOT NULL DEFAULT current_timestamp(),
    INDEX idx_rep_mant (id_mantenimiento),
    CONSTRAINT fk_repuesto_mant FOREIGN KEY (id_mantenimiento)
        REFERENCES mantenimientos(id_mantenimiento) ON DELETE CASCADE
);

CREATE TABLE mantenimiento_seguimiento (
    id_seguimiento BIGINT PRIMARY KEY AUTO_INCREMENT,
    id_mantenimiento INT NOT NULL,
    etapa ENUM('Solicitud','Diagnostico','Asignacion','Repuestos','Ejecucion','Pruebas','Cierre','Cancelacion') NOT NULL,
    tipo_trabajo ENUM('Reparacion','Sustitucion_de_piezas','Lubricacion','Limpieza','Ajuste','Otro') DEFAULT NULL,
    detalle VARCHAR(255) NOT NULL,
    horas_trabajadas DECIMAL(6,2) DEFAULT NULL,
    id_usuario INT NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT current_timestamp(),
    INDEX idx_seg_mant (id_mantenimiento),
    CONSTRAINT fk_seg_mant    FOREIGN KEY (id_mantenimiento) REFERENCES mantenimientos(id_mantenimiento) ON DELETE CASCADE,
    CONSTRAINT fk_seg_usuario FOREIGN KEY (id_usuario)       REFERENCES usuarios(id_usuario)
);

CREATE TABLE auditoria (
    id_auditoria BIGINT PRIMARY KEY AUTO_INCREMENT,
    tabla VARCHAR(64) NOT NULL,
    id_registro INT NOT NULL,
    accion ENUM('INSERT','UPDATE','DELETE') NOT NULL,
    datos_anteriores JSON DEFAULT NULL,
    datos_nuevos JSON DEFAULT NULL,
    usuario VARCHAR(100) NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT current_timestamp(),
    INDEX idx_aud_tabla_registro (tabla, id_registro),
    INDEX idx_aud_usuario (usuario),
    INDEX idx_aud_fecha (fecha_hora)
);

DELIMITER $$
DROP TRIGGER IF EXISTS trg_valoracion_validar_membresia$$
CREATE TRIGGER trg_valoracion_validar_membresia
BEFORE INSERT ON valoraciones_iniciales
FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM servicios
        WHERE id_servicio = NEW.id_servicio
          AND estado = 'Activo'
          AND fecha_vencimiento >= NEW.fecha_valoracion
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'El cliente no tiene una membresia activa';
    END IF;
END$$
DELIMITER ;

CREATE OR REPLACE VIEW v_reservas_detalle AS
SELECT
    r.id_reserva_clase AS id,
    r.estado AS estado,
    r.fecha_reserva AS fecha_reserva,
    r.observaciones AS observaciones,
    r.fecha_registro AS fecha_registro,
    r.fecha_actualizacion AS fecha_actualizacion,
    c.id_cliente AS cliente_id,
    pc.cedula AS cliente_cedula,
    pc.nombre AS cliente_nombre,
    CONCAT_WS(' ', pc.apellido_p, pc.apellido_m) AS cliente_apellido,
    c.celular AS cliente_celular,
    pc.email AS cliente_correo,
    h.id_horario_clase AS horario_id,
    h.dia_semana AS dia_semana,
    h.hora_inicio AS hora_inicio,
    h.hora_fin AS hora_fin,
    h.aula AS aula,
    h.cupos_disponibles AS cupos_disponibles,
    ca.id_clase_actividad AS clase_id,
    ca.nombre AS clase_nombre,
    ca.categoria AS clase_categoria,
    ca.nivel AS clase_nivel,
    ca.duracion_minutos AS duracion_minutos,
    ca.costo_extra AS costo_extra,
    e.id_entrenador AS entrenador_id,
    pe.nombre AS entrenador_nombre,
    CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS entrenador_apellido
FROM reservas_clases r
JOIN clientes c ON r.cliente_id = c.id_cliente
JOIN persona pc ON pc.id_persona = c.id_persona
JOIN horarios_clases h ON r.horario_id = h.id_horario_clase
JOIN clases_actividades ca ON h.clase_id = ca.id_clase_actividad
LEFT JOIN entrenadores e ON h.entrenador_id = e.id_entrenador
LEFT JOIN persona pe ON pe.id_persona = e.id_persona;