<?php
require_once __DIR__ . '/../Core/config.php';

// Envío de mails transaccionales (recuperar contraseña, y más adelante avisos de suscripción).
//
// Se usa la API HTTP del proveedor por cURL en vez de SMTP o de una librería: no agrega
// dependencias de Composer y los proveedores de hosting suelen bloquear los puertos SMTP.
// Proveedores soportados (Config::MAIL_PROVIDER):
//   - "brevo":  POST https://api.brevo.com/v3/smtp/email, encabezado api-key.
//   - "resend": POST https://api.resend.com/emails, encabezado Authorization: Bearer.
//   - "log":    no envía nada; deja el mail completo en el log de PHP (desarrollo).
class MailService {

    // Devuelve true si el proveedor aceptó el mail. Nunca lanza excepciones: quien llama decide
    // qué mostrar, y los errores quedan en el log de PHP.
    // $adjuntos: lista de ["nombre" => "factura.pdf", "contenido" => bytes del archivo].
    public static function enviar($paraCorreo, $paraNombre, $asunto, $html, $texto, array $adjuntos = []) {
        $proveedor = strtolower(Config::MAIL_PROVIDER ?: "log");

        if ($proveedor === "log") {
            $nombres = implode(", ", array_map(function ($a) { return $a["nombre"] . " (" . strlen($a["contenido"]) . " bytes)"; }, $adjuntos));
            error_log("[MailService:log] Para: $paraCorreo | Asunto: $asunto" . ($nombres !== "" ? " | Adjuntos: $nombres" : "") . "\n$texto");
            return true;
        }

        if (Config::MAIL_API_KEY === "" || Config::MAIL_FROM === "") {
            error_log("MailService: falta MAIL_API_KEY o MAIL_FROM para el proveedor '$proveedor'.");
            return false;
        }

        $nombreRemitente = Config::MAIL_FROM_NAME !== "" ? Config::MAIL_FROM_NAME : "Sistema de Ventas";

        if ($proveedor === "brevo") {
            $url = "https://api.brevo.com/v3/smtp/email";
            $encabezados = ["api-key: " . Config::MAIL_API_KEY];
            $cuerpo = [
                "sender" => ["name" => $nombreRemitente, "email" => Config::MAIL_FROM],
                "to" => [["email" => $paraCorreo, "name" => $paraNombre !== "" ? $paraNombre : $paraCorreo]],
                "subject" => $asunto,
                "htmlContent" => $html,
                "textContent" => $texto,
            ];
            if ($adjuntos) {
                $cuerpo["attachment"] = array_map(function ($a) {
                    return ["name" => $a["nombre"], "content" => base64_encode($a["contenido"])];
                }, $adjuntos);
            }
        } elseif ($proveedor === "resend") {
            $url = "https://api.resend.com/emails";
            $encabezados = ["Authorization: Bearer " . Config::MAIL_API_KEY];
            // Se sacan comillas, < y > del nombre para que no rompa el formato "Nombre <correo>".
            $nombreLimpio = str_replace(['"', '<', '>'], '', $nombreRemitente);
            $cuerpo = [
                "from" => $nombreLimpio . " <" . Config::MAIL_FROM . ">",
                "to" => [$paraCorreo],
                "subject" => $asunto,
                "html" => $html,
                "text" => $texto,
            ];
            if ($adjuntos) {
                $cuerpo["attachments"] = array_map(function ($a) {
                    return ["filename" => $a["nombre"], "content" => base64_encode($a["contenido"])];
                }, $adjuntos);
            }
        } else {
            error_log("MailService: MAIL_PROVIDER desconocido '$proveedor' (usar brevo, resend o log).");
            return false;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge($encabezados, [
            "Content-Type: application/json",
            "Accept: application/json",
        ]));
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $adjuntos ? 30 : 15);
        $respuesta = curl_exec($ch);
        $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($respuesta === false) {
            error_log("MailService ($proveedor): error de conexión: $error");
            return false;
        }
        if ($codigoHttp < 200 || $codigoHttp >= 300) {
            error_log("MailService ($proveedor): respondió $codigoHttp: " . substr((string)$respuesta, 0, 500));
            return false;
        }
        return true;
    }
}
?>
