<?php
/**
 * Plantilla de configuración. Copiar a config/config.php (que NO se versiona) y completar.
 * En producción: cambiar credenciales de base, base_url y env => 'production'.
 */
return [
    'app' => [
        'name'     => 'TU1BTC Track',
        'base_url' => '/tu1btc-track',          // carpeta dentro de htdocs ('' si está en la raíz del dominio)
        'env'      => 'local',                  // local | production
        'timezone' => 'America/Argentina/Buenos_Aires',
    ],

    'db' => [
        'driver'  => 'mysql',                   // mysql | pgsql (PostgreSQL: puerto 5432; charset no se usa)
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'tu1btc_track',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    // Login con la cuenta de TU1BTC (base PostgreSQL aparte, solo lectura). Primero se comprueba ahí;
    // si el email no existe en TU1BTC, vale la contraseña de la plataforma.
    'tu1btc' => [
        'enabled'         => false,
        'host'            => '127.0.0.1',
        'port'            => 5432,
        'name'            => '',
        'user'            => '',                // usuario con permiso solo de lectura (SELECT)
        'pass'            => '',
        'sslmode'         => '',                // 'require' si la base está en otro servidor
        'table'           => 'users',
        'email_column'    => 'email',
        'password_column' => 'password',
        'active_column'   => 'active',          // booleano; '' si no hay que controlarlo
        'deleted_column'  => 'deleteAt',        // fecha de baja (vacía = vigente); '' si no existe

        // Sincronización de mercados: en cada login se habilitan los mercados de la plataforma según las
        // membresías y formaciones VIGENTES del usuario en TU1BTC (ver app/markets.php y app/tu1btc.php).
        // Es solo lectura sobre otras bases de TU1BTC; requiere que el usuario de lectura tenga SELECT sobre
        // membershipdb (membership_manual, member), coursesdb (inscription, valid_subscription) y la columna
        // id de la tabla de usuarios. Si queda en false, no se toca ningún permiso.
        'sync_markets'  => false,
        'id_column'     => 'id',                // columna uuid del usuario (para vincular las formaciones)
        'membership_db' => '',                  // ej. 'membershipdb' (membresías)
        'courses_db'    => '',                  // ej. 'coursesdb' (formaciones)
        // subscriptionId de TU1BTC → permisos de la plataforma. Un mercado sin entrada acá no habilita nada.
        'market_map'    => [
            // '3673a86b-9506-4adc-a088-8ce8841d4772' => ['crypto', 'crypto.futuros', 'crypto.spot'], // CRIPTOMONEDAS
            // 'c87328e8-64d5-4ee4-a11d-6edaf002cc42' => ['americano'],                                // MERCADO AMERICANO
            // '2cd18e6b-047d-4173-88a9-8217e2d20d70' => ['argentino'],                                // MERCADO ARGENTINO
        ],
    ],

    // reCAPTCHA v2 ("No soy un robot") en el login. Creá una clave en https://www.google.com/recaptcha/admin
    // para el dominio del sitio. Si queda enabled => false (o sin claves), el login funciona sin captcha.
    'recaptcha' => [
        'enabled'  => false,
        'site_key' => '',   // clave del sitio (pública)
        'secret'   => '',   // clave secreta (privada; nunca al repo)
    ],

    'security' => [
        'session_name'          => 'tu1btc_track_sess',
        'session_days'          => 7,      // días que dura la sesión desde que se ingresa
        'login_max_attempts'    => 5,      // intentos fallidos por email...
        'login_max_attempts_ip' => 30,     // ...y por IP
        'login_lockout_minutes' => 15,     // ventana de bloqueo
        'password_min_length'   => 8,
    ],

    'mail' => [
        // log  = no envía: guarda los mails en storage/mail.log (para desarrollo local)
        // smtp = envía por SMTP con los datos de abajo
        'driver'     => 'log',
        'host'       => '',
        'port'       => 465,
        'encryption' => 'ssl',             // tls (puerto 587) | ssl (puerto 465) | '' sin cifrado
        'username'   => '',
        'password'   => '',
        'from_email' => '',                // debe coincidir con la cuenta SMTP para no caer en spam
        'from_name'  => 'TU1BTC Track',
    ],

    // Lectura de capturas de operaciones con IA (Claude, de Anthropic).
    // La API key se crea en https://console.anthropic.com → API Keys. Si queda vacía,
    // se usa la variable de entorno ANTHROPIC_API_KEY; sin ninguna de las dos, el botón no aparece.
    'ai' => [
        'api_key'          => '',
        'model'            => 'claude-opus-5-5',
        'effort'           => 'low',   // low alcanza para leer una tarjeta; sube costo y demora si se aumenta
        'daily_limit'      => 30,      // lecturas por usuario por día (control de costo)
        'max_image_mb'     => 5,
        'timeout_seconds'  => 60,
    ],

    'two_factor' => [
        'code_ttl_minutes'        => 10,   // vigencia de cada código
        'max_attempts'            => 5,    // intentos por código
        'resend_cooldown_seconds' => 60,   // espera entre reenvíos
        'max_codes_per_window'    => 5,    // códigos enviados como máximo...
        'window_minutes'          => 15,   // ...en esta ventana
        'pending_login_minutes'   => 15,   // tiempo para completar el login con código
    ],
];
