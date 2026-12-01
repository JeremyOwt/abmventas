<?php
// Migraciones automáticas de la base de datos.
//
// Cada archivo .sql de database/migrations/ se aplica UNA vez, en orden de nombre (por eso
// empiezan con la fecha), y queda anotado en la tabla `migraciones`. Se revisa al abrir la primera
// conexión de cada request (ver obtenerConexion): si hay archivos nuevos, se aplican ahí mismo.
// Así una actualización del código (deploy, o copiar archivos en XAMPP) actualiza la base sola,
// sin entrar a phpMyAdmin.
//
// - Un candado de MySQL (GET_LOCK) evita que dos requests simultáneos apliquen lo mismo.
// - Si una migración falla, se registra el error en el log, NO se marca como aplicada y no se
//   sigue con las siguientes (se reintenta en el próximo request).
// - Una base nueva creada con database/schema.sql ya trae todas las migraciones marcadas.
// - Reglas para escribir migraciones nuevas: nunca editar una que ya se aplicó (crear otra), y
//   no usar sentencias que dependan de datos que el usuario carga.

function aplicarMigracionesPendientes(mysqli $conexion) {
    $carpeta = __DIR__ . '/../../database/migrations';
    $archivos = glob($carpeta . '/*.sql') ?: [];
    if (!$archivos) {
        return;
    }
    sort($archivos, SORT_STRING);

    $conexion->query(
        "CREATE TABLE IF NOT EXISTS migraciones (
           archivo VARCHAR(190) NOT NULL,
           fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
           PRIMARY KEY (archivo)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $aplicadas = migracionesAplicadas($conexion);
    $pendientes = array_values(array_filter($archivos, function ($ruta) use ($aplicadas) {
        return !isset($aplicadas[basename($ruta)]);
    }));
    if (!$pendientes) {
        return; // camino normal: no hay nada nuevo (una consulta barata por request)
    }

    $candado = $conexion->query("SELECT GET_LOCK('sistema_ventas_migraciones', 30)");
    if (!$candado || intval($candado->fetch_row()[0] ?? 0) !== 1) {
        error_log("Migraciones: no se pudo tomar el candado, se reintenta en el próximo request.");
        return;
    }

    try {
        // Otro request pudo haberlas aplicado mientras esperábamos el candado.
        $aplicadas = migracionesAplicadas($conexion);
        foreach ($pendientes as $ruta) {
            $nombre = basename($ruta);
            if (isset($aplicadas[$nombre])) {
                continue;
            }
            $sql = file_get_contents($ruta);
            if ($sql === false || trim($sql) === "") {
                error_log("Migraciones: no se pudo leer $nombre.");
                return;
            }
            if (!ejecutarSqlMultiple($conexion, $sql, $nombre)) {
                return; // error ya registrado; no seguir con las siguientes
            }
            $stmt = $conexion->prepare("INSERT INTO migraciones (archivo) VALUES (?)");
            $stmt->bind_param("s", $nombre);
            $stmt->execute();
            $stmt->close();
            error_log("Migraciones: aplicada $nombre.");
        }
    } finally {
        $conexion->query("SELECT RELEASE_LOCK('sistema_ventas_migraciones')");
    }
}

function migracionesAplicadas(mysqli $conexion) {
    $aplicadas = [];
    $resultado = $conexion->query("SELECT archivo FROM migraciones");
    if ($resultado) {
        while ($fila = $resultado->fetch_row()) {
            $aplicadas[$fila[0]] = true;
        }
    }
    return $aplicadas;
}

// Ejecuta un archivo con varias sentencias. Devuelve false (y lo registra) si alguna falla.
function ejecutarSqlMultiple(mysqli $conexion, $sql, $nombre) {
    if (!$conexion->multi_query($sql)) {
        error_log("Migraciones: error en $nombre: " . $conexion->error);
        return false;
    }
    do {
        $resultado = $conexion->store_result();
        if ($resultado) {
            $resultado->free();
        }
        if ($conexion->errno) {
            error_log("Migraciones: error en $nombre: " . $conexion->error);
            return false;
        }
    } while ($conexion->more_results() && $conexion->next_result());
    if ($conexion->errno) {
        error_log("Migraciones: error en $nombre: " . $conexion->error);
        return false;
    }
    return true;
}
