<?php
require_once __DIR__ . '/../Core/conexion.php';

// Datos de la empresa (tenant) de la sesión: razón social, CUIT y domicilio. Son los que salen
// en los comprobantes de ESA empresa — nunca datos globales de la instalación, porque cada
// empresa del SaaS emite comprobantes a su propio nombre.
class Empresa {

    // Condiciones frente al IVA que puede tener un negocio que factura con el sistema.
    const CONDICIONES_IVA = [
        "responsable_inscripto" => "IVA Responsable Inscripto",
        "monotributo" => "Responsable Monotributo",
        "exento" => "IVA Sujeto Exento",
    ];

    // Datos de la empresa actual (incluye los fiscales para ARCA), o null.
    public static function obtenerActual() {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT idempresa, razon_social, cuit, domicilio, condicion_iva, arca_punto_venta, inicio_actividades, iibb,
                    factura_automatica, factura_envio_automatico
             FROM empresas WHERE idempresa = ?"
        );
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

    // Datos para facturar con ARCA. Devuelve [datos, null] o [null, mensajeError].
    public static function validarFiscal($condicionIva, $puntoVenta, $inicioActividades, $iibb, $automatica = false, $envioAutomatico = false) {
        $condicionIva = trim((string)$condicionIva);
        $puntoVenta = trim((string)$puntoVenta);
        $inicioActividades = trim((string)$inicioActividades);
        $iibb = trim((string)$iibb);
        if ($condicionIva !== "" && !isset(self::CONDICIONES_IVA[$condicionIva])) {
            return [null, "Elegí una condición frente al IVA válida."];
        }
        if ($puntoVenta !== "" && (!ctype_digit($puntoVenta) || intval($puntoVenta) < 1 || intval($puntoVenta) > 99998)) {
            return [null, "El punto de venta es un número entre 1 y 99998 (el que diste de alta en ARCA para facturar por sistema)."];
        }
        if ($inicioActividades !== "") {
            $fecha = DateTime::createFromFormat("Y-m-d", $inicioActividades);
            if (!$fecha || $fecha->format("Y-m-d") !== $inicioActividades) {
                return [null, "La fecha de inicio de actividades no es válida."];
            }
        }
        if (mb_strlen($iibb) > 50) {
            return [null, "El número de Ingresos Brutos no puede superar los 50 caracteres."];
        }
        return [[
            "condicion_iva" => $condicionIva !== "" ? $condicionIva : null,
            "arca_punto_venta" => $puntoVenta !== "" ? intval($puntoVenta) : null,
            "inicio_actividades" => $inicioActividades !== "" ? $inicioActividades : null,
            "iibb" => $iibb !== "" ? $iibb : null,
            "factura_automatica" => $automatica ? 1 : 0,
            "factura_envio_automatico" => $envioAutomatico ? 1 : 0,
        ], null];
    }

    public static function actualizarFiscal(array $datos) {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "UPDATE empresas SET condicion_iva = ?, arca_punto_venta = ?, inicio_actividades = ?, iibb = ?,
               factura_automatica = ?, factura_envio_automatico = ? WHERE idempresa = ?"
        );
        $automatica = intval($datos["factura_automatica"] ?? 0);
        $envio = intval($datos["factura_envio_automatico"] ?? 0);
        $stmt->bind_param("sissiii", $datos["condicion_iva"], $datos["arca_punto_venta"], $datos["inicio_actividades"], $datos["iibb"], $automatica, $envio, $fkIdEmpresa);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al actualizar datos fiscales de la empresa: " . $stmt->error);
        }
        $stmt->close();
        return $exito;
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
