<?php
/**
 * Script de inicialización para el sistema de soporte de estética.
 * - Crea la base de datos si no existe
 * - Ejecuta el esquema completo desde database.sql cuando faltan tablas
 * - Reasegura los datos básicos (roles y usuario admin)
 */

require_once '../config/database.php';

function printLine($message) {
    echo $message . "\n";
}

// 1) Asegurar que la base de datos existe
$bootstrapConn = new mysqli(DB_HOST, DB_USER, DB_PASS);
if ($bootstrapConn->connect_error) {
    die('Error de conexión al servidor MySQL: ' . $bootstrapConn->connect_error . "\n");
}

printLine("✔ Conectado al servidor MySQL");
$bootstrapConn->query("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$bootstrapConn->close();
printLine("✔ Base de datos '" . DB_NAME . "' verificada/creada");

// 2) Conectar a la base de datos
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die('No se pudo abrir la base de datos ' . DB_NAME . ': ' . $conn->connect_error . "\n");
}
$conn->set_charset('utf8mb4');

// 3) Detectar si el esquema ya está cargado
$tableCheck = $conn->query("SHOW TABLES LIKE 'usuarios'");
$schemaExists = $tableCheck && $tableCheck->num_rows > 0;

if (!$schemaExists) {
    printLine("⏳ No se detectan tablas. Importando esquema desde database.sql ...");
    $sql = file_get_contents(__DIR__ . '/../database.sql');
    if ($sql === false) {
        die("No se pudo leer database.sql. Verifica permisos.\n");
    }

    if (!$conn->multi_query($sql)) {
        die("Error importando database.sql: " . $conn->error . "\n");
    }

    // Vaciar todos los resultados para finalizar multi_query
    while ($conn->more_results()) {
        $conn->next_result();
        if ($result = $conn->store_result()) {
            $result->free();
        }
    }
    printLine("✔ Esquema cargado correctamente");
} else {
    printLine("ℹ️ Esquema existente detectado, se omite reimportación completa");
}

// 4) Reasegurar datos básicos
$roles = [
    ['Administrador', 'Acceso total al sistema'],
    ['Agente', 'Atiende tickets y chat de clientes'],
    ['Cliente', 'Abre tickets y consulta productos'],
];

foreach ($roles as $rol) {
    $stmt = $conn->prepare("INSERT INTO roles (nombre, descripcion) VALUES (?, ?) ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion)");
    $stmt->bind_param('ss', $rol[0], $rol[1]);
    $stmt->execute();
    $stmt->close();
    printLine("✔ Rol listo: {$rol[0]}");
}

$adminPass = password_hash('admin123', PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO usuarios (nombre_usuario, correo, telefono, contrasenia_hash, nombre_completo, rol_id, estado)
                        VALUES ('admin', 'admin@soporte-estetica.com', '000000000', ?, 'Administrador Estética', 1, 'activo')
                        ON DUPLICATE KEY UPDATE contrasenia_hash = VALUES(contrasenia_hash), estado = 'activo', rol_id = 1");
$stmt->bind_param('s', $adminPass);
$stmt->execute();
$stmt->close();
printLine("✔ Usuario admin disponible (usuario: admin / contraseña: admin123)");

printLine("\n✅ Inicialización finalizada. Puedes iniciar sesión en /proyecto_inventario/login.php");

$conn->close();
