 <?php
 // Añade los campos necesarios para el acceso de usuarios.
function actualizarEsquemaUsuarios($conexion)
{
    $columnas = $conexion->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('contrasena_hash', $columnas, true)) {
        $conexion->exec('ALTER TABLE usuarios ADD contrasena_hash VARCHAR(255) NULL');
    }

    $indices = $conexion->query('SHOW INDEX FROM usuarios')->fetchAll(PDO::FETCH_ASSOC);
    $correoUnico = false;
    foreach ($indices as $indice) {
        if ($indice['Key_name'] === 'uq_usuarios_correo' && (int) $indice['Non_unique'] === 0) {
            $correoUnico = true;
            break;
        }
    }
    if (!$correoUnico) {
        $conexion->exec('CREATE UNIQUE INDEX uq_usuarios_correo ON usuarios (correo)');
    }
}
