<?php
require_once __DIR__ . '/../includes/app.php';

// Confirmar el rol y redirigir al perfil compartido
require_role('estudiante');
redirect_to('profile.php');




