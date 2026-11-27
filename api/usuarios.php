<?php
// API para registrar usuarios, iniciar/cerrar sesión y consultar la sesión actual.
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/iniciar_sesion.php';
require_once __DIR__ . '/actualizar_esquema_usuarios.php';

function responder($codigo, $datos)
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

// Cierra la sesión del usuario.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'logout') {
    unset($_SESSION['usuario_id'], $_SESSION['usuario_nombre'], $_SESSION['usuario_correo']);
    responder(200, ['ok' => true]);
}

// Devuelve el usuario que mantiene una sesión activa.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'sesion') {
    $usuario = null;
    if (!empty($_SESSION['usuario_id'])) {
        $usuario = [
            'id' => (int) $_SESSION['usuario_id'],
            'nombre' => $_SESSION['usuario_nombre'],
            'correo' => $_SESSION['usuario_correo'],
        ];
    }
    responder(200, ['usuario' => $usuario]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, ['error' => 'Método no permitido.']);
}

// Funciones para leer JSON, validar el correo y crear la sesión.
function recibirJson()
{
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

function establecerSesionUsuario($usuario)
{
    session_regenerate_id(true);
    $_SESSION['usuario_id'] = (int) $usuario['id'];
    $_SESSION['usuario_nombre'] = $usuario['nombre'];
    $_SESSION['usuario_correo'] = $usuario['correo'];
    responder(200, ['usuario' => [
        'id' => (int) $usuario['id'],
        'nombre' => $usuario['nombre'],
        'correo' => $usuario['correo'],
    ]]);
}

function validarCorreo($correo)
{
    return is_string($correo) && mb_strlen($correo) <= 150 && filter_var($correo, FILTER_VALIDATE_EMAIL);
}

// Procesa el registro y el inicio de sesión.
try {
    actualizarEsquemaUsuarios($conexion);
    $accion = $_GET['action'] ?? '';
    $datos = recibirJson();

    if ($accion === 'registro') {
        $nombre = is_string($datos['nombre'] ?? null) ? trim($datos['nombre']) : '';
        $correo = is_string($datos['correo'] ?? null) ? trim($datos['correo']) : '';
        $contrasena = $datos['contrasena'] ?? null;

        if (
            $nombre === '' || mb_strlen($nombre) > 100 || !validarCorreo($correo) ||
            !is_string($contrasena) || mb_strlen($contrasena) < 12 || mb_strlen($contrasena) > 200
        ) {
            responder(422, ['error' => 'Completa nombre y correo válidos. La contraseña debe tener entre 12 y 200 caracteres.']);
        }

        $consulta = $conexion->prepare('SELECT contrasena_hash FROM usuarios WHERE correo = ? LIMIT 1');
        $consulta->execute([$correo]);
        $existente = $consulta->fetch(PDO::FETCH_ASSOC);
        if ($existente) {
            responder(409, [
                'error' => empty($existente['contrasena_hash'])
                    ? 'Ya existe una cuenta con ese correo, pero no tiene una contraseña configurada. Contacta al administrador.'
                    : 'Ese correo ya tiene una cuenta. Inicia sesión.',
            ]);
        }

        $insertar = $conexion->prepare(
            'INSERT INTO usuarios (nombre, correo, contrasena_hash) VALUES (?, ?, ?)'
        );
        $insertar->execute([$nombre, $correo, password_hash($contrasena, PASSWORD_DEFAULT)]);
        establecerSesionUsuario([
            'id' => $conexion->lastInsertId(),
            'nombre' => $nombre,
            'correo' => $correo,
        ]);
    }

    if ($accion === 'login') {
        $correo = is_string($datos['correo'] ?? null) ? trim($datos['correo']) : '';
        $contrasena = $datos['contrasena'] ?? null;
        if (!validarCorreo($correo) || !is_string($contrasena)) {
            responder(422, ['error' => 'Ingresa un correo y una contraseña válidos.']);
        }

        $consulta = $conexion->prepare(
            'SELECT id, nombre, correo, contrasena_hash FROM usuarios WHERE correo = ? LIMIT 1'
        );
        $consulta->execute([$correo]);
        $usuario = $consulta->fetch(PDO::FETCH_ASSOC);
        if (
            !$usuario || empty($usuario['contrasena_hash']) ||
            !password_verify($contrasena, $usuario['contrasena_hash'])
        ) {
            responder(401, ['error' => 'Correo o contraseña incorrectos. Si tu cuenta es anterior y no tenía contraseña, contacta al administrador.']);
        }

        establecerSesionUsuario($usuario);
    }

    responder(404, ['error' => 'Acción no encontrada.']);
} catch (PDOException $error) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log($error->getMessage());
    if (($_GET['action'] ?? '') === 'registro' && $error->getCode() === '23000') {
        responder(409, ['error' => 'Ese correo ya tiene una cuenta. Inicia sesión.']);
    }
    responder(500, ['error' => 'No se pudo completar la operación. Verifica la base de datos.']);
}
