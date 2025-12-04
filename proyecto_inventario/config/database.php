<?php
 // Configuración de la base de datos
 define('DB_HOST', 'localhost');
 define('DB_USER', 'root');
 define('DB_PASS', '');
 // Base de datos del sistema de atención al cliente de estética
 define('DB_NAME', 'soporte_estetica');
 // Último error de conexión para mostrar mensajes en la UI
 $DB_LAST_ERROR = null;
 
 // Lee el archivo SQL del esquema (prioriza el completo en install/ y luego el base en la raíz)
 function readSchemaSQL()
 {
     $possiblePaths = [
         __DIR__ . '/../install/full_schema.sql',
         __DIR__ . '/../database.sql',
     ];
 
     foreach ($possiblePaths as $path) {
         if (is_readable($path)) {
             $contents = @file_get_contents($path);
             if ($contents !== false) {
                 return $contents;
             }
         }
     }
 
     return false;
 }
 
 // Inicializa la base de datos cuando no existe para que el dashboard cargue sin pasos manuales
 function bootstrapDatabaseSchema() {
     global $DB_LAST_ERROR;
 
     $serverConn = @new mysqli(DB_HOST, DB_USER, DB_PASS);
     if ($serverConn->connect_error) {
         $DB_LAST_ERROR = "No se pudo conectar al servidor MySQL: " . $serverConn->connect_error;
         return false;
     }
 
     // Crear base de datos si no existe
     if (!$serverConn->query("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
         $DB_LAST_ERROR = "No se pudo crear la base de datos: " . $serverConn->error;
         $serverConn->close();
         return false;
     }
     $serverConn->close();
 
     $schemaConn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
     if ($schemaConn->connect_error) {
         $DB_LAST_ERROR = "No se pudo abrir la base de datos recién creada: " . $schemaConn->connect_error;
         return false;
     }
     $schemaConn->set_charset('utf8mb4');
 
     $sql = readSchemaSQL();
     if ($sql === false) {
         $DB_LAST_ERROR = "No se pudo leer ningún archivo de esquema (install/full_schema.sql o database.sql)";
         $schemaConn->close();
         return false;
     }
 
     // Ejecuta todas las sentencias en orden respetando posibles conjuntos de resultados intermedios
     if (!$schemaConn->multi_query($sql)) {
         $DB_LAST_ERROR = "Error importando el esquema: " . $schemaConn->error;
         $schemaConn->close();
         return false;
     }
 
     do {
         if ($result = $schemaConn->store_result()) {
             $result->free();
         }
     } while ($schemaConn->more_results() && $schemaConn->next_result());
 
     // Si quedó algún error en multi_query, lo registramos
     if ($schemaConn->errno) {
         $DB_LAST_ERROR = "Error importando el esquema: " . $schemaConn->error;
         $schemaConn->close();
         return false;
     }
 
     $schemaConn->close();
     return true;
 }
 
 // Conexión a la base de datos
 function getDBConnection() {
     global $DB_LAST_ERROR;
 
     try {
         $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
         if ($conn->connect_error) {
             // Si la base de datos no existe, intentamos crearla automáticamente
             if ($conn->connect_errno === 1049) {
                 if (bootstrapDatabaseSchema()) {
                     $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
                 }
             }
         }
 
         if (isset($conn) && !$conn->connect_error) {
             $conn->set_charset("utf8mb4");
             return $conn;
         }
 
         $DB_LAST_ERROR = "No se pudo conectar con la base de datos: " . ($conn->connect_error ?? 'Error desconocido');
         return null;
     } catch (Exception $e) {
         $DB_LAST_ERROR = "Error de conexión: " . $e->getMessage();
         return null;
     }
 }
 
 // Obtener el último error de conexión (para mostrar alertas amigables)
 function getDBError()
 {
     global $DB_LAST_ERROR;
     return $DB_LAST_ERROR;
 }
 
 // Función para ejecutar consultas (compatibles con servidores sin mysqlnd)
 function executeQuery($query, $params = []) {
     global $DB_LAST_ERROR;
 
     $conn = getDBConnection();
 
     if (!$conn) {
         return null;
     }
 
     // Consultas simples
     if (empty($params)) {
         $result = $conn->query($query);
         if ($result === false) {
             $DB_LAST_ERROR = "Error al ejecutar consulta: " . $conn->error;
             $conn->close();
             return null;
         }
 
         $conn->close();
         return $result;
     }
 
     // Consultas preparadas con detección automática de tipos
     $stmt = $conn->prepare($query);
     if (!$stmt) {
         $DB_LAST_ERROR = "Error al preparar consulta: " . $conn->error;
         $conn->close();
         return null;
     }
 
     $types = '';
     foreach ($params as $param) {
         if (is_int($param)) {
             $types .= 'i';
         } elseif (is_float($param) || is_double($param)) {
             $types .= 'd';
         } else {
             $types .= 's';
         }
     }
 
     if (!$stmt->bind_param($types, ...$params)) {
         $DB_LAST_ERROR = "Error al asociar parámetros: " . $stmt->error;
         $stmt->close();
         $conn->close();
         return null;
     }
 
     if (!$stmt->execute()) {
         $DB_LAST_ERROR = "Error al ejecutar consulta preparada: " . $stmt->error;
         $stmt->close();
         $conn->close();
         return null;
     }
 
     // Si la consulta no devuelve resultados (INSERT/UPDATE/DELETE), regresamos filas afectadas
     if ($stmt->field_count === 0) {
         $affected = $stmt->affected_rows;
         $stmt->close();
         $conn->close();
         return $affected;
     }
 
     // Compatibilidad cuando mysqlnd no está disponible (get_result no existe)
     $metadata = $stmt->result_metadata();
     if (!$metadata) {
         $DB_LAST_ERROR = "No se pudo obtener el resultado de la consulta preparada.";
         $stmt->close();
         $conn->close();
         return null;
     }
 
     $row = [];
     $bindFields = [];
     while ($field = $metadata->fetch_field()) {
         $bindFields[] = &$row[$field->name];
     }
     $metadata->free();
 
     if (!call_user_func_array([$stmt, 'bind_result'], $bindFields)) {
         $DB_LAST_ERROR = "No se pudieron asociar los resultados de la consulta preparada.";
         $stmt->close();
         $conn->close();
         return null;
     }
 
     $rows = [];
     while ($stmt->fetch()) {
         // Copia de los valores actuales antes del siguiente fetch
         $current = [];
         foreach ($row as $key => $value) {
             $current[$key] = $value;
         }
         $rows[] = $current;
     }
 
     $stmt->close();
     $conn->close();
 
     // Devolvemos un arreglo de filas asociativas para mantener el mismo contrato
     return $rows;
 }
 
 // Función para obtener un solo registro
 function getSingleRecord($query, $params = []) {
     global $DB_LAST_ERROR;
 
     $result = executeQuery($query, $params);
 
     if (is_array($result)) {
         return $result[0] ?? null;
     }
 
     if ($result instanceof mysqli_result && $result->num_rows > 0) {
         return $result->fetch_assoc();
     }
 
     // Cuando la consulta fue exitosa pero no devolvió un conjunto de resultados (por ejemplo, UPDATE usado por error),
     // evitamos errores fatales y registramos un mensaje amigable.
     if (!($result instanceof mysqli_result) && $result !== null) {
         $DB_LAST_ERROR = $DB_LAST_ERROR ?? 'La consulta no devolvió registros. Verifica que sea un SELECT.';
     }
 
     return null;
 }
 
 // Función para obtener múltiples registros
 function getMultipleRecords($query, $params = []) {
     $result = executeQuery($query, $params);
 
     if (is_array($result)) {
         return $result;
     }
 
     $records = [];
     if ($result) {
         while ($row = $result->fetch_assoc()) {
             $records[] = $row;
         }
     }
 
     return $records;
 }
  ?>
 