<?php
// Ejecutar UNA vez desde el navegador y luego ELIMINAR este archivo.
require 'config.php';
$pdo = db();

$pdo->exec("CREATE TABLE IF NOT EXISTS usuarios_sistema (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  usuario VARCHAR(50) NOT NULL UNIQUE,
  clave_hash VARCHAR(255) NOT NULL,
  rol ENUM('admin','editor') NOT NULL DEFAULT 'editor',
  creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS vlans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vlan_numero SMALLINT UNSIGNED NOT NULL UNIQUE,
  nombre VARCHAR(100) NOT NULL,
  red VARCHAR(18) NULL COMMENT 'CIDR, ej. 192.168.10.0/24',
  descripcion VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS direcciones_ip (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vlan_id INT NOT NULL,
  ip VARCHAR(15) NOT NULL,
  ip_num INT UNSIGNED NOT NULL,
  usuario VARCHAR(100) NOT NULL DEFAULT '',
  dispositivo VARCHAR(100) NOT NULL DEFAULT '',
  oficina VARCHAR(100) NOT NULL DEFAULT '',
  edificio VARCHAR(100) NOT NULL DEFAULT '',
  notas VARCHAR(255) NOT NULL DEFAULT '',
  actualizado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  actualizado_por VARCHAR(50) NULL,
  UNIQUE KEY uq_vlan_ip (vlan_id, ip),
  KEY idx_orden (vlan_id, ip_num),
  CONSTRAINT fk_ip_vlan FOREIGN KEY (vlan_id) REFERENCES vlans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$hayUsuarios = (int)$pdo->query("SELECT COUNT(*) FROM usuarios_sistema")->fetchColumn() > 0;
$msg = '';
if (!$hayUsuarios && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['usuario'] ?? '');
    $n = trim($_POST['nombre'] ?? '');
    $c = $_POST['clave'] ?? '';
    if ($u === '' || $n === '' || strlen($c) < 8) {
        $msg = 'Complete todos los campos. La clave debe tener al menos 8 caracteres.';
    } else {
        $pdo->prepare("INSERT INTO usuarios_sistema (nombre, usuario, clave_hash, rol) VALUES (?,?,?, 'admin')")
            ->execute([$n, $u, password_hash($c, PASSWORD_DEFAULT)]);
        $hayUsuarios = true;
        $msg = 'Administrador creado. ELIMINE install.php del servidor y entre por login.php.';
    }
}
$titulo = 'Instalación';
require 'header.php';
?>
<div class="card narrow">
  <h1>Instalación</h1>
  <p>Las tablas están listas.</p>
  <?php if ($msg): ?><div class="flash <?= $hayUsuarios ? 'ok' : 'err' ?>"><?= e($msg) ?></div><?php endif; ?>
  <?php if (!$hayUsuarios): ?>
  <form method="post">
    <label>Nombre completo<input name="nombre" required></label>
    <label>Usuario<input name="usuario" required></label>
    <label>Clave (mínimo 8 caracteres)<input type="password" name="clave" minlength="8" required></label>
    <button class="btn">Crear administrador</button>
  </form>
  <?php elseif (!$msg): ?>
    <p>Ya existe un administrador. Elimine este archivo.</p>
  <?php endif; ?>
</div>
<?php require 'footer.php'; ?>
