<?php
// Añade estados a solicitudes y mascotas en bases de datos existentes.
function actualizarEsquemaAdopcion($conexion)
{
    $sincronizar = false;
    foreach (['solicitudes' => 'Pendiente', 'mascotas' => 'Disponible'] as $tabla => $estadoInicial) {
        $columnas = $conexion->query("SHOW COLUMNS FROM {$tabla}")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('estado', $columnas, true)) {
            continue;
        }

        $conexion->exec("ALTER TABLE {$tabla} ADD estado VARCHAR(20) NOT NULL DEFAULT '{$estadoInicial}'");
        $sincronizar = true;
    }

    if (!$sincronizar) {
        return;
    }

    $conexion->exec(
        "UPDATE mascotas m INNER JOIN solicitudes s ON s.mascota_id = m.id " .
        "SET m.estado = 'Adoptada' WHERE s.estado = 'Aceptada' AND m.estado <> 'Adoptada'"
    );
}
