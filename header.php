<?php /* Uso: $titulo = '...'; require 'header.php'; */ ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo ?? 'IPAM') ?> · Registro de IPs</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<?php if (!empty($_SESSION['uid'])): ?>
<header class="top">
  <a class="brand" href="index.php">Registro de IPs</a>
  <nav>
    <a href="index.php">Direcciones</a>
    <?php if (($_SESSION['rol'] ?? '') === 'admin'): ?>
      <a href="vlans.php">VLANs</a>
      <a href="usuarios.php">Accesos</a>
    <?php endif; ?>
  </nav>
  <div class="who">
    <?= e($_SESSION['nombre']) ?>
    <a href="logout.php">Salir</a>
  </div>
</header>
<?php endif; ?>
<main>
<?php show_flash(); ?>
