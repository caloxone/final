<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

requireAuth();

$currentUser = getCurrentUser();
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
$dbError = getDBError();

if (!function_exists('isActive')) {
    function isActive($currentPath, $patterns) {
        foreach ((array) $patterns as $pattern) {
            if (strpos($currentPath, $pattern) !== false) {
                return 'active';
            }
        }
        return '';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Atención al Cliente - Productos de Estética</title>

    <!-- ⚠️ IMPORTANTE: usa el CSS naranja que creamos -->
<link rel="stylesheet" href="/proyecto_inventario/assets/css/style.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<div class="app-container">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <h2><i class="fas fa-headset"></i> Soporte Estética</h2>
            <p class="user-info">
                <i class="fas fa-user"></i>
                <?php echo htmlspecialchars($currentUser['nombre_completo'] ?? $currentUser['nombre_usuario']); ?>
                <span class="role-badge">
                    <?php echo htmlspecialchars($currentUser['rol_nombre']); ?>
                </span>
            </p>
        </div>

        <nav class="sidebar-nav">
            <!-- DASHBOARD -->
            <a href="/proyecto_inventario/index.php"
               class="nav-item <?php echo isActive($currentPath, '/index.php'); ?>">
                <i class="fas fa-home"></i> Dashboard
            </a>

            <!-- PRODUCTOS -->
            <div class="nav-section">
                <div class="nav-section-title">
                    <i class="fas fa-spray-can-sparkles"></i> Productos
                </div>
                <a href="/proyecto_inventario/modules/materiales/listar.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/materiales/listar.php'); ?>">
                    <i class="fas fa-list"></i> Catálogo de Productos
                </a>
                <a href="/proyecto_inventario/modules/materiales/crear.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/materiales/crear.php'); ?>">
                    <i class="fas fa-plus"></i> Nuevo Producto
                </a>
                <a href="/proyecto_inventario/modules/materiales/categorias.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/materiales/categorias.php'); ?>">
                    <i class="fas fa-tags"></i> Categorías de Estética
                </a>
            </div>

            <!-- PROVEEDORES Y MARCAS -->
            <div class="nav-section">
                <div class="nav-section-title">
                    <i class="fas fa-handshake"></i> Proveedores y Marcas
                </div>
                <a href="/proyecto_inventario/modules/proveedores/listar.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/proveedores/listar.php'); ?>">
                    <i class="fas fa-list"></i> Aliados Comerciales
                </a>
                <a href="/proyecto_inventario/modules/proveedores/crear.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/proveedores/crear.php'); ?>">
                    <i class="fas fa-plus"></i> Nuevo Aliado
                </a>
            </div>

            <!-- SOLICITUDES Y MOVIMIENTOS -->
            <div class="nav-section">
                <div class="nav-section-title">
                    <i class="fas fa-comments"></i> Solicitudes y Movimientos
                </div>
                <a href="/proyecto_inventario/modules/movimientos/ingresos.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/movimientos/ingresos.php'); ?>">
                    <i class="fas fa-arrow-down"></i> Ingresos al Catálogo
                </a>
                <a href="/proyecto_inventario/modules/movimientos/salidas.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/movimientos/salidas.php'); ?>">
                    <i class="fas fa-arrow-up"></i> Atenciones y Salidas
                </a>
                <a href="/proyecto_inventario/modules/movimientos/kardex.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/movimientos/kardex.php'); ?>">
                    <i class="fas fa-history"></i> Historial de Atención
                </a>
                <a href="/proyecto_inventario/modules/movimientos/transferencias.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/movimientos/transferencias.php'); ?>">
                    <i class="fas fa-shipping-fast"></i> Transferencias
                </a>
            </div>

            <!-- COMPRAS Y ABASTECIMIENTO -->
            <div class="nav-section">
                <div class="nav-section-title">
                    <i class="fas fa-shopping-cart"></i> Compras y Abastecimiento
                </div>
                <a href="/proyecto_inventario/modules/compras/ordenes.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/compras/ordenes.php'); ?>">
                    <i class="fas fa-file-invoice"></i> Órdenes a Proveedores
                </a>
                <a href="/proyecto_inventario/modules/compras/facturas.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/compras/facturas.php'); ?>">
                    <i class="fas fa-receipt"></i> Facturas y Recepciones
                </a>
            </div>

            <!-- REPORTES -->
            <div class="nav-section">
                <div class="nav-section-title">
                    <i class="fas fa-chart-bar"></i> Reportes y Alertas
                </div>
                <a href="/proyecto_inventario/modules/reportes/inventario.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/reportes/inventario.php'); ?>">
                    <i class="fas fa-clipboard-list"></i> Inventario de Estética
                </a>
                <a href="/proyecto_inventario/modules/reportes/consumos.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/reportes/consumos.php'); ?>">
                    <i class="fas fa-chart-line"></i> Consumos por Campaña
                </a>
                <a href="/proyecto_inventario/modules/reportes/alertas.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/reportes/alertas.php'); ?>">
                    <i class="fas fa-exclamation-triangle"></i> Alertas de Stock
                </a>
            </div>

            <!-- AYUDA -->
            <div class="nav-section">
                <div class="nav-section-title">
                    <i class="fas fa-life-ring"></i> Ayuda al Cliente
                </div>
                <a href="/proyecto_inventario/modules/faq.php"
                   class="nav-item <?php echo isActive($currentPath, '/modules/faq.php'); ?>">
                    <i class="fas fa-circle-question"></i> Preguntas Frecuentes
                </a>
            </div>

            <!-- ADMIN -->
            <?php if (hasRole(['Administrador'])): ?>
                <div class="nav-section">
                    <div class="nav-section-title">
                        <i class="fas fa-cog"></i> Configuración
                    </div>
                    <a href="/proyecto_inventario/modules/admin/usuarios.php"
                       class="nav-item <?php echo isActive($currentPath, '/modules/admin/usuarios.php'); ?>">
                        <i class="fas fa-users"></i> Equipo de Atención
                    </a>
                    <a href="/proyecto_inventario/modules/admin/almacenes.php"
                       class="nav-item <?php echo isActive($currentPath, '/modules/admin/almacenes.php'); ?>">
                        <i class="fas fa-warehouse"></i> Centros de Distribución
                    </a>
                    <a href="/proyecto_inventario/modules/admin/proyectos.php"
                       class="nav-item <?php echo isActive($currentPath, '/modules/admin/proyectos.php'); ?>">
                        <i class="fas fa-building"></i> Campañas
                    </a>
                </div>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <a href="/proyecto_inventario/logout.php" class="nav-item logout-btn">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <?php if (!empty($dbError)): ?>
            <div class="alert alert-error">
                <i class="fas fa-plug-circle-xmark"></i>
                <?php echo htmlspecialchars($dbError); ?>
                <div class="actions">
                    <a class="btn btn-primary btn-sm"
                       href="/proyecto_inventario/install/init_data.php">
                        <i class="fas fa-wrench"></i> Intentar autoconectar
                    </a>
                </div>
            </div>
        <?php endif; ?>
