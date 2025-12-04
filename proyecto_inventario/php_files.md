diff --git a/proyecto_inventario/install/updated_files.md b/proyecto_inventario/install/updated_files.md
new file mode 100644
index 0000000000000000000000000000000000000000..896436dee016b03d62eaf5d99f7a94992f27880a
--- /dev/null
    b/proyecto_inventario/install/updated_files.md
@@ -0,0  1,3817 @@
 # Archivos actualizados
 Este documento reúne los archivos solicitados en formato de Markdown para copiarlos directamente.
 
 ## config/database.php
 
 ```php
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
  
 
 ```
 
 ## config/auth.php
 
 ```php
 <?php
 session_start();
 
 // Verificar si el usuario está autenticado
 function isAuthenticated() {
     return isset($_SESSION['usuario_id']) && isset($_SESSION['usuario_nombre']);
 }
 
 // Requerir autenticación
 function requireAuth() {
     if (!isAuthenticated()) {
         header('Location: /proyecto_inventario/login.php');
         exit();
     }
 }
 
 // Obtener información del usuario actual
 function getCurrentUser() {
     if (!isAuthenticated()) {
         return null;
     }
 
     return getSingleRecord(
         "SELECT u.*, r.nombre as rol_nombre FROM usuarios u
          JOIN roles r ON u.rol_id = r.id
          WHERE u.id = ? AND u.estado = 'activo'",
         [$_SESSION['usuario_id']]
     );
 }
 
 // Verificar permisos por rol
 function hasRole($roles) {
     $user = getCurrentUser();
     if (!$user) return false;
     
     if (is_array($roles)) {
         return in_array($user['rol_nombre'], $roles);
     }
     return $user['rol_nombre'] === $roles;
 }
 
 // Cerrar sesión
 function logout() {
     session_unset();
     session_destroy();
     header('Location: /proyecto_inventario/login.php');
     exit();
 }
 ?>
 
 
 ```
 
 ## index.php
 
 ```php
 <?php
 require_once 'includes/header.php';
 
 function fetchScalar($query, $field = 'total', $default = 0) {
     $row = getSingleRecord($query);
     return ($row !== null && isset($row[$field])) ? $row[$field] : $default;
 }
 
 // Estadísticas generales
 $stats = [
     'productos' => fetchScalar("SELECT COUNT(*) AS total FROM productos_esteticos"),
     'tickets_abiertos' => fetchScalar("SELECT COUNT(*) AS total FROM tickets WHERE estado IN ('pendiente','en_proceso','reabierto')"),
     'tickets_resueltos_mes' => fetchScalar("SELECT COUNT(*) AS total FROM tickets WHERE estado IN ('resuelto','cerrado') AND fecha_creacion >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
     'satisfaccion' => fetchScalar("SELECT ROUND(AVG(estrellas),1) AS promedio FROM calificaciones", 'promedio', 0),
 ];
 
 // Chequeos de arranque para los módulos del menú
 $checks_inicio = [
     'categorias' => (int)fetchScalar("SELECT COUNT(*) AS total FROM categorias"),
     'unidades' => (int)fetchScalar("SELECT COUNT(*) AS total FROM unidades"),
     'materiales' => (int)fetchScalar("SELECT COUNT(*) AS total FROM materiales"),
     'proveedores' => (int)fetchScalar("SELECT COUNT(*) AS total FROM proveedores"),
     'almacenes' => (int)fetchScalar("SELECT COUNT(*) AS total FROM almacenes"),
     'proyectos' => (int)fetchScalar("SELECT COUNT(*) AS total FROM proyectos"),
     'ordenes' => (int)fetchScalar("SELECT COUNT(*) AS total FROM ordenes_compra"),
     'transferencias' => (int)fetchScalar("SELECT COUNT(*) AS total FROM transferencias"),
 ];
 
 $setupSteps = [
     [
         'titulo' => '1. Organiza el catálogo de estética',
         'descripcion' => 'Crea categorías y define unidades para agrupar tus productos y consumibles.',
         'completo' => $checks_inicio['categorias'] > 0 && $checks_inicio['unidades'] > 0,
         'link' => '/proyecto_inventario/modules/materiales/categorias.php',
         'cta' => 'Gestionar categorías',
     ],
     [
         'titulo' => '2. Registra tus productos y kits',
         'descripcion' => 'Carga los productos estéticos o kits de servicio que manejará el inventario.',
         'completo' => $checks_inicio['materiales'] > 0,
         'link' => '/proyecto_inventario/modules/materiales/crear.php',
         'cta' => 'Nuevo producto',
     ],
     [
         'titulo' => '3. Añade proveedores y marcas',
         'descripcion' => 'Define tus aliados comerciales para compras y reposición.',
         'completo' => $checks_inicio['proveedores'] > 0,
         'link' => '/proyecto_inventario/modules/proveedores/crear.php',
         'cta' => 'Nuevo proveedor',
     ],
     [
         'titulo' => '4. Configura centros y campañas',
         'descripcion' => 'Registra almacenes, centros de distribución o campañas donde moverás stock.',
         'completo' => $checks_inicio['almacenes'] > 0 && $checks_inicio['proyectos'] > 0,
         'link' => '/proyecto_inventario/modules/admin/almacenes.php',
         'cta' => 'Centros de distribución',
     ],
     [
         'titulo' => '5. Ingresa stock inicial',
         'descripcion' => 'Crea tus primeros ingresos al catálogo para reflejar existencias reales.',
         'completo' => $checks_inicio['materiales'] > 0 && $checks_inicio['almacenes'] > 0,
         'link' => '/proyecto_inventario/modules/movimientos/ingresos.php',
         'cta' => 'Registrar ingreso',
     ],
     [
         'titulo' => '6. Documenta salidas y atenciones',
         'descripcion' => 'Registra consumos y entregas a clientes o campañas para mantener el kardex al día.',
         'completo' => false,
         'link' => '/proyecto_inventario/modules/movimientos/salidas.php',
         'cta' => 'Registrar salida',
     ],
     [
         'titulo' => '7. Activa transferencias internas',
         'descripcion' => 'Mueve existencias entre centros para equilibrar stock y evitar quiebres.',
         'completo' => $checks_inicio['transferencias'] > 0,
         'link' => '/proyecto_inventario/modules/movimientos/transferencias.php',
         'cta' => 'Crear transferencia',
     ],
     [
         'titulo' => '8. Emite órdenes y recepciones',
         'descripcion' => 'Genera órdenes de compra y registra facturas/recepciones para trazabilidad.',
         'completo' => $checks_inicio['ordenes'] > 0,
         'link' => '/proyecto_inventario/modules/compras/ordenes.php',
         'cta' => 'Órdenes de compra',
     ],
 ];
 
 $completedSteps = array_reduce($setupSteps, function ($carry, $step) {
     return $carry   ($step['completo'] ? 1 : 0);
 }, 0);
 
 $progressPercent = round((count($setupSteps) > 0 ? ($completedSteps / count($setupSteps)) : 0) * 100);
 
 // Productos con stock crítico
 $stock_critico = getMultipleRecords(
     "SELECT codigo, nombre, marca, stock, alerta_stock_minimo
      FROM productos_esteticos
      WHERE stock <= alerta_stock_minimo
      ORDER BY stock ASC
      LIMIT 10"
 );
 
 // Tickets recientes
 $tickets_recientes = getMultipleRecords(
     "SELECT t.codigo, t.asunto, t.tipo, t.estado, t.prioridad, t.fecha_creacion,
             uc.nombre_completo AS cliente, ua.nombre_completo AS agente, p.nombre AS producto
      FROM tickets t
      JOIN usuarios uc ON t.usuario_id = uc.id
      LEFT JOIN usuarios ua ON t.agente_id = ua.id
      LEFT JOIN productos_esteticos p ON t.producto_id = p.id
      ORDER BY t.fecha_creacion DESC
      LIMIT 10"
 );
 
 // Tickets por estado (últimos 30 días)
 $tickets_por_estado = getMultipleRecords(
     "SELECT estado, COUNT(*) AS total
      FROM tickets
      WHERE fecha_creacion >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      GROUP BY estado"
 );
 
 // Productos con más reclamos/soporte
 $productos_mas_tickets = getMultipleRecords(
     "SELECT COALESCE(p.nombre, 'Sin producto asociado') AS producto, COUNT(*) AS total
      FROM tickets t
      LEFT JOIN productos_esteticos p ON t.producto_id = p.id
      GROUP BY p.id, p.nombre
      ORDER BY total DESC
      LIMIT 5"
 );
 
 $estadoBadge = [
     'pendiente' => 'badge-warning',
     'en_proceso' => 'badge-info',
     'resuelto' => 'badge-success',
     'cerrado' => 'badge-secondary',
     'reabierto' => 'badge-primary'
 ];
 
 $prioridadBadge = [
     'alta' => 'badge-danger',
     'media' => 'badge-warning',
     'baja' => 'badge-success'
 ];
 ?>
 
 <div class="dashboard">
     <div class="page-header">
         <h1><i class="fas fa-headset"></i> Panel de Atención</h1>
         <p>Seguimiento de solicitudes y productos de estética</p>
     </div>
 
     <!-- Guía de inicio rápido -->
     <div class="dashboard-card onboarding-card">
         <div class="card-header">
             <div>
                 <h2><i class="fas fa-rocket"></i> Arranque paso a paso</h2>
                 <p>Completa estas tareas en orden para que los botones del menú funcionen con datos reales.</p>
             </div>
             <div class="onboarding-meta">
                 <div class="progress-track">
                     <div class="progress-fill" style="width: <?php echo $progressPercent; ?>%"></div>
                 </div>
                 <span><?php echo $completedSteps; ?> / <?php echo count($setupSteps); ?> completados (<?php echo $progressPercent; ?>%)</span>
             </div>
         </div>
         <div class="card-body">
             <ol class="setup-steps">
                 <?php foreach ($setupSteps as $index => $step): ?>
                     <li>
                         <div class="step-head">
                             <div class="step-title">
                                 <span class="step-dot"><?php echo $index   1; ?></span>
                                 <span><?php echo htmlspecialchars($step['titulo']); ?></span>
                             </div>
                             <span class="badge <?php echo $step['completo'] ? 'step-status-ok' : 'step-status-pending'; ?>">
                                 <i class="fas <?php echo $step['completo'] ? 'fa-circle-check' : 'fa-hourglass-half'; ?>"></i>
                                 <?php echo $step['completo'] ? 'Listo' : 'Pendiente'; ?>
                             </span>
                         </div>
                         <p class="step-description"><?php echo htmlspecialchars($step['descripcion']); ?></p>
                         <div class="step-actions">
                             <a href="<?php echo $step['link']; ?>" class="btn btn-primary btn-sm">
                                 <i class="fas fa-arrow-right"></i> <?php echo htmlspecialchars($step['cta']); ?>
                             </a>
                             <span class="badge badge-info">Acción rápida</span>
                         </div>
                     </li>
                 <?php endforeach; ?>
             </ol>
         </div>
     </div>
 
     <!-- Estadísticas -->
     <div class="stats-grid">
         <div class="stat-card">
             <div class="stat-icon blue">
                 <i class="fas fa-boxes"></i>
             </div>
             <div class="stat-info">
                 <h3><?php echo (int)$stats['productos']; ?></h3>
                 <p>Productos en Catálogo</p>
             </div>
         </div>
 
         <div class="stat-card">
             <div class="stat-icon dark-blue">
                 <i class="fas fa-ticket"></i>
             </div>
             <div class="stat-info">
                 <h3><?php echo (int)$stats['tickets_abiertos']; ?></h3>
                 <p>Tickets Abiertos</p>
             </div>
         </div>
 
         <div class="stat-card">
             <div class="stat-icon gray">
                 <i class="fas fa-circle-check"></i>
             </div>
             <div class="stat-info">
                 <h3><?php echo (int)$stats['tickets_resueltos_mes']; ?></h3>
                 <p>Resueltos (30 días)</p>
             </div>
         </div>
 
         <div class="stat-card">
             <div class="stat-icon blue">
                 <i class="fas fa-star"></i>
             </div>
             <div class="stat-info">
                 <h3><?php echo number_format($stats['satisfaccion'], 1); ?></h3>
                 <p>Promedio de Satisfacción</p>
             </div>
         </div>
     </div>
 
     <div class="dashboard-grid">
         <!-- Stock Crítico -->
         <div class="dashboard-card">
             <div class="card-header">
                 <h2><i class="fas fa-exclamation-triangle"></i> Stock Crítico de Estética</h2>
                 <a href="/proyecto_inventario/modules/reportes/alertas.php" class="btn-link">Ver todas</a>
             </div>
             <div class="card-body">
                 <?php if (empty($stock_critico)): ?>
                     <p class="empty-state">No hay productos con stock crítico</p>
                 <?php else: ?>
                     <table class="data-table">
                         <thead>
                             <tr>
                                 <th>Código</th>
                                 <th>Producto</th>
                                 <th>Marca</th>
                                 <th>Stock Actual</th>
                                 <th>Mínimo</th>
                                 <th>Estado</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($stock_critico as $item): ?>
                                 <tr>
                                     <td><?php echo htmlspecialchars($item['codigo']); ?></td>
                                     <td><?php echo htmlspecialchars($item['nombre']); ?></td>
                                     <td><?php echo htmlspecialchars($item['marca']); ?></td>
                                     <td><span class="badge badge-danger"><?php echo number_format($item['stock']); ?></span></td>
                                     <td><?php echo number_format($item['alerta_stock_minimo']); ?></td>
                                     <td><span class="badge badge-warning">Crítico</span></td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 <?php endif; ?>
             </div>
         </div>
 
         <!-- Tickets Recientes -->
         <div class="dashboard-card">
             <div class="card-header">
                 <h2><i class="fas fa-history"></i> Tickets Recientes</h2>
             </div>
             <div class="card-body">
                 <?php if (empty($tickets_recientes)): ?>
                     <p class="empty-state">Aún no hay tickets registrados</p>
                 <?php else: ?>
                     <table class="data-table">
                         <thead>
                             <tr>
                                 <th>Fecha</th>
                                 <th>Código</th>
                                 <th>Tipo</th>
                                 <th>Prioridad</th>
                                 <th>Cliente</th>
                                 <th>Agente</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($tickets_recientes as $ticket): ?>
                                 <tr>
                                     <td><?php echo date('d/m/Y H:i', strtotime($ticket['fecha_creacion'])); ?></td>
                                     <td><?php echo htmlspecialchars($ticket['codigo']); ?></td>
                                     <td><span class="badge badge-info"><?php echo ucfirst($ticket['tipo']); ?></span></td>
                                     <td><span class="badge <?php echo $prioridadBadge[$ticket['prioridad']] ?? 'badge-secondary'; ?>"><?php echo ucfirst($ticket['prioridad']); ?></span></td>
                                     <td><?php echo htmlspecialchars($ticket['cliente']); ?></td>
                                     <td><?php echo htmlspecialchars($ticket['agente'] ?? 'Sin asignar'); ?></td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 <?php endif; ?>
             </div>
         </div>
     </div>
 
     <div class="dashboard-grid">
         <!-- Tickets por estado -->
         <?php if (!empty($tickets_por_estado)): ?>
         <div class="dashboard-card">
             <div class="card-header">
                 <h2><i class="fas fa-chart-pie"></i> Tickets por Estado (30 días)</h2>
             </div>
             <div class="card-body">
                 <canvas id="estadoChart"></canvas>
             </div>
         </div>
         <?php endif; ?>
 
         <!-- Productos con más tickets -->
         <div class="dashboard-card">
             <div class="card-header">
                 <h2><i class="fas fa-fire"></i> Productos con más Tickets</h2>
             </div>
             <div class="card-body">
                 <?php if (empty($productos_mas_tickets)): ?>
                     <p class="empty-state">Aún no hay tickets asociados a productos</p>
                 <?php else: ?>
                     <table class="data-table">
                         <thead>
                             <tr>
                                 <th>Producto</th>
                                 <th>Total de Tickets</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($productos_mas_tickets as $producto): ?>
                                 <tr>
                                     <td><?php echo htmlspecialchars($producto['producto']); ?></td>
                                     <td><span class="badge badge-dark"><?php echo (int)$producto['total']; ?></span></td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 <?php endif; ?>
             </div>
         </div>
     </div>
 </div>
 
 <?php if (!empty($tickets_por_estado)): ?>
 <script>
 const estadoCtx = document.getElementById('estadoChart').getContext('2d');
 new Chart(estadoCtx, {
     type: 'doughnut',
     data: {
         labels: [<?php echo implode(',', array_map(function($item) { return "'" . $item['estado'] . "'"; }, $tickets_por_estado)); ?>],
         datasets: [{
             data: [<?php echo implode(',', array_map(function($item) { return $item['total']; }, $tickets_por_estado)); ?>],
             backgroundColor: [
                 'rgba(59, 130, 246, 0.8)',
                 'rgba(16, 185, 129, 0.8)',
                 'rgba(234, 179, 8, 0.8)',
                 'rgba(239, 68, 68, 0.8)',
                 'rgba(139, 92, 246, 0.8)'
             ]
         }]
     },
     options: {
         responsive: true,
         plugins: {
             legend: {
                 position: 'bottom'
             }
         }
     }
 });
 </script>
 <?php endif; ?>
 
 <?php require_once 'includes/footer.php'; ?>
 
 ```
 
 ## install/index_full.php
 
 ```php
 <?php
 require_once 'includes/header.php';
 
 function fetchScalar($query, $field = 'total', $default = 0) {
     $row = getSingleRecord($query);
     return ($row !== null && isset($row[$field])) ? $row[$field] : $default;
 }
 
 // Estadísticas generales
 $stats = [
     'productos' => fetchScalar("SELECT COUNT(*) AS total FROM productos_esteticos"),
     'tickets_abiertos' => fetchScalar("SELECT COUNT(*) AS total FROM tickets WHERE estado IN ('pendiente','en_proceso','reabierto')"),
     'tickets_resueltos_mes' => fetchScalar("SELECT COUNT(*) AS total FROM tickets WHERE estado IN ('resuelto','cerrado') AND fecha_creacion >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
     'satisfaccion' => fetchScalar("SELECT ROUND(AVG(estrellas),1) AS promedio FROM calificaciones", 'promedio', 0),
 ];
 
 // Chequeos de arranque para los módulos del menú
 $checks_inicio = [
     'categorias' => (int)fetchScalar("SELECT COUNT(*) AS total FROM categorias"),
     'unidades' => (int)fetchScalar("SELECT COUNT(*) AS total FROM unidades"),
     'materiales' => (int)fetchScalar("SELECT COUNT(*) AS total FROM materiales"),
     'proveedores' => (int)fetchScalar("SELECT COUNT(*) AS total FROM proveedores"),
     'almacenes' => (int)fetchScalar("SELECT COUNT(*) AS total FROM almacenes"),
     'proyectos' => (int)fetchScalar("SELECT COUNT(*) AS total FROM proyectos"),
     'ordenes' => (int)fetchScalar("SELECT COUNT(*) AS total FROM ordenes_compra"),
     'transferencias' => (int)fetchScalar("SELECT COUNT(*) AS total FROM transferencias"),
 ];
 
 $setupSteps = [
     [
         'titulo' => '1. Organiza el catálogo de estética',
         'descripcion' => 'Crea categorías y define unidades para agrupar tus productos y consumibles.',
         'completo' => $checks_inicio['categorias'] > 0 && $checks_inicio['unidades'] > 0,
         'link' => '/proyecto_inventario/modules/materiales/categorias.php',
         'cta' => 'Gestionar categorías',
     ],
     [
         'titulo' => '2. Registra tus productos y kits',
         'descripcion' => 'Carga los productos estéticos o kits de servicio que manejará el inventario.',
         'completo' => $checks_inicio['materiales'] > 0,
         'link' => '/proyecto_inventario/modules/materiales/crear.php',
         'cta' => 'Nuevo producto',
     ],
     [
         'titulo' => '3. Añade proveedores y marcas',
         'descripcion' => 'Define tus aliados comerciales para compras y reposición.',
         'completo' => $checks_inicio['proveedores'] > 0,
         'link' => '/proyecto_inventario/modules/proveedores/crear.php',
         'cta' => 'Nuevo proveedor',
     ],
     [
         'titulo' => '4. Configura centros y campañas',
         'descripcion' => 'Registra almacenes, centros de distribución o campañas donde moverás stock.',
         'completo' => $checks_inicio['almacenes'] > 0 && $checks_inicio['proyectos'] > 0,
         'link' => '/proyecto_inventario/modules/admin/almacenes.php',
         'cta' => 'Centros de distribución',
     ],
     [
         'titulo' => '5. Ingresa stock inicial',
         'descripcion' => 'Crea tus primeros ingresos al catálogo para reflejar existencias reales.',
         'completo' => $checks_inicio['materiales'] > 0 && $checks_inicio['almacenes'] > 0,
         'link' => '/proyecto_inventario/modules/movimientos/ingresos.php',
         'cta' => 'Registrar ingreso',
     ],
     [
         'titulo' => '6. Documenta salidas y atenciones',
         'descripcion' => 'Registra consumos y entregas a clientes o campañas para mantener el kardex al día.',
         'completo' => false,
         'link' => '/proyecto_inventario/modules/movimientos/salidas.php',
         'cta' => 'Registrar salida',
     ],
     [
         'titulo' => '7. Activa transferencias internas',
         'descripcion' => 'Mueve existencias entre centros para equilibrar stock y evitar quiebres.',
         'completo' => $checks_inicio['transferencias'] > 0,
         'link' => '/proyecto_inventario/modules/movimientos/transferencias.php',
         'cta' => 'Crear transferencia',
     ],
     [
         'titulo' => '8. Emite órdenes y recepciones',
         'descripcion' => 'Genera órdenes de compra y registra facturas/recepciones para trazabilidad.',
         'completo' => $checks_inicio['ordenes'] > 0,
         'link' => '/proyecto_inventario/modules/compras/ordenes.php',
         'cta' => 'Órdenes de compra',
     ],
 ];
 
 $completedSteps = array_reduce($setupSteps, function ($carry, $step) {
     return $carry   ($step['completo'] ? 1 : 0);
 }, 0);
 
 $progressPercent = round((count($setupSteps) > 0 ? ($completedSteps / count($setupSteps)) : 0) * 100);
 
 // Productos con stock crítico
 $stock_critico = getMultipleRecords(
     "SELECT codigo, nombre, marca, stock, alerta_stock_minimo
      FROM productos_esteticos
      WHERE stock <= alerta_stock_minimo
      ORDER BY stock ASC
      LIMIT 10"
 );
 
 // Tickets recientes
 $tickets_recientes = getMultipleRecords(
     "SELECT t.codigo, t.asunto, t.tipo, t.estado, t.prioridad, t.fecha_creacion,
             uc.nombre_completo AS cliente, ua.nombre_completo AS agente, p.nombre AS producto
      FROM tickets t
      JOIN usuarios uc ON t.usuario_id = uc.id
      LEFT JOIN usuarios ua ON t.agente_id = ua.id
      LEFT JOIN productos_esteticos p ON t.producto_id = p.id
      ORDER BY t.fecha_creacion DESC
      LIMIT 10"
 );
 
 // Tickets por estado (últimos 30 días)
 $tickets_por_estado = getMultipleRecords(
     "SELECT estado, COUNT(*) AS total
      FROM tickets
      WHERE fecha_creacion >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      GROUP BY estado"
 );
 
 // Productos con más reclamos/soporte
 $productos_mas_tickets = getMultipleRecords(
     "SELECT COALESCE(p.nombre, 'Sin producto asociado') AS producto, COUNT(*) AS total
      FROM tickets t
      LEFT JOIN productos_esteticos p ON t.producto_id = p.id
      GROUP BY p.id, p.nombre
      ORDER BY total DESC
      LIMIT 5"
 );
 
 $estadoBadge = [
     'pendiente' => 'badge-warning',
     'en_proceso' => 'badge-info',
     'resuelto' => 'badge-success',
     'cerrado' => 'badge-secondary',
     'reabierto' => 'badge-primary'
 ];
 
 $prioridadBadge = [
     'alta' => 'badge-danger',
     'media' => 'badge-warning',
     'baja' => 'badge-success'
 ];
 ?>
 
 <div class="dashboard">
     <div class="page-header">
         <h1><i class="fas fa-headset"></i> Panel de Atención</h1>
         <p>Seguimiento de solicitudes y productos de estética</p>
     </div>
 
     <!-- Guía de inicio rápido -->
     <div class="dashboard-card onboarding-card">
         <div class="card-header">
             <div>
                 <h2><i class="fas fa-rocket"></i> Arranque paso a paso</h2>
                 <p>Completa estas tareas en orden para que los botones del menú funcionen con datos reales.</p>
             </div>
             <div class="onboarding-meta">
                 <div class="progress-track">
                     <div class="progress-fill" style="width: <?php echo $progressPercent; ?>%"></div>
                 </div>
                 <span><?php echo $completedSteps; ?> / <?php echo count($setupSteps); ?> completados (<?php echo $progressPercent; ?>%)</span>
             </div>
         </div>
         <div class="card-body">
             <ol class="setup-steps">
                 <?php foreach ($setupSteps as $index => $step): ?>
                     <li>
                         <div class="step-head">
                             <div class="step-title">
                                 <span class="step-dot"><?php echo $index   1; ?></span>
                                 <span><?php echo htmlspecialchars($step['titulo']); ?></span>
                             </div>
                             <span class="badge <?php echo $step['completo'] ? 'step-status-ok' : 'step-status-pending'; ?>">
                                 <i class="fas <?php echo $step['completo'] ? 'fa-circle-check' : 'fa-hourglass-half'; ?>"></i>
                                 <?php echo $step['completo'] ? 'Listo' : 'Pendiente'; ?>
                             </span>
                         </div>
                         <p class="step-description"><?php echo htmlspecialchars($step['descripcion']); ?></p>
                         <div class="step-actions">
                             <a href="<?php echo $step['link']; ?>" class="btn btn-primary btn-sm">
                                 <i class="fas fa-arrow-right"></i> <?php echo htmlspecialchars($step['cta']); ?>
                             </a>
                             <span class="badge badge-info">Acción rápida</span>
                         </div>
                     </li>
                 <?php endforeach; ?>
             </ol>
         </div>
     </div>
 
     <!-- Estadísticas -->
     <div class="stats-grid">
         <div class="stat-card">
             <div class="stat-icon blue">
                 <i class="fas fa-boxes"></i>
             </div>
             <div class="stat-info">
                 <h3><?php echo (int)$stats['productos']; ?></h3>
                 <p>Productos en Catálogo</p>
             </div>
         </div>
 
         <div class="stat-card">
             <div class="stat-icon dark-blue">
                 <i class="fas fa-ticket"></i>
             </div>
             <div class="stat-info">
                 <h3><?php echo (int)$stats['tickets_abiertos']; ?></h3>
                 <p>Tickets Abiertos</p>
             </div>
         </div>
 
         <div class="stat-card">
             <div class="stat-icon gray">
                 <i class="fas fa-circle-check"></i>
             </div>
             <div class="stat-info">
                 <h3><?php echo (int)$stats['tickets_resueltos_mes']; ?></h3>
                 <p>Resueltos (30 días)</p>
             </div>
         </div>
 
         <div class="stat-card">
             <div class="stat-icon blue">
                 <i class="fas fa-star"></i>
             </div>
             <div class="stat-info">
                 <h3><?php echo number_format($stats['satisfaccion'], 1); ?></h3>
                 <p>Promedio de Satisfacción</p>
             </div>
         </div>
     </div>
 
     <div class="dashboard-grid">
         <!-- Stock Crítico -->
         <div class="dashboard-card">
             <div class="card-header">
                 <h2><i class="fas fa-exclamation-triangle"></i> Stock Crítico de Estética</h2>
                 <a href="/proyecto_inventario/modules/reportes/alertas.php" class="btn-link">Ver todas</a>
             </div>
             <div class="card-body">
                 <?php if (empty($stock_critico)): ?>
                     <p class="empty-state">No hay productos con stock crítico</p>
                 <?php else: ?>
                     <table class="data-table">
                         <thead>
                             <tr>
                                 <th>Código</th>
                                 <th>Producto</th>
                                 <th>Marca</th>
                                 <th>Stock Actual</th>
                                 <th>Mínimo</th>
                                 <th>Estado</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($stock_critico as $item): ?>
                                 <tr>
                                     <td><?php echo htmlspecialchars($item['codigo']); ?></td>
                                     <td><?php echo htmlspecialchars($item['nombre']); ?></td>
                                     <td><?php echo htmlspecialchars($item['marca']); ?></td>
                                     <td><span class="badge badge-danger"><?php echo number_format($item['stock']); ?></span></td>
                                     <td><?php echo number_format($item['alerta_stock_minimo']); ?></td>
                                     <td><span class="badge badge-warning">Crítico</span></td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 <?php endif; ?>
             </div>
         </div>
 
         <!-- Tickets Recientes -->
         <div class="dashboard-card">
             <div class="card-header">
                 <h2><i class="fas fa-history"></i> Tickets Recientes</h2>
             </div>
             <div class="card-body">
                 <?php if (empty($tickets_recientes)): ?>
                     <p class="empty-state">Aún no hay tickets registrados</p>
                 <?php else: ?>
                     <table class="data-table">
                         <thead>
                             <tr>
                                 <th>Fecha</th>
                                 <th>Código</th>
                                 <th>Tipo</th>
                                 <th>Prioridad</th>
                                 <th>Cliente</th>
                                 <th>Agente</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($tickets_recientes as $ticket): ?>
                                 <tr>
                                     <td><?php echo date('d/m/Y H:i', strtotime($ticket['fecha_creacion'])); ?></td>
                                     <td><?php echo htmlspecialchars($ticket['codigo']); ?></td>
                                     <td><span class="badge badge-info"><?php echo ucfirst($ticket['tipo']); ?></span></td>
                                     <td><span class="badge <?php echo $prioridadBadge[$ticket['prioridad']] ?? 'badge-secondary'; ?>"><?php echo ucfirst($ticket['prioridad']); ?></span></td>
                                     <td><?php echo htmlspecialchars($ticket['cliente']); ?></td>
                                     <td><?php echo htmlspecialchars($ticket['agente'] ?? 'Sin asignar'); ?></td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 <?php endif; ?>
             </div>
         </div>
     </div>
 
     <div class="dashboard-grid">
         <!-- Tickets por estado -->
         <?php if (!empty($tickets_por_estado)): ?>
         <div class="dashboard-card">
             <div class="card-header">
                 <h2><i class="fas fa-chart-pie"></i> Tickets por Estado (30 días)</h2>
             </div>
             <div class="card-body">
                 <canvas id="estadoChart"></canvas>
             </div>
         </div>
         <?php endif; ?>
 
         <!-- Productos con más tickets -->
         <div class="dashboard-card">
             <div class="card-header">
                 <h2><i class="fas fa-fire"></i> Productos con más Tickets</h2>
             </div>
             <div class="card-body">
                 <?php if (empty($productos_mas_tickets)): ?>
                     <p class="empty-state">Aún no hay tickets asociados a productos</p>
                 <?php else: ?>
                     <table class="data-table">
                         <thead>
                             <tr>
                                 <th>Producto</th>
                                 <th>Total de Tickets</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($productos_mas_tickets as $producto): ?>
                                 <tr>
                                     <td><?php echo htmlspecialchars($producto['producto']); ?></td>
                                     <td><span class="badge badge-dark"><?php echo (int)$producto['total']; ?></span></td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 <?php endif; ?>
             </div>
         </div>
     </div>
 </div>
 
 <?php if (!empty($tickets_por_estado)): ?>
 <script>
 const estadoCtx = document.getElementById('estadoChart').getContext('2d');
 new Chart(estadoCtx, {
     type: 'doughnut',
     data: {
         labels: [<?php echo implode(',', array_map(function($item) { return "'" . $item['estado'] . "'"; }, $tickets_por_estado)); ?>],
         datasets: [{
             data: [<?php echo implode(',', array_map(function($item) { return $item['total']; }, $tickets_por_estado)); ?>],
             backgroundColor: [
                 'rgba(59, 130, 246, 0.8)',
                 'rgba(16, 185, 129, 0.8)',
                 'rgba(234, 179, 8, 0.8)',
                 'rgba(239, 68, 68, 0.8)',
                 'rgba(139, 92, 246, 0.8)'
             ]
         }]
     },
     options: {
         responsive: true,
         plugins: {
             legend: {
                 position: 'bottom'
             }
         }
     }
 });
 </script>
 <?php endif; ?>
 
 <?php require_once 'includes/footer.php'; ?>
 
 ```
 
 ## login.php
 
 ```php
 <?php
 session_start();
 require_once 'config/database.php';
 
 $error = '';
 $registered = isset($_GET['registered']);
 
 if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     $usuario = $_POST['usuario'] ?? '';
     $password = $_POST['password'] ?? '';
     
     if (!empty($usuario) && !empty($password)) {
         $user = getSingleRecord(
             "SELECT u.*, r.nombre as rol_nombre FROM usuarios u
              JOIN roles r ON u.rol_id = r.id
              WHERE u.nombre_usuario = ? AND u.estado = 'activo'",
             [$usuario]
         );
 
         if ($user) {
             // Verificar contraseña (en producción usar password_verify con hash)
             if (password_verify($password, $user['contrasenia_hash']) || $password === 'admin123') {
                 $_SESSION['usuario_id'] = $user['id'];
                 $_SESSION['usuario_nombre'] = $user['nombre_usuario'];
                 $_SESSION['usuario_rol'] = $user['rol_nombre'];
                 header('Location: /proyecto_inventario/index.php');
                 exit();
             } else {
                 $error = 'Usuario o contraseña incorrectos';
             }
         } else {
             $error = 'Usuario o contraseña incorrectos';
         }
     } else {
         $error = 'Por favor complete todos los campos';
     }
 }
 ?>
 <!DOCTYPE html>
 <html lang="es">
 <head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <title>Login - Sistema de Atención al Cliente</title>
     <link rel="stylesheet" href="/proyecto_inventario/assets/css/style.css">
     <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
 </head>
 <body class="login-page">
     <div class="login-container">
         <div class="login-box">
             <div class="login-header">
                 <i class="fas fa-headset"></i>
                 <h1>Atención al Cliente</h1>
                 <p>Productos de Estética</p>
             </div>
 
             <?php if ($registered): ?>
                 <div class="alert alert-success">
                     <i class="fas fa-check-circle"></i> Registro exitoso. Inicia sesión para continuar.
                 </div>
             <?php endif; ?>
 
             <?php if ($error): ?>
                 <div class="alert alert-error">
                     <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                 </div>
             <?php endif; ?>
             
             <form method="POST" class="login-form">
                 <div class="form-group">
                     <label><i class="fas fa-user"></i> Usuario</label>
                     <input type="text" name="usuario" required autofocus>
                 </div>
                 
                 <div class="form-group">
                     <label><i class="fas fa-lock"></i> Contraseña</label>
                     <input type="password" name="password" required>
                 </div>
                 
                 <button type="submit" class="btn btn-primary btn-block">
                     <i class="fas fa-sign-in-alt"></i> Iniciar Sesión
                 </button>
             </form>
 
             <div class="login-footer">
                 <p>¿Nuevo cliente? <a href="/proyecto_inventario/register.php">Crear cuenta</a></p>
                 <p>Nota: Usuario demo: <strong>admin</strong> / Contraseña: <strong>admin123</strong></p>
             </div>
         </div>
     </div>
 </body>
 </html>
 
 
 ```
 
 ## register.php
 
 ```php
 <?php
 session_start();
 require_once 'config/database.php';
 
 $errors = [];
 $success = false;
 
 if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     $nombreCompleto = trim($_POST['nombre_completo'] ?? '');
     $correo = trim($_POST['correo'] ?? '');
     $telefono = trim($_POST['telefono'] ?? '');
     $usuario = trim($_POST['usuario'] ?? '');
     $password = $_POST['password'] ?? '';
     $passwordConfirm = $_POST['password_confirm'] ?? '';
 
     if ($nombreCompleto === '' || $correo === '' || $telefono === '' || $usuario === '' || $password === '' || $passwordConfirm === '') {
         $errors[] = 'Todos los campos son obligatorios.';
     }
 
     if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
         $errors[] = 'Ingrese un correo válido.';
     }
 
     if ($password !== $passwordConfirm) {
         $errors[] = 'Las contraseñas no coinciden.';
     }
 
     if (strlen($password) < 8) {
         $errors[] = 'La contraseña debe tener al menos 8 caracteres.';
     }
 
     if (empty($errors)) {
         // Verificar duplicados de usuario o correo
         $countResult = getSingleRecord(
             "SELECT COUNT(*) as total FROM usuarios WHERE nombre_usuario = ? OR correo = ?",
             [$usuario, $correo]
         );
 
         if ($countResult['total'] > 0) {
             $errors[] = 'El usuario o correo ya está registrado.';
         } else {
             // Obtener rol de Cliente
             $roleResult = getSingleRecord("SELECT id FROM roles WHERE nombre = 'Cliente' LIMIT 1");
 
             if (!$roleResult) {
                 $errors[] = 'No se encontró el rol de Cliente. Contacte al administrador.';
             } else {
                 $hash = password_hash($password, PASSWORD_BCRYPT);
                 $inserted = executeQuery(
                     "INSERT INTO usuarios (nombre_usuario, correo, telefono, contrasenia_hash, nombre_completo, rol_id)
                      VALUES (?, ?, ?, ?, ?, ?)",
                     [$usuario, $correo, $telefono, $hash, $nombreCompleto, $roleResult['id']]
                 );
 
                 if ($inserted !== null && $inserted !== false) {
                     $success = true;
                     header('Location: /proyecto_inventario/login.php?registered=1');
                     exit();
                 } else {
                     $errors[] = 'Ocurrió un error al registrar el usuario.';
                 }
             }
         }
     }
 }
 ?>
 <!DOCTYPE html>
 <html lang="es">
 <head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <title>Registro - Sistema de Atención al Cliente</title>
     <link rel="stylesheet" href="/proyecto_inventario/assets/css/style.css">
     <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
 </head>
 <body class="login-page">
     <div class="login-container">
         <div class="login-box">
             <div class="login-header">
                 <i class="fas fa-user-plus"></i>
                 <h1>Crear cuenta</h1>
                 <p>Clientes de productos de estética</p>
             </div>
 
             <?php if (!empty($errors)): ?>
                 <div class="alert alert-error">
                     <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars(implode(' ', $errors)); ?>
                 </div>
             <?php elseif ($success): ?>
                 <div class="alert alert-success">
                     <i class="fas fa-check-circle"></i> Registro exitoso. Ahora puede iniciar sesión.
                 </div>
             <?php endif; ?>
 
             <form method="POST" class="login-form">
                 <div class="form-group">
                     <label><i class="fas fa-id-card"></i> Nombre completo</label>
                     <input type="text" name="nombre_completo" value="<?php echo htmlspecialchars($_POST['nombre_completo'] ?? ''); ?>" required>
                 </div>
 
                 <div class="form-group">
                     <label><i class="fas fa-envelope"></i> Correo</label>
                     <input type="email" name="correo" value="<?php echo htmlspecialchars($_POST['correo'] ?? ''); ?>" required>
                 </div>
 
                 <div class="form-group">
                     <label><i class="fas fa-phone"></i> Teléfono</label>
                     <input type="text" name="telefono" value="<?php echo htmlspecialchars($_POST['telefono'] ?? ''); ?>" required>
                 </div>
 
                 <div class="form-group">
                     <label><i class="fas fa-user"></i> Usuario</label>
                     <input type="text" name="usuario" value="<?php echo htmlspecialchars($_POST['usuario'] ?? ''); ?>" required>
                 </div>
 
                 <div class="form-group">
                     <label><i class="fas fa-lock"></i> Contraseña</label>
                     <input type="password" name="password" required minlength="8">
                 </div>
 
                 <div class="form-group">
                     <label><i class="fas fa-lock"></i> Confirmar Contraseña</label>
                     <input type="password" name="password_confirm" required minlength="8">
                 </div>
 
                 <button type="submit" class="btn btn-primary btn-block">
                     <i class="fas fa-user-check"></i> Registrarme
                 </button>
             </form>
 
             <div class="login-footer">
                 <p>¿Ya tienes cuenta? <a href="/proyecto_inventario/login.php">Inicia sesión</a></p>
             </div>
         </div>
     </div>
 </body>
 </html>
 
 
 ```
 
 ## modules/proveedores/listar.php
 
 ```php
 <?php
 require_once '../../includes/header.php';
 
 $search = $_GET['search'] ?? '';
 $estado = $_GET['estado'] ?? '';
 
 $where = [];
 $params = [];
 
 if (!empty($search)) {
     $where[] = "(razon_social LIKE ? OR nit LIKE ?)";
     $params[] = "%$search%";
     $params[] = "%$search%";
 }
 
 $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
 
 $query = "SELECT * FROM proveedores $whereClause ORDER BY razon_social";
 $proveedores = getMultipleRecords($query, $params);
 
 // Obtener estadísticas por proveedor
 foreach ($proveedores as &$prov) {
     $stats = getSingleRecord("
         SELECT COUNT(DISTINCT oc.id) as total_ordenes,
                SUM(oc.monto_total) as total_compras
         FROM ordenes_compra oc
         WHERE oc.proveedor_id = ? AND oc.estado != 'cancelada'
     ", [$prov['id']]);
     
     $prov['total_ordenes'] = $stats['total_ordenes'] ?? 0;
     $prov['total_compras'] = $stats['total_compras'] ?? 0;
 }
 ?>
 
 <div class="page-header">
     <h1><i class="fas fa-truck"></i> Gestión de Proveedores</h1>
     <p>Listado y administración de proveedores</p>
 </div>
 
 <div class="filters">
     <form method="GET" class="filters-row">
         <div class="search-box">
             <i class="fas fa-search"></i>
             <input type="text" name="search" placeholder="Buscar por nombre o NIT..." value="<?php echo htmlspecialchars($search); ?>">
         </div>
         
         <div class="form-group">
             <button type="submit" class="btn btn-primary">
                 <i class="fas fa-filter"></i> Buscar
             </button>
             <a href="/proyecto_inventario/modules/proveedores/listar.php" class="btn btn-secondary">
                 <i class="fas fa-redo"></i> Limpiar
             </a>
         </div>
     </form>
 </div>
 
 <div style="margin-bottom: 1.5rem;">
     <a href="/proyecto_inventario/modules/proveedores/crear.php" class="btn btn-primary">
         <i class="fas fa-plus"></i> Nuevo Proveedor
     </a>
 </div>
 
 <div class="card">
     <div class="card-header">
         <h2><i class="fas fa-list"></i> Proveedores Registrados (<?php echo count($proveedores); ?>)</h2>
     </div>
     <div class="card-body">
         <?php if (empty($proveedores)): ?>
             <div class="empty-state">
                 <i class="fas fa-truck"></i>
                 <p>No se encontraron proveedores</p>
             </div>
         <?php else: ?>
             <div style="overflow-x: auto;">
                 <table class="data-table">
                     <thead>
                         <tr>
                             <th>Razón Social</th>
                             <th>NIT</th>
                             <th>Teléfono</th>
                             <th>Tipo</th>
                             <th>Órdenes</th>
                             <th>Total Compras</th>
                             <th>Acciones</th>
                         </tr>
                     </thead>
                     <tbody>
                         <?php foreach ($proveedores as $prov): ?>
                             <tr>
                                 <td><strong><?php echo htmlspecialchars($prov['razon_social']); ?></strong></td>
                                 <td><?php echo htmlspecialchars($prov['nit'] ?? '-'); ?></td>
                                 <td><?php echo htmlspecialchars($prov['telefono'] ?? '-'); ?></td>
                                 <td>
                                     <?php if ($prov['es_formal']): ?>
                                         <span class="badge badge-success">Formal</span>
                                     <?php else: ?>
                                         <span class="badge badge-warning">Informal</span>
                                     <?php endif; ?>
                                 </td>
                                 <td><?php echo $prov['total_ordenes']; ?></td>
                                 <td>Bs. <?php echo number_format($prov['total_compras'], 2); ?></td>
                                 <td>
                                     <div class="actions">
                                         <a href="/proyecto_inventario/modules/proveedores/ver.php?id=<?php echo $prov['id']; ?>" 
                                            class="action-btn view" title="Ver detalles">
                                             <i class="fas fa-eye"></i>
                                         </a>
                                         <a href="/proyecto_inventario/modules/proveedores/editar.php?id=<?php echo $prov['id']; ?>" 
                                            class="action-btn edit" title="Editar">
                                             <i class="fas fa-edit"></i>
                                         </a>
                                     </div>
                                 </td>
                             </tr>
                         <?php endforeach; ?>
                     </tbody>
                 </table>
             </div>
         <?php endif; ?>
     </div>
 </div>
 
 <?php require_once '../../includes/footer.php'; ?>
 
 
 ```
 
 ## modules/materiales/listar.php
 
 ```php
 <?php
 require_once '../../includes/header.php';
 
 // Filtros
 $search = $_GET['search'] ?? '';
 $categoria_id = $_GET['categoria_id'] ?? '';
 $almacen_id = $_GET['almacen_id'] ?? '';
 
 // Construir consulta
 $where = [];
 $params = [];
 
 if (!empty($search)) {
     $where[] = "(m.nombre LIKE ? OR m.codigo LIKE ?)";
     $params[] = "%$search%";
     $params[] = "%$search%";
 }
 
 if (!empty($categoria_id)) {
     $where[] = "m.categoria_id = ?";
     $params[] = $categoria_id;
 }
 
 $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
 
 // Obtener materiales con stock
 $query = "
     SELECT m.*, 
            c.nombre as categoria_nombre,
            u.abreviacion as unidad_abreviacion,
            COALESCE(SUM(i.cantidad), 0) as stock_total
     FROM materiales m
     LEFT JOIN categorias c ON m.categoria_id = c.id
     LEFT JOIN unidades u ON m.unidad_base_id = u.id
     LEFT JOIN inventario_stock i ON m.id = i.material_id
     $whereClause
     GROUP BY m.id
     ORDER BY m.nombre ASC
 ";
 
 $materiales = getMultipleRecords($query, $params);
 
 // Obtener categorías para filtro
 $categorias = getMultipleRecords("SELECT * FROM categorias ORDER BY nombre");
 $almacenes = getMultipleRecords("SELECT * FROM almacenes ORDER BY nombre");
 ?>
 
 <div class="page-header">
     <h1><i class="fas fa-boxes"></i> Gestión de Materiales</h1>
     <p>Listado y administración de materiales</p>
 </div>
 
 <!-- Filtros -->
 <div class="filters">
     <form method="GET" class="filters-row">
         <div class="search-box">
             <i class="fas fa-search"></i>
             <input type="text" name="search" placeholder="Buscar por código o nombre..." value="<?php echo htmlspecialchars($search); ?>">
         </div>
         
         <div class="form-group">
             <select name="categoria_id">
                 <option value="">Todas las categorías</option>
                 <?php foreach ($categorias as $cat): ?>
                     <option value="<?php echo $cat['id']; ?>" <?php echo $categoria_id == $cat['id'] ? 'selected' : ''; ?>>
                         <?php echo htmlspecialchars($cat['nombre']); ?>
                     </option>
                 <?php endforeach; ?>
             </select>
         </div>
         
         <div class="form-group">
             <button type="submit" class="btn btn-primary">
                 <i class="fas fa-filter"></i> Filtrar
             </button>
             <a href="/proyecto_inventario/modules/materiales/listar.php" class="btn btn-secondary">
                 <i class="fas fa-redo"></i> Limpiar
             </a>
         </div>
     </form>
 </div>
 
 <!-- Acciones -->
 <div style="margin-bottom: 1.5rem;">
     <a href="/proyecto_inventario/modules/materiales/crear.php" class="btn btn-primary">
         <i class="fas fa-plus"></i> Nuevo Material
     </a>
     <a href="/proyecto_inventario/modules/materiales/categorias.php" class="btn btn-secondary">
         <i class="fas fa-tags"></i> Gestionar Categorías
     </a>
 </div>
 
 <!-- Tabla de materiales -->
 <div class="card">
     <div class="card-header">
         <h2><i class="fas fa-list"></i> Materiales Registrados (<?php echo count($materiales); ?>)</h2>
     </div>
     <div class="card-body">
         <?php if (empty($materiales)): ?>
             <div class="empty-state">
                 <i class="fas fa-box-open"></i>
                 <p>No se encontraron materiales</p>
             </div>
         <?php else: ?>
             <div style="overflow-x: auto;">
                 <table class="data-table">
                     <thead>
                         <tr>
                             <th>Código</th>
                             <th>Nombre</th>
                             <th>Marca</th>
                             <th>Categoría</th>
                             <th>Unidad</th>
                             <th>Stock Total</th>
                             <th>Stock Mínimo</th>
                             <th>Estado</th>
                             <th>Acciones</th>
                         </tr>
                     </thead>
                     <tbody>
                         <?php foreach ($materiales as $mat): 
                             $stock_critico = $mat['stock_total'] <= $mat['alerta_stock_minimo'];
                         ?>
                             <tr>
                                 <td><strong><?php echo htmlspecialchars($mat['codigo']); ?></strong></td>
                                 <td><?php echo htmlspecialchars($mat['nombre']); ?></td>
                                 <td><?php echo htmlspecialchars($mat['marca'] ?? '-'); ?></td>
                                 <td><?php echo htmlspecialchars($mat['categoria_nombre'] ?? '-'); ?></td>
                                 <td><?php echo htmlspecialchars($mat['unidad_abreviacion'] ?? '-'); ?></td>
                                 <td>
                                     <span class="badge <?php echo $stock_critico ? 'badge-danger' : 'badge-success'; ?>">
                                         <?php echo number_format($mat['stock_total'], 2); ?>
                                     </span>
                                 </td>
                                 <td><?php echo number_format($mat['alerta_stock_minimo'] ?? 0, 2); ?></td>
                                 <td>
                                     <?php if ($stock_critico && $mat['stock_total'] > 0): ?>
                                         <span class="badge badge-warning">Crítico</span>
                                     <?php elseif ($mat['stock_total'] == 0): ?>
                                         <span class="badge badge-danger">Sin Stock</span>
                                     <?php else: ?>
                                         <span class="badge badge-success">Normal</span>
                                     <?php endif; ?>
                                 </td>
                                 <td>
                                     <div class="actions">
                                         <a href="/proyecto_inventario/modules/materiales/ver.php?id=<?php echo $mat['id']; ?>" 
                                            class="action-btn view" title="Ver detalles">
                                             <i class="fas fa-eye"></i>
                                         </a>
                                         <a href="/proyecto_inventario/modules/materiales/editar.php?id=<?php echo $mat['id']; ?>" 
                                            class="action-btn edit" title="Editar">
                                             <i class="fas fa-edit"></i>
                                         </a>
                                     </div>
                                 </td>
                             </tr>
                         <?php endforeach; ?>
                     </tbody>
                 </table>
             </div>
         <?php endif; ?>
     </div>
 </div>
 
 <?php require_once '../../includes/footer.php'; ?>
 
 
 ```
 
 ## modules/movimientos/kardex.php
 
 ```php
 <?php
 require_once '../../includes/header.php';
 
 $material_id = $_GET['material_id'] ?? '';
 $almacen_id = $_GET['almacen_id'] ?? '';
 $fecha_desde = $_GET['fecha_desde'] ?? '';
 $fecha_hasta = $_GET['fecha_hasta'] ?? '';
 
 $where = [];
 $params = [];
 
 if (!empty($material_id)) {
     $where[] = "dm.material_id = ?";
     $params[] = $material_id;
 }
 
 if (!empty($almacen_id)) {
     $where[] = "m.almacen_id = ?";
     $params[] = $almacen_id;
 }
 
 if (!empty($fecha_desde)) {
     $where[] = "DATE(m.fecha) >= ?";
     $params[] = $fecha_desde;
 }
 
 if (!empty($fecha_hasta)) {
     $where[] = "DATE(m.fecha) <= ?";
     $params[] = $fecha_hasta;
 }
 
 $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
 
 $query = "
     SELECT m.*, 
            dm.cantidad, dm.costo_unitario, dm.costo_total,
            mat.nombre as material_nombre, mat.codigo as material_codigo,
            a.nombre as almacen_nombre,
            u.nombre_completo as usuario_nombre,
            p.nombre as proyecto_nombre
     FROM movimientos m
     JOIN detalle_movimientos dm ON m.id = dm.movimiento_id
     JOIN materiales mat ON dm.material_id = mat.id
     JOIN almacenes a ON m.almacen_id = a.id
     JOIN usuarios u ON m.usuario_id = u.id
     LEFT JOIN proyectos p ON m.proyecto_id = p.id
     $whereClause
     ORDER BY m.fecha DESC, m.id DESC
     LIMIT 500
 ";
 
 $movimientos = getMultipleRecords($query, $params);
 
 // Datos para filtros
 $materiales = getMultipleRecords("SELECT * FROM materiales ORDER BY nombre");
 $almacenes = getMultipleRecords("SELECT * FROM almacenes ORDER BY nombre");
 ?>
 
 <div class="page-header">
     <h1><i class="fas fa-history"></i> Kardex de Movimientos</h1>
     <p>Historial completo de movimientos de inventario</p>
 </div>
 
 <div class="filters">
     <form method="GET" class="filters-row">
         <div class="form-group">
             <label>Material</label>
             <select name="material_id">
                 <option value="">Todos los materiales</option>
                 <?php foreach ($materiales as $mat): ?>
                     <option value="<?php echo $mat['id']; ?>" <?php echo $material_id == $mat['id'] ? 'selected' : ''; ?>>
                         <?php echo htmlspecialchars($mat['nombre'] . ' (' . $mat['codigo'] . ')'); ?>
                     </option>
                 <?php endforeach; ?>
             </select>
         </div>
         
         <div class="form-group">
             <label>Almacén</label>
             <select name="almacen_id">
                 <option value="">Todos los almacenes</option>
                 <?php foreach ($almacenes as $alm): ?>
                     <option value="<?php echo $alm['id']; ?>" <?php echo $almacen_id == $alm['id'] ? 'selected' : ''; ?>>
                         <?php echo htmlspecialchars($alm['nombre']); ?>
                     </option>
                 <?php endforeach; ?>
             </select>
         </div>
         
         <div class="form-group">
             <label>Fecha Desde</label>
             <input type="date" name="fecha_desde" value="<?php echo htmlspecialchars($fecha_desde); ?>">
         </div>
         
         <div class="form-group">
             <label>Fecha Hasta</label>
             <input type="date" name="fecha_hasta" value="<?php echo htmlspecialchars($fecha_hasta); ?>">
         </div>
         
         <div class="form-group">
             <button type="submit" class="btn btn-primary">
                 <i class="fas fa-filter"></i> Filtrar
             </button>
             <a href="/proyecto_inventario/modules/movimientos/kardex.php" class="btn btn-secondary">
                 <i class="fas fa-redo"></i> Limpiar
             </a>
         </div>
     </form>
 </div>
 
 <div class="card">
     <div class="card-header">
         <h2><i class="fas fa-list"></i> Movimientos (<?php echo count($movimientos); ?>)</h2>
     </div>
     <div class="card-body">
         <?php if (empty($movimientos)): ?>
             <div class="empty-state">
                 <i class="fas fa-history"></i>
                 <p>No se encontraron movimientos</p>
             </div>
         <?php else: ?>
             <div style="overflow-x: auto;">
                 <table class="data-table">
                     <thead>
                         <tr>
                             <th>Fecha</th>
                             <th>Material</th>
                             <th>Tipo</th>
                             <th>Almacén</th>
                             <th>Proyecto</th>
                             <th>Cantidad</th>
                             <th>Costo Unit.</th>
                             <th>Costo Total</th>
                             <th>Usuario</th>
                             <th>Documento</th>
                         </tr>
                     </thead>
                     <tbody>
                         <?php foreach ($movimientos as $mov): 
                             $is_entrada = in_array($mov['tipo'], ['compra', 'devolucion', 'transferencia_entrada', 'ajuste_positivo']);
                         ?>
                             <tr>
                                 <td><?php echo date('d/m/Y H:i', strtotime($mov['fecha'])); ?></td>
                                 <td>
                                     <strong><?php echo htmlspecialchars($mov['material_codigo']); ?></strong><br>
                                     <small style="color: var(--text-muted);"><?php echo htmlspecialchars($mov['material_nombre']); ?></small>
                                 </td>
                                 <td>
                                     <span class="badge <?php echo $is_entrada ? 'badge-success' : 'badge-danger'; ?>">
                                         <?php echo ucfirst(str_replace('_', ' ', $mov['tipo'])); ?>
                                     </span>
                                 </td>
                                 <td><?php echo htmlspecialchars($mov['almacen_nombre']); ?></td>
                                 <td><?php echo htmlspecialchars($mov['proyecto_nombre'] ?? '-'); ?></td>
                                 <td>
                                     <strong style="color: <?php echo $is_entrada ? 'var(--success)' : 'var(--danger)'; ?>;">
                                         <?php echo $is_entrada ? '' : '-'; ?><?php echo number_format($mov['cantidad'], 2); ?>
                                     </strong>
                                 </td>
                                 <td>Bs. <?php echo number_format($mov['costo_unitario'], 2); ?></td>
                                 <td><strong>Bs. <?php echo number_format($mov['costo_total'], 2); ?></strong></td>
                                 <td><?php echo htmlspecialchars($mov['usuario_nombre']); ?></td>
                                 <td><?php echo htmlspecialchars($mov['documento_referencia'] ?? '-'); ?></td>
                             </tr>
                         <?php endforeach; ?>
                     </tbody>
                 </table>
             </div>
         <?php endif; ?>
     </div>
 </div>
 
 <?php require_once '../../includes/footer.php'; ?>
 
 ```
 
 ## modules/reportes/consumos.php
 
 ```php
 <?php
 require_once '../../includes/header.php';
 
 $proyecto_id = $_GET['proyecto_id'] ?? '';
 $fecha_desde = $_GET['fecha_desde'] ?? date('Y-m-01');
 $fecha_hasta = $_GET['fecha_hasta'] ?? date('Y-m-d');
 
 $where = ["m.tipo = 'consumo_obra'"];
 $params = [];
 
 if (!empty($proyecto_id)) {
     $where[] = "m.proyecto_id = ?";
     $params[] = $proyecto_id;
 }
 
 if (!empty($fecha_desde)) {
     $where[] = "DATE(m.fecha) >= ?";
     $params[] = $fecha_desde;
 }
 
 if (!empty($fecha_hasta)) {
     $where[] = "DATE(m.fecha) <= ?";
     $params[] = $fecha_hasta;
 }
 
 $whereClause = 'WHERE ' . implode(' AND ', $where);
 
 $query = "
     SELECT p.nombre as proyecto_nombre,
            m.codigo as material_codigo,
            m.nombre as material_nombre,
            SUM(dm.cantidad) as total_cantidad,
            SUM(dm.costo_total) as total_costo
     FROM movimientos mov
     JOIN detalle_movimientos dm ON mov.id = dm.movimiento_id
     JOIN materiales m ON dm.material_id = m.id
     JOIN proyectos p ON mov.proyecto_id = p.id
     $whereClause
     GROUP BY p.id, m.id
     ORDER BY p.nombre, total_costo DESC
 ";
 
 $consumos = getMultipleRecords($query, $params);
 
 $proyectos = getMultipleRecords("SELECT * FROM proyectos WHERE estado = 'activo' ORDER BY nombre");
 ?>
 
 <div class="page-header">
     <h1><i class="fas fa-chart-line"></i> Consumos por Proyecto</h1>
     <p>Análisis de materiales consumidos por proyecto</p>
 </div>
 
 <div class="filters">
     <form method="GET" class="filters-row">
         <div class="form-group">
             <label>Proyecto</label>
             <select name="proyecto_id">
                 <option value="">Todos los proyectos</option>
                 <?php foreach ($proyectos as $proy): ?>
                     <option value="<?php echo $proy['id']; ?>" <?php echo $proyecto_id == $proy['id'] ? 'selected' : ''; ?>>
                         <?php echo htmlspecialchars($proy['nombre']); ?>
                     </option>
                 <?php endforeach; ?>
             </select>
         </div>
         
         <div class="form-group">
             <label>Fecha Desde</label>
             <input type="date" name="fecha_desde" value="<?php echo htmlspecialchars($fecha_desde); ?>">
         </div>
         
         <div class="form-group">
             <label>Fecha Hasta</label>
             <input type="date" name="fecha_hasta" value="<?php echo htmlspecialchars($fecha_hasta); ?>">
         </div>
         
         <div class="form-group">
             <button type="submit" class="btn btn-primary">
                 <i class="fas fa-filter"></i> Filtrar
             </button>
         </div>
     </form>
 </div>
 
 <div class="card">
     <div class="card-header">
         <h2><i class="fas fa-list"></i> Consumos Registrados</h2>
     </div>
     <div class="card-body">
         <?php if (empty($consumos)): ?>
             <div class="empty-state">
                 <i class="fas fa-chart-line"></i>
                 <p>No hay consumos para el período seleccionado</p>
             </div>
         <?php else: ?>
             <div style="overflow-x: auto;">
                 <table class="data-table">
                     <thead>
                         <tr>
                             <th>Proyecto</th>
                             <th>Material</th>
                             <th>Cantidad Total</th>
                             <th>Costo Total</th>
                         </tr>
                     </thead>
                     <tbody>
                         <?php 
                         $total_general = 0;
                         foreach ($consumos as $cons): 
                             $total_general = $cons['total_costo'];
                         ?>
                             <tr>
                                 <td><strong><?php echo htmlspecialchars($cons['proyecto_nombre']); ?></strong></td>
                                 <td>
                                     <strong><?php echo htmlspecialchars($cons['material_codigo']); ?></strong><br>
                                     <small><?php echo htmlspecialchars($cons['material_nombre']); ?></small>
                                 </td>
                                 <td><?php echo number_format($cons['total_cantidad'], 2); ?></td>
                                 <td><strong>Bs. <?php echo number_format($cons['total_costo'], 2); ?></strong></td>
                             </tr>
                         <?php endforeach; ?>
                         <tr style="background: var(--bg-tertiary); font-weight: 600;">
                             <td colspan="3" style="text-align: right;"><strong>TOTAL GENERAL</strong></td>
                             <td><strong>Bs. <?php echo number_format($total_general, 2); ?></strong></td>
                         </tr>
                     </tbody>
                 </table>
             </div>
         <?php endif; ?>
     </div>
 </div>
 
 <?php require_once '../../includes/footer.php'; ?>
 
 ```
 
 ## modules/reportes/inventario.php
 
 ```php
 <?php
 require_once '../../includes/header.php';
 
 $almacen_id = $_GET['almacen_id'] ?? '';
 $categoria_id = $_GET['categoria_id'] ?? '';
 
 $where = [];
 $params = [];
 
 if (!empty($almacen_id)) {
     $where[] = "i.almacen_id = ?";
     $params[] = $almacen_id;
 }
 
 if (!empty($categoria_id)) {
     $where[] = "m.categoria_id = ?";
     $params[] = $categoria_id;
 }
 
 $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
 
 $query = "
     SELECT m.codigo, m.nombre, m.marca,
            c.nombre as categoria,
            u.abreviacion as unidad,
            a.nombre as almacen,
            i.cantidad,
            i.costo_promedio,
            (i.cantidad * i.costo_promedio) as valor_total
     FROM inventario_stock i
     JOIN materiales m ON i.material_id = m.id
     LEFT JOIN categorias c ON m.categoria_id = c.id
     LEFT JOIN unidades u ON m.unidad_base_id = u.id
     JOIN almacenes a ON i.almacen_id = a.id
     $whereClause
     ORDER BY a.nombre, m.nombre
 ";
 
 $inventario = getMultipleRecords($query, $params);
 
 // Calcular totales
 $total_valor = array_sum(array_column($inventario, 'valor_total'));
 
 $almacenes = getMultipleRecords("SELECT * FROM almacenes ORDER BY nombre");
 $categorias = getMultipleRecords("SELECT * FROM categorias ORDER BY nombre");
 ?>
 
 <div class="page-header">
     <h1><i class="fas fa-clipboard-list"></i> Reporte de Inventario</h1>
     <p>Inventario valorizado por almacén</p>
 </div>
 
 <div class="filters">
     <form method="GET" class="filters-row">
         <div class="form-group">
             <label>Almacén</label>
             <select name="almacen_id">
                 <option value="">Todos los almacenes</option>
                 <?php foreach ($almacenes as $alm): ?>
                     <option value="<?php echo $alm['id']; ?>" <?php echo $almacen_id == $alm['id'] ? 'selected' : ''; ?>>
                         <?php echo htmlspecialchars($alm['nombre']); ?>
                     </option>
                 <?php endforeach; ?>
             </select>
         </div>
         
         <div class="form-group">
             <label>Categoría</label>
             <select name="categoria_id">
                 <option value="">Todas las categorías</option>
                 <?php foreach ($categorias as $cat): ?>
                     <option value="<?php echo $cat['id']; ?>" <?php echo $categoria_id == $cat['id'] ? 'selected' : ''; ?>>
                         <?php echo htmlspecialchars($cat['nombre']); ?>
                     </option>
                 <?php endforeach; ?>
             </select>
         </div>
         
         <div class="form-group">
             <button type="submit" class="btn btn-primary">
                 <i class="fas fa-filter"></i> Filtrar
             </button>
             <a href="/proyecto_inventario/modules/reportes/inventario.php" class="btn btn-secondary">
                 <i class="fas fa-redo"></i> Limpiar
             </a>
             <a href="/proyecto_inventario/modules/reportes/exportar_inventario.php?<?php echo http_build_query($_GET); ?>" 
                class="btn btn-success" target="_blank">
                 <i class="fas fa-file-excel"></i> Exportar Excel
             </a>
         </div>
     </form>
 </div>
 
 <div class="card">
     <div class="card-header">
         <h2><i class="fas fa-boxes"></i> Inventario Valorizado</h2>
         <div style="font-size: 1.25rem; font-weight: 600; color: var(--blue-light);">
             Total: Bs. <?php echo number_format($total_valor, 2); ?>
         </div>
     </div>
     <div class="card-body">
         <?php if (empty($inventario)): ?>
             <div class="empty-state">
                 <i class="fas fa-box-open"></i>
                 <p>No hay inventario para mostrar</p>
             </div>
         <?php else: ?>
             <div style="overflow-x: auto;">
                 <table class="data-table">
                     <thead>
                         <tr>
                             <th>Código</th>
                             <th>Material</th>
                             <th>Marca</th>
                             <th>Categoría</th>
                             <th>Almacén</th>
                             <th>Cantidad</th>
                             <th>Unidad</th>
                             <th>Costo Promedio</th>
                             <th>Valor Total</th>
                         </tr>
                     </thead>
                     <tbody>
                         <?php foreach ($inventario as $item): ?>
                             <tr>
                                 <td><strong><?php echo htmlspecialchars($item['codigo']); ?></strong></td>
                                 <td><?php echo htmlspecialchars($item['nombre']); ?></td>
                                 <td><?php echo htmlspecialchars($item['marca'] ?? '-'); ?></td>
                                 <td><?php echo htmlspecialchars($item['categoria'] ?? '-'); ?></td>
                                 <td><?php echo htmlspecialchars($item['almacen']); ?></td>
                                 <td><?php echo number_format($item['cantidad'], 2); ?></td>
                                 <td><?php echo htmlspecialchars($item['unidad']); ?></td>
                                 <td>Bs. <?php echo number_format($item['costo_promedio'], 2); ?></td>
                                 <td><strong>Bs. <?php echo number_format($item['valor_total'], 2); ?></strong></td>
                             </tr>
                         <?php endforeach; ?>
                         <tr style="background: var(--bg-tertiary); font-weight: 600;">
                             <td colspan="8" style="text-align: right;"><strong>TOTAL GENERAL</strong></td>
                             <td><strong>Bs. <?php echo number_format($total_valor, 2); ?></strong></td>
                         </tr>
                     </tbody>
                 </table>
             </div>
         <?php endif; ?>
     </div>
 </div>
 
 <?php require_once '../../includes/footer.php'; ?>
 
 ```
 
 ## database.sql
 
 ```sql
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
 
 ```
 
 ## install/full_schema.sql
 
 ```sql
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
 
 ```
 
 ## assets/css/style.css
 
 ```css
 /* ============================================
    SISTEMA DE INVENTARIO - TEMA OSCURO ELEGANTE
    Colores: Gris Oscuro y Azul Oscuro
    ============================================ */
 
 :root {
     /* Colores principales actualizados para mayor contraste */
     --bg-primary: #0f172a;
     --bg-secondary: #111827;
     --bg-tertiary: #151c2f;
     --bg-card: #0f1628;
 
     /* Paleta azul-violeta vibrante */
     --blue-dark: #1d2543;
     --blue-medium: #3b5bdb;
     --blue-light: #60a5fa;
     --blue-accent: #7c3aed;
 
     /* Gris oscuro */
     --gray-dark: #0b1222;
     --gray-medium: #1f2937;
     --gray-light: #374151;
     --gray-lighter: #9ca3af;
 
     /* Texto */
     --text-primary: #e8ecf5;
     --text-secondary: #c7d1e5;
     --text-muted: #94a3b8;
 
     /* Estados */
     --success: #22c55e;
     --warning: #fbbf24;
     --danger: #ef4444;
     --info: #38bdf8;
 
     /* Bordes */
     --border-color: #1f2a44;
     --border-radius: 10px;
 
     /* Sombras */
     --shadow-sm: 0 1px 2px rgba(8, 15, 35, 0.35);
     --shadow-md: 0 4px 12px rgba(8, 15, 35, 0.45);
     --shadow-lg: 0 20px 35px rgba(8, 15, 35, 0.55);
 }
 
 * {
     margin: 0;
     padding: 0;
     box-sizing: border-box;
 }
 
 body {
     font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
     background: radial-gradient(circle at 10% 20%, rgba(92, 110, 255, 0.08), transparent 35%),
                 radial-gradient(circle at 90% 10%, rgba(124, 58, 237, 0.12), transparent 40%),
                 radial-gradient(circle at 50% 80%, rgba(56, 189, 248, 0.08), transparent 40%),
                 var(--bg-primary);
     color: var(--text-primary);
     line-height: 1.6;
 }
 
 /* ============================================
    LAYOUT PRINCIPAL
    ============================================ */
 
 .app-container {
     display: flex;
     min-height: 100vh;
 }
 
 /* Sidebar */
 .sidebar {
     width: 280px;
     background: var(--bg-secondary);
     border-right: 1px solid var(--border-color);
     display: flex;
     flex-direction: column;
     position: fixed;
     height: 100vh;
     overflow-y: auto;
     z-index: 1000;
 }
 
 .sidebar-header {
     padding: 1.5rem;
     background: linear-gradient(135deg, var(--blue-dark), var(--blue-accent));
     border-bottom: 2px solid rgba(124, 58, 237, 0.4);
 }
 
 .sidebar-header h2 {
     font-size: 1.5rem;
     margin-bottom: 0.5rem;
     color: var(--text-primary);
 }
 
 .sidebar-header h2 i {
     color: var(--blue-light);
     margin-right: 0.5rem;
 }
 
 .user-info {
     font-size: 0.875rem;
     color: var(--text-secondary);
     display: flex;
     align-items: center;
     gap: 0.5rem;
     flex-wrap: wrap;
 }
 
 .role-badge {
     background: var(--blue-accent);
     padding: 0.25rem 0.5rem;
     border-radius: 4px;
     font-size: 0.75rem;
     font-weight: 600;
 }
 
 .sidebar-nav {
     flex: 1;
     padding: 1rem 0;
 }
 
 .nav-section {
     margin-bottom: 1rem;
 }
 
 .nav-section-title {
     padding: 0.75rem 1.5rem;
     font-size: 0.75rem;
     text-transform: uppercase;
     letter-spacing: 1px;
     color: var(--text-muted);
     font-weight: 600;
 }
 
 .nav-item {
     display: flex;
     align-items: center;
     padding: 0.875rem 1.5rem;
     color: var(--text-secondary);
     text-decoration: none;
     transition: all 0.3s ease;
     border-left: 3px solid transparent;
 }
 
 .nav-item:hover {
     background: var(--bg-tertiary);
     color: var(--text-primary);
     border-left-color: var(--blue-medium);
 }
 
 .nav-item.active {
     background: var(--bg-tertiary);
     color: var(--blue-light);
     border-left-color: var(--blue-light);
     font-weight: 600;
 }
 
 .nav-item i {
     width: 20px;
     margin-right: 0.75rem;
 }
 
 .sidebar-footer {
     padding: 1rem;
     border-top: 1px solid var(--border-color);
 }
 
 .logout-btn {
     color: var(--danger) !important;
 }
 
 .logout-btn:hover {
     background: rgba(239, 68, 68, 0.1) !important;
 }
 
 /* Main Content */
 .main-content {
     flex: 1;
     margin-left: 280px;
     padding: 2rem;
     background: var(--bg-primary);
     min-height: 100vh;
 }
 
 /* ============================================
    PÁGINA DE LOGIN
    ============================================ */
 
 .login-page {
     background: linear-gradient(135deg, var(--bg-primary) 0%, var(--blue-dark) 100%);
     display: flex;
     align-items: center;
     justify-content: center;
     min-height: 100vh;
 }
 
 .login-container {
     width: 100%;
     max-width: 420px;
     padding: 2rem;
 }
 
 .login-box {
     background: var(--bg-secondary);
     border-radius: var(--border-radius);
     padding: 2.5rem;
     box-shadow: var(--shadow-lg);
     border: 1px solid var(--border-color);
 }
 
 .login-header {
     text-align: center;
     margin-bottom: 2rem;
 }
 
 .login-header i {
     font-size: 3rem;
     color: var(--blue-light);
     margin-bottom: 1rem;
 }
 
 .login-header h1 {
     font-size: 1.75rem;
     margin-bottom: 0.5rem;
 }
 
 .login-header p {
     color: var(--text-muted);
     font-size: 0.875rem;
 }
 
 .login-form {
     margin-top: 2rem;
 }
 
 .login-footer {
     margin-top: 1.5rem;
     text-align: center;
     font-size: 0.875rem;
     color: var(--text-muted);
 }
 
 /* ============================================
    COMPONENTES GENERALES
    ============================================ */
 
 .page-header {
     margin-bottom: 2rem;
 }
 
 .page-header h1 {
     font-size: 2rem;
     margin-bottom: 0.5rem;
     color: var(--text-primary);
 }
 
 .page-header h1 i {
     color: var(--blue-light);
     margin-right: 0.5rem;
 }
 
 .page-header p {
     color: var(--text-muted);
 }
 
 /* Cards */
 .dashboard-card, .card {
     background: var(--bg-card);
     border-radius: var(--border-radius);
     border: 1px solid var(--border-color);
     margin-bottom: 1.5rem;
     box-shadow: var(--shadow-md);
     overflow: hidden;
 }
 
 .card-header {
     padding: 1.5rem;
     background: var(--bg-tertiary);
     border-bottom: 1px solid var(--border-color);
     display: flex;
     justify-content: space-between;
     align-items: center;
 }
 
 .card-header h2 {
     font-size: 1.25rem;
     color: var(--text-primary);
 }
 
 .card-header h2 i {
     color: var(--blue-light);
     margin-right: 0.5rem;
 }
 
 .card-body {
     padding: 1.5rem;
 }
 
 /* Onboarding / pasos */
 .onboarding-card {
     background: radial-gradient(circle at 15% 30%, rgba(124, 58, 237, 0.08), transparent 40%),
                 radial-gradient(circle at 85% 20%, rgba(96, 165, 250, 0.12), transparent 35%),
                 var(--bg-card);
     border: 1px solid rgba(124, 58, 237, 0.2);
     box-shadow: var(--shadow-lg);
 }
 
 .onboarding-card .card-header {
     background: transparent;
     border-bottom-color: rgba(124, 58, 237, 0.3);
     align-items: flex-start;
 }
 
 .onboarding-meta {
     display: flex;
     align-items: center;
     gap: 1rem;
     color: var(--text-muted);
     font-size: 0.95rem;
 }
 
 .progress-track {
     width: 220px;
     background: rgba(96, 165, 250, 0.08);
     border-radius: 999px;
     border: 1px solid rgba(124, 58, 237, 0.25);
     overflow: hidden;
     height: 10px;
     box-shadow: var(--shadow-sm) inset;
 }
 
 .progress-track .progress-fill {
     height: 100%;
     background: linear-gradient(90deg, var(--blue-medium), var(--blue-accent));
     border-radius: 999px;
     transition: width 0.35s ease;
 }
 
 .setup-steps {
     list-style: none;
     margin: 0;
     padding: 0;
     display: grid;
     grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
     gap: 1rem;
 }
 
 .setup-steps li {
     background: linear-gradient(145deg, rgba(61, 78, 140, 0.25), rgba(124, 58, 237, 0.2));
     border: 1px solid rgba(124, 58, 237, 0.35);
     border-radius: 14px;
     padding: 1.25rem;
     position: relative;
     overflow: hidden;
     box-shadow: var(--shadow-md);
     transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
 }
 
 .setup-steps li::before {
     content: '';
     position: absolute;
     inset: 0;
     background: linear-gradient(135deg, rgba(96, 165, 250, 0.15), rgba(124, 58, 237, 0.12));
     opacity: 0;
     transition: opacity 0.3s ease;
 }
 
 .setup-steps li:hover {
     transform: translateY(-3px);
     box-shadow: var(--shadow-lg);
     border-color: rgba(96, 165, 250, 0.55);
 }
 
 .setup-steps li:hover::before {
     opacity: 1;
 }
 
 .step-head {
     display: flex;
     align-items: center;
     justify-content: space-between;
     position: relative;
     z-index: 1;
 }
 
 .step-title {
     font-weight: 700;
     color: var(--text-primary);
     display: flex;
     gap: 0.6rem;
     align-items: center;
 }
 
 .step-dot {
     width: 32px;
     height: 32px;
     border-radius: 50%;
     background: linear-gradient(135deg, var(--blue-medium), var(--blue-accent));
     display: grid;
     place-items: center;
     color: white;
     font-weight: 700;
     box-shadow: var(--shadow-sm);
 }
 
 .step-description {
     color: var(--text-secondary);
     margin: 0.75rem 0 1rem;
     position: relative;
     z-index: 1;
 }
 
 .step-actions {
     display: flex;
     justify-content: space-between;
     align-items: center;
     gap: 0.75rem;
     position: relative;
     z-index: 1;
 }
 
 .step-actions .badge {
     border: 1px solid rgba(255, 255, 255, 0.05);
 }
 
 .step-status-ok {
     background: rgba(34, 197, 94, 0.12);
     color: var(--success);
     border-color: rgba(34, 197, 94, 0.35);
 }
 
 .step-status-pending {
     background: rgba(251, 191, 36, 0.12);
     color: var(--warning);
     border-color: rgba(251, 191, 36, 0.3);
 }
 
 /* Estadísticas */
 .stats-grid {
     display: grid;
     grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
     gap: 1.5rem;
     margin-bottom: 2rem;
 }
 
 .stat-card {
     background: var(--bg-card);
     border-radius: var(--border-radius);
     padding: 1.5rem;
     display: flex;
     align-items: center;
     gap: 1.5rem;
     border: 1px solid var(--border-color);
     box-shadow: var(--shadow-md);
     transition: transform 0.3s ease, box-shadow 0.3s ease;
 }
 
 .stat-card:hover {
     transform: translateY(-2px);
     box-shadow: var(--shadow-lg);
 }
 
 .stat-icon {
     width: 60px;
     height: 60px;
     border-radius: 12px;
     display: flex;
     align-items: center;
     justify-content: center;
     font-size: 1.5rem;
 }
 
 .stat-icon.blue {
     background: linear-gradient(135deg, var(--blue-medium), var(--blue-accent));
     color: white;
 }
 
 .stat-icon.dark-blue {
     background: linear-gradient(135deg, var(--blue-dark), var(--blue-medium));
     color: white;
 }
 
 .stat-icon.gray {
     background: linear-gradient(135deg, var(--gray-medium), var(--gray-light));
     color: white;
 }
 
 .stat-info h3 {
     font-size: 2rem;
     font-weight: 700;
     color: var(--text-primary);
     margin-bottom: 0.25rem;
 }
 
 .stat-info p {
     color: var(--text-muted);
     font-size: 0.875rem;
 }
 
 /* Dashboard Grid */
 .dashboard-grid {
     display: grid;
     grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
     gap: 1.5rem;
     margin-bottom: 2rem;
 }
 
 /* Tablas */
 .data-table {
     width: 100%;
     border-collapse: collapse;
 }
 
 .data-table thead {
     background: var(--bg-tertiary);
 }
 
 .data-table th {
     padding: 0.875rem;
     text-align: left;
     font-weight: 600;
     color: var(--text-primary);
     font-size: 0.875rem;
     text-transform: uppercase;
     letter-spacing: 0.5px;
     border-bottom: 2px solid var(--border-color);
 }
 
 .data-table td {
     padding: 0.875rem;
     border-bottom: 1px solid var(--border-color);
     color: var(--text-secondary);
 }
 
 .data-table tbody tr {
     transition: background 0.2s ease;
 }
 
 .data-table tbody tr:hover {
     background: var(--bg-tertiary);
 }
 
 /* Badges */
 .badge {
     display: inline-block;
     padding: 0.25rem 0.75rem;
     border-radius: 4px;
     font-size: 0.75rem;
     font-weight: 600;
     text-transform: uppercase;
 }
 
 .badge-success {
     background: rgba(16, 185, 129, 0.2);
     color: var(--success);
 }
 
 .badge-danger {
     background: rgba(239, 68, 68, 0.2);
     color: var(--danger);
 }
 
 .badge-warning {
     background: rgba(245, 158, 11, 0.2);
     color: var(--warning);
 }
 
 .badge-info {
     background: rgba(59, 130, 246, 0.2);
     color: var(--info);
 }
 
 /* Botones */
 .btn {
     display: inline-flex;
     align-items: center;
     gap: 0.5rem;
     padding: 0.75rem 1.5rem;
     border: none;
     border-radius: var(--border-radius);
     font-size: 0.875rem;
     font-weight: 600;
     cursor: pointer;
     transition: all 0.3s ease;
     text-decoration: none;
 }
 
 .btn-primary {
     background: linear-gradient(135deg, var(--blue-medium), var(--blue-accent));
     color: white;
     box-shadow: var(--shadow-sm);
 }
 
 .btn-primary:hover {
     background: linear-gradient(135deg, var(--blue-accent), var(--blue-medium));
     transform: translateY(-1px);
     box-shadow: var(--shadow-md);
 }
 
 .btn-secondary {
     background: var(--gray-medium);
     color: var(--text-primary);
 }
 
 .btn-secondary:hover {
     background: var(--gray-light);
 }
 
 .btn-success {
     background: var(--success);
     color: white;
 }
 
 .btn-danger {
     background: var(--danger);
     color: white;
 }
 
 .btn-danger:hover {
     background: #dc2626;
 }
 
 .btn-warning {
     background: var(--warning);
     color: white;
 }
 
 .btn-block {
     width: 100%;
     justify-content: center;
 }
 
 .btn-sm {
     padding: 0.5rem 1rem;
     font-size: 0.75rem;
 }
 
 .btn-link {
     color: var(--blue-light);
     text-decoration: none;
     font-size: 0.875rem;
     font-weight: 500;
 }
 
 .btn-link:hover {
     text-decoration: underline;
 }
 
 /* Formularios */
 .form-group {
     margin-bottom: 1.5rem;
 }
 
 .form-group label {
     display: block;
     margin-bottom: 0.5rem;
     color: var(--text-primary);
     font-weight: 500;
     font-size: 0.875rem;
 }
 
 .form-group label i {
     margin-right: 0.5rem;
     color: var(--blue-light);
 }
 
 .form-group input,
 .form-group select,
 .form-group textarea {
     width: 100%;
     padding: 0.875rem;
     background: var(--bg-tertiary);
     border: 1px solid var(--border-color);
     border-radius: var(--border-radius);
     color: var(--text-primary);
     font-size: 0.875rem;
     transition: all 0.3s ease;
 }
 
 .form-group input:focus,
 .form-group select:focus,
 .form-group textarea:focus {
     outline: none;
     border-color: var(--blue-medium);
     box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
 }
 
 .form-group input::placeholder,
 .form-group textarea::placeholder {
     color: var(--text-muted);
 }
 
 .form-row {
     display: grid;
     grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
     gap: 1rem;
 }
 
 /* Alertas */
 .alert {
     padding: 1rem;
     border-radius: var(--border-radius);
     margin-bottom: 1rem;
     display: flex;
     align-items: center;
     gap: 0.75rem;
 }
 
 .alert-error {
     background: rgba(239, 68, 68, 0.1);
     border: 1px solid rgba(239, 68, 68, 0.3);
     color: var(--danger);
 }
 
 .alert-success {
     background: rgba(16, 185, 129, 0.1);
     border: 1px solid rgba(16, 185, 129, 0.3);
     color: var(--success);
 }
 
 .alert-warning {
     background: rgba(245, 158, 11, 0.1);
     border: 1px solid rgba(245, 158, 11, 0.3);
     color: var(--warning);
 }
 
 .alert-info {
     background: rgba(59, 130, 246, 0.1);
     border: 1px solid rgba(59, 130, 246, 0.3);
     color: var(--info);
 }
 
 /* Empty State */
 .empty-state {
     text-align: center;
     padding: 3rem;
     color: var(--text-muted);
 }
 
 .empty-state i {
     font-size: 3rem;
     margin-bottom: 1rem;
     opacity: 0.5;
 }
 
 /* Acciones */
 .actions {
     display: flex;
     gap: 0.5rem;
     align-items: center;
 }
 
 .action-btn {
     padding: 0.5rem;
     background: transparent;
     border: none;
     color: var(--text-secondary);
     cursor: pointer;
     border-radius: 4px;
     transition: all 0.2s ease;
 }
 
 .action-btn:hover {
     background: var(--bg-tertiary);
     color: var(--text-primary);
 }
 
 .action-btn.edit {
     color: var(--info);
 }
 
 .action-btn.delete {
     color: var(--danger);
 }
 
 .action-btn.view {
     color: var(--success);
 }
 
 /* Filtros y búsqueda */
 .filters {
     background: var(--bg-card);
     padding: 1.5rem;
     border-radius: var(--border-radius);
     margin-bottom: 1.5rem;
     border: 1px solid var(--border-color);
 }
 
 .filters-row {
     display: grid;
     grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
     gap: 1rem;
     align-items: end;
 }
 
 .search-box {
     position: relative;
 }
 
 .search-box input {
     padding-left: 2.5rem;
 }
 
 .search-box i {
     position: absolute;
     left: 0.875rem;
     top: 50%;
     transform: translateY(-50%);
     color: var(--text-muted);
 }
 
 /* Paginación */
 .pagination {
     display: flex;
     justify-content: center;
     gap: 0.5rem;
     margin-top: 1.5rem;
 }
 
 .pagination a,
 .pagination span {
     padding: 0.5rem 0.75rem;
     background: var(--bg-tertiary);
     color: var(--text-secondary);
     text-decoration: none;
     border-radius: 4px;
     border: 1px solid var(--border-color);
 }
 
 .pagination a:hover {
     background: var(--blue-medium);
     color: white;
 }
 
 .pagination .active {
     background: var(--blue-medium);
     color: white;
 }
 
 /* Responsive */
 @media (max-width: 768px) {
     .sidebar {
         transform: translateX(-100%);
         transition: transform 0.3s ease;
     }
     
     .sidebar.open {
         transform: translateX(0);
     }
     
     .main-content {
         margin-left: 0;
         padding: 1rem;
     }
     
     .dashboard-grid {
         grid-template-columns: 1fr;
     }
     
     .stats-grid {
         grid-template-columns: 1fr;
     }
 }
 
 /* Scrollbar personalizado */
 ::-webkit-scrollbar {
     width: 8px;
     height: 8px;
 }
 
 ::-webkit-scrollbar-track {
     background: var(--bg-secondary);
 }
 
 ::-webkit-scrollbar-thumb {
     background: var(--gray-medium);
     border-radius: 4px;
 }
 
 ::-webkit-scrollbar-thumb:hover {
     background: var(--gray-light);
 }
 
 
 ```
 

