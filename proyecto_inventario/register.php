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
 