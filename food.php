<?php
require __DIR__ . '/includes/boot.php';
hs_require_login();
$view = ($_GET['view'] ?? '') === 'list' ? 'list' : 'all';

$items = hs_db()->query('SELECT * FROM items ORDER BY name COLLATE NOCASE')->fetchAll();
$staples = array_values(array_filter($items, fn($i) => !empty($i['staple'])));
$others = array_values(array_filter($items, fn($i) => empty($i['staple'])));
$shop = hs_shopping_list();
$cats = array_values(array_unique(array_map(fn($i) => $i['category'], $items)));
sort($cats);

$scan = '<a class="btn secondary" href="receipt.php">' . hs_icon('camera', 22) . ' Scan receipt</a>';
hs_header('Cooking', 'cooking', ['actions' => $scan . '<a class="btn" href="item_edit.php">' . hs_icon('plus', 22) . ' Add food</a>']);
echo hs_area_tabs('cooking', $view === 'list' ? 'list' : 'stock');
?>
<?php if ($view === 'list'): ?>
  <p class="muted" style="margin:.2rem 0 .8rem">Tap the tick when you've bought it — the stock goes back to the normal amount. Or <a href="receipt.php">scan the receipt</a> and everything is added for you.</p>
  <div class="tick-list" style="max-width:760px"><?php foreach ($shop as $i) echo hs_list_row($i); ?></div>
  <?php if (!$shop): ?><div class="empty">The shopping list is empty. Everything is stocked.</div><?php endif; ?>
<?php else: ?>
  <div class="toolbar">
    <div class="grow"><input type="search" id="foodSearch" placeholder="Search food…" aria-label="Search food"></div>
  </div>
  <div id="stockWrap">
    <?php if ($staples): ?>
      <h2 class="sec-main"><?= hs_icon('star', 22) ?> Main foods <span class="count"><?= count($staples) ?></span></h2>
      <div class="item-grid staples" id="stapleGrid"><?php foreach ($staples as $i) echo hs_item_card($i); ?></div>
    <?php endif; ?>

    <?php if ($others): ?>
      <h2><?= $staples ? 'Everything else' : 'In stock' ?> <span class="count"><?= count($others) ?></span></h2>
      <?php if (count($cats) > 1): ?>
        <div class="cat-chips" id="catChips">
          <button type="button" class="active" data-cat="">All</button>
          <?php foreach ($cats as $cat): ?><button type="button" data-cat="<?= e($cat) ?>"><?= e($cat) ?></button><?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="item-grid" id="itemGrid"><?php foreach ($others as $i) echo hs_item_card($i); ?></div>
    <?php endif; ?>
  </div>
  <?php if (!$items): ?>
    <div class="empty">No food added yet.<br><a href="receipt.php">Scan a receipt</a> or <a href="item_edit.php">add your first item</a>.</div>
  <?php elseif (!$staples): ?>
    <p class="muted" style="margin-top:1.2rem;font-size:.92rem"><?= hs_icon('star', 16) ?> Tip: open a food and switch on <b>Main food</b> to pin it to the top (milk, eggs, bread…).</p>
  <?php endif; ?>
<?php endif; ?>
<?php hs_footer();
