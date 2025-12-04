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
 