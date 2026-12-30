<?php
/** @var string $pageTitle */
/** @var string|null $activeNav */
$user      = current_user();
$activeNav = $activeNav ?? '';

// Menú lateral: mercados (primer nivel) y sus secciones (submenú) que el usuario puede ver.
$sideMenu = $user ? visible_markets($user) : [];
// Feedback: lo ven los usuarios (y el super admin cuando está viendo la app como uno de ellos).
$showFeedback = feedback_visible_for($user);
$fbUnread     = $showFeedback ? feedback_unread_count((int) $user['id']) : 0;
$fbBadge      = $fbUnread ? '<span class="nav-count" title="' . $fbUnread . ' sin leer">' . ($fbUnread > 9 ? '9+' : $fbUnread) . '</span>' : '';
// Super admin: usuarios que incumplen su plan y todavía no recibieron feedback.
$brN     = is_superadmin($user) ? count(breach_alerts_pending()) : 0;
$brBadge = $brN ? '<span class="nav-count red" title="' . $brN . ' incumpliendo su plan">' . ($brN > 9 ? '9+' : $brN) . '</span>' : '';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e(($pageTitle ?? '') !== '' ? $pageTitle . ' · ' . config('app.name') : config('app.name')) ?></title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/favicon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Rubik:wght@300..800&family=Poppins:wght@300;400;500&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset_v('css/app.css')) ?>">
    <?php foreach ($extraCss ?? [] as $css): ?>
        <link rel="stylesheet" href="<?= e($css) ?>">
    <?php endforeach; ?>
    <script nonce="<?= e(csp_nonce()) ?>">try{if(localStorage.getItem('theme')==='dark')document.documentElement.classList.add('dark')}catch(e){}</script>
    <?php view('pwa_head'); ?>
</head>
<body<?= !empty($bodyClass) ? ' class="' . e($bodyClass) . '"' : '' ?>>
<header class="navbar">
    <?php if ($user && ($impAdmin = impersonator())): ?>
        <div class="imp-bar" role="status">
            <span><i class="fa-solid fa-user-secret"></i> Estás viendo la app como <strong><?= e(trim($user['nombre'] . ' ' . $user['apellido'])) ?></strong> <small>(<?= e($user['email']) ?>)</small>. Lo que hagas queda en su cuenta.</span>
            <form method="post" action="<?= e(url('impersonar_salir.php')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="imp-bar-btn"><i class="fa-solid fa-arrow-right-from-bracket"></i> Volver a mi usuario</button>
            </form>
        </div>
    <?php endif; ?>
    <div class="nav-inner">
        <?php if ($user): ?>
            <button type="button" class="icon-btn side-toggle" id="side-toggle" aria-label="Abrir menú" aria-controls="side-menu" aria-expanded="false">
                <i class="fa-solid fa-bars"></i>
            </button>
        <?php endif; ?>
        <a class="brand" href="<?= e(url('index.php')) ?>">
            <img src="<?= e(asset('img/logo.png')) ?>" alt="TU1BTC" class="brand-logo">
            <span class="brand-tag">Track</span>
        </a>

        <?php if ($user): ?>
            <nav class="nav-links" id="nav-links">
                <a class="linknav <?= $activeNav === 'inicio' ? 'active' : '' ?>" href="<?= e(url('index.php')) ?>">Inicio</a>
                <?php if ($showFeedback): ?>
                    <a class="linknav <?= $activeNav === 'feedback' ? 'active' : '' ?>" href="<?= e(url('feedback.php')) ?>">Feedback<?= $fbBadge ?></a>
                <?php endif; ?>
                <?php if (is_superadmin($user)): ?>
                    <a class="linknav <?= $activeNav === 'usuarios' ? 'active' : '' ?>" href="<?= e(url('admin/usuarios.php')) ?>">Usuarios<?= $brBadge ?></a>
                    <a class="linknav <?= $activeNav === 'setups' ? 'active' : '' ?>" href="<?= e(url('admin/setups.php')) ?>">Setups</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

        <div class="nav-actions">
            <button type="button" class="icon-btn" id="dark-mode-toggle" aria-label="Cambiar modo oscuro">
                <i class="fa-solid fa-moon"></i>
            </button>

            <?php if ($user): ?>
                <div class="divisor-nav"></div>
                <div class="user-menu">
                    <button type="button" class="user-menu-trigger" id="user-menu-trigger" aria-haspopup="true" aria-expanded="false">
                        <span class="avatar"><?= e(initials($user)) ?><?php if ($fbUnread): ?><i class="avatar-dot" title="Tenés feedback sin leer"></i><?php endif; ?></span>
                        <span class="user-menu-name"><?= e($user['nombre']) ?></span>
                        <i class="fa-solid fa-chevron-down"></i>
                    </button>
                    <div class="user-dropdown" id="user-dropdown" role="menu">
                        <div class="user-dropdown-head">
                            <strong><?= e(trim($user['nombre'] . ' ' . $user['apellido'])) ?></strong>
                            <small><?= e($user['email']) ?></small>
                        </div>
                        <a href="<?= e(url('perfil.php')) ?>" class="user-dropdown-item" role="menuitem">
                            <i class="fas fa-user"></i><span>Mi perfil</span>
                        </a>
                        <?php if ($showFeedback): ?>
                            <a href="<?= e(url('feedback.php')) ?>" class="user-dropdown-item" role="menuitem">
                                <i class="fa-regular fa-comments"></i><span>Feedback</span><?= $fbBadge ?>
                            </a>
                        <?php endif; ?>
                        <?php if (is_superadmin($user)): ?>
                            <a href="<?= e(url('admin/usuarios.php')) ?>" class="user-dropdown-item" role="menuitem">
                                <i class="fas fa-users-gear"></i><span>Usuarios</span><?= $brBadge ?>
                            </a>
                            <a href="<?= e(url('admin/setups.php')) ?>" class="user-dropdown-item" role="menuitem">
                                <i class="fas fa-layer-group"></i><span>Setups</span>
                            </a>
                        <?php endif; ?>
                        <button type="button" class="user-dropdown-item app-install" role="menuitem" data-app-install hidden>
                            <i class="fa-solid fa-mobile-screen"></i><span>Instalar app</span>
                        </button>
                        <div class="user-dropdown-divider"></div>
                        <form method="post" action="<?= e(url('logout.php')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="user-dropdown-item user-dropdown-action" role="menuitem">
                                <i class="fas fa-right-from-bracket"></i><span>Cerrar sesión</span>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if ($user): ?>
    <div class="side-backdrop" id="side-backdrop" hidden></div>
    <aside class="side-menu" id="side-menu" aria-label="Menú principal" aria-hidden="true">
        <div class="side-head">
            <img src="<?= e(asset('img/logo.png')) ?>" alt="TU1BTC" class="brand-logo">
            <button type="button" class="icon-btn" id="side-close" aria-label="Cerrar menú"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <nav class="side-nav">
            <a class="side-link side-mobile-only <?= $activeNav === 'inicio' ? 'active' : '' ?>" href="<?= e(url('index.php')) ?>">
                <span class="side-ico"><i class="fa-solid fa-house"></i></span><span>Inicio</span>
            </a>
            <?php if ($showFeedback): ?>
                <a class="side-link <?= $activeNav === 'feedback' ? 'active' : '' ?>" href="<?= e(url('feedback.php')) ?>">
                    <span class="side-ico"><i class="fa-regular fa-comments"></i></span><span>Feedback</span><?= $fbBadge ?>
                </a>
            <?php endif; ?>

            <span class="side-title">Mercados</span>
            <?php if (!$sideMenu): ?>
                <span class="side-link disabled"><span class="side-ico"><i class="fa-solid fa-lock"></i></span><span>Sin mercados habilitados</span></span>
            <?php endif; ?>
            <?php foreach ($sideMenu as $mKey => $item):
                $open = $activeNav === $mKey || array_key_exists($activeNav, $item['sections']);
            ?>
                <?php if ($item['sections']): ?>
                    <div class="side-group <?= $open ? 'open' : '' ?>">
                        <button type="button" class="side-link side-parent <?= $open ? 'active' : '' ?>" aria-expanded="<?= $open ? 'true' : 'false' ?>">
                            <span class="side-ico"><i class="<?= e($item['icon']) ?>"></i></span>
                            <span><?= e($item['label']) ?></span>
                            <i class="fa-solid fa-chevron-down side-caret"></i>
                        </button>
                        <div class="side-sub">
                            <?php foreach ($item['sections'] as $sKey => $child): ?>
                                <?php if ($child['href']): ?>
                                    <a class="side-sublink <?= $activeNav === $sKey ? 'active' : '' ?>" href="<?= e(url($child['href'])) ?>">
                                        <i class="<?= e($child['icon']) ?>"></i><span><?= e($child['label']) ?></span>
                                    </a>
                                <?php else: ?>
                                    <span class="side-sublink disabled" aria-disabled="true">
                                        <i class="<?= e($child['icon']) ?>"></i><span><?= e($child['label']) ?></span><em class="side-soon">Pronto</em>
                                    </span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php elseif ($item['href']): ?>
                    <a class="side-link <?= $activeNav === $mKey ? 'active' : '' ?>" href="<?= e(url($item['href'])) ?>">
                        <span class="side-ico"><i class="<?= e($item['icon']) ?>"></i></span><span><?= e($item['label']) ?></span>
                    </a>
                <?php else: ?>
                    <span class="side-link disabled" aria-disabled="true">
                        <span class="side-ico"><i class="<?= e($item['icon']) ?>"></i></span>
                        <span><?= e($item['label']) ?></span><em class="side-soon">Pronto</em>
                    </span>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if (is_superadmin($user)): ?>
                <span class="side-title side-mobile-only">Administración</span>
                <a class="side-link side-mobile-only <?= $activeNav === 'usuarios' ? 'active' : '' ?>" href="<?= e(url('admin/usuarios.php')) ?>">
                    <span class="side-ico"><i class="fa-solid fa-users-gear"></i></span><span>Usuarios</span><?= $brBadge ?>
                </a>
                <a class="side-link side-mobile-only <?= $activeNav === 'setups' ? 'active' : '' ?>" href="<?= e(url('admin/setups.php')) ?>">
                    <span class="side-ico"><i class="fa-solid fa-layer-group"></i></span><span>Setups</span>
                </a>
            <?php endif; ?>
            <button type="button" class="side-link app-install" data-app-install hidden>
                <span class="side-ico"><i class="fa-solid fa-mobile-screen"></i></span><span>Instalar app</span>
            </button>
        </nav>
    </aside>
<?php endif; ?>

<main class="page">
    <div class="container">
        <?php foreach (take_flashes() as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                <span><?= e($flash['message']) ?></span>
                <button type="button" class="alert-close" aria-label="Cerrar">&times;</button>
            </div>
        <?php endforeach; ?>
