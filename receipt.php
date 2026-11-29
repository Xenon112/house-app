<?php
// Scan a receipt → check the list → stock is updated.
require __DIR__ . '/includes/boot.php';
$u = hs_require_login();
$uid = (int)$u['id'];
$rows = null;
$meta = ['store' => '', 'total' => 0.0];

if (hs_is_post()) {
    hs_check_csrf();
    $act = (string)($_POST['act'] ?? '');

    if ($act === 'scan') {
        $f = $_FILES['photo'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            hs_flash('Take or choose a photo of the receipt first.', 'err');
        } elseif ($f['error'] !== UPLOAD_ERR_OK) {
            hs_flash($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE
                ? 'That photo is too big for this server. Try again — the app shrinks it first.' : 'The upload did not work. Try again.', 'err');
        } elseif (!hs_receipt_ready()) {
            hs_flash('The receipt reader is not set up yet.', 'err');
        } elseif (hs_receipt_quota($uid) < 1 && empty(hs_config()['receipt_mock'])) {
            hs_flash('That is enough scanning for today (' . HS_RECEIPT_DAILY_LIMIT . ' receipts). Try again tomorrow.', 'err');
        } else {
            $bytes = (string)file_get_contents($f['tmp_name']);
            $mime = hs_sniff_mime($bytes);
            if ($mime === '') {
                hs_flash('That file is not a photo or PDF.', 'err');
            } elseif (strlen($bytes) > 4800000) {
                hs_flash('That file is too big (max 4.8 MB). Take the photo again.', 'err');
            } else {
                $res = hs_receipt_read($bytes, $mime);
                if (empty(hs_config()['receipt_mock'])) hs_receipt_count($uid);
                if (!$res['ok']) {
                    hs_flash($res['error'], 'err');
                } else {
                    $rows = hs_receipt_rows($res);
                    $meta = ['store' => mb_substr((string)($res['store'] ?? ''), 0, 60), 'total' => (float)($res['total'] ?? 0)];
                    if (!$rows) { hs_flash('No food found on that picture. Is the whole receipt in the photo?', 'err'); $rows = null; }
                }
            }
        }
        if ($rows === null) hs_redirect('receipt.php');
    } elseif ($act === 'apply') {
        $res = hs_receipt_apply((array)($_POST['r'] ?? []));
        if (!$res['added']) {
            hs_flash('Nothing was selected.', 'err');
            hs_redirect('receipt.php');
        }
        $store = mb_substr(trim((string)($_POST['store'] ?? '')), 0, 60);
        hs_db()->prepare('INSERT INTO receipts (user_id, store, total, lines) VALUES (?,?,?,?)')
            ->execute([$uid, $store ?: null, (float)($_POST['total'] ?? 0) ?: null, $res['added']]);
        $list = implode(', ', array_slice($res['names'], 0, 6)) . (count($res['names']) > 6 ? ' +' . (count($res['names']) - 6) : '');
        hs_notify_everyone('done', $u['name'] . ' did the shopping' . ($store ? ' at ' . $store : ''), $res['added'] . ' items are in stock now: ' . $list, 'food.php');
        hs_flash($res['added'] . ' items added to the stock' . ($res['new'] ? ' (' . $res['new'] . ' new)' : '') . '. Shopping list updated.');
        hs_redirect('food.php');
    }
}

$items = hs_db()->query('SELECT id, name, qty, unit FROM items ORDER BY name COLLATE NOCASE')->fetchAll();
$unitOpts = fn($cur) => implode('', array_map(
    fn($un) => '<option value="' . e($un) . '"' . ($un === $cur ? ' selected' : '') . '>' . ($un === '' ? '(count)' : e($un)) . '</option>',
    array_unique(array_merge(HS_RECEIPT_UNITS, [$cur]))));

hs_header('Cooking', 'cooking', ['back' => 'food.php']);
echo hs_area_tabs('cooking', 'stock');
?>
<div style="max-width:820px">
<?php if ($rows === null): ?>
  <section class="panel scan-hero">
    <div class="scan-ico"><?= hs_icon('receipt', 40) ?></div>
    <h2 style="margin:.2rem 0 .3rem">Scan a receipt</h2>
    <p class="muted" style="margin:0 0 1rem">Take a photo of your shopping receipt. The app reads it and adds everything to your stock — you check the list first.</p>

    <?php if (!hs_receipt_ready()): ?>
      <div class="cook-banner miss"><?= hs_icon('settings', 28) ?><div>
        <b>The receipt reader needs a one-time setup.</b>
        <div class="muted"><?= hs_is_admin() ? 'Paste an Anthropic key in Settings (takes two minutes, costs a few cents a month).' : 'Ask the house admin to turn it on in Settings.' ?></div></div>
        <?php if (hs_is_admin()): ?><a class="btn" href="settings.php#receipts">Set it up</a><?php endif; ?>
      </div>
    <?php else: ?>
      <form method="post" enctype="multipart/form-data" id="scanForm">
        <?= hs_csrf_field() ?><input type="hidden" name="act" value="scan">
        <input type="file" name="photo" id="photo" accept="image/*,application/pdf" capture="environment" hidden>
        <input type="file" id="photoPick" accept="image/*,application/pdf" hidden>
        <div class="btn-row" style="margin-top:0">
          <button type="button" class="btn big" id="takePhoto"><?= hs_icon('camera', 24) ?> Take a photo</button>
          <button type="button" class="btn big secondary" id="pickPhoto"><?= hs_icon('image', 24) ?> Choose from gallery / PDF</button>
        </div>
        <div class="scan-preview" id="preview" hidden><img alt="" id="previewImg"><button class="btn big" type="submit" id="goScan"><?= hs_icon('check', 22) ?> Read this receipt</button></div>
      </form>
      <p class="muted" style="font-size:.88rem;margin:1rem 0 0">Tip: lay the receipt flat in good light, with all lines in the picture. Online-shop invoices (PDF) work too.</p>
    <?php endif; ?>
  </section>
  <p><a href="item_edit.php">Or add food by hand →</a></p>

<?php else: ?>
  <form method="post" id="applyForm">
    <?= hs_csrf_field() ?><input type="hidden" name="act" value="apply">
    <input type="hidden" name="store" value="<?= e($meta['store']) ?>"><input type="hidden" name="total" value="<?= e($meta['total']) ?>">
    <div class="rc-head">
      <div><h2 style="margin:0"><?= hs_icon('receipt', 24) ?> <?= e($meta['store'] ?: 'Receipt') ?></h2>
        <span class="muted"><?= count($rows) ?> items found<?= $meta['total'] > 0 ? ' · ' . number_format($meta['total'], 2, ',', '.') . ' €' : '' ?> — check, change, then add.</span></div>
    </div>
    <div class="rc-list">
    <?php foreach ($rows as $n => $r): ?>
      <div class="rc-row">
        <label class="rc-check" aria-label="Add <?= e($r['name']) ?>"><input type="checkbox" name="r[<?= $n ?>][on]" value="1" checked><span><?= hs_icon('check', 26) ?></span></label>
        <div class="rc-main">
          <input type="text" class="rc-name" name="r[<?= $n ?>][name]" value="<?= e($r['name']) ?>" maxlength="80" aria-label="Name">
          <?php if ($r['raw'] !== ''): ?><span class="rc-raw"><?= e($r['raw']) ?></span><?php endif; ?>
          <select name="r[<?= $n ?>][item]" class="rc-target <?= $r['item'] ? 'match' : 'new' ?>" aria-label="Which food in stock">
            <option value="0" <?= $r['item'] ? '' : 'selected' ?>>＋ New food</option>
            <?php foreach ($items as $i): ?>
              <option value="<?= (int)$i['id'] ?>" <?= (int)$i['id'] === $r['item'] ? 'selected' : '' ?>>→ <?= e($i['name']) ?> (now <?= hs_num($i['qty']) . ($i['unit'] ? ' ' . e($i['unit']) : '') ?>)</option>
            <?php endforeach; ?>
          </select>
          <input type="hidden" name="r[<?= $n ?>][cat]" value="<?= e($r['cat']) ?>">
          <?php if ($r['check']): ?><span class="rc-warn">Check the amount — the receipt shows no size.</span><?php endif; ?>
        </div>
        <div class="rc-qty">
          <div class="stepper">
            <button type="button" class="step" data-rc-step="-1" aria-label="Less"><?= hs_icon('minus', 22) ?></button>
            <input type="number" name="r[<?= $n ?>][qty]" value="<?= e(hs_num($r['qty'])) ?>" min="0" step="any" inputmode="decimal" aria-label="Amount">
            <button type="button" class="step plus" data-rc-step="1" aria-label="More"><?= hs_icon('plus', 22) ?></button>
          </div>
          <select name="r[<?= $n ?>][unit]" aria-label="Unit"><?= $unitOpts($r['unit']) ?></select>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
    <div class="btn-row rc-actions">
      <button class="btn big grow" type="submit"><?= hs_icon('check', 22) ?> Add to stock</button>
      <a class="btn big secondary" href="receipt.php">Start over</a>
    </div>
  </form>
<?php endif; ?>
</div>

<div class="scan-overlay" id="scanBusy" hidden><div><div class="spinner"></div><b>Reading your receipt…</b><span class="muted">This takes about 10 seconds.</span></div></div>

<script>
(function () {
  const form = document.getElementById('scanForm');
  if (form) {
    const photo = document.getElementById('photo'), pick = document.getElementById('photoPick');
    const prev = document.getElementById('preview'), img = document.getElementById('previewImg');
    document.getElementById('takePhoto').onclick = () => photo.click();
    document.getElementById('pickPhoto').onclick = () => pick.click();

    // Shrink big phone photos (max 1600 px, JPEG) so they upload fast and stay under the server limit
    async function shrink(file) {
      if (!file.type.startsWith('image/') || file.type === 'image/gif') return file;
      try {
        const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const s = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
        const c = document.createElement('canvas');
        c.width = Math.round(bmp.width * s); c.height = Math.round(bmp.height * s);
        c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
        const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.86));
        return blob ? new File([blob], 'receipt.jpg', { type: 'image/jpeg' }) : file;
      } catch (e) { return file; }
    }
    async function chosen(e) {
      const f = e.target.files[0];
      if (!f) return;
      const small = await shrink(f);
      const dt = new DataTransfer(); dt.items.add(small);
      photo.files = dt.files;
      if (small.type.startsWith('image/')) { img.src = URL.createObjectURL(small); img.style.display = ''; } else { img.removeAttribute('src'); img.style.display = 'none'; }
      prev.hidden = false;
      prev.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    photo.addEventListener('change', chosen);
    pick.addEventListener('change', chosen);
    form.addEventListener('submit', () => { document.getElementById('scanBusy').hidden = false; });
  }
  document.querySelectorAll('[data-rc-step]').forEach(b => b.addEventListener('click', () => {
    const inp = b.closest('.stepper').querySelector('input');
    const unit = b.closest('.rc-row').querySelector('select[name$="[unit]"]').value;
    const step = (unit === 'g' || unit === 'ml') ? 100 : 1;
    inp.value = Math.max(0, Math.round(((parseFloat(inp.value) || 0) + step * parseFloat(b.dataset.rcStep)) * 100) / 100);
  }));
  document.querySelectorAll('.rc-check input').forEach(c => c.addEventListener('change', () => c.closest('.rc-row').classList.toggle('off', !c.checked)));
  document.querySelectorAll('.rc-target').forEach(s => s.addEventListener('change', () => { s.classList.toggle('match', s.value !== '0'); s.classList.toggle('new', s.value === '0'); }));
})();
</script>
<?php hs_footer();
