<?php
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard">
    <div class="page-header">
        <h1><i class="fas fa-circle-question"></i> Preguntas Frecuentes</h1>
        <p>Respuestas rápidas sobre soporte de productos de estética.</p>
    </div>

    <div class="dashboard-card">
        <div class="card-header">
            <h2><i class="fas fa-user-shield"></i> Cuenta y seguridad</h2>
        </div>
        <div class="card-body faq-list">
            <div class="faq-item">
                <h3>¿Cómo creo una cuenta?</h3>
                <p>Ingresa a la opción "Crear cuenta" en el inicio de sesión, completa tu nombre, correo, teléfono y crea una contraseña segura. Recibirás acceso inmediato como cliente.</p>
            </div>
            <div class="faq-item">
                <h3>¿Puedo recuperar mi contraseña?</h3>
                <p>El módulo de recuperación por correo está habilitado por el equipo de soporte. Si tienes problemas, solicita un restablecimiento a un agente.</p>
            </div>
        </div>
    </div>

    <div class="dashboard-card">
        <div class="card-header">
            <h2><i class="fas fa-ticket"></i> Tickets y seguimiento</h2>
        </div>
        <div class="card-body faq-list">
            <div class="faq-item">
                <h3>¿Qué tipos de tickets puedo crear?</h3>
                <p>Consulta de uso, reclamo de producto, garantía o devoluciones. Puedes agregar prioridad y adjuntar fotos, videos o documentos para acelerar la respuesta.</p>
            </div>
            <div class="faq-item">
                <h3>¿Cómo sé el estado de mi solicitud?</h3>
                <p>Cada ticket muestra su estado: Pendiente, En proceso o Resuelto. Recibirás alertas cuando un agente responda o cambie el estado.</p>
            </div>
            <div class="faq-item">
                <h3>¿Puedo cerrar o reabrir un ticket?</h3>
                <p>Sí. Cuando estés conforme marca como Resuelto. Si surge un ajuste, puedes reabrirlo dentro de las 48 horas posteriores al cierre.</p>
            </div>
        </div>
    </div>

    <div class="dashboard-card">
        <div class="card-header">
            <h2><i class="fas fa-comments"></i> Chat y calificaciones</h2>
        </div>
        <div class="card-body faq-list">
            <div class="faq-item">
                <h3>¿Hay chat en tiempo real?</h3>
                <p>Cuando un agente está disponible verás la opción de chat en vivo. Tus conversaciones quedan guardadas en el historial del ticket.</p>
            </div>
            <div class="faq-item">
                <h3>¿Cómo califico la atención?</h3>
                <p>Al finalizar un ticket puedes evaluar la respuesta con 1 a 5 estrellas y dejar un comentario. Esto alimenta los reportes de satisfacción.</p>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
