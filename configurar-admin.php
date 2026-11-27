<?php
// Impide configurar el administrador desde otro equipo.
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Esta configuración solo está disponible desde este equipo.');
}

require_once __DIR__ . '/api/iniciar_sesion.php';
require_once __DIR__ . '/api/conexion.php';
require_once __DIR__ . '/api/actualizar_esquema.php';

// Protege el formulario de configuración contra solicitudes externas.
if (empty($_SESSION['csrf_setup'])) {
    $_SESSION['csrf_setup'] = bin2hex(random_bytes(32));
}

$configurado = false;
$error = '';
$exito = '';

// Comprueba si ya existe un administrador y procesa la configuración inicial.
try {
    $tabla = $conexion->query("SHOW TABLES LIKE 'administradores'")->fetchColumn();
    if ($tabla) {
        $configurado = (int) $conexion->query('SELECT COUNT(*) FROM administradores')->fetchColumn() > 0;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$configurado) {
        $token = $_POST['csrf'] ?? '';
        if (!hash_equals($_SESSION['csrf_setup'], $token)) {
            $error = 'La sesión expiró. Recarga esta página e inténtalo de nuevo.';
        } elseif (
            !is_string($_POST['usuario'] ?? null) ||
            !is_string($_POST['contrasena'] ?? null) ||
            !is_string($_POST['confirmacion'] ?? null)
        ) {
            $error = 'Completa los campos de usuario y contraseña.';
        } else {
            $usuario = trim($_POST['usuario']);
            $contrasena = $_POST['contrasena'];
            $confirmacion = $_POST['confirmacion'];

            if (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $usuario)) {
                $error = 'El usuario debe tener entre 3 y 60 caracteres: letras, números, punto, guion o guion bajo.';
            } elseif (mb_strlen($contrasena) < 12 || mb_strlen($contrasena) > 200) {
                $error = 'La contraseña debe tener entre 12 y 200 caracteres.';
            } elseif ($contrasena !== $confirmacion) {
                $error = 'Las contraseñas no coinciden.';
            } else {
                $conexion->exec(
                    'CREATE TABLE IF NOT EXISTS administradores (' .
                    'id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, ' .
                    'usuario VARCHAR(60) NOT NULL UNIQUE, ' .
                    'contrasena_hash VARCHAR(255) NOT NULL, ' .
                    'creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP' .
                    ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
                );

                actualizarEsquemaAdopcion($conexion);

                $insertar = $conexion->prepare(
                    'INSERT INTO administradores (usuario, contrasena_hash) VALUES (?, ?)'
                );
                $insertar->execute([$usuario, password_hash($contrasena, PASSWORD_DEFAULT)]);
                $configurado = true;
                $exito = 'Administrador configurado. Ya puedes iniciar sesión en el panel.';
                unset($_SESSION['csrf_setup']);
            }
        }
    }
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    $error = 'No se pudo completar la configuración. Verifica la conexión y las tablas de MySQL.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Configurar administrador · Hogar de Patitas</title>
  <link rel="stylesheet" href="estilo.css?v=6">
</head>
<body class="admin-page">
  <!-- Formulario de configuración inicial o aviso de que ya quedó bloqueado -->
  <main class="setup-card">
    <a class="brand" href="index.html"><span class="brand-mark">🐾</span> hogar de patitas</a>
    <span class="section-kicker">Configuración inicial</span>
    <h1>Acceso de administración</h1>
    <?php if ($configurado): ?>
      <p class="admin-lead"><?php echo htmlspecialchars($exito ?: 'El administrador ya está configurado. Esta página de configuración quedó bloqueada.', ENT_QUOTES, 'UTF-8'); ?></p>
      <a class="btn btn-primary" href="admin.php">Ir al panel</a>
    <?php else: ?>
      <p class="admin-lead">Crea el usuario y la contraseña que protegerán la información de usuarios y solicitudes. Esta configuración solo se puede hacer desde este equipo y una sola vez.</p>
      <?php if ($error): ?><p class="admin-message error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
      <form class="modal-form" method="post">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf_setup'], ENT_QUOTES, 'UTF-8'); ?>">
        <div class="field"><label for="usuario">Usuario administrador</label><input id="usuario" name="usuario" required minlength="3" maxlength="60" autocomplete="username"></div>
        <div class="field"><label for="contrasena">Contraseña (12 a 200 caracteres)</label><input id="contrasena" name="contrasena" type="password" required minlength="12" maxlength="200" autocomplete="new-password"></div>
        <div class="field"><label for="confirmacion">Confirma la contraseña</label><input id="confirmacion" name="confirmacion" type="password" required minlength="12" maxlength="200" autocomplete="new-password"></div>
        <button class="btn btn-primary" type="submit">Guardar acceso</button>
      </form>
    <?php endif; ?>
  </main>
</body>
</html>
