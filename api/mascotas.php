<?php
// Devuelve el catálogo de mascotas que no se han retirado.
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/actualizar_esquema.php';

actualizarEsquemaAdopcion($conexion);

$consulta = $conexion->query(
    "SELECT id, nombre, especie, raza, edad, foto, estado FROM mascotas WHERE estado <> 'Retirada'"
);

echo json_encode($consulta->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
