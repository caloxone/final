
 -- ============================================
 -- SISTEMA DE ATENCIÓN AL CLIENTE - PRODUCTOS DE ESTÉTICA
 -- Esquema SQL compatible con MySQL / MariaDB
 -- Incluye soporte, catálogo de productos, inventario y compras
 -- ============================================
 
 CREATE DATABASE IF NOT EXISTS soporte_estetica;
 USE soporte_estetica;
 
 SET FOREIGN_KEY_CHECKS = 0;
 
 -- ---------------------------------------------------------
 -- 1. SEGURIDAD Y USUARIOS
 -- ---------------------------------------------------------
 
 CREATE TABLE IF NOT EXISTS roles (
   id INT AUTO_INCREMENT PRIMARY KEY,
   nombre VARCHAR(50) NOT NULL UNIQUE,
   descripcion TEXT
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS usuarios (
   id INT AUTO_INCREMENT PRIMARY KEY,
   nombre_usuario VARCHAR(50) NOT NULL UNIQUE,
   correo VARCHAR(120) NOT NULL UNIQUE,
   telefono VARCHAR(20),
   contrasenia_hash VARCHAR(255) NOT NULL,
   nombre_completo VARCHAR(120),
   rol_id INT NOT NULL,
   estado ENUM('activo','inactivo') DEFAULT 'activo',
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (rol_id) REFERENCES roles(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS password_resets (
   id INT AUTO_INCREMENT PRIMARY KEY,
   usuario_id INT NOT NULL,
   token VARCHAR(255) NOT NULL,
   fecha_expiracion DATETIME NOT NULL,
   usado TINYINT(1) DEFAULT 0,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 -- ---------------------------------------------------------
 -- 2. CATÁLOGO Y PRODUCTOS ESTÉTICOS (para tickets)
 -- ---------------------------------------------------------
 
 CREATE TABLE IF NOT EXISTS categorias_productos (
   id INT AUTO_INCREMENT PRIMARY KEY,
   nombre VARCHAR(80) NOT NULL,
   descripcion TEXT,
   slug VARCHAR(80) UNIQUE
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS productos_esteticos (
   id INT AUTO_INCREMENT PRIMARY KEY,
   codigo VARCHAR(30) UNIQUE,
   nombre VARCHAR(150) NOT NULL,
   marca VARCHAR(80),
   tipo VARCHAR(80),
   descripcion TEXT,
   uso_estetico TEXT,
   contraindicaciones TEXT,
   tipo_piel ENUM('seca','mixta','grasa','sensible','todas') DEFAULT 'todas',
   precio DECIMAL(12,2) DEFAULT 0,
   stock INT DEFAULT 0,
   alerta_stock_minimo INT DEFAULT 0,
   categoria_id INT,
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (categoria_id) REFERENCES categorias_productos(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS productos_media (
   id INT AUTO_INCREMENT PRIMARY KEY,
   producto_id INT NOT NULL,
   url VARCHAR(255) NOT NULL,
   tipo ENUM('imagen','video') DEFAULT 'imagen',
   titulo VARCHAR(150),
   FOREIGN KEY (producto_id) REFERENCES productos_esteticos(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 -- ---------------------------------------------------------
 -- 3. TICKETS Y MENSAJES
 -- ---------------------------------------------------------
 
 CREATE TABLE IF NOT EXISTS tickets (
   id INT AUTO_INCREMENT PRIMARY KEY,
   codigo VARCHAR(20) NOT NULL UNIQUE,
   usuario_id INT NOT NULL,
   agente_id INT NULL,
   producto_id INT NULL,
   tipo ENUM('consulta','reclamo','soporte') NOT NULL,
   prioridad ENUM('alta','media','baja') DEFAULT 'media',
   estado ENUM('pendiente','en_proceso','resuelto','cerrado','reabierto') DEFAULT 'pendiente',
   canal ENUM('web','chat','whatsapp','email') DEFAULT 'web',
   asunto VARCHAR(200) NOT NULL,
   descripcion TEXT,
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   fecha_cierre TIMESTAMP NULL,
   FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
   FOREIGN KEY (agente_id) REFERENCES usuarios(id),
   FOREIGN KEY (producto_id) REFERENCES productos_esteticos(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS ticket_mensajes (
   id INT AUTO_INCREMENT PRIMARY KEY,
   ticket_id INT NOT NULL,
   remitente_id INT NOT NULL,
   mensaje TEXT,
   tipo_mensaje ENUM('texto','sistema') DEFAULT 'texto',
   visible_para_cliente TINYINT(1) DEFAULT 1,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (ticket_id) REFERENCES tickets(id),
   FOREIGN KEY (remitente_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS ticket_adjuntos (
   id INT AUTO_INCREMENT PRIMARY KEY,
   mensaje_id INT NOT NULL,
   archivo VARCHAR(255) NOT NULL,
   tipo VARCHAR(50),
   tamano INT,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (mensaje_id) REFERENCES ticket_mensajes(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS ticket_eventos (
   id INT AUTO_INCREMENT PRIMARY KEY,
   ticket_id INT NOT NULL,
   usuario_id INT,
   evento VARCHAR(100) NOT NULL,
   detalle TEXT,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (ticket_id) REFERENCES tickets(id),
   FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 -- ---------------------------------------------------------
 -- 4. CHAT Y CALIFICACIONES
 -- ---------------------------------------------------------
 
 CREATE TABLE IF NOT EXISTS chat_sesiones (
   id INT AUTO_INCREMENT PRIMARY KEY,
   ticket_id INT,
   usuario_id INT,
   agente_id INT,
   estado ENUM('abierto','cerrado') DEFAULT 'abierto',
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (ticket_id) REFERENCES tickets(id),
   FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
   FOREIGN KEY (agente_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS chat_mensajes (
   id INT AUTO_INCREMENT PRIMARY KEY,
   sesion_id INT NOT NULL,
   remitente_id INT NOT NULL,
   mensaje TEXT,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (sesion_id) REFERENCES chat_sesiones(id),
   FOREIGN KEY (remitente_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS calificaciones (
   id INT AUTO_INCREMENT PRIMARY KEY,
   ticket_id INT NOT NULL,
   usuario_id INT NOT NULL,
   estrellas INT CHECK (estrellas BETWEEN 1 AND 5),
   comentario TEXT,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (ticket_id) REFERENCES tickets(id),
   FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS notificaciones (
   id INT AUTO_INCREMENT PRIMARY KEY,
   usuario_id INT NOT NULL,
   titulo VARCHAR(150) NOT NULL,
   mensaje TEXT,
   leido TINYINT(1) DEFAULT 0,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS faq (
   id INT AUTO_INCREMENT PRIMARY KEY,
   pregunta VARCHAR(255) NOT NULL,
   respuesta TEXT NOT NULL,
   categoria VARCHAR(100),
   orden INT DEFAULT 0
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 -- ---------------------------------------------------------
 -- 5. INVENTARIO Y COMPRAS (tablas que usan los módulos de inventario)
 -- ---------------------------------------------------------
 
 CREATE TABLE IF NOT EXISTS categorias (
   id INT AUTO_INCREMENT PRIMARY KEY,
   nombre VARCHAR(100) NOT NULL UNIQUE,
   descripcion TEXT,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS unidades (
   id INT AUTO_INCREMENT PRIMARY KEY,
   nombre VARCHAR(50) NOT NULL,
   abreviacion VARCHAR(10) NOT NULL,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS materiales (
   id INT AUTO_INCREMENT PRIMARY KEY,
   codigo VARCHAR(50) UNIQUE,
   nombre VARCHAR(150) NOT NULL UNIQUE,
   marca VARCHAR(80),
   categoria_id INT,
   unidad_base_id INT,
   alerta_stock_minimo DECIMAL(12,2) DEFAULT 0,
   es_perecedero TINYINT(1) DEFAULT 0,
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (categoria_id) REFERENCES categorias(id),
   FOREIGN KEY (unidad_base_id) REFERENCES unidades(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS almacenes (
   id INT AUTO_INCREMENT PRIMARY KEY,
   nombre VARCHAR(120) NOT NULL,
   tipo ENUM('central','obra') DEFAULT 'central',
   zona VARCHAR(50),
   direccion VARCHAR(255),
   usuario_responsable_id INT,
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (usuario_responsable_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS inventario_stock (
   almacen_id INT NOT NULL,
   material_id INT NOT NULL,
   cantidad DECIMAL(14,2) DEFAULT 0,
   costo_promedio DECIMAL(14,2) DEFAULT 0,
   PRIMARY KEY (almacen_id, material_id),
   FOREIGN KEY (almacen_id) REFERENCES almacenes(id),
   FOREIGN KEY (material_id) REFERENCES materiales(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS proyectos (
   id INT AUTO_INCREMENT PRIMARY KEY,
   codigo VARCHAR(50) UNIQUE,
   nombre VARCHAR(150) NOT NULL,
   estado ENUM('activo','pausado','finalizado') DEFAULT 'activo',
   residente_usuario_id INT,
   almacen_id INT,
   presupuesto_limite DECIMAL(14,2),
   fecha_inicio DATE NULL,
   fecha_fin DATE NULL,
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (residente_usuario_id) REFERENCES usuarios(id),
   FOREIGN KEY (almacen_id) REFERENCES almacenes(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS movimientos (
   id INT AUTO_INCREMENT PRIMARY KEY,
   almacen_id INT NOT NULL,
   proyecto_id INT,
   usuario_id INT NOT NULL,
   tipo VARCHAR(50) NOT NULL,
   documento_referencia VARCHAR(100),
   comentarios TEXT,
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (almacen_id) REFERENCES almacenes(id),
   FOREIGN KEY (proyecto_id) REFERENCES proyectos(id),
   FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS detalle_movimientos (
   id INT AUTO_INCREMENT PRIMARY KEY,
   movimiento_id INT NOT NULL,
   material_id INT NOT NULL,
   cantidad DECIMAL(12,2) NOT NULL,
   costo_unitario DECIMAL(12,2) DEFAULT 0,
   costo_total DECIMAL(12,2) DEFAULT 0,
   FOREIGN KEY (movimiento_id) REFERENCES movimientos(id),
   FOREIGN KEY (material_id) REFERENCES materiales(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS proveedores (
   id INT AUTO_INCREMENT PRIMARY KEY,
   razon_social VARCHAR(150) NOT NULL,
   nit VARCHAR(50),
   telefono VARCHAR(30),
   es_formal TINYINT(1) DEFAULT 1,
   creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS ordenes_compra (
   id INT AUTO_INCREMENT PRIMARY KEY,
   codigo VARCHAR(50) UNIQUE,
   proveedor_id INT NOT NULL,
   estado ENUM('borrador','aprobada','recepcionada','cancelada') DEFAULT 'borrador',
   monto_total DECIMAL(14,2) DEFAULT 0,
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (proveedor_id) REFERENCES proveedores(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS detalle_ordenes (
   id INT AUTO_INCREMENT PRIMARY KEY,
   orden_compra_id INT NOT NULL,
   material_id INT NOT NULL,
   cantidad_solicitada DECIMAL(12,2) NOT NULL,
   precio_pactado DECIMAL(12,2) DEFAULT 0,
   FOREIGN KEY (orden_compra_id) REFERENCES ordenes_compra(id),
   FOREIGN KEY (material_id) REFERENCES materiales(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS facturas_compra (
   id INT AUTO_INCREMENT PRIMARY KEY,
   orden_compra_id INT NOT NULL,
   numero_factura VARCHAR(80) NOT NULL,
   monto_factura DECIMAL(14,2) DEFAULT 0,
   fecha_recepcion DATE,
   observaciones TEXT,
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (orden_compra_id) REFERENCES ordenes_compra(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 CREATE TABLE IF NOT EXISTS transferencias (
   id INT AUTO_INCREMENT PRIMARY KEY,
   almacen_origen_id INT NOT NULL,
   almacen_destino_id INT NOT NULL,
   estado ENUM('pendiente','en_transito','recibido','rechazado') DEFAULT 'pendiente',
   fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
   fecha_recepcion TIMESTAMP NULL,
   FOREIGN KEY (almacen_origen_id) REFERENCES almacenes(id),
   FOREIGN KEY (almacen_destino_id) REFERENCES almacenes(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 
 -- ---------------------------------------------------------
 -- 6. DATOS BÁSICOS
 -- ---------------------------------------------------------
 INSERT INTO roles (nombre, descripcion) VALUES
   ('Administrador', 'Acceso total al sistema'),
   ('Agente', 'Atiende tickets y chat de clientes'),
   ('Cliente', 'Abre tickets y consulta productos')
 ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion);
 
 -- Usuario admin por defecto
 INSERT INTO usuarios (nombre_usuario, correo, telefono, contrasenia_hash, nombre_completo, rol_id, estado)
 VALUES ('admin', 'admin@soporte-estetica.com', '000000000',
         '$2y$10$pECbZkvyHDmDhTmUj8X7Y.1EoIqiXs21NZGi99ZTSdKCbDL.LWiCq',
         'Administrador Estética', 1, 'activo')
 ON DUPLICATE KEY UPDATE contrasenia_hash = VALUES(contrasenia_hash), estado = 'activo', rol_id = 1;
 
 -- Catálogo inicial para módulos de inventario
 INSERT INTO categorias (nombre, descripcion) VALUES
   ('Cosméticos', 'Productos de estética y cosmética'),
   ('Insumos', 'Consumibles generales')
 ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion);
 
 INSERT INTO unidades (nombre, abreviacion) VALUES
   ('Unidad', 'u'),
   ('Mililitro', 'ml'),
   ('Gramo', 'g')
 ON DUPLICATE KEY UPDATE abreviacion = VALUES(abreviacion);
 
 INSERT INTO proveedores (razon_social, nit, telefono, es_formal) VALUES
   ('Proveedor Demo', '1234567', '70000000', 1)
 ON DUPLICATE KEY UPDATE nit = VALUES(nit), telefono = VALUES(telefono);
 
 INSERT INTO almacenes (nombre, tipo, zona, direccion) VALUES
   ('Central Estética', 'central', 'principal', 'Calle Demo 123')
 ON DUPLICATE KEY UPDATE direccion = VALUES(direccion);
 
 INSERT INTO materiales (codigo, nombre, marca, categoria_id, unidad_base_id, alerta_stock_minimo, es_perecedero)
 SELECT 'MAT-BASE-001', 'Gel Facial', 'Demo', c.id, u.id, 5, 0
 FROM categorias c, unidades u
 WHERE c.nombre = 'Cosméticos' AND u.nombre = 'Unidad'
 ON DUPLICATE KEY UPDATE marca = VALUES(marca), alerta_stock_minimo = VALUES(alerta_stock_minimo);
 
 -- Stock base para que el dashboard no quede vacío
 INSERT INTO inventario_stock (almacen_id, material_id, cantidad, costo_promedio)
 SELECT a.id, m.id, 20, 50
 FROM almacenes a, materiales m
 WHERE a.nombre = 'Central Estética' AND m.codigo = 'MAT-BASE-001'
 ON DUPLICATE KEY UPDATE cantidad = VALUES(cantidad), costo_promedio = VALUES(costo_promedio);
 
 SET FOREIGN_KEY_CHECKS = 1;
