# TU1BTC Track

Registro de trades e inversiones (bursátil y crypto). PHP 8.2 + MySQL/MariaDB (XAMPP).

## Instalación local

1. Revisar `config/config.php` (credenciales de base y `base_url`).
2. Crear base, tablas y super admin:

   ```
   C:\xampp\php\php.exe install\install.php --email=admin@dominio.com --nombre=Admin --password=Clave1234
   ```

   Sin `--password` se genera una contraseña aleatoria y se muestra en pantalla.
3. Entrar a http://localhost/tu1btc-track/

## Estructura

| Carpeta / archivo | Contenido |
|---|---|
| `app/` | Lógica: bootstrap, conexión (`db.php`), auth, usuarios, CSRF, helpers y vistas comunes |
| `config/` | Configuración |
| `database/schema.sql` | Esquema de tablas |
| `install/` | Instalador por consola |
| `admin/` | ABM de usuarios (solo super admin) |
| `assets/` | CSS, JS e imágenes |
| `login.php`, `logout.php`, `index.php`, `perfil.php` | Páginas públicas / de usuario |

`app/`, `config/`, `database/`, `install/`, `storage/` y `vendor/` están bloqueadas para acceso web con `.htaccess`.

## Seguridad incluida

- Contraseñas con `password_hash` (bcrypt) y rehash automático.
- Token CSRF en todos los formularios; logout por POST.
- Cookie de sesión `HttpOnly` + `SameSite=Lax` (y `Secure` bajo HTTPS), regeneración de id al ingresar.
- Bloqueo por intentos fallidos (5 por email / 30 por IP en 15 minutos).
- La sesión dura una semana desde el ingreso (`security.session_days`) y se guarda en `storage/sesiones/`. Al cambiar la contraseña o desactivar un usuario se cierran sus sesiones abiertas.
- No se puede eliminar/desactivar al propio usuario ni al último super admin activo.

## Verificación en dos pasos por email

- Cada usuario la activa en **Mi perfil**: se le envía un código y queda activa al confirmarlo (así se valida que el email le llega). Para desactivarla tiene que confirmar su contraseña.
- Con la verificación activa, después de la contraseña se pide un código de 6 dígitos (`login_codigo.php`).
- El super admin la puede desactivar desde la edición del usuario (por si perdió acceso a su email).
- Cada código vence en 10 minutos, admite 5 intentos y se guarda cifrado. Se puede reenviar cada 60 segundos, con un máximo de 5 códigos cada 15 minutos (configurable en `two_factor`).

### Envío de emails

En `config/config.php`, sección `mail`:

- `driver => 'log'` (por defecto): no envía nada, escribe los mails en `storage/mail.log`. Sirve para probar en local.
- `driver => 'smtp'`: completar `host`, `port`, `encryption`, `username`, `password` y `from_email`.

Los emails se envían con PHPMailer (`composer install` instala la carpeta `vendor/`).

## Actualizar la base

Después de bajar cambios que agreguen tablas:

```
C:\xampp\php\php.exe install\migrate.php
```
