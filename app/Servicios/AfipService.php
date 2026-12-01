<?php
require_once __DIR__ . '/../Core/conexion.php';

class AfipException extends Exception {}
class AfipNoConfiguradoException extends AfipException {}

// Cliente de los web services de ARCA (ex AFIP) para factura electrónica:
//   - WSAA: autenticación. Se firma un pedido (TRA) con el certificado de la plataforma y ARCA
//     devuelve un ticket (token + sign) válido 12 horas.
//   - WSFEv1: último número autorizado, pedido de CAE y consulta de un comprobante.
//
// Modelo de delegación: el certificado es UNO, el de la plataforma (Config::ARCA_CUIT). Cada
// negocio delega en ese CUIT su servicio "Facturación Electrónica" (Administrador de Relaciones
// de Clave Fiscal) y en cada pedido viaja el CUIT del negocio en <Auth><Cuit>.
//
// SOAP armado a mano con cURL (no usa la extensión soap de PHP, que la imagen de Docker no trae).
// Esta clase no conoce ventas ni la base de negocio: eso está en FacturacionService.
class AfipService {

    const SERVICIO = "wsfe";
    const NS_WSFE = "http://ar.gov.afip.dif.FEV1/";

    const URLS = [
        "homologacion" => [
            "wsaa" => "https://wsaahomo.afip.gov.ar/ws/services/LoginCms",
            "wsfe" => "https://wswhomo.afip.gov.ar/wsfev1/service.asmx",
        ],
        "produccion" => [
            "wsaa" => "https://wsaa.afip.gov.ar/ws/services/LoginCms",
            "wsfe" => "https://servicios1.afip.gov.ar/wsfev1/service.asmx",
        ],
    ];

    public static function entorno() {
        return Config::ARCA_ENTORNO === "produccion" ? "produccion" : "homologacion";
    }

    private static function url($servicio) {
        // Solo para pruebas automáticas: con APP_DEBUG se puede apuntar a un ARCA simulado.
        $prueba = getenv($servicio === "wsaa" ? "ARCA_WSAA_URL_TEST" : "ARCA_WSFE_URL_TEST");
        if (SECRETO_APP_DEBUG && $prueba) {
            return $prueba;
        }
        return self::URLS[self::entorno()][$servicio];
    }

    // Contenido PEM de ARCA_CERT / ARCA_KEY: acepta el PEM directo o la ruta a un archivo.
    private static function pem($valor) {
        $valor = trim((string)$valor);
        if ($valor === "") {
            return "";
        }
        if (strpos($valor, "-----BEGIN") !== false) {
            return str_replace("\\n", "\n", $valor); // variables de entorno de una sola línea
        }
        return is_file($valor) && is_readable($valor) ? (string)file_get_contents($valor) : "";
    }

    public static function estaConfigurado() {
        return self::pem(Config::ARCA_CERT) !== "" && self::pem(Config::ARCA_KEY) !== "";
    }

    private static function verificarConfiguracion() {
        if (!self::estaConfigurado()) {
            throw new AfipNoConfiguradoException(
                "La facturación electrónica todavía no está habilitada en el sistema (falta el certificado de ARCA de la plataforma)."
            );
        }
    }

    // ---------------------------------------------------------------- WSAA (ticket de acceso)

    // [token, sign] vigentes. Se reutiliza el guardado en la base mientras le falten más de 10
    // minutos; ARCA rechaza pedir otro mientras haya uno vigente ("alreadyAuthenticated").
    public static function ticket() {
        self::verificarConfiguracion();
        $cert = self::pem(Config::ARCA_CERT);
        $certHash = hash("sha256", $cert);
        $entorno = self::entorno();
        $mysqli = obtenerConexion();

        $leer = function () use ($mysqli, $entorno, $certHash) {
            $servicio = self::SERVICIO;
            $stmt = $mysqli->prepare(
                "SELECT token, sign FROM arca_tickets
                 WHERE servicio = ? AND entorno = ? AND cert_hash = ? AND expira > NOW() + INTERVAL 10 MINUTE"
            );
            $stmt->bind_param("sss", $servicio, $entorno, $certHash);
            $stmt->execute();
            $fila = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $fila ? [$fila["token"], $fila["sign"]] : null;
        };

        $vigente = $leer();
        if ($vigente) {
            return $vigente;
        }

        // De a un request a la vez: dos pedidos simultáneos al WSAA hacen fallar al segundo.
        $candado = $mysqli->query("SELECT GET_LOCK('arca_wsaa', 30)")->fetch_row()[0] ?? 0;
        try {
            $vigente = $leer();
            if ($vigente) {
                return $vigente;
            }
            [$token, $sign, $expira] = self::loginCms($cert, self::pem(Config::ARCA_KEY));
            $servicio = self::SERVICIO;
            $stmt = $mysqli->prepare(
                "REPLACE INTO arca_tickets (servicio, entorno, cert_hash, token, sign, expira) VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("ssssss", $servicio, $entorno, $certHash, $token, $sign, $expira);
            $stmt->execute();
            $stmt->close();
            return [$token, $sign];
        } finally {
            if (intval($candado) === 1) {
                $mysqli->query("SELECT RELEASE_LOCK('arca_wsaa')");
            }
        }
    }

    // Arma el TRA, lo firma (CMS) y lo manda al WSAA. Devuelve [token, sign, expira 'Y-m-d H:i:s'].
    private static function loginCms($cert, $clave) {
        $ahora = time();
        $tra = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<loginTicketRequest version="1.0"><header>'
            . '<uniqueId>' . $ahora . '</uniqueId>'
            . '<generationTime>' . date("c", $ahora - 600) . '</generationTime>'
            . '<expirationTime>' . date("c", $ahora + 600) . '</expirationTime>'
            . '</header><service>' . self::SERVICIO . '</service></loginTicketRequest>';

        $entrada = tempnam(sys_get_temp_dir(), "tra");
        $salida = tempnam(sys_get_temp_dir(), "cms");
        try {
            file_put_contents($entrada, $tra);
            $ok = openssl_pkcs7_sign($entrada, $salida, $cert, $clave, [], 0); // 0 = no separado
            if (!$ok) {
                throw new AfipException("No se pudo firmar el pedido a ARCA: revisá que el certificado y la clave privada se correspondan.");
            }
            // Salida S/MIME: encabezados, línea en blanco, y el CMS en base64.
            $smime = str_replace("\r\n", "\n", (string)file_get_contents($salida));
            $partes = explode("\n\n", $smime, 2);
            $cms = preg_replace('/\s+/', '', $partes[1] ?? "");
        } finally {
            @unlink($entrada);
            @unlink($salida);
        }

        $sobre = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:wsaa="http://wsaa.view.sua.dvadac.desein.afip.gov">'
            . '<soapenv:Body><wsaa:loginCms><wsaa:in0>' . $cms . '</wsaa:in0></wsaa:loginCms></soapenv:Body></soapenv:Envelope>';

        $respuesta = self::post(self::url("wsaa"), $sobre, '""');
        $xml = self::cargarXml($respuesta);
        $falla = self::textoFalla($xml);
        if ($falla !== null) {
            if (stripos($falla, "alreadyAuthenticated") !== false) {
                throw new AfipException("ARCA ya entregó un ticket vigente a este certificado y no da otro hasta que venza (máx. 12 h). Reintentá más tarde.");
            }
            throw new AfipException("ARCA rechazó la autenticación: " . $falla);
        }
        $nodos = $xml->getElementsByTagNameNS("*", "loginCmsReturn");
        if ($nodos->length === 0) {
            throw new AfipException("Respuesta inesperada del WSAA de ARCA.");
        }
        $ticket = self::cargarXml($nodos->item(0)->textContent);
        $token = $ticket->getElementsByTagNameNS("*", "token")->item(0)->textContent ?? "";
        $sign = $ticket->getElementsByTagNameNS("*", "sign")->item(0)->textContent ?? "";
        $expiraTexto = $ticket->getElementsByTagNameNS("*", "expirationTime")->item(0)->textContent ?? "";
        if ($token === "" || $sign === "" || $expiraTexto === "") {
            throw new AfipException("El ticket de acceso de ARCA vino incompleto.");
        }
        return [$token, $sign, date("Y-m-d H:i:s", strtotime($expiraTexto))];
    }

    // ---------------------------------------------------------------- WSFEv1

    private static function auth($cuit) {
        [$token, $sign] = self::ticket();
        return '<ar:Auth><ar:Token>' . self::x($token) . '</ar:Token><ar:Sign>' . self::x($sign) . '</ar:Sign>'
            . '<ar:Cuit>' . self::cuitNumero($cuit) . '</ar:Cuit></ar:Auth>';
    }

    // Llama una operación de WSFEv1 y devuelve el XML de respuesta. Lanza AfipException si hay
    // error de comunicación o falla SOAP. Los <Errors> de negocio los interpreta quien llama.
    private static function wsfe($operacion, $cuerpo) {
        $sobre = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ar="' . self::NS_WSFE . '">'
            . '<soapenv:Body><ar:' . $operacion . '>' . $cuerpo . '</ar:' . $operacion . '></soapenv:Body></soapenv:Envelope>';
        $respuesta = self::post(self::url("wsfe"), $sobre, '"' . self::NS_WSFE . $operacion . '"');
        $xml = self::cargarXml($respuesta);
        $falla = self::textoFalla($xml);
        if ($falla !== null) {
            throw new AfipException("ARCA respondió con un error: " . $falla);
        }
        return $xml;
    }

    // Errores de negocio (<Errors><Err><Code/><Msg/>) de una respuesta de WSFEv1.
    private static function errores(DOMDocument $xml, $contenedor = "Errors") {
        $lista = [];
        foreach ($xml->getElementsByTagNameNS("*", $contenedor) as $nodo) {
            foreach ($nodo->childNodes as $item) {
                if ($item->nodeType !== XML_ELEMENT_NODE) {
                    continue;
                }
                $codigo = $item->getElementsByTagNameNS("*", "Code")->item(0)->textContent ?? "";
                $mensaje = $item->getElementsByTagNameNS("*", "Msg")->item(0)->textContent ?? "";
                $lista[] = ["codigo" => (int)$codigo, "mensaje" => $mensaje];
            }
        }
        return $lista;
    }

    private static function lanzarSiHayErrores(DOMDocument $xml) {
        $errores = self::errores($xml);
        if ($errores) {
            throw new AfipException(implode(" | ", array_map(function ($e) {
                return $e["codigo"] . ": " . $e["mensaje"];
            }, $errores)));
        }
    }

    // Último número autorizado para ese CUIT, punto de venta y tipo (0 si nunca emitió).
    public static function ultimoAutorizado($cuit, $puntoVenta, $cbteTipo) {
        $xml = self::wsfe("FECompUltimoAutorizado", self::auth($cuit)
            . '<ar:PtoVta>' . intval($puntoVenta) . '</ar:PtoVta><ar:CbteTipo>' . intval($cbteTipo) . '</ar:CbteTipo>');
        self::lanzarSiHayErrores($xml);
        $nodo = $xml->getElementsByTagNameNS("*", "CbteNro")->item(0);
        if (!$nodo) {
            throw new AfipException("ARCA no informó el último número de comprobante.");
        }
        return intval($nodo->textContent);
    }

    // Datos de un comprobante ya emitido, o null si no existe. Sirve para recuperar un CAE cuando
    // ARCA autorizó pero la respuesta no llegó a guardarse (corte de conexión, timeout).
    public static function consultarComprobante($cuit, $puntoVenta, $cbteTipo, $numero) {
        $xml = self::wsfe("FECompConsultar", self::auth($cuit)
            . '<ar:FeCompConsReq><ar:CbteTipo>' . intval($cbteTipo) . '</ar:CbteTipo><ar:CbteNro>' . intval($numero) . '</ar:CbteNro>'
            . '<ar:PtoVta>' . intval($puntoVenta) . '</ar:PtoVta></ar:FeCompConsReq>');
        $errores = self::errores($xml);
        if ($errores) {
            if ($errores[0]["codigo"] === 602) { // 602 = no existen datos para esa consulta
                return null;
            }
            throw new AfipException($errores[0]["codigo"] . ": " . $errores[0]["mensaje"]);
        }
        $leer = function ($etiqueta) use ($xml) {
            $n = $xml->getElementsByTagNameNS("*", $etiqueta)->item(0);
            return $n ? $n->textContent : null;
        };
        return [
            "cae" => $leer("CodAutorizacion"),
            "cae_vencimiento" => $leer("FchVto"),
            "fecha" => $leer("CbteFch"),
            "doc_tipo" => $leer("DocTipo"),
            "doc_nro" => $leer("DocNro"),
            "imp_total" => $leer("ImpTotal"),
            "resultado" => $leer("Resultado"),
        ];
    }

    // Pide el CAE de un comprobante. $c: cbte_tipo, punto_venta, numero, fecha (Ymd), doc_tipo,
    // doc_nro, condicion_iva_receptor, imp_total, imp_neto, imp_iva, iva (lista de
    // [id, base, importe]) y opcional asociado (tipo, punto_venta, numero, cuit, fecha Ymd).
    // Devuelve ['resultado' => 'A'|'R', 'cae', 'cae_vencimiento' (Y-m-d), 'mensajes' => [...]].
    public static function solicitarCae($cuit, array $c) {
        $n = function ($v) {
            return number_format((float)$v, 2, ".", "");
        };
        $iva = "";
        if (!empty($c["iva"])) {
            $iva = '<ar:Iva>';
            foreach ($c["iva"] as $alicuota) {
                $iva .= '<ar:AlicIva><ar:Id>' . intval($alicuota["id"]) . '</ar:Id><ar:BaseImp>' . $n($alicuota["base"])
                    . '</ar:BaseImp><ar:Importe>' . $n($alicuota["importe"]) . '</ar:Importe></ar:AlicIva>';
            }
            $iva .= '</ar:Iva>';
        }
        $asociados = "";
        if (!empty($c["asociado"])) {
            $a = $c["asociado"];
            $asociados = '<ar:CbtesAsoc><ar:CbteAsoc><ar:Tipo>' . intval($a["tipo"]) . '</ar:Tipo><ar:PtoVta>' . intval($a["punto_venta"])
                . '</ar:PtoVta><ar:Nro>' . intval($a["numero"]) . '</ar:Nro><ar:Cuit>' . self::cuitNumero($a["cuit"])
                . '</ar:Cuit><ar:CbteFch>' . self::x($a["fecha"]) . '</ar:CbteFch></ar:CbteAsoc></ar:CbtesAsoc>';
        }
        // El orden de los campos es el del WSDL de WSFEv1.
        $detalle = '<ar:FECAEDetRequest>'
            . '<ar:Concepto>1</ar:Concepto>' // 1 = productos
            . '<ar:DocTipo>' . intval($c["doc_tipo"]) . '</ar:DocTipo>'
            . '<ar:DocNro>' . self::x(preg_replace('/\D/', '', (string)$c["doc_nro"]) ?: "0") . '</ar:DocNro>'
            . '<ar:CbteDesde>' . intval($c["numero"]) . '</ar:CbteDesde>'
            . '<ar:CbteHasta>' . intval($c["numero"]) . '</ar:CbteHasta>'
            . '<ar:CbteFch>' . self::x($c["fecha"]) . '</ar:CbteFch>'
            . '<ar:ImpTotal>' . $n($c["imp_total"]) . '</ar:ImpTotal>'
            . '<ar:ImpTotConc>0.00</ar:ImpTotConc>'
            . '<ar:ImpNeto>' . $n($c["imp_neto"]) . '</ar:ImpNeto>'
            . '<ar:ImpOpEx>0.00</ar:ImpOpEx>'
            . '<ar:ImpTrib>0.00</ar:ImpTrib>'
            . '<ar:ImpIVA>' . $n($c["imp_iva"]) . '</ar:ImpIVA>'
            . '<ar:MonId>PES</ar:MonId>'
            . '<ar:MonCotiz>1</ar:MonCotiz>'
            . '<ar:CondicionIVAReceptorId>' . intval($c["condicion_iva_receptor"]) . '</ar:CondicionIVAReceptorId>'
            . $asociados
            . $iva
            . '</ar:FECAEDetRequest>';
        $cuerpo = self::auth($cuit)
            . '<ar:FeCAEReq><ar:FeCabReq><ar:CantReg>1</ar:CantReg><ar:PtoVta>' . intval($c["punto_venta"]) . '</ar:PtoVta>'
            . '<ar:CbteTipo>' . intval($c["cbte_tipo"]) . '</ar:CbteTipo></ar:FeCabReq>'
            . '<ar:FeDetReq>' . $detalle . '</ar:FeDetReq></ar:FeCAEReq>';

        $xml = self::wsfe("FECAESolicitar", $cuerpo);

        $mensajes = [];
        foreach (self::errores($xml, "Errors") as $e) {
            $mensajes[] = ["tipo" => "error", "codigo" => $e["codigo"], "mensaje" => $e["mensaje"]];
        }
        foreach (self::errores($xml, "Observaciones") as $o) {
            $mensajes[] = ["tipo" => "observacion", "codigo" => $o["codigo"], "mensaje" => $o["mensaje"]];
        }
        $leer = function ($etiqueta) use ($xml) {
            $nodos = $xml->getElementsByTagNameNS("*", $etiqueta);
            return $nodos->length ? trim($nodos->item($nodos->length - 1)->textContent) : "";
        };
        $resultado = $leer("Resultado");
        $cae = $leer("CAE");
        $vto = $leer("CAEFchVto");
        return [
            "resultado" => ($resultado === "A" && $cae !== "") ? "A" : "R",
            "cae" => $cae !== "" ? $cae : null,
            "cae_vencimiento" => preg_match('/^\d{8}$/', $vto) ? substr($vto, 0, 4) . "-" . substr($vto, 4, 2) . "-" . substr($vto, 6, 2) : null,
            "mensajes" => $mensajes,
        ];
    }

    // ---------------------------------------------------------------- utilidades

    private static function post($url, $xml, $soapAction) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $xml,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 40,
            CURLOPT_HTTPHEADER => ["Content-Type: text/xml; charset=utf-8", "SOAPAction: " . $soapAction],
            // Los servidores de ARCA todavía usan claves Diffie-Hellman que OpenSSL 3 rechaza
            // por defecto ("dh key too small"): se baja el nivel de seguridad solo para ellos.
            CURLOPT_SSL_CIPHER_LIST => "DEFAULT@SECLEVEL=1",
        ]);
        $respuesta = curl_exec($ch);
        $error = curl_error($ch);
        $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($respuesta === false || $respuesta === "") {
            throw new AfipException("No se pudo conectar con ARCA: " . ($error ?: "sin respuesta") . ". Puede ser un corte del servicio: reintentá en unos minutos.");
        }
        if ($codigo >= 500 && stripos($respuesta, "Fault") === false) {
            throw new AfipException("ARCA no está respondiendo (HTTP $codigo). Reintentá en unos minutos.");
        }
        return $respuesta;
    }

    private static function cargarXml($texto) {
        $doc = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);
        $ok = $doc->loadXML((string)$texto, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        if (!$ok) {
            throw new AfipException("ARCA devolvió una respuesta que no se pudo leer.");
        }
        return $doc;
    }

    private static function textoFalla(DOMDocument $xml) {
        $nodo = $xml->getElementsByTagNameNS("*", "faultstring")->item(0);
        return $nodo ? trim($nodo->textContent) : null;
    }

    private static function x($texto) {
        return htmlspecialchars((string)$texto, ENT_XML1 | ENT_QUOTES, "UTF-8");
    }

    public static function cuitNumero($cuit) {
        return preg_replace('/\D/', '', (string)$cuit);
    }
}
?>
