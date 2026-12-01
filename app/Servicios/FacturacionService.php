<?php
require_once __DIR__ . '/../Core/conexion.php';
require_once __DIR__ . '/AfipService.php';
require_once __DIR__ . '/../Modelos/empresa.php';
require_once __DIR__ . '/../Modelos/venta.php';
require_once __DIR__ . '/../Modelos/cliente.php';

class FacturacionException extends Exception {}

// Reglas de negocio de la factura electrónica: qué letra corresponde, cómo se calcula el IVA, la
// numeración correlativa y la recuperación de un CAE cuando se cortó la conexión. Usa AfipService
// para hablar con ARCA. Todo filtra por la empresa de la sesión (empresaActual()).
class FacturacionService {

    // Códigos de comprobante de ARCA.
    const TIPOS = [
        "factura" => ["A" => 1, "B" => 6, "C" => 11],
        "nota_credito" => ["A" => 3, "B" => 8, "C" => 13],
    ];
    // Alícuota (%) => Id de IVA de ARCA.
    const IVA_IDS = ["0" => 3, "2.5" => 9, "5" => 8, "10.5" => 4, "21" => 5, "27" => 6];
    // Receptores a los que un Responsable Inscripto les emite clase A (RI y monotributistas).
    const RECEPTOR_CLASE_A = [1, 6, 13, 16];

    // ---------------------------------------------------------------- reglas

    // Qué le falta al negocio (y a la plataforma) para poder facturar. Lista vacía = puede.
    public static function faltantes($empresa) {
        $faltan = [];
        if (!AfipService::estaConfigurado()) {
            $faltan[] = "La plataforma todavía no tiene cargado su certificado de ARCA.";
        }
        if (empty($empresa["cuit"])) {
            $faltan[] = "Cargá el CUIT del negocio.";
        }
        if (empty($empresa["condicion_iva"])) {
            $faltan[] = "Elegí la condición frente al IVA del negocio.";
        }
        if (empty($empresa["arca_punto_venta"])) {
            $faltan[] = "Cargá el punto de venta que diste de alta en ARCA para facturar por sistema.";
        }
        return $faltan;
    }

    public static function letra($condicionEmpresa, $condicionReceptor) {
        if ($condicionEmpresa !== "responsable_inscripto") {
            return "C"; // monotributo y exento emiten siempre C
        }
        return in_array(intval($condicionReceptor), self::RECEPTOR_CLASE_A, true) ? "A" : "B";
    }

    // [docTipo, docNro] a partir del CUIT/DNI del cliente. 80 = CUIT, 96 = DNI, 99 = sin identificar.
    public static function documento($cuitODni) {
        $digitos = preg_replace('/\D/', '', (string)$cuitODni);
        if (strlen($digitos) === 11 && self::cuitValido($digitos)) {
            return [80, $digitos];
        }
        if (strlen($digitos) >= 7 && strlen($digitos) <= 8) {
            return [96, $digitos];
        }
        return [99, "0"];
    }

    public static function cuitValido($cuit) {
        $cuit = preg_replace('/\D/', '', (string)$cuit);
        if (strlen($cuit) !== 11) {
            return false;
        }
        $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        for ($i = 0; $i < 10; $i++) {
            $suma += intval($cuit[$i]) * $pesos[$i];
        }
        $verificador = 11 - ($suma % 11);
        $verificador = $verificador === 11 ? 0 : ($verificador === 10 ? 9 : $verificador);
        return $verificador === intval($cuit[10]);
    }

    // Neto, IVA y total a partir de las líneas (precios finales, con IVA incluido).
    // Para clase C no se discrimina IVA: el neto es el total.
    public static function importes(array $items, $letra) {
        $total = 0.0;
        $porAlicuota = [];
        foreach ($items as $item) {
            $subtotal = round(floatval($item["subtotal"]), 2);
            $total += $subtotal;
            $clave = rtrim(rtrim(number_format(floatval($item["alicuota_iva"] ?? 21), 1, ".", ""), "0"), ".");
            if (!isset(self::IVA_IDS[$clave])) {
                $clave = "21";
            }
            $porAlicuota[$clave] = ($porAlicuota[$clave] ?? 0) + $subtotal;
        }
        $total = round($total, 2);
        if ($letra === "C") {
            return ["neto" => $total, "iva" => 0.0, "total" => $total, "alicuotas" => []];
        }
        $alicuotas = [];
        $neto = 0.0;
        $iva = 0.0;
        foreach ($porAlicuota as $clave => $bruto) {
            $bruto = round($bruto, 2);
            $base = round($bruto / (1 + floatval($clave) / 100), 2);
            $importe = round($bruto - $base, 2);
            $alicuotas[] = ["id" => self::IVA_IDS[$clave], "porcentaje" => floatval($clave), "base" => $base, "importe" => $importe];
            $neto += $base;
            $iva += $importe;
        }
        return ["neto" => round($neto, 2), "iva" => round($iva, 2), "total" => $total, "alicuotas" => $alicuotas];
    }

    // ---------------------------------------------------------------- datos

    public static function comprobante($idVenta, $clase) {
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $idEmpresa = intval(empresaActual());
        $stmt = $mysqli->prepare("SELECT * FROM comprobantes WHERE fk_idventa = ? AND fk_idempresa = ? AND clase = ?");
        $stmt->bind_param("iis", $idVenta, $idEmpresa, $clase);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $fila ?: null;
    }

    // Lo que se va a facturar, sin emitir nada: para mostrar en pantalla antes de confirmar.
    // Devuelve ['letra','cbte_tipo','doc_tipo','doc_nro','condicion_iva_receptor','importes',
    // 'asociado','errores' => [...]].
    public static function preparar($idVenta, $clase = "factura") {
        $venta = (new Venta())->obtenerParaComprobante($idVenta);
        if (!$venta) {
            throw new FacturacionException("No se encontró la venta.");
        }
        $empresa = Empresa::obtenerActual();
        $errores = self::faltantes($empresa);

        if ($clase === "nota_credito") {
            $factura = self::comprobante($idVenta, "factura");
            if (!$factura || $factura["estado"] !== "autorizado") {
                throw new FacturacionException("Solo se puede hacer nota de crédito de una venta con factura autorizada.");
            }
            if ($venta["estado"] !== "anulada") {
                $errores[] = "Primero anulá la venta: la nota de crédito cancela la factura de una venta anulada.";
            }
            $letra = $factura["tipo"];
            $importes = [
                "neto" => floatval($factura["imp_neto"]), "iva" => floatval($factura["imp_iva"]), "total" => floatval($factura["imp_total"]),
                "alicuotas" => json_decode((string)$factura["detalle_iva"], true) ?: [],
            ];
            return [
                "venta" => $venta, "empresa" => $empresa, "letra" => $letra,
                "cbte_tipo" => self::TIPOS["nota_credito"][$letra],
                "doc_tipo" => intval($factura["doc_tipo"]), "doc_nro" => $factura["doc_nro"],
                "condicion_iva_receptor" => intval($factura["condicion_iva_receptor"]),
                "importes" => $importes,
                "asociado" => [
                    "tipo" => intval($factura["cbte_tipo"]), "punto_venta" => intval($factura["punto_venta"]),
                    "numero" => intval($factura["numero"]), "cuit" => $empresa["cuit"],
                    "fecha" => str_replace("-", "", (string)$factura["fecha_cbte"]),
                ],
                "errores" => $errores,
            ];
        }

        if ($venta["estado"] === "anulada") {
            $errores[] = "La venta está anulada: no se puede facturar.";
        }
        $condicionReceptor = intval($venta["cliente_condicion_iva"] ?: 5);
        $letra = self::letra($empresa["condicion_iva"] ?? "", $condicionReceptor);
        [$docTipo, $docNro] = self::documento($venta["cliente_cuit"]);
        if ($letra === "A" && $docTipo !== 80) {
            $errores[] = "Para Factura A el cliente necesita un CUIT válido (11 dígitos). Corregilo en la ficha del cliente.";
        }
        if ($docTipo === 99 && $condicionReceptor !== 5 && $letra !== "C") {
            $errores[] = "El cliente no tiene CUIT ni DNI cargado: solo se le puede facturar como Consumidor Final.";
        }
        $importes = self::importes($venta["items"], $letra);
        if ($importes["total"] <= 0) {
            $errores[] = "La venta no tiene importe para facturar.";
        }
        return [
            "venta" => $venta, "empresa" => $empresa, "letra" => $letra,
            "cbte_tipo" => self::TIPOS["factura"][$letra],
            "doc_tipo" => $docTipo, "doc_nro" => $docNro,
            "condicion_iva_receptor" => $condicionReceptor,
            "importes" => $importes, "asociado" => null, "errores" => $errores,
        ];
    }

    // ---------------------------------------------------------------- emisión

    // Pide el CAE a ARCA. Idempotente: si ya está autorizado devuelve lo que hay; si quedó a
    // medias (corte de conexión) primero consulta a ARCA si ese número llegó a autorizarse.
    // Devuelve la fila del comprobante. Lanza FacturacionException con un mensaje para mostrar.
    public static function emitir($idVenta, $clase = "factura", $idUsuario = null) {
        if (!in_array($clase, ["factura", "nota_credito"], true)) {
            throw new FacturacionException("Tipo de comprobante inválido.");
        }
        $p = self::preparar($idVenta, $clase);
        $existente = self::comprobante($idVenta, $clase);
        if ($existente && $existente["estado"] === "autorizado") {
            return $existente;
        }
        if ($p["errores"]) {
            throw new FacturacionException(implode(" ", $p["errores"]));
        }

        $empresa = $p["empresa"];
        $cuit = AfipService::cuitNumero($empresa["cuit"]);
        $puntoVenta = intval($empresa["arca_punto_venta"]);
        $cbteTipo = intval($p["cbte_tipo"]);
        $entorno = AfipService::entorno();
        $idComprobante = $existente ? intval($existente["idcomprobante"]) : self::crearFila($idVenta, $clase, $p, $puntoVenta, $entorno, $idUsuario);

        $mysqli = obtenerConexion();
        $nombreCandado = "arca_num_" . $cuit . "_" . $puntoVenta . "_" . $cbteTipo;
        $stmt = $mysqli->prepare("SELECT GET_LOCK(?, 30)");
        $stmt->bind_param("s", $nombreCandado);
        $stmt->execute();
        $candado = intval($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        if ($candado !== 1) {
            throw new FacturacionException("Hay otra factura emitiéndose en este momento. Probá de nuevo en unos segundos.");
        }

        try {
            // ¿Quedó un intento a medias con número asignado? Si ARCA lo autorizó, se recupera.
            if ($existente && !empty($existente["numero"]) && $existente["entorno"] === $entorno) {
                $recuperado = AfipService::consultarComprobante($cuit, intval($existente["punto_venta"]), intval($existente["cbte_tipo"]), $existente["numero"]);
                if ($recuperado && $recuperado["resultado"] === "A" && abs(floatval($recuperado["imp_total"]) - $p["importes"]["total"]) < 0.01) {
                    $vto = preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$1-$2-$3', (string)$recuperado["cae_vencimiento"]);
                    $fecha = preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$1-$2-$3', (string)$recuperado["fecha"]);
                    self::guardarResultado($idComprobante, "autorizado", intval($existente["numero"]), $recuperado["cae"], $vto, null, $fecha);
                    return self::comprobante($idVenta, $clase);
                }
            }

            if ($existente) {
                // Reintento: los datos del cliente o del negocio pudieron corregirse desde el
                // intento anterior, así que se recalcula todo.
                self::refrescarFila($idComprobante, $p, $puntoVenta, $entorno);
            }

            $intentos = 0;
            while (true) {
                $intentos++;
                $numero = AfipService::ultimoAutorizado($cuit, $puntoVenta, $cbteTipo) + 1;
                // Si otro intento fallido de este sistema tenía reservado ese número, lo suelta:
                // ARCA dice que el último autorizado es el anterior, así que ese intento no salió.
                $stmt = $mysqli->prepare(
                    "UPDATE comprobantes SET numero = NULL WHERE fk_idempresa = ? AND entorno = ? AND punto_venta = ?
                     AND cbte_tipo = ? AND numero = ? AND estado <> 'autorizado' AND idcomprobante <> ?"
                );
                $idEmpresa = intval(empresaActual());
                $stmt->bind_param("isiiii", $idEmpresa, $entorno, $puntoVenta, $cbteTipo, $numero, $idComprobante);
                $stmt->execute();
                $stmt->close();

                $fecha = date("Y-m-d");
                // Se guarda el número ANTES de pedir el CAE: si se corta la conexión, el próximo
                // intento sabe qué número consultar.
                self::guardarResultado($idComprobante, "pendiente", $numero, null, null, null, $fecha);

                $pedido = [
                    "cbte_tipo" => $cbteTipo, "punto_venta" => $puntoVenta, "numero" => $numero,
                    "fecha" => str_replace("-", "", $fecha),
                    "doc_tipo" => $p["doc_tipo"], "doc_nro" => $p["doc_nro"],
                    "condicion_iva_receptor" => $p["condicion_iva_receptor"],
                    "imp_total" => $p["importes"]["total"], "imp_neto" => $p["importes"]["neto"], "imp_iva" => $p["importes"]["iva"],
                    "iva" => $p["importes"]["alicuotas"], "asociado" => $p["asociado"],
                ];
                try {
                    $r = AfipService::solicitarCae($cuit, $pedido);
                } catch (AfipException $e) {
                    self::guardarResultado($idComprobante, "error", $numero, null, null, $e->getMessage(), $fecha);
                    throw new FacturacionException($e->getMessage());
                }

                $texto = implode(" | ", array_map(function ($m) {
                    return ($m["tipo"] === "observacion" ? "Observación " : "Error ") . $m["codigo"] . ": " . $m["mensaje"];
                }, $r["mensajes"]));

                if ($r["resultado"] === "A") {
                    self::guardarResultado($idComprobante, "autorizado", $numero, $r["cae"], $r["cae_vencimiento"], $texto !== "" ? $texto : null, $fecha);
                    return self::comprobante($idVenta, $clase);
                }
                // 10016: el número no es el siguiente (otro sistema facturó en el medio). Un reintento.
                $codigos = array_column($r["mensajes"], "codigo");
                if (in_array(10016, $codigos, true) && $intentos < 2) {
                    continue;
                }
                self::guardarResultado($idComprobante, "rechazado", null, null, null, $texto !== "" ? $texto : "ARCA rechazó el comprobante.", $fecha);
                throw new FacturacionException("ARCA rechazó el comprobante. " . $texto);
            }
        } catch (AfipException $e) {
            // Falla de ARCA antes de pedir el CAE (consulta del último número, ticket, etc.):
            // queda registrada en el comprobante para verla en pantalla y reintentar.
            $stmt = $mysqli->prepare("UPDATE comprobantes SET estado = 'error', detalle_error = ? WHERE idcomprobante = ? AND estado <> 'autorizado'");
            $mensaje = $e->getMessage();
            $stmt->bind_param("si", $mensaje, $idComprobante);
            $stmt->execute();
            $stmt->close();
            throw new FacturacionException($e->getMessage());
        } finally {
            $stmt = $mysqli->prepare("SELECT RELEASE_LOCK(?)");
            $stmt->bind_param("s", $nombreCandado);
            $stmt->execute();
            $stmt->close();
        }
    }

    private static function crearFila($idVenta, $clase, array $p, $puntoVenta, $entorno, $idUsuario) {
        $mysqli = obtenerConexion();
        $idEmpresa = intval(empresaActual());
        $idVenta = intval($idVenta);
        $letra = $p["letra"];
        $cbteTipo = intval($p["cbte_tipo"]);
        $docTipo = intval($p["doc_tipo"]);
        $docNro = (string)$p["doc_nro"];
        $condicion = intval($p["condicion_iva_receptor"]);
        $neto = $p["importes"]["neto"];
        $iva = $p["importes"]["iva"];
        $total = $p["importes"]["total"];
        $detalleIva = json_encode($p["importes"]["alicuotas"]);
        $idUsuario = $idUsuario !== null ? intval($idUsuario) : null;
        $asociado = null;
        if ($clase === "nota_credito") {
            $factura = self::comprobante($idVenta, "factura");
            $asociado = intval($factura["idcomprobante"]);
        }
        $stmt = $mysqli->prepare(
            "INSERT INTO comprobantes (fk_idempresa, fk_idventa, clase, tipo, cbte_tipo, entorno, punto_venta, estado, doc_tipo, doc_nro,
               condicion_iva_receptor, imp_neto, imp_iva, imp_total, detalle_iva, fk_idcomprobante_asociado, fk_idusuario)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'pendiente', ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("iissisiisidddsii", $idEmpresa, $idVenta, $clase, $letra, $cbteTipo, $entorno, $puntoVenta, $docTipo, $docNro,
            $condicion, $neto, $iva, $total, $detalleIva, $asociado, $idUsuario);
        if (!$stmt->execute()) {
            error_log("No se pudo crear el comprobante: " . $stmt->error);
            throw new FacturacionException("No se pudo registrar el comprobante. Probá de nuevo.");
        }
        $id = $mysqli->insert_id;
        $stmt->close();
        return $id;
    }

    private static function refrescarFila($idComprobante, array $p, $puntoVenta, $entorno) {
        $mysqli = obtenerConexion();
        $idComprobante = intval($idComprobante);
        $idEmpresa = intval(empresaActual());
        $letra = $p["letra"];
        $cbteTipo = intval($p["cbte_tipo"]);
        $docTipo = intval($p["doc_tipo"]);
        $docNro = (string)$p["doc_nro"];
        $condicion = intval($p["condicion_iva_receptor"]);
        $neto = $p["importes"]["neto"];
        $iva = $p["importes"]["iva"];
        $total = $p["importes"]["total"];
        $detalleIva = json_encode($p["importes"]["alicuotas"]);
        $puntoVenta = intval($puntoVenta);
        $stmt = $mysqli->prepare(
            "UPDATE comprobantes SET tipo = ?, cbte_tipo = ?, entorno = ?, punto_venta = ?, numero = NULL, doc_tipo = ?, doc_nro = ?,
               condicion_iva_receptor = ?, imp_neto = ?, imp_iva = ?, imp_total = ?, detalle_iva = ?
             WHERE idcomprobante = ? AND fk_idempresa = ? AND estado <> 'autorizado'"
        );
        $stmt->bind_param("sisiisidddsii", $letra, $cbteTipo, $entorno, $puntoVenta, $docTipo, $docNro, $condicion, $neto, $iva, $total, $detalleIva, $idComprobante, $idEmpresa);
        $stmt->execute();
        $stmt->close();
    }

    private static function guardarResultado($idComprobante, $estado, $numero, $cae, $caeVto, $detalle, $fecha) {
        $mysqli = obtenerConexion();
        $idComprobante = intval($idComprobante);
        $idEmpresa = intval(empresaActual());
        $numero = $numero !== null ? intval($numero) : null;
        $stmt = $mysqli->prepare(
            "UPDATE comprobantes SET estado = ?, numero = ?, cae = ?, cae_vencimiento = ?, detalle_error = ?, fecha_cbte = ?, fecha_emision = NOW()
             WHERE idcomprobante = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("sissssii", $estado, $numero, $cae, $caeVto, $detalle, $fecha, $idComprobante, $idEmpresa);
        if (!$stmt->execute()) {
            error_log("No se pudo guardar el resultado del comprobante $idComprobante: " . $stmt->error);
        }
        $stmt->close();
    }

    // ---------------------------------------------------------------- envío y automatización

    // Manda el comprobante autorizado por correo, con el PDF adjunto. Devuelve true si salió.
    public static function enviarPorCorreo($idVenta, $clase, $correo) {
        require_once __DIR__ . '/FacturaPdf.php';
        require_once __DIR__ . '/MailService.php';
        $correo = trim((string)$correo);
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
            throw new FacturacionException("El correo no es válido.");
        }
        $comprobante = self::comprobante($idVenta, $clase);
        if (!$comprobante || $comprobante["estado"] !== "autorizado") {
            throw new FacturacionException("El comprobante todavía no está autorizado por ARCA.");
        }
        $empresa = Empresa::obtenerActual();
        $venta = (new Venta())->obtenerParaComprobante($idVenta);
        $pdf = FacturaPdf::generar($idVenta, $clase);
        $tipo = ($clase === "factura" ? "Factura " : "Nota de crédito ") . $comprobante["tipo"];
        $numero = str_pad((string)$comprobante["punto_venta"], 5, "0", STR_PAD_LEFT) . "-" . str_pad((string)$comprobante["numero"], 8, "0", STR_PAD_LEFT);
        $total = "$ " . number_format(floatval($comprobante["imp_total"]), 2, ",", ".");
        $negocio = (string)$empresa["razon_social"];
        $asunto = "$tipo $numero de $negocio";
        $texto = "Hola " . ($venta["cliente"] ?? "") . ":\n\nTe enviamos la $tipo N° $numero por $total.\n"
            . "La encontrás adjunta en PDF.\n\nGracias por tu compra.\n$negocio";
        $html = "<p>Hola " . e($venta["cliente"] ?? "") . ":</p><p>Te enviamos la <strong>" . e($tipo) . " N° " . e($numero) . "</strong> por <strong>"
            . e($total) . "</strong>. La encontrás adjunta en PDF.</p><p>Gracias por tu compra.<br>" . e($negocio) . "</p>";
        $ok = MailService::enviar($correo, (string)($venta["cliente"] ?? ""), $asunto, $html, $texto, [$pdf]);
        if ($ok) {
            $mysqli = obtenerConexion();
            $id = intval($comprobante["idcomprobante"]);
            $idEmpresa = intval(empresaActual());
            $stmt = $mysqli->prepare("UPDATE comprobantes SET enviado_a = ?, enviado_fecha = NOW() WHERE idcomprobante = ? AND fk_idempresa = ?");
            $stmt->bind_param("sii", $correo, $id, $idEmpresa);
            $stmt->execute();
            $stmt->close();
        }
        return $ok;
    }

    // Si el negocio tiene activado el envío automático y el cliente tiene correo, lo manda.
    // Nunca lanza: un fallo de correo no tiene que deshacer una factura ya autorizada.
    public static function enviarSiCorresponde($idVenta, $clase = "factura") {
        try {
            $empresa = Empresa::obtenerActual();
            if (empty($empresa["factura_envio_automatico"])) {
                return false;
            }
            $venta = (new Venta())->obtenerParaComprobante($idVenta);
            if (!$venta || empty($venta["cliente_correo"])) {
                return false;
            }
            return self::enviarPorCorreo($idVenta, $clase, $venta["cliente_correo"]);
        } catch (Throwable $e) {
            error_log("Envío automático de comprobante (venta $idVenta): " . $e->getMessage());
            return false;
        }
    }

    // Para ventas que entran solas (WooCommerce, pago aprobado de Mercado Pago): factura si el
    // negocio lo activó y todo está configurado. Nunca lanza: el error queda en el comprobante
    // (visible en el listado de ventas para reintentar) y en el log.
    public static function facturarAutomaticamente($idVenta) {
        try {
            $empresa = Empresa::obtenerActual();
            if (empty($empresa["factura_automatica"]) || self::faltantes($empresa)) {
                return null;
            }
            $existente = self::comprobante($idVenta, "factura");
            if ($existente && $existente["estado"] === "autorizado") {
                return $existente;
            }
            $c = self::emitir($idVenta, "factura", null);
            self::enviarSiCorresponde($idVenta, "factura");
            return $c;
        } catch (Throwable $e) {
            error_log("Facturación automática (venta $idVenta): " . $e->getMessage());
            return null;
        }
    }

    // ---------------------------------------------------------------- QR (RG 4892)

    public static function urlQr(array $comprobante, array $empresa) {
        $datos = [
            "ver" => 1,
            "fecha" => (string)$comprobante["fecha_cbte"],
            "cuit" => intval(AfipService::cuitNumero($empresa["cuit"])),
            "ptoVta" => intval($comprobante["punto_venta"]),
            "tipoCmp" => intval($comprobante["cbte_tipo"]),
            "nroCmp" => intval($comprobante["numero"]),
            "importe" => round(floatval($comprobante["imp_total"]), 2),
            "moneda" => "PES",
            "ctz" => 1,
        ];
        if (intval($comprobante["doc_tipo"]) !== 99) {
            $datos["tipoDocRec"] = intval($comprobante["doc_tipo"]);
            $datos["nroDocRec"] = intval(preg_replace('/\D/', '', (string)$comprobante["doc_nro"]));
        }
        $datos["tipoCodAut"] = "E";
        $datos["codAut"] = intval($comprobante["cae"]);
        return "https://www.afip.gob.ar/fe/qr/?p=" . base64_encode(json_encode($datos));
    }

    // SVG del código QR (sin depender de GD ni de librerías de Composer).
    public static function svgQr($texto, $tamanio = 120) {
        require_once __DIR__ . '/../Lib/qrcode.php';
        // getMinimumQRCode() de la librería solo elige hasta la versión 10, y la URL de ARCA
        // (~370 caracteres) necesita más: se elige acá la versión más chica en la que entra.
        $qr = new QRCode();
        $qr->setErrorCorrectLevel(QR_ERROR_CORRECT_LEVEL_M);
        $qr->addData($texto, QR_MODE_8BIT_BYTE);
        $bitsNecesarios = 4 + 8 * strlen($texto);
        for ($version = 1; $version <= 40; $version++) {
            $capacidad = 0;
            foreach (QRRSBlock::getRSBlocks($version, QR_ERROR_CORRECT_LEVEL_M) as $bloque) {
                $capacidad += $bloque->getDataCount() * 8;
            }
            if ($bitsNecesarios + ($version < 10 ? 8 : 16) <= $capacidad) {
                break;
            }
        }
        $qr->setTypeNumber($version);
        $qr->make();
        $n = $qr->getModuleCount();
        $margen = 2;
        $total = $n + 2 * $margen;
        $rects = "";
        for ($f = 0; $f < $n; $f++) {
            for ($c = 0; $c < $n; $c++) {
                if ($qr->isDark($f, $c)) {
                    $rects .= '<rect x="' . ($c + $margen) . '" y="' . ($f + $margen) . '" width="1" height="1"/>';
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $tamanio . '" height="' . $tamanio . '" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#fff"/><g fill="#000">' . $rects . '</g></svg>';
    }
}
?>
