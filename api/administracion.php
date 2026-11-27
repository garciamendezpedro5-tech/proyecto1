<?php
// API privada para el panel administrativo.
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/iniciar_sesion.php';
require_once __DIR__ . '/actualizar_esquema.php';

// Funciones compartidas para respuestas, datos y permisos.
function responder($codigo, $datos)
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function recibirJson()
{
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

function requiereAdmin()
{
    if (empty($_SESSION['administrador_id'])) {
        responder(401, ['error' => 'Inicia sesión como administrador.']);
    }
}

function requiereCsrf()
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf_admin']) || !hash_equals($_SESSION['csrf_admin'], $token)) {
        responder(403, ['error' => 'La sesión expiró. Recarga la página e inténtalo de nuevo.']);
    }
}

// Valida y normaliza los campos compartidos por alta y edición de mascotas.
function validarDatosMascota($datos)
{
    foreach (['nombre' => 100, 'raza' => 100, 'edad' => 30, 'foto' => 255] as $campo => $limite) {
        if (!is_string($datos[$campo] ?? null)) {
            responder(422, ['error' => 'Revisa los datos de la mascota y su imagen.']);
        }
        $datos[$campo] = trim($datos[$campo]);
        if ($datos[$campo] === '' || mb_strlen($datos[$campo]) > $limite) {
            responder(422, ['error' => 'Revisa los datos de la mascota y su imagen.']);
        }
    }

    if (
        !in_array($datos['especie'] ?? null, ['Perro', 'Gato'], true) ||
        preg_match('/^\s*javascript:/i', $datos['foto'])
    ) {
        responder(422, ['error' => 'Revisa los datos de la mascota y su imagen.']);
    }

    return [
        'nombre' => $datos['nombre'],
        'especie' => $datos['especie'],
        'raza' => $datos['raza'],
        'edad' => $datos['edad'],
        'foto' => $datos['foto'],
    ];
}

$accion = $_GET['action'] ?? '';

try {
    // Consulta, crea y cierra la sesión administrativa.
    if ($accion === 'sesion' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $autenticado = !empty($_SESSION['administrador_id']);
        if ($autenticado && empty($_SESSION['csrf_admin'])) {
            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
        }
        responder(200, [
            'autenticado' => $autenticado,
            'nombre' => $_SESSION['administrador_nombre'] ?? '',
            'csrf' => $autenticado ? $_SESSION['csrf_admin'] : '',
        ]);
    }

    if ($accion === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $datos = recibirJson();
        if (!is_string($datos['usuario'] ?? null) || !is_string($datos['contrasena'] ?? null)) {
            responder(422, ['error' => 'Ingresa un usuario y contraseña válidos.']);
        }
        $usuario = trim($datos['usuario']);
        $contrasena = $datos['contrasena'];
        $consulta = $conexion->prepare('SELECT id, usuario, contrasena_hash FROM administradores WHERE usuario = ? LIMIT 1');
        $consulta->execute([$usuario]);
        $administrador = $consulta->fetch(PDO::FETCH_ASSOC);

        if (!$administrador || !password_verify($contrasena, $administrador['contrasena_hash'])) {
            responder(401, ['error' => 'Usuario o contraseña incorrectos.']);
        }

        session_regenerate_id(true);
        $_SESSION['administrador_id'] = (int) $administrador['id'];
        $_SESSION['administrador_nombre'] = $administrador['usuario'];
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
        responder(200, [
            'autenticado' => true,
            'nombre' => $administrador['usuario'],
            'csrf' => $_SESSION['csrf_admin'],
        ]);
    }

    if ($accion === 'salir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        requiereAdmin();
        requiereCsrf();
        unset($_SESSION['administrador_id'], $_SESSION['administrador_nombre'], $_SESSION['csrf_admin']);
        session_regenerate_id(true);
        responder(200, ['ok' => true]);
    }

    requiereAdmin();
    actualizarEsquemaAdopcion($conexion);

    // Devuelve los datos para las tablas y contadores del panel.
    if ($accion === 'resumen' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $usuarios = $conexion->query('SELECT id, nombre, correo FROM usuarios ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
        $solicitudes = $conexion->query(
            'SELECT s.id, s.telefono, s.motivacion, s.estado, u.nombre AS usuario, u.correo, ' .
            'm.nombre AS mascota, m.especie ' .
            'FROM solicitudes s ' .
            'INNER JOIN usuarios u ON u.id = s.usuario_id ' .
            'INNER JOIN mascotas m ON m.id = s.mascota_id ' .
            'ORDER BY s.id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
        $mascotas = $conexion->query(
            'SELECT id, nombre, especie, raza, edad, foto, estado FROM mascotas ORDER BY id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);

        responder(200, [
            'usuarios' => $usuarios,
            'solicitudes' => $solicitudes,
            'mascotas' => $mascotas,
        ]);
    }

    // Cambia el estado de una solicitud y sincroniza la disponibilidad.
    if ($accion === 'estado-solicitud' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        requiereCsrf();
        $datos = recibirJson();
        if (!is_string($datos['estado'] ?? null)) {
            responder(422, ['error' => 'La solicitud o el estado no son válidos.']);
        }
        $solicitudId = filter_var($datos['solicitudId'] ?? null, FILTER_VALIDATE_INT);
        $estado = $datos['estado'];
        if (!$solicitudId || !in_array($estado, ['Aceptada', 'Rechazada'], true)) {
            responder(422, ['error' => 'La solicitud o el estado no son válidos.']);
        }

        $conexion->beginTransaction();
        $mascotaId = null;
        if ($estado === 'Aceptada') {
            $buscarMascota = $conexion->prepare('SELECT mascota_id FROM solicitudes WHERE id = ?');
            $buscarMascota->execute([$solicitudId]);
            $mascotaId = $buscarMascota->fetchColumn();
            if ($mascotaId === false) {
                $conexion->rollBack();
                responder(409, ['error' => 'La solicitud ya fue atendida o no existe.']);
            }

            $mascota = $conexion->prepare('SELECT estado FROM mascotas WHERE id = ? FOR UPDATE');
            $mascota->execute([$mascotaId]);
            if ($mascota->fetchColumn() !== 'Disponible') {
                $conexion->rollBack();
                responder(409, ['error' => 'Esta mascota ya no está disponible para otra adopción.']);
            }
        }

        $consulta = $conexion->prepare(
            'SELECT mascota_id, estado FROM solicitudes WHERE id = ? FOR UPDATE'
        );
        $consulta->execute([$solicitudId]);
        $solicitud = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$solicitud || $solicitud['estado'] !== 'Pendiente') {
            $conexion->rollBack();
            responder(409, ['error' => 'La solicitud ya fue atendida o no existe.']);
        }

        if ($estado === 'Aceptada' && (int) $solicitud['mascota_id'] !== (int) $mascotaId) {
            $conexion->rollBack();
            responder(409, ['error' => 'La mascota asociada a la solicitud cambió.']);
        }

        $actualizar = $conexion->prepare('UPDATE solicitudes SET estado = ? WHERE id = ?');
        $actualizar->execute([$estado, $solicitudId]);
        if ($estado === 'Aceptada') {
            $adoptar = $conexion->prepare("UPDATE mascotas SET estado = 'Adoptada' WHERE id = ?");
            $adoptar->execute([$mascotaId]);
            $rechazarRestantes = $conexion->prepare(
                "UPDATE solicitudes SET estado = 'Rechazada' " .
                "WHERE mascota_id = ? AND id <> ? AND estado = 'Pendiente'"
            );
            $rechazarRestantes->execute([$mascotaId, $solicitudId]);
        }
        $conexion->commit();
        responder(200, ['ok' => true]);
    }

    // Registra o edita una mascota.
    if (
        in_array($accion, ['nueva-mascota', 'editar-mascota'], true) &&
        $_SERVER['REQUEST_METHOD'] === 'POST'
    ) {
        requiereCsrf();
        $datos = recibirJson();
        $mascotaId = null;
        if ($accion === 'editar-mascota') {
            $mascotaId = filter_var($datos['mascotaId'] ?? null, FILTER_VALIDATE_INT);
            if (!$mascotaId) {
                responder(422, ['error' => 'Revisa los datos de la mascota y su imagen.']);
            }
        }

        $mascota = validarDatosMascota($datos);
        $valores = array_values($mascota);

        if ($accion === 'nueva-mascota') {
            $insertar = $conexion->prepare(
                'INSERT INTO mascotas (nombre, especie, raza, edad, foto) VALUES (?, ?, ?, ?, ?)'
            );
            $insertar->execute($valores);
            responder(201, ['ok' => true]);
        }

        $actualizar = $conexion->prepare(
            'UPDATE mascotas SET nombre = ?, especie = ?, raza = ?, edad = ?, foto = ? WHERE id = ?'
        );
        $actualizar->execute(array_merge($valores, [$mascotaId]));
        if (!$actualizar->rowCount()) {
            $consulta = $conexion->prepare('SELECT id FROM mascotas WHERE id = ?');
            $consulta->execute([$mascotaId]);
            if (!$consulta->fetchColumn()) {
                responder(404, ['error' => 'No se encontró la mascota.']);
            }
        }
        responder(200, ['ok' => true]);
    }

    // Elimina mascotas sin historial o las retira si ya tienen solicitudes.
    if ($accion === 'eliminar-mascota' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        requiereCsrf();
        $datos = recibirJson();
        $mascotaId = filter_var($datos['mascotaId'] ?? null, FILTER_VALIDATE_INT);
        if (!$mascotaId) {
            responder(422, ['error' => 'Selecciona una mascota válida.']);
        }

        $conexion->beginTransaction();
        $consulta = $conexion->prepare('SELECT estado FROM mascotas WHERE id = ? FOR UPDATE');
        $consulta->execute([$mascotaId]);
        $estado = $consulta->fetchColumn();
        if ($estado === false) {
            $conexion->rollBack();
            responder(404, ['error' => 'No se encontró la mascota.']);
        }
        if ($estado === 'Adoptada') {
            $conexion->rollBack();
            responder(409, ['error' => 'No se puede eliminar una mascota que ya fue adoptada.']);
        }

        $consulta = $conexion->prepare('SELECT COUNT(*) FROM solicitudes WHERE mascota_id = ?');
        $consulta->execute([$mascotaId]);
        $tieneSolicitudes = (int) $consulta->fetchColumn() > 0;
        if ($tieneSolicitudes) {
            $retirar = $conexion->prepare("UPDATE mascotas SET estado = 'Retirada' WHERE id = ?");
            $retirar->execute([$mascotaId]);
            $rechazar = $conexion->prepare(
                "UPDATE solicitudes SET estado = 'Rechazada' " .
                "WHERE mascota_id = ? AND estado = 'Pendiente'"
            );
            $rechazar->execute([$mascotaId]);
        } else {
            $eliminar = $conexion->prepare('DELETE FROM mascotas WHERE id = ?');
            $eliminar->execute([$mascotaId]);
        }
        $conexion->commit();
        responder(200, ['ok' => true, 'retirada' => $tieneSolicitudes]);
    }

    responder(404, ['error' => 'Acción no encontrada.']);
} catch (PDOException $error) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log($error->getMessage());
    responder(500, ['error' => 'No se pudo completar la operación en la base de datos.']);
}
