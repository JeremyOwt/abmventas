<?php
require_once __DIR__ . '/../Core/config.php';
require_once __DIR__ . '/../Modelos/comprobantefiscal.php';

class AfipNoConfiguradoException extends Exception {}

// Integración con los webservices de AFIP (WSFEv1) para emitir Factura A/B/C con CAE.
// Ninguno de los métodos hace una llamada real todavía: hasta que Config::AFIP_CUIT y el
// certificado digital (AFIP_CERT_PATH / AFIP_KEY_PATH) estén cargados en app/Core/config.php,
// cualquier intento de uso lanza AfipNoConfiguradoException con un mensaje explicativo.
class AfipService {

    public static function estaConfigurado() {
        return Config::AFIP_CUIT !== ""
            && Config::AFIP_CERT_PATH !== ""
            && Config::AFIP_KEY_PATH !== ""
            && file_exists(Config::AFIP_CERT_PATH)
            && file_exists(Config::AFIP_KEY_PATH);
    }

    private static function verificarConfiguracion() {
        if (!self::estaConfigurado()) {
            throw new AfipNoConfiguradoException(
                "Facturación electrónica AFIP no está configurada todavía. " .
                "Faltan completar AFIP_CUIT, AFIP_CERT_PATH y AFIP_KEY_PATH en app/Core/config.php " .
                "con el CUIT y el certificado digital emitido por AFIP (homologación o producción)."
            );
        }
    }

    /**
     * Autentica contra el WSAA (Web Service de Autenticación y Autorización) y devuelve
     * un Token + Sign válidos por 12hs, requeridos por cualquier llamada a WSFEv1.
     * Referencia: https://www.afip.gob.ar/ws/WSAA/Especificacion_Tecnica_WSAA_1.2.2.pdf
     *
     * Implementación pendiente (cuando haya certificado):
     *   1. Generar un TRA (Ticket de Requerimiento de Acceso) en XML con <service>wsfe</service>.
     *   2. Firmarlo en CMS/PKCS7 con AFIP_CERT_PATH + AFIP_KEY_PATH (openssl_pkcs7_sign).
     *   3. Enviarlo por SOAP al WSAA: homologación wsaahomo.afip.gov.ar, producción wsaa.afip.gov.ar.
     *   4. Devolver el Token/Sign de la respuesta (loginTicketResponse).
     */
    public static function autenticar() {
        self::verificarConfiguracion();
        throw new AfipNoConfiguradoException("AfipService::autenticar() todavía no está implementado.");
    }

    /**
     * Consulta el último número de comprobante autorizado para un punto de venta y tipo
     * (FECompUltimoAutorizado de WSFEv1) — paso obligatorio antes de pedir un CAE nuevo,
     * porque AFIP exige numeración correlativa sin saltos.
     */
    public static function obtenerUltimoAutorizado($puntoVenta, $tipoComprobante) {
        self::verificarConfiguracion();
        throw new AfipNoConfiguradoException("AfipService::obtenerUltimoAutorizado() todavía no está implementado.");
    }

    /**
     * Solicita el CAE (Código de Autorización Electrónico) para un comprobante ya cargado
     * en la tabla `comprobantes` (FECAESolicitar de WSFEv1).
     *
     * $datosVenta esperado: ['importe_total' => float, 'importe_neto' => float, 'importe_iva' => float,
     *   'doc_tipo' => int (80=CUIT, 96=DNI, 99=Consumidor Final), 'doc_nro' => string, 'fecha' => 'Ymd']
     *
     * Implementación pendiente (cuando haya certificado):
     *   1. self::autenticar() para obtener Token/Sign.
     *   2. self::obtenerUltimoAutorizado() para calcular el próximo número de comprobante.
     *   3. Armar el request FECAESolicitar (CbteTipo, PtoVta, Concepto, DocTipo, DocNro, importes, fecha, moneda).
     *   4. Parsear la respuesta: CAE, CAEFchVto, Resultado (A=aprobado, R=rechazado), Observaciones.
     *   5. Persistir el resultado con ComprobanteFiscal::actualizarResultado().
     */
    public static function solicitarCae(ComprobanteFiscal $comprobante, array $datosVenta) {
        self::verificarConfiguracion();
        throw new AfipNoConfiguradoException(
            "AfipService::solicitarCae() todavía no está implementado. " .
            "Configurá AFIP_CUIT y el certificado digital para habilitar la emisión real."
        );
    }
}
?>
