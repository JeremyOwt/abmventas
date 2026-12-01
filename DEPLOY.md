# Puesta en producción

Guía para subir el sistema a Render (`render.yaml`). Sirve igual para cualquier hosting con Docker.

## 1. Base de datos MySQL

Render no ofrece MySQL administrado. Dos caminos:

- **MySQL administrado en otro proveedor** (recomendado para empezar: backups y actualizaciones
  los hace el proveedor). Elegir uno con región en EE.UU. Este (cerca de la región `virginia`
  de `render.yaml`). Casi todos exigen conexión cifrada: poner `DB_SSL=1`.
- **MySQL propio en Render** como "private service" con disco persistente. Más barato, pero los
  backups, las actualizaciones y la recuperación ante fallas quedan a tu cargo.

Crear la base e importar, en este orden:

1. `database/schema.sql` (estructura completa + planes).
2. `database/seeds/provincias.sql` y `database/seeds/localidades.sql`.

Una base que ya existía (por ejemplo, la de XAMPP) se actualiza sola: al primer inicio de
sesión el sistema aplica los archivos de `database/migrations/` que todavía no tenga (ver
`app/Core/migraciones.php`). No hace falta importar nada a mano.

**Backups:** confirmar que el proveedor hace backups diarios automáticos y probar una
restauración antes de tener clientes. Sumar un `mysqldump` semanal guardado fuera del proveedor.

## 2. Mails (recuperar contraseña)

1. Crear cuenta en Brevo (o Resend) y verificar el dominio desde el que se va a enviar
   (registros DNS que indica el proveedor). Sin dominio verificado los mails van a spam o no salen.
2. Crear una API key de envío.
3. Variables: `MAIL_PROVIDER=brevo` (o `resend`), `MAIL_API_KEY`, `MAIL_FROM`
   (ej. `no-responder@tudominio.com.ar`).

## 3. Cobro de los planes (Mercado Pago)

Los planes se cobran con **Suscripciones de Mercado Pago** a tu cuenta (la de la plataforma).

1. Cargar el precio mensual de cada plan pago en la tabla `planes` (`precio_mensual`, en pesos).
   Un plan con precio 0 no se puede contratar online. El Básico queda gratis.
2. En el panel de desarrolladores de Mercado Pago, crear una aplicación con tu cuenta y copiar el
   **Access Token de producción** → `MP_PLATAFORMA_ACCESS_TOKEN`.
3. En esa aplicación, sección **Webhooks**: URL
   `https://app.tudominio.com.ar/suscripcion-webhook.php`, eventos de **Planes y suscripciones**.
   Copiar la **clave secreta** → `MP_PLATAFORMA_WEBHOOK_SECRET`.
4. Probar con credenciales y usuarios de prueba de Mercado Pago antes de cobrar de verdad.

Cómo funciona: el admin de un negocio entra a "Mi plan", elige un plan y paga en Mercado Pago.
Cuando Mercado Pago confirma, el plan se activa solo. Si cancela, o Mercado Pago no puede cobrar,
el plan sigue hasta la fecha ya pagada y después el negocio pasa al Básico (no se borra nada).
Si subís el precio de un plan, rige para las contrataciones nuevas: las suscripciones ya activas
siguen con su monto hasta que se actualicen.

## 3b. Facturación electrónica (ARCA)

La plataforma factura **en nombre de cada negocio** con un solo certificado, el tuyo: cada negocio
delega el servicio de factura electrónica a tu CUIT (una vez, desde su clave fiscal) y factura con
su propio CUIT y su propio punto de venta. Las instrucciones para el cliente están en
"Datos del negocio".

**Pruebas (homologación)**

1. En arca.gob.ar con tu clave fiscal, en el Administrador de Relaciones, adherí el servicio
   **WSASS – Autogestión Certificados Homologación**.
2. Generá la clave privada y el pedido de certificado (en tu PC, con OpenSSL):
   `openssl genrsa -out arca.key 2048`
   `openssl req -new -key arca.key -subj "/C=AR/O=TuNombre/CN=sistemaventas/serialNumber=CUIT 20XXXXXXXXX" -out arca.csr`
3. En WSASS: *Nuevo certificado*, pegá el contenido de `arca.csr`, guardá lo que devuelve como
   `arca.crt`. Después, *Crear autorización a servicio*: tu CUIT, servicio **wsfe**.
4. En `secretos.php` (local) o en Render: `ARCA_ENTORNO=homologacion`, `ARCA_CUIT`, `ARCA_CERT` y
   `ARCA_KEY` (la ruta a los archivos o su contenido completo).
5. En "Datos del negocio" de una empresa de prueba con tu CUIT, cargá condición de IVA y un
   punto de venta cualquiera, tocá **Probar conexión con ARCA** y emití una factura desde una venta.

**Producción**

1. Generá otra clave y pedido (con otro CN) y subí el `.csr` en **Administración de Certificados
   Digitales** (servicio que se adhiere con clave fiscal nivel 3). Asociá el certificado al servicio
   **Facturación Electrónica** en el Administrador de Relaciones.
2. Cambiá `ARCA_ENTORNO=produccion` y los `ARCA_CERT`/`ARCA_KEY` nuevos.
3. **Nunca subas `.key` ni `.crt` a git** (están en `.gitignore`). En Render, pegá el contenido
   como variable secreta.

Las facturas de prueba salen con la leyenda "sin validez fiscal". El ticket de ARCA dura 12 horas y
se guarda en la tabla `arca_tickets`; si cambiás de certificado se pide uno nuevo solo.

## 4. Variables de entorno

Se cargan en el panel de Render (las marcadas `sync: false` en `render.yaml` las pide al crear).

| Variable | Qué poner |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME` | Datos de la base |
| `DB_SSL` | `1` si el proveedor exige conexión cifrada |
| `APP_URL` | URL pública, sin barra final: `https://app.tudominio.com.ar` |
| `APP_ENCRYPTION_KEY` | `php -r "echo bin2hex(random_bytes(32));"` — **guardarla en un lugar seguro aparte**: si se pierde, todas las empresas tienen que volver a cargar sus credenciales de Mercado Pago y WooCommerce |
| `MP_WEBHOOK_URL` | `https://app.tudominio.com.ar/mercadopago-webhook.php` |
| `WOOCOMMERCE_WEBHOOK_URL` | `https://app.tudominio.com.ar/woocommerce-webhook.php` |
| `SOPORTE_EMAIL` | Correo donde recibís pedidos de cambio de plan |
| `MAIL_*` | Ver punto 2 |
| `MP_PLATAFORMA_ACCESS_TOKEN`, `MP_PLATAFORMA_WEBHOOK_SECRET` | Ver punto 3 |
| `ARCA_ENTORNO`, `ARCA_CUIT`, `ARCA_CERT`, `ARCA_KEY` | Ver punto 3b |
| `LEGAL_TITULAR`, `LEGAL_CUIT`, `LEGAL_DOMICILIO` | Tus datos como proveedor: salen en Términos, Privacidad y el pie de la página pública |
| `TRUSTED_PROXIES` | Solo si ponés Cloudflare u otro proxy adelante: sus rangos de IP, separados por coma |
| `APP_DEBUG` | `0` siempre en producción |

## 5. Deploy

1. Subir el repositorio a GitHub y crear el servicio en Render desde `render.yaml` (Blueprint).
2. El plan es pago a propósito: el gratuito se duerme a los 15 minutos sin uso y no admite el
   disco donde se guardan las imágenes de productos (`storage/uploads`).
3. Render revisa `/healthz.php`: responde `ok` cuando la app llega a la base.
4. Configurar el dominio propio en Render (el certificado HTTPS lo genera Render).

## 6. Después del primer deploy, probar

- Registrar una empresa de prueba, iniciar sesión, cargar un producto **con foto**, hacer un
  redeploy y confirmar que la foto sigue estando (eso prueba el disco).
- "¿Olvidaste tu contraseña?" con un correo real: tiene que llegar el mail.
- Fallar el login 5 veces con un usuario y confirmar que **otro** usuario, desde otra conexión,
  puede seguir entrando (prueba que los límites usan la IP real y no la del proxy de Render).
- Con `ARCA_ENTORNO=homologacion`: "Probar conexión con ARCA" y una factura de prueba.
- Mirar los logs de Render: no tiene que haber errores de PHP.

## Notas

- Las sesiones se guardan en el disco efímero del contenedor: en cada deploy los usuarios tienen
  que volver a iniciar sesión. No se pierde ningún dato.
- `storage/uploads` es lo único que la app escribe en disco. Si más adelante hace falta más de
  una instancia, mover las imágenes a un almacenamiento de objetos (S3 o similar): un servicio
  con disco no se puede escalar a varias instancias.
