<?php /* Favicon, manifest, dan meta PWA — disertakan di semua halaman. */ ?>
<meta name="app-base" content="<?= base_url() ?>">
<meta name="theme-color" content="#0f2a5c">
<meta name="application-name" content="<?= esc(app_name()) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= esc(mb_substr(app_name(), 0, 12)) ?>">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="icon" type="image/svg+xml" href="<?= asset('icons/logo.svg') ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?= asset('icons/favicon-32.png') ?>">
<link rel="icon" type="image/png" sizes="16x16" href="<?= asset('icons/favicon-16.png') ?>">
<link rel="shortcut icon" href="<?= base_url('favicon.ico') ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?= asset('icons/apple-touch-icon.png') ?>">
<link rel="manifest" href="<?= base_url('manifest.webmanifest') ?>">
