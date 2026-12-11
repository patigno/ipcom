<?php
require 'config.php';
require_login();
$pdo = db();

$vlans = $pdo->query("SELECT * FROM vlans ORDER BY vlan_numero")->fetchAll();
$vid = (int)($_GET['vlan'] ?? 0);
$ids = array_column($vlans, 'id');
if (!in_array($vid, $ids, true)) $vid = $vlans ? (int)$vlans[0]['id'] : 0;

$q = trim($_GET['q'] ?? '');
$estado = $_GET['estado'] ?? '';
$volver = 'index.php?' . http_build_query(['vlan' => $vid, 'q' => $q, 'estado' => $estado]);

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    $vlanPost = (int)($_POST['vlan_id'] ?? 0);
    $campos = [
        'usuario'     => mb_substr(trim($_POST['usuario'] ?? ''), 0, 100),
        'dispositivo' => mb_substr(trim($_POST['dispositivo'] ?? ''), 0, 100),
        'oficina'     => mb_substr(trim($_POST['oficina'] ?? ''), 0, 100),
        'edificio'    => mb_substr(trim($_POST['edificio'] ?? ''), 0, 100),
        'notas'       => mb_substr(trim($_POST['notas'] ?? ''), 0, 255),
    ];
    $quien = $_SESSION['usuario'];

    try {
        if ($accion === 'guardar') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare("UPDATE direcciones_ip SET usuario=?, dispositivo=?, oficina=?, edificio=?, notas=?, actualizado_por=? WHERE id=?")
                    ->execute([...array_values($campos), $quien, $id]);
                flash('Dirección actualizada.');
            } else {
                $ip = trim($_POST['ip'] ?? '');
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) throw new RuntimeException('La dirección IP no es válida.');
                $pdo->prepare("INSERT INTO direcciones_ip (vlan_id, ip, ip_num, usuario, dispositivo, oficina, edificio, notas, actualizado_por) VALUES (?,?,?,?,?,?,?,?,?)")
                    ->execute([$vlanPost, $ip, ip2long($ip), ...array_values($campos), $quien]);
                flash("IP $ip agregada.");
            }
        } elseif ($accion === 'liberar') {
            $pdo->prepare("UPDATE direcciones_ip SET usuario='', dispositivo='', oficina='', edificio='', notas='', actualizado_por=? WHERE id=?")
                ->execute([$quien, (int)$_POST['id']]);
            flash('Dirección liberada.');
        } elseif ($accion === 'eliminar') {
            if (($_SESSION['rol'] ?? '') !== 'admin') throw new RuntimeException('Solo un administrador puede eliminar IPs.');
            $pdo->prepare("DELETE FROM direcciones_ip WHERE id=?")->execute([(int)$_POST['id']]);
            flash('Dirección eliminada del registro.');
        }
    } catch (PDOException $ex) {
        flash($ex->getCode() === '23000' ? 'Esa IP ya existe en esta VLAN.' : 'Error de base de datos.', 'err');
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'err');
    }
    header('Location: ' . $volver); exit;
}

// ---------- Consulta ----------
$filas = [];
$res = ['total' => 0, 'ocupadas' => 0];
$vlanActual = null;
foreach ($vlans as $v) if ((int)$v['id'] === $vid) $vlanActual = $v;

if ($vid) {
    $st = $pdo->prepare("SELECT COUNT(*) total, SUM(usuario <> '') ocupadas FROM direcciones_ip WHERE vlan_id=?");
    $st->execute([$vid]);
    $res = $st->fetch();

    $sql = "SELECT * FROM direcciones_ip WHERE vlan_id = :v";
    $par = [':v' => $vid];
    if ($q !== '') {
        $sql .= " AND (ip LIKE :q1 OR usuario LIKE :q2 OR dispositivo LIKE :q3 OR oficina LIKE :q4 OR edificio LIKE :q5 OR notas LIKE :q6)";
        $like = '%' . $q . '%';
        foreach (['q1','q2','q3','q4','q5','q6'] as $k) $par[':' . $k] = $like;
    }
    if ($estado === 'ocupadas') $sql .= " AND usuario <> ''";
    if ($estado === 'libres')   $sql .= " AND usuario = ''";
    $sql .= " ORDER BY ip_num";
    $st = $pdo->prepare($sql);
    $st->execute($par);
    $filas = $st->fetchAll();
}

$titulo = 'Direcciones';
require 'header.php';
?>
<?php if (!$vlans): ?>
  <div class="card">
    <h1>Aún no hay VLANs</h1>
    <?php if ($_SESSION['rol'] === 'admin'): ?>
      <p>Cree la primera VLAN para empezar a registrar direcciones.</p>
      <a class="btn" href="vlans.php">Crear VLAN</a>
    <?php else: ?>
      <p>Pida a un administrador que cree las VLANs.</p>
    <?php endif; ?>
  </div>
<?php else: ?>

<div class="toolbar">
  <form method="get" class="filters">
    <label class="inline">VLAN
      <select name="vlan" onchange="this.form.submit()">
        <?php foreach ($vlans as $v): ?>
          <option value="<?= (int)$v['id'] ?>" <?= (int)$v['id'] === $vid ? 'selected' : '' ?>>
            VLAN <?= (int)$v['vlan_numero'] ?> – <?= e($v['nombre']) ?><?= $v['red'] ? ' (' . e($v['red']) . ')' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar IP, usuario, oficina, edificio…">
    <select name="estado" onchange="this.form.submit()">
      <option value="">Todas</option>
      <option value="ocupadas" <?= $estado === 'ocupadas' ? 'selected' : '' ?>>Ocupadas</option>
      <option value="libres" <?= $estado === 'libres' ? 'selected' : '' ?>>Libres</option>
    </select>
    <button class="btn secondary">Buscar</button>
  </form>
  <button class="btn" type="button" onclick="abrirModal()">Agregar IP</button>
</div>

<p class="resumen">
  <strong><?= e($vlanActual['nombre'] ?? '') ?></strong> —
  <?= (int)$res['ocupadas'] ?> ocupadas de <?= (int)$res['total'] ?> registradas
  <?php if (!empty($vlanActual['descripcion'])): ?> · <span class="muted"><?= e($vlanActual['descripcion']) ?></span><?php endif; ?>
</p>

<div class="tablewrap">
<table>
  <thead>
    <tr><th>IP</th><th>Usuario</th><th>Dispositivo</th><th>Oficina</th><th>Edificio</th><th>Notas</th><th>Última edición</th><th></th></tr>
  </thead>
  <tbody>
  <?php if (!$filas): ?>
    <tr><td colspan="8" class="vacio">No hay direcciones para mostrar. Agregue una o genere el rango desde la sección VLANs.</td></tr>
  <?php endif; ?>
  <?php foreach ($filas as $f): $libre = $f['usuario'] === ''; ?>
    <tr class="<?= $libre ? 'libre' : '' ?>">
      <td class="ip"><?= e($f['ip']) ?></td>
      <td><?= $libre ? '<span class="tag">Libre</span>' : e($f['usuario']) ?></td>
      <td><?= e($f['dispositivo']) ?></td>
      <td><?= e($f['oficina']) ?></td>
      <td><?= e($f['edificio']) ?></td>
      <td><?= e($f['notas']) ?></td>
      <td class="muted small"><?= e(substr((string)$f['actualizado'], 0, 16)) ?><?= $f['actualizado_por'] ? '<br>' . e($f['actualizado_por']) : '' ?></td>
      <td class="acciones">
        <button class="btn small" type="button" onclick='abrirModal(<?= json_encode($f, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Editar</button>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<!-- Ventana de edición -->
<dialog id="modal">
  <form method="post" id="formIp">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" id="f_id" value="0">
    <input type="hidden" name="vlan_id" value="<?= $vid ?>">
    <h2 id="modalTitulo">Editar dirección</h2>
    <label>Dirección IP<input name="ip" id="f_ip" required pattern="^(\d{1,3}\.){3}\d{1,3}$" placeholder="192.168.10.25"></label>
    <label>Usuario<input name="usuario" id="f_usuario" maxlength="100"></label>
    <label>Dispositivo<input name="dispositivo" id="f_dispositivo" maxlength="100" placeholder="PC, impresora, cámara…"></label>
    <div class="dos">
      <label>Oficina<input name="oficina" id="f_oficina" maxlength="100"></label>
      <label>Edificio<input name="edificio" id="f_edificio" maxlength="100"></label>
    </div>
    <label>Notas<input name="notas" id="f_notas" maxlength="255"></label>
    <div class="modal-actions">
      <button class="btn">Guardar cambios</button>
      <button type="button" class="btn secondary" onclick="document.getElementById('modal').close()">Cancelar</button>
    </div>
  </form>

  <form method="post" id="formAcc" class="extra">
    <?= csrf_field() ?>
    <input type="hidden" name="id" id="a_id">
    <input type="hidden" name="vlan_id" value="<?= $vid ?>">
    <button name="accion" value="liberar" class="btn warn small" onclick="return confirm('¿Liberar esta IP? Se borrarán usuario, oficina y edificio.')">Liberar IP</button>
    <?php if ($_SESSION['rol'] === 'admin'): ?>
    <button name="accion" value="eliminar" class="btn danger small" onclick="return confirm('¿Eliminar esta IP del registro?')">Eliminar</button>
    <?php endif; ?>
  </form>
</dialog>

<script>
const modal = document.getElementById('modal');
function abrirModal(d) {
  const nuevo = !d;
  d = d || {id: 0, ip: '', usuario: '', dispositivo: '', oficina: '', edificio: '', notas: ''};
  document.getElementById('modalTitulo').textContent = nuevo ? 'Agregar dirección' : 'Editar ' + d.ip;
  document.getElementById('f_id').value = d.id;
  document.getElementById('a_id').value = d.id;
  const ip = document.getElementById('f_ip');
  ip.value = d.ip; ip.readOnly = !nuevo;
  for (const k of ['usuario','dispositivo','oficina','edificio','notas'])
    document.getElementById('f_' + k).value = d[k] || '';
  document.getElementById('formAcc').style.display = nuevo ? 'none' : 'flex';
  modal.showModal();
  document.getElementById(nuevo ? 'f_ip' : 'f_usuario').focus();
}
modal.addEventListener('click', e => { if (e.target === modal) modal.close(); });
</script>
<?php endif; ?>
<?php require 'footer.php'; ?>
