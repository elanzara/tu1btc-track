# TU1BTC Track — instrucciones para Claude

Responder siempre en español (rioplatense).

## Qué es

App web multiusuario donde cada usuario registra sus trades e inversiones (bursátil y crypto).
PHP 8.2 plano (sin framework) + MySQL/MariaDB. Dependencias con Composer (`vendor/` está versionado).

- Repo: https://github.com/elanzara/tu1btc-track (rama `main`)
- Producción: https://ri-500.com/tu1btc-track/login.php (hosting Ferozo/DonWeb, PHP ≥ 8.2)
- Local (opcional): http://localhost/tu1btc-track/ con XAMPP

Ver `README.md` para instalación local, estructura de carpetas y seguridad.

### Funcionalidad existente (resumen)
- Login email+contraseña, 2FA opcional por email (PHPMailer/SMTP), ABM de usuarios (solo super admin),
  permisos por usuario (`user_permissions`), impersonación del super admin ("Ingresar como este usuario").
- Menú lateral e Inicio con bloques de mercados; catálogo único en `app/markets.php`.
- `crypto.php`: bloques Trading futuros, Spot, La Scaloneta, La Atrevida. Solo **Trading futuros** está hecho
  (`futuros.php`, `futuros_api.php`, `app/futures.php`): bitácora de trading con varias cuentas, planes,
  stats, calculadora de apalancamiento, "Riesgo para tu próximo trade".
- Registro de operaciones siempre manual: entrada, stop y setup obligatorios; Long/Short se calcula con entrada y stop.
- Setups definidos por el super admin (`admin/setups.php`, tabla `futures_setups`); el usuario elige uno o combina varios
  y el Panel muestra "Rendimiento por setup".
- Capturas del gráfico (TradingView) opcionales, hasta 5 por operación: el servidor las verifica y las vuelve a generar con GD
  (`futures_chart_clean`), las guarda en `storage/trades/` (sin acceso web) y las sirve con `futuros_imagen.php`.
- `app/futures_image.php` (lectura de capturas de PnL con la API de Claude) quedó sin uso desde el formulario.
- Sección Feedback (`feedback.php`, `app/feedback.php`, `admin/usuario_feedback.php`).
  También es una pestaña de Trading futuros, al lado de Mi plan, con el contador de mensajes sin leer.
- Aviso al super admin de usuarios que incumplen las reglas de su propio plan (`app/alerts.php`, `app/views/breach_alerts.php`), en Inicio y Usuarios.
  Repite en PHP el cálculo de `evaluate()` de `assets/js/futuros.js`: si cambia uno, cambiar el otro. Se da por respondido al enviarle un feedback.
- App instalable (PWA): `manifest.json`, `sw.js`, `sin-conexion.html`, `assets/js/pwa.js`, `app/views/pwa_*.php`. El service worker solo muestra
  "Sin conexión": no guarda páginas ni datos. Si cambia `sin-conexion.html` o el ícono, subir el número de `CACHE` en `sw.js`.
- Pendiente: Spot, La Scaloneta, La Atrevida (preguntar al usuario qué son antes de construirlos).

### Convenciones
- Estilo visual propio: tokens de `assets/css/app.css` (naranja #FF9000, Rubik, inputs tipo pill, modo claro/oscuro).
  Si se toma una página de referencia, copiar solo el formato/layout, nunca su look.
- CSS/JS se incluyen con `asset_v()` (cache-busting); usarlo también en archivos nuevos.
- Formularios con token CSRF (`app/csrf.php`); salida escapada con `e()`.
- La base puede ser MySQL o PostgreSQL (`db.driver` en config.php). Las consultas tienen que servir para las dos: fechas con `db_now()`,
  sin funciones propias de un motor. Todo cambio de `schema.sql` va también en `schema_pgsql.sql`.
- Login: si `tu1btc.enabled`, primero se comprueba la contraseña en la base de TU1BTC (`app/tu1btc.php`, solo lectura) y, si el email
  no existe ahí, en la plataforma. Solo entran usuarios cargados en la plataforma. Las cuentas de TU1BTC inactivas o eliminadas no entran.
- Servidor nuevo (en preparación): https://track.tu1btc.com, nginx + PHP-FPM 8.2 + PostgreSQL 14. nginx no lee `.htaccess`: toda carpeta
  privada nueva se bloquea también en `install/nginx-track.conf`.
- Cambios de base: agregar en `database/schema.sql` (`CREATE TABLE IF NOT EXISTS`) y, si son columnas
  nuevas en tablas existentes, en el array de `install/migrate.php`.

## Configuración

`config/config.php` **no está en el repo** (tiene credenciales). Para trabajar en local copiar
`config/config.example.php` a `config/config.php` y completar. El `config.php` del hosting es distinto
(base de producción) y **nunca se sube ni se pisa**; si hace falta un cambio ahí, avisar al usuario para
que lo haga a mano.

## Deploy: push a `main` = sitio en vivo

Hay un GitHub Action (`.github/workflows/deploy.yml`) que, en cada push a `main`, sube por FTPS al hosting
**solo los archivos modificados/agregados** en ese push. No hace falta (ni hay que) subir nada por FTP a mano,
y no se necesita la contraseña del FTP.

- No sube: `.git*`, `.github/`, `CLAUDE.md`, `README.md`, `config/config.php`, `storage/`, `*.sql`, `*.xlsx`, `ejemplos/`.
- No borra archivos del servidor: si se elimina un archivo del repo, avisar al usuario para que lo borre por FTP.
- No toca la base de datos: si un cambio requiere SQL (tablas/columnas/datos nuevos), entregar el SQL listo
  para pegar en phpMyAdmin del hosting y avisar que hay que correrlo **antes o junto con** el push.
- Desde la pestaña Actions → "Deploy por FTP" → Run workflow se puede lanzar a mano (sube todos los archivos).

## Flujo de trabajo para cada pedido

1. `git pull` antes de empezar (puede haber cambios de otra persona).
2. Implementar el cambio. Si el pedido es ambiguo, preguntar antes.
3. Mostrar un resumen de qué se cambió y pedir OK antes de pushear (cada push va directo a producción).
4. Commit con mensaje descriptivo en español y `git push` a `main`.
5. Verificar que el deploy terminó bien: con `gh run watch` / `gh run list` si `gh` está instalado,
   o pedirle al usuario que mire la pestaña Actions del repo. Si falló, leer el log y corregir.
6. Si hay SQL para producción, recordarlo.
7. Indicar qué probar en https://ri-500.com/tu1btc-track/. Si hay que navegar el sitio con el navegador,
   el login lo hace el usuario.

## Reglas
- Nunca commitear credenciales, dumps de base, logs ni datos de usuarios.
- Nunca hacer force push ni reescribir el historial de `main`.
- Nunca borrar datos de la base de producción ni ejecutar SQL destructivo sin confirmación explícita.
