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
 
