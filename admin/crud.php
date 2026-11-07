<?php
require __DIR__ . '/_boot.php';
require __DIR__ . '/_layout.php';
admin_require();

$defs = crud_defs();
$t = (string)($_GET['t'] ?? '');
if (!isset($defs[$t])) {
    http_response_code(404);
    exit('Not found');
}
$def = $defs[$t]; // $t is whitelisted, safe to interpolate as table name
if ($t === 'hotels') {
    require_once APP_ROOT . '/includes/hotels.php';
    if (isset($_GET['edit'])) {
        header('Location: hotel_edit.php' . ($_GET['edit'] === 'new' ? '' : '?id=' . (int)$_GET['edit']));
        exit;
    }
}
$pdo = db();
$self = 'crud.php?t=' . urlencode($t);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['act'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    if (!csrf_check()) {
        flash('সেশন মেয়াদোত্তীর্ণ।', 'err');
        header("Location: $self");
        exit;
    }
    if ($act === 'delete' && $id && $t === 'hotels') {
        hotel_delete($id);
        flash('মুছে ফেলা হয়েছে।');
    } elseif ($act === 'delete' && $id) {
        foreach ($def['fields'] as $col => $f) {
            if ($f[1] === 'image') {
                $o = $pdo->prepare("SELECT $col FROM $t WHERE id = ?");
                $o->execute([$id]);
                if ($old = $o->fetchColumn()) {
                    delete_upload($old);
                }
            }
        }
        $pdo->prepare("DELETE FROM $t WHERE id = ?")->execute([$id]);
        flash('মুছে ফেলা হয়েছে।');
    } elseif ($act === 'toggle' && $id) {
        $pdo->prepare("UPDATE $t SET active = 1 - active WHERE id = ?")->execute([$id]);
    } elseif ($act === 'move' && $id) {
        $all = $pdo->query("SELECT * FROM $t ORDER BY sort_order, id")->fetchAll();
        if ($t === 'ships') {
            $all = array_merge(...array_values(group_ships($all))); // same order as the grouped list
        }
        $rows = array_map(function ($r) { return (int)$r['id']; }, $all);
        $i = array_search($id, $rows, true);
        $j = ($_POST['dir'] ?? '') === 'up' ? $i - 1 : $i + 1;
        $sameShip = $t !== 'ships' || ($i !== false && isset($all[$j]) && trim((string)$all[$i]['ship_name']) === trim((string)$all[$j]['ship_name']));
        if ($i !== false && isset($rows[$j]) && $sameShip) {
            [$rows[$i], $rows[$j]] = [$rows[$j], $rows[$i]];
            $up = $pdo->prepare("UPDATE $t SET sort_order = ? WHERE id = ?");
            foreach ($rows as $n => $rid) {
                $up->execute([$n + 1, $rid]);
            }
        }
    } elseif ($act === 'save') {
        $vals = [];
        $bad = false;
        $oldRow = [];
        if ($id) {
            $o = $pdo->prepare("SELECT * FROM $t WHERE id = ?");
            $o->execute([$id]);
            $oldRow = $o->fetch() ?: [];
        }
        foreach ($def['fields'] as $col => $f) {
            if ($f[1] === 'check') {
                $vals[$col] = empty($_POST[$col]) ? 0 : 1;
            } elseif ($f[1] === 'number') {
                $vals[$col] = max(1, min(5, (int)($_POST[$col] ?? 3)));
            } elseif ($f[1] === 'image') {
                $cur = (string)($oldRow[$col] ?? '');
                try {
                    $new = save_image_upload($_FILES[$col] ?? ['error' => UPLOAD_ERR_NO_FILE]);
                } catch (RuntimeException $ex) {
                    flash($ex->getMessage(), 'err');
                    header('Location: ' . $self . ($id ? "&edit=$id" : '&edit=new'));
                    exit;
                }
                if ($new) {
                    if ($cur) {
                        delete_upload($cur);
                    }
                    $cur = $new;
                } elseif (!empty($_POST['remove_' . $col]) && $cur) {
                    delete_upload($cur);
                    $cur = '';
                }
                $vals[$col] = $cur;
            } else {
                $vals[$col] = mb_substr(trim((string)($_POST[$col] ?? '')), 0, $f[1] === 'textarea' ? 2000 : 255);
                if (!empty($f[2]) && $vals[$col] === '') {
                    $bad = true;
                }
            }
        }
        if ($bad) {
            flash('প্রয়োজনীয় ঘর পূরণ করুন।', 'err');
            header('Location: ' . $self . ($id ? "&edit=$id" : '&edit=new'));
            exit;
        }
        if ($id) {
            $set = implode(', ', array_map(function ($c) { return "$c = ?"; }, array_keys($vals)));
            $pdo->prepare("UPDATE $t SET $set WHERE id = ?")->execute(array_merge(array_values($vals), [$id]));
        } else {
            $vals['sort_order'] = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM $t")->fetchColumn();
            $cols = array_keys($vals);
            $pdo->prepare("INSERT INTO $t (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                ->execute(array_values($vals));
        }
        flash('সংরক্ষিত হয়েছে।');
    }
    header("Location: $self");
    exit;
}

admin_head($def['title']);

if (isset($_GET['edit'])) {
    $id = $_GET['edit'] === 'new' ? 0 : (int)$_GET['edit'];
    $row = [];
    if ($id) {
        $st = $pdo->prepare("SELECT * FROM $t WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch() ?: [];
    }
    ?>
<form method="post" class="form" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= $id ?>">
  <?php foreach ($def['fields'] as $col => $f): $val = $row[$col] ?? ''; ?>
    <?php if ($f[1] === 'check'): ?>
      <label class="chk"><input type="checkbox" name="<?= e($col) ?>" value="1" <?= $val ? 'checked' : '' ?>> <?= e($f[0]) ?></label>
    <?php elseif ($f[1] === 'image'): ?>
      <label><?= e($f[0]) ?>
        <?php if ($val): ?><span class="preview"><img src="../<?= e($val) ?>" alt=""> <span class="chk"><input type="checkbox" name="remove_<?= e($col) ?>" value="1"> মুছে ফেলুন</span></span><?php endif; ?>
        <input type="file" name="<?= e($col) ?>" accept="image/*">
      </label>
    <?php elseif ($f[1] === 'number'): ?>
      <label><?= e($f[0]) ?><input type="number" min="1" max="5" name="<?= e($col) ?>" value="<?= e($val !== '' ? $val : 3) ?>"></label>
    <?php elseif ($f[1] === 'textarea'): ?>
      <label><?= e($f[0]) ?><textarea name="<?= e($col) ?>" rows="4"><?= e($val) ?></textarea></label>
    <?php else: ?>
      <label><?= e($f[0]) ?><input name="<?= e($col) ?>" value="<?= e($val) ?>" <?= !empty($f[2]) ? 'required' : '' ?>></label>
    <?php endif; ?>
  <?php endforeach; ?>
  <button class="btn">সংরক্ষণ</button> <a href="<?= e($self) ?>" class="btn btn--ghost">বাতিল</a>
</form>
<?php
} else {
    $rows = $pdo->query("SELECT * FROM $t ORDER BY sort_order, id")->fetchAll();
    $groups = $t === 'ships' && $rows ? group_ships($rows) : null;
    if ($groups) {
        $rows = array_merge(...array_values($groups));
    }
    ?>
<p><a class="btn" href="<?= e($self) ?>&edit=new">+ নতুন যোগ করুন</a></p>
<table class="tbl">
  <?php $extra = $def['list_cols'] ?? []; ?>
  <tr><th>#</th><?php foreach ($extra as $lbl): ?><th><?= e($lbl) ?></th><?php endforeach; ?><th><?= e($def['label_title'] ?? 'শিরোনাম') ?></th><th>অবস্থা</th><th>অ্যাকশন</th></tr>
  <?php $prevShip = null; foreach ($rows as $i => $r): ?>
  <?php if ($groups !== null && trim((string)$r['ship_name']) !== $prevShip): $prevShip = trim((string)$r['ship_name']); ?>
  <tr class="grp"><td colspan="<?= 4 + count($extra) ?>">🚢 <?= e($prevShip !== '' ? $prevShip : 'অন্যান্য (সীপের নাম নেই)') ?></td></tr>
  <?php endif; ?>
  <tr class="<?= $r['active'] ? '' : 'off' ?>">
    <td><?= $i + 1 ?></td>
    <?php foreach ($extra as $col => $lbl): ?><td><?= ($r[$col] ?? '') !== '' ? '<b>' . e($r[$col]) . '</b>' : '<span style="color:#99a">—</span>' ?></td><?php endforeach; ?>
    <td><?= e($r[$def['label']]) ?></td>
    <td><?= $r['active'] ? 'সক্রিয়' : 'লুকানো' ?></td>
    <td class="acts">
      <?php foreach ([['move', 'up', '↑'], ['move', 'down', '↓'], ['toggle', '', $r['active'] ? 'লুকান' : 'দেখান']] as [$a, $dir, $lbl]): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="<?= $a ?>"><input type="hidden" name="dir" value="<?= $dir ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="sm"><?= e($lbl) ?></button></form>
      <?php endforeach; ?>
      <a class="sm" href="<?= e($self) ?>&edit=<?= (int)$r['id'] ?>">এডিট</a>
      <form method="post" onsubmit="return confirm('মুছে ফেলবেন?')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="sm danger">মুছুন</button></form>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="<?= 4 + count($extra) ?>">কিছু নেই।</td></tr><?php endif; ?>
</table>
<?php
}
admin_foot();
