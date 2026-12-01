<?php
require_once __DIR__ . '/../Core/conexion.php';

// Links de "olvidé mi contraseña". Ver olvide-clave.php (pedido) y restablecer-clave.php (uso).
//
// - El token viaja solo en el mail; en la base queda su hash SHA-256 (si alguien lee la base no
//   puede usar los links pendientes).
// - Vence en RECUPERACION_MINUTOS y sirve una sola vez. Al usarlo se invalidan todos los demás
//   links pendientes del mismo usuario.
// - Límites: RECUPERACION_MAX_POR_IP pedidos por hora por IP (frena el uso del formulario para
//   mandar spam) y RECUPERACION_MAX_POR_USUARIO links por hora por usuario.
class RecuperacionClave {

    const RECUPERACION_MINUTOS = 60;
    const RECUPERACION_MAX_POR_IP = 5;
    const RECUPERACION_MAX_POR_USUARIO = 3;

    // Registra el pedido de la IP y devuelve false si ya superó el límite de la última hora.
    public static function registrarIntentoIp($ip) {
        $mysqli = obtenerConexion();
        $stmt = $mysqli->prepare("SELECT COUNT(*) AS intentos FROM recuperacion_intentos WHERE ip = ? AND fecha > NOW() - INTERVAL 1 HOUR");
        $stmt->bind_param("s", $ip);
        $stmt->execute();
        $intentos = intval($stmt->get_result()->fetch_assoc()["intentos"]);
        $stmt->close();
        if ($intentos >= self::RECUPERACION_MAX_POR_IP) {
            return false;
        }
        $stmt = $mysqli->prepare("INSERT INTO recuperacion_intentos (ip) VALUES (?)");
        $stmt->bind_param("s", $ip);
        $stmt->execute();
        $stmt->close();
        return true;
    }

    // Si el correo es de un usuario de una empresa activa (y no superó su límite), crea un link
    // y devuelve ['token', 'nombre', 'correo', 'usuario']. Si no, null. Quien llama le muestra
    // SIEMPRE el mismo mensaje al visitante, exista o no el correo: si no, el formulario serviría
    // para averiguar qué correos están registrados.
    public static function crearParaCorreo($correo) {
        $mysqli = obtenerConexion();
        $stmt = $mysqli->prepare(
            "SELECT U.idusuario, U.usuario, U.nombre, U.correo
             FROM usuarios U INNER JOIN empresas E ON E.idempresa = U.fk_idempresa
             WHERE U.correo = ? AND E.estado = 'activa'"
        );
        $stmt->bind_param("s", $correo);
        $stmt->execute();
        $usuario = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$usuario) {
            return null;
        }

        $idUsuario = intval($usuario["idusuario"]);
        $stmt = $mysqli->prepare("SELECT COUNT(*) AS pedidos FROM clave_recuperaciones WHERE fk_idusuario = ? AND fecha > NOW() - INTERVAL 1 HOUR");
        $stmt->bind_param("i", $idUsuario);
        $stmt->execute();
        $pedidos = intval($stmt->get_result()->fetch_assoc()["pedidos"]);
        $stmt->close();
        if ($pedidos >= self::RECUPERACION_MAX_POR_USUARIO) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $hash = hash("sha256", $token);
        $minutos = self::RECUPERACION_MINUTOS;
        $stmt = $mysqli->prepare(
            "INSERT INTO clave_recuperaciones (fk_idusuario, token_hash, expira) VALUES (?, ?, NOW() + INTERVAL $minutos MINUTE)"
        );
        $stmt->bind_param("is", $idUsuario, $hash);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            error_log("No se pudo crear el link de recuperación para el usuario $idUsuario.");
            return null;
        }

        return [
            "token" => $token,
            "nombre" => $usuario["nombre"],
            "correo" => $usuario["correo"],
            "usuario" => $usuario["usuario"],
        ];
    }

    // ¿El token es válido (existe, no se usó, no venció)? Para mostrar o no el formulario.
    public static function tokenValido($token) {
        if (!is_string($token) || !preg_match('/^[0-9a-f]{64}$/', $token)) {
            return false;
        }
        $mysqli = obtenerConexion();
        $hash = hash("sha256", $token);
        $stmt = $mysqli->prepare(
            "SELECT 1 FROM clave_recuperaciones WHERE token_hash = ? AND usado IS NULL AND expira > NOW()"
        );
        $stmt->bind_param("s", $hash);
        $stmt->execute();
        $valido = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $valido;
    }

    // Cambia la contraseña con el token. Todo en una transacción con la fila del token bloqueada
    // (FOR UPDATE): dos envíos simultáneos del mismo link no pueden usarlo dos veces.
    // Devuelve true si se cambió.
    public static function restablecer($token, $claveNueva) {
        if (!is_string($token) || !preg_match('/^[0-9a-f]{64}$/', $token)) {
            return false;
        }
        $mysqli = obtenerConexion();
        $hash = hash("sha256", $token);
        $mysqli->begin_transaction();

        $stmt = $mysqli->prepare(
            "SELECT R.idrecuperacion, R.fk_idusuario, U.usuario
             FROM clave_recuperaciones R INNER JOIN usuarios U ON U.idusuario = R.fk_idusuario
             WHERE R.token_hash = ? AND R.usado IS NULL AND R.expira > NOW()
             FOR UPDATE"
        );
        $stmt->bind_param("s", $hash);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$fila) {
            $mysqli->rollback();
            return false;
        }

        $idUsuario = intval($fila["fk_idusuario"]);
        $claveHash = password_hash($claveNueva, PASSWORD_DEFAULT);

        $stmt = $mysqli->prepare("UPDATE usuarios SET clave = ? WHERE idusuario = ?");
        $stmt->bind_param("si", $claveHash, $idUsuario);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            // Este link y cualquier otro pendiente del mismo usuario quedan inutilizables.
            $stmt = $mysqli->prepare("UPDATE clave_recuperaciones SET usado = NOW() WHERE fk_idusuario = ? AND usado IS NULL");
            $stmt->bind_param("i", $idUsuario);
            $ok = $stmt->execute();
            $stmt->close();
        }

        if ($ok) {
            // Si la cuenta estaba bloqueada por intentos fallidos, se libera: el dueño acaba de
            // demostrar que tiene acceso al correo.
            $stmt = $mysqli->prepare("DELETE FROM login_intentos WHERE usuario = ?");
            $stmt->bind_param("s", $fila["usuario"]);
            $stmt->execute();
            $stmt->close();
            $mysqli->commit();
            return true;
        }

        $mysqli->rollback();
        error_log("No se pudo restablecer la contraseña del usuario $idUsuario.");
        return false;
    }
}
?>
