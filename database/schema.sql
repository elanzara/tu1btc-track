-- TU1BTC Track — esquema inicial
-- Se puede importar desde phpMyAdmin sobre una base creada con utf8mb4_unicode_ci,
-- o ejecutar el instalador: php install/install.php

CREATE TABLE IF NOT EXISTS users (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre             VARCHAR(80)  NOT NULL,
    apellido           VARCHAR(80)  NOT NULL DEFAULT '',
    email              VARCHAR(190) NOT NULL,
    password_hash      VARCHAR(255) NOT NULL,
    rol                ENUM('superadmin','usuario') NOT NULL DEFAULT 'usuario',
    activo             TINYINT(1)   NOT NULL DEFAULT 1,
    two_factor_enabled TINYINT(1)   NOT NULL DEFAULT 0,   -- etapa siguiente: código por email
    auth_version       INT UNSIGNED NOT NULL DEFAULT 1,   -- se incrementa al cambiar la clave para invalidar sesiones
    ultimo_login_at    DATETIME     NULL,
    ultimo_login_ip    VARCHAR(45)  NULL,
    created_by         INT UNSIGNED NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_rol_activo (rol, activo),
    KEY idx_users_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_codes (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    purpose    ENUM('login','enable_2fa') NOT NULL,
    code_hash  VARCHAR(255) NOT NULL,
    attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME     NOT NULL,
    used_at    DATETIME     NULL,             -- usado o invalidado
    ip         VARCHAR(45)  NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ec_user_purpose (user_id, purpose, created_at),
    CONSTRAINT fk_ec_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Qué mercados y secciones ve cada usuario ('crypto', 'crypto.futuros', ...). Catálogo en app/markets.php.
CREATE TABLE IF NOT EXISTS user_permissions (
    user_id INT UNSIGNED NOT NULL,
    perm    VARCHAR(64)  NOT NULL,
    PRIMARY KEY (user_id, perm),
    CONSTRAINT fk_up_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trading futuros: bitácoras del usuario (cada una con su plan, capital y operaciones; ej. "Reto 20 → 500", "Cuenta real")
CREATE TABLE IF NOT EXISTS futures_accounts (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    name       VARCHAR(60)  NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_fa_user (user_id),
    CONSTRAINT fk_fa_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trading futuros: plan de riesgo con versiones (cada cambio agrega una fila; vale desde valid_from)
CREATE TABLE IF NOT EXISTS futures_plans (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    account_id   INT UNSIGNED NULL,               -- bitácora (futures_accounts)
    capital      DECIMAL(18,2) NOT NULL,          -- capital inicial (se toma el de la primera versión)
    risk_pct     DECIMAL(6,2)  NOT NULL,          -- riesgo máx. por operación (% del capital)
    max_ops      SMALLINT UNSIGNED NOT NULL,      -- máx. operaciones por día
    max_loss_pct DECIMAL(6,2)  NOT NULL,          -- pérdida máx. diaria (% del capital al inicio del día)
    rules        JSON          NOT NULL,          -- [{id, text, auto}]
    note         VARCHAR(160)  NOT NULL DEFAULT '',
    valid_from   DATETIME      NOT NULL,
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_fp_user (user_id, valid_from),
    KEY idx_fp_account (account_id, valid_from),
    CONSTRAINT fk_fp_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS futures_trades (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    account_id   INT UNSIGNED NULL,               -- bitácora (futures_accounts)
    traded_at    DATETIME      NOT NULL,
    asset        VARCHAR(20)   NOT NULL,
    side         ENUM('LONG','SHORT') NOT NULL,
    cap_ref      DECIMAL(18,2) NOT NULL,          -- capital de referencia al operar
    margin       DECIMAL(18,2) NOT NULL,
    leverage     DECIMAL(6,2)  NOT NULL,
    entry_price  DECIMAL(20,8) NULL,              -- opcional
    stop_loss    DECIMAL(20,8) NULL,              -- opcional
    result      ENUM('WIN','LOSS','BE') NOT NULL,
    pnl          DECIMAL(18,2) NOT NULL,          -- con signo
    risk_usd     DECIMAL(18,2) NOT NULL,
    followed_plan TINYINT(1)   NOT NULL,
    broken_rules JSON          NULL,              -- ids de reglas incumplidas
    setup        VARCHAR(20)   NULL,              -- setup de las operaciones viejas: MECHA, ABC, MECHA_ABC, OTROS
    setups       JSON          NULL,              -- ids de futures_setups que combinó el usuario
    notes        VARCHAR(500)  NOT NULL DEFAULT '',
    charts       JSON          NULL,              -- capturas del gráfico (nombres de archivo en storage/trades)
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_ft_user_time (user_id, traded_at),
    KEY idx_ft_account_time (account_id, traded_at),
    CONSTRAINT fk_ft_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Setups de trading: los define el super admin y el usuario elige uno o combina varios en cada operación
CREATE TABLE IF NOT EXISTS futures_setups (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(40)  NOT NULL,
    active     TINYINT(1)   NOT NULL DEFAULT 1,   -- 0 = no se ofrece en operaciones nuevas
    sort_order INT          NOT NULL DEFAULT 0,   -- orden manual que define el super admin (menor primero)
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fs_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lecturas de capturas con IA: límite diario por usuario y seguimiento de costo (tokens)
CREATE TABLE IF NOT EXISTS futures_image_reads (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    ok            TINYINT(1)   NOT NULL,
    exchange      VARCHAR(40)  NOT NULL DEFAULT '',
    input_tokens  INT UNSIGNED NOT NULL DEFAULT 0,
    output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    error         VARCHAR(255) NOT NULL DEFAULT '',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_fir_user_time (user_id, created_at),
    CONSTRAINT fk_fir_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feedback: mensajes del super admin a un usuario (se avisan por email; read_at = cuando el usuario lo vio)
CREATE TABLE IF NOT EXISTS user_feedback (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,              -- destinatario
    author_id  INT UNSIGNED NULL,                  -- super admin que lo escribió
    message    TEXT         NOT NULL,
    emailed    TINYINT(1)   NOT NULL DEFAULT 0,
    read_at    DATETIME     NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_uf_user (user_id, created_at),
    CONSTRAINT fk_uf_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_uf_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email      VARCHAR(190) NOT NULL,
    ip         VARCHAR(45)  NOT NULL,
    success    TINYINT(1)   NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_la_email_time (email, success, created_at),
    KEY idx_la_ip_time (ip, success, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
