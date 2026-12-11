<?php
require 'config.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Bloqueo simple por intentos fallidos
    $_SESSION['intentos'] = $_SESSION['intentos'] ?? 0;
    $_SESSION['bloqueo'] = $_SESSION['bloqueo'] ?? 0;
    if (time() < $_SESSION['bloqueo']) {
        $error = 'Demasiados intentos. Espere un minuto.';
    } else {
        $st = db()->prepare("SELECT * FROM usuarios_sistema WHERE usuario = ?");
        $st->execute([trim($_POST['usuario'] ?? '')]);
        $u = $st->fetch();
        if ($u && password_verify($_POST['clave'] ?? '', $u['clave_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = $u['id'];
            $_SESSION['nombre'] = $u['nombre'];
            $_SESSION['usuario'] = $u['usuario'];
            $_SESSION['rol'] = $u['rol'];
            $_SESSION['intentos'] = 0;
            header('Location: index.php'); exit;
        }
        $_SESSION['intentos']++;
        if ($_SESSION['intentos'] >= 5) { $_SESSION['bloqueo'] = time() + 60; $_SESSION['intentos'] = 0; }
        $error = 'Usuario o clave incorrectos.';
    }
}
$titulo = 'Ingresar';
require 'header.php';
?>
<div class="card narrow login">
  <h1>Registro de direcciones IP</h1>
  <p class="muted">Ingrese con su usuario y clave.</p>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <label>Usuario<input name="usuario" required autofocus></label>
    <label>Clave<input type="password" name="clave" required></label>
    <button class="btn">Ingresar</button>
  </form>
</div>
<?php require 'footer.php'; ?>
