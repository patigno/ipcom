<?php
require 'config.php';
require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'crear') {
            $u = trim($_POST['usuario'] ?? ''); $n = trim($_POST['nombre'] ?? '');
            $c = $_POST['clave'] ?? ''; $rol = ($_POST['rol'] ?? '') === 'admin' ? 'admin' : 'editor';
            if ($u === '' || $n === '' || strlen($c) < 8) throw new RuntimeException('Complete los campos. La clave debe tener al menos 8 caracteres.');
            $pdo->prepare("INSERT INTO usuarios_sistema (nombre, usuario, clave_hash, rol) VALUES (?,?,?,?)")
                ->execute([$n, $u, password_hash($c, PASSWORD_DEFAULT), $rol]);
            flash("Acceso creado para $u.");
        } elseif ($accion === 'clave') {
            $c = $_POST['clave'] ?? '';
            if (strlen($c) < 8) throw new RuntimeException('La clave debe tener al menos 8 caracteres.');
            $pdo->prepare("UPDATE usuarios_sistema SET clave_hash=? WHERE id=?")
                ->execute([password_hash($c, PASSWORD_DEFAULT), (int)$_POST['id']]);
            flash('Clave actualizada.');
        } elseif ($accion === 'eliminar') {
            $id = (int)$_POST['id'];
            if ($id === (int)$_SESSION['uid']) throw new RuntimeException('No puede eliminar su propio acceso.');
            $pdo->prepare("DELETE FROM usuarios_sistema WHERE id=?")->execute([$id]);
            flash('Acceso eliminado.');
        }
    } catch (PDOException $ex) {
        flash($ex->getCode() === '23000' ? 'Ese nombre de usuario ya existe.' : 'Error de base de datos.', 'err');
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'err');
    }
    header('Location: usuarios.php'); exit;
}

$lista = $pdo->query("SELECT id, nombre, usuario, rol, creado FROM usuarios_sistema ORDER BY nombre")->fetchAll();
$titulo = 'Accesos';
require 'header.php';
?>
<h1>Accesos al sistema</h1>
<div class="grid2">
  <div class="tablewrap">
  <table>
    <thead><tr><th>Nombre</th><th>Usuario</th><th>Rol</th><th>Nueva clave</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($lista as $u): ?>
      <tr>
        <td><?= e($u['nombre']) ?></td>
        <td class="ip"><?= e($u['usuario']) ?></td>
        <td><?= $u['rol'] === 'admin' ? 'Administrador' : 'Editor' ?></td>
        <td>
          <form method="post" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="accion" value="clave"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <input type="password" name="clave" minlength="8" placeholder="Mín. 8 caracteres" required>
            <button class="btn small secondary">Cambiar</button>
          </form>
        </td>
        <td>
          <?php if ((int)$u['id'] !== (int)$_SESSION['uid']): ?>
          <form method="post" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn small danger" onclick="return confirm('¿Eliminar este acceso?')">Eliminar</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <div class="card">
    <h2>Nuevo acceso</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="accion" value="crear">
      <label>Nombre completo<input name="nombre" required></label>
      <label>Usuario<input name="usuario" required></label>
      <label>Clave<input type="password" name="clave" minlength="8" required></label>
      <label>Rol
        <select name="rol">
          <option value="editor">Editor (edita IPs)</option>
          <option value="admin">Administrador (también VLANs y accesos)</option>
        </select>
      </label>
      <button class="btn">Crear acceso</button>
    </form>
  </div>
</div>
<?php require 'footer.php'; ?>
