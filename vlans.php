<?php
require 'config.php';
require_admin();
$pdo = db();

/** Devuelve [primera, ultima] IP utilizable de un CIDR IPv4, o null si no es válido. */
function rango_cidr(string $cidr): ?array {
    if (!preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$#', $cidr, $m)) return null;
    if (!filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return null;
    $p = (int)$m[2];
    if ($p < 20 || $p > 30) return null;               // máx. 4094 hosts por VLAN
    $mask = (~0 << (32 - $p)) & 0xFFFFFFFF;
    $red = ip2long($m[1]) & $mask;
    $bc = $red | (~$mask & 0xFFFFFFFF);
    return [$red + 1, $bc - 1];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'crear' || $accion === 'editar') {
            $num = (int)($_POST['vlan_numero'] ?? 0);
            $nombre = trim($_POST['nombre'] ?? '');
            $red = trim($_POST['red'] ?? '');
            $desc = trim($_POST['descripcion'] ?? '');
            if ($num < 1 || $num > 4094 || $nombre === '') throw new RuntimeException('Indique un número de VLAN (1-4094) y un nombre.');
            if ($red !== '' && !rango_cidr($red)) throw new RuntimeException('La red debe ser IPv4 en formato CIDR entre /20 y /30, ej. 192.168.10.0/24.');
            if ($accion === 'crear') {
                $pdo->prepare("INSERT INTO vlans (vlan_numero, nombre, red, descripcion) VALUES (?,?,?,?)")
                    ->execute([$num, $nombre, $red ?: null, $desc ?: null]);
                flash("VLAN $num creada.");
            } else {
                $pdo->prepare("UPDATE vlans SET vlan_numero=?, nombre=?, red=?, descripcion=? WHERE id=?")
                    ->execute([$num, $nombre, $red ?: null, $desc ?: null, (int)$_POST['id']]);
                flash('VLAN actualizada.');
            }
        } elseif ($accion === 'generar') {
            $st = $pdo->prepare("SELECT * FROM vlans WHERE id=?");
            $st->execute([(int)$_POST['id']]);
            $v = $st->fetch();
            $r = $v && $v['red'] ? rango_cidr($v['red']) : null;
            if (!$r) throw new RuntimeException('La VLAN no tiene una red válida.');
            $ins = $pdo->prepare("INSERT IGNORE INTO direcciones_ip (vlan_id, ip, ip_num) VALUES (?,?,?)");
            $pdo->beginTransaction();
            $n = 0;
            for ($i = $r[0]; $i <= $r[1]; $i++) { $ins->execute([$v['id'], long2ip($i), $i]); $n += $ins->rowCount(); }
            $pdo->commit();
            flash("Se generaron $n direcciones nuevas en la VLAN {$v['vlan_numero']}.");
        } elseif ($accion === 'eliminar') {
            $pdo->prepare("DELETE FROM vlans WHERE id=?")->execute([(int)$_POST['id']]);
            flash('VLAN eliminada junto con sus direcciones.');
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($ex->getCode() === '23000' ? 'Ya existe una VLAN con ese número.' : 'Error de base de datos.', 'err');
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'err');
    }
    header('Location: vlans.php'); exit;
}

$vlans = $pdo->query("SELECT v.*, COUNT(d.id) total, COALESCE(SUM(d.usuario <> ''),0) ocupadas
                      FROM vlans v LEFT JOIN direcciones_ip d ON d.vlan_id = v.id
                      GROUP BY v.id ORDER BY v.vlan_numero")->fetchAll();
$titulo = 'VLANs';
require 'header.php';
?>
<div class="toolbar"><h1>VLANs</h1><button class="btn" onclick="abrirVlan()">Nueva VLAN</button></div>

<div class="tablewrap">
<table>
  <thead><tr><th>VLAN</th><th>Nombre</th><th>Red</th><th>Descripción</th><th>Uso</th><th></th></tr></thead>
  <tbody>
  <?php if (!$vlans): ?><tr><td colspan="6" class="vacio">Cree su primera VLAN con el botón “Nueva VLAN”.</td></tr><?php endif; ?>
  <?php foreach ($vlans as $v): ?>
    <tr>
      <td class="ip"><?= (int)$v['vlan_numero'] ?></td>
      <td><?= e($v['nombre']) ?></td>
      <td class="ip"><?= e($v['red']) ?></td>
      <td><?= e($v['descripcion']) ?></td>
      <td><?= (int)$v['ocupadas'] ?> / <?= (int)$v['total'] ?></td>
      <td class="acciones">
        <button class="btn small secondary" onclick='abrirVlan(<?= json_encode($v, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Editar</button>
        <?php if ($v['red']): ?>
        <form method="post" class="inline-form">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
          <button name="accion" value="generar" class="btn small" onclick="return confirm('Se crearán todas las IPs del rango que aún no existan. ¿Continuar?')">Generar rango</button>
        </form>
        <?php endif; ?>
        <form method="post" class="inline-form">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
          <button name="accion" value="eliminar" class="btn small danger" onclick="return confirm('Se eliminará la VLAN y TODAS sus direcciones. ¿Continuar?')">Eliminar</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<dialog id="modalVlan">
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" id="v_accion" value="crear">
    <input type="hidden" name="id" id="v_id" value="0">
    <h2 id="v_titulo">Nueva VLAN</h2>
    <div class="dos">
      <label>Número de VLAN<input type="number" name="vlan_numero" id="v_num" min="1" max="4094" required></label>
      <label>Nombre<input name="nombre" id="v_nombre" required placeholder="Administración"></label>
    </div>
    <label>Red (CIDR)<input name="red" id="v_red" placeholder="192.168.10.0/24"></label>
    <label>Descripción<input name="descripcion" id="v_desc" maxlength="255"></label>
    <p class="muted small">Con una red definida podrá usar “Generar rango” para crear todas las IPs de la VLAN de una vez.</p>
    <div class="modal-actions">
      <button class="btn">Guardar</button>
      <button type="button" class="btn secondary" onclick="document.getElementById('modalVlan').close()">Cancelar</button>
    </div>
  </form>
</dialog>
<script>
function abrirVlan(v) {
  const nuevo = !v; v = v || {};
  document.getElementById('v_titulo').textContent = nuevo ? 'Nueva VLAN' : 'Editar VLAN ' + v.vlan_numero;
  document.getElementById('v_accion').value = nuevo ? 'crear' : 'editar';
  document.getElementById('v_id').value = v.id || 0;
  document.getElementById('v_num').value = v.vlan_numero || '';
  document.getElementById('v_nombre').value = v.nombre || '';
  document.getElementById('v_red').value = v.red || '';
  document.getElementById('v_desc').value = v.descripcion || '';
  document.getElementById('modalVlan').showModal();
}
</script>
<?php require 'footer.php'; ?>
