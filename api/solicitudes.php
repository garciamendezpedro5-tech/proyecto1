<?php
// API para consultar y crear solicitudes de adopción.
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/iniciar_sesion.php';
require_once __DIR__ . '/actualizar_esquema.php';

function responder($codigo, $datos)
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

// El usuario puede consultar el estado de sus propias solicitudes.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (empty($_SESSION['usuario_id'])) {
        responder(401, ['error' => 'Inicia sesión para consultar tus solicitudes.']);
    }

    $consulta = $conexion->prepare(
        'SELECT s.id, s.estado, m.nombre AS mascota, m.especie ' .
        'FROM solicitudes s INNER JOIN mascotas m ON m.id = s.mascota_id ' .
        'WHERE s.usuario_id = ? ORDER BY s.id DESC'
    );
    $consulta->execute([$_SESSION['usuario_id']]);
    responder(200, ['solicitudes' => $consulta->fetchAll(PDO::FETCH_ASSOC)]);
}

// Para crear una solicitud, primero se requiere una sesión de usuario.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, ['error' => 'Método no permitido.']);
}

if (empty($_SESSION['usuario_id'])) {
    responder(401, ['error' => 'Inicia sesión antes de enviar una solicitud.']);
}

actualizarEsquemaAdopcion($conexion);

$datos = json_decode(file_get_contents('php://input'), true);
if (
    !is_array($datos) ||
    !is_string($datos['telefono'] ?? null) ||
    !is_string($datos['motivacion'] ?? null)
) {
    responder(422, ['error' => 'Completa un teléfono y una motivación válidos.']);
}

$mascotaId = filter_var($datos['mascotaId'] ?? null, FILTER_VALIDATE_INT);
$telefono = trim($datos['telefono']);
$motivacion = trim($datos['motivacion']);

if (!$mascotaId || $telefono === '' || mb_strlen($telefono) > 100 || $motivacion === '' || mb_strlen($motivacion) > 5000) {
    responder(422, ['error' => 'Completa un teléfono y una motivación válidos.']);
}

// Verifica que la mascota siga disponible y guarda la solicitud de forma segura.
try {
    $conexion->beginTransaction();
    $mascota = $conexion->prepare('SELECT estado FROM mascotas WHERE id = ? FOR UPDATE');
    $mascota->execute([$mascotaId]);
    $estadoMascota = $mascota->fetchColumn();
    if ($estadoMascota === false) {
        $conexion->rollBack();
        responder(404, ['error' => 'La mascota seleccionada ya no está disponible.']);
    }
    if ($estadoMascota !== 'Disponible') {
        $conexion->rollBack();
        responder(409, ['error' => 'Esta mascota ya no está disponible para adopción.']);
    }

    $insertar = $conexion->prepare(
        'INSERT INTO solicitudes (usuario_id, mascota_id, telefono, motivacion) VALUES (?, ?, ?, ?)'
    );
    $insertar->execute([$_SESSION['usuario_id'], $mascotaId, $telefono, $motivacion]);
    $conexion->commit();
    responder(201, ['ok' => true]);
} catch (PDOException $error) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log($error->getMessage());
    responder(500, ['error' => 'No se pudo guardar la solicitud.']);
}
