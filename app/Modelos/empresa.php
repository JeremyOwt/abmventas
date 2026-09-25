<?php
require_once __DIR__ . '/../Core/conexion.php';

// Datos de la empresa (tenant) de la sesión: razón social, CUIT y domicilio. Son los que salen
// en los comprobantes de ESA empresa — nunca datos globales de la instalación, porque cada
// empresa del SaaS emite comprobantes a su propio nombre.
class Empresa {

    // ['idempresa', 'razon_social', 'cuit', 'domicilio'] de la empresa actual, o null.
    public static function obtenerActual() {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT idempresa, razon_social, cuit, domicilio FROM empresas WHERE idempresa = ?");
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        return $fila ?: null;
    }

    // Valida y normaliza los datos del formulario. Devuelve [datos, null] o [null, mensajeError].
    public static function validarDatos($razonSocial, $cuit, $domicilio) {
        $razonSocial = trim((string)$razonSocial);
        $cuit = trim((string)$cuit);
        $domicilio = trim((string)$domicilio);

        if ($razonSocial === "") {
            return [null, "La razón social es obligatoria."];
        }
        if (mb_strlen($razonSocial) > 150) {
            return [null, "La razón social no puede superar los 150 caracteres."];
        }
        if (mb_strlen($domicilio) > 255) {
            return [null, "El domicilio no puede superar los 255 caracteres."];
        }
        if ($cuit !== "") {
            // Se acepta con o sin guiones; se guarda siempre como XX-XXXXXXXX-X.
            $soloDigitos = preg_replace('/[\s-]/', '', $cuit);
            if (!preg_match('/^\d{11}$/', $soloDigitos)) {
                return [null, "El CUIT tiene que tener 11 dígitos (ej. 20-12345678-9)."];
            }
            $cuit = substr($soloDigitos, 0, 2) . "-" . substr($soloDigitos, 2, 8) . "-" . substr($soloDigitos, 10, 1);
        }
        return [["razon_social" => $razonSocial, "cuit" => $cuit !== "" ? $cuit : null, "domicilio" => $domicilio !== "" ? $domicilio : null], null];
    }

    // Guarda los datos ya validados (ver validarDatos) de la empresa actual.
    public static function actualizarDatos(array $datos) {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("UPDATE empresas SET razon_social = ?, cuit = ?, domicilio = ? WHERE idempresa = ?");
        $stmt->bind_param("sssi", $datos["razon_social"], $datos["cuit"], $datos["domicilio"], $fkIdEmpresa);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al actualizar datos de la empresa: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
        return $exito;
    }
}
?>
