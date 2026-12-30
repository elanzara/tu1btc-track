<?php /** App instalable: configuración, ícono y color de la barra del celular. Va en el <head> de todas las páginas. */ ?>
    <link rel="manifest" href="<?= e(url('manifest.json')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset_v('img/app/icono-apple.png')) ?>">
    <meta name="apple-mobile-web-app-title" content="TU1BTC">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="theme-color" content="#ffffff" id="theme-color">
    <script nonce="<?= e(csp_nonce()) ?>">if(document.documentElement.classList.contains('dark'))document.getElementById('theme-color').content='#1e1e1e'</script>
