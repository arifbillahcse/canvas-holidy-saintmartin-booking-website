<?php
require __DIR__ . '/includes/site.php';
$cats = blog_categories();
$catId = (int)($_GET['cat'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$now = blog_now();

$where = 'WHERE ' . blog_live_sql('p') . ($catId ? ' AND p.category_id = ?' : '');
$args = $catId ? [$now, $catId] : [$now];
$st = db()->prepare("SELECT COUNT(*) FROM blog_posts p $where");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / BLOG_PER_PAGE));
$page = min($page, $pages);
$offset = ($page - 1) * BLOG_PER_PAGE;
$st = db()->prepare("SELECT p.*, c.name AS cat_name FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id $where ORDER BY p.published_at DESC, p.id DESC LIMIT " . BLOG_PER_PAGE . " OFFSET $offset");
$st->execute($args);
$posts = $st->fetchAll();

$title = setting('blog_title', 'ভ্রমণ ব্লগ');
$sub = setting('blog_sub', 'সেন্ট মার্টিন ভ্রমণের টিপস, গাইড ও সর্বশেষ খবর।');
$link = function (int $cat, int $pg) {
    $q = array_filter(['cat' => $cat, 'page' => $pg > 1 ? $pg : 0]);
    return 'blog.php' . ($q ? '?' . http_build_query($q) : '');
};
$canonical = site_origin() . base_url() . ltrim($link($catId, $page), '/');
page_open($title . ' | ' . brand_name(), $sub, false, false, '', '<link rel="canonical" href="' . e($canonical) . '">');
?>
<main>
<section class="page-hero">
  <div class="container">
    <h1><?= e($title) ?></h1>
    <p><?= e($sub) ?></p>
  </div>
</section>

<section class="section blog-sec">
  <div class="container">
    <?php if ($cats): ?>
    <nav class="bchips" aria-label="ক্যাটাগরি">
      <a href="blog.php" class="<?= $catId ? '' : 'on' ?>">সব পোস্ট</a>
      <?php foreach ($cats as $c): ?><a href="<?= e($link((int)$c['id'], 1)) ?>" class="<?= $catId === (int)$c['id'] ? 'on' : '' ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <?php if ($posts): ?>
    <div class="grid grid--3">
      <?php foreach ($posts as $p) { blog_card($p); } ?>
    </div>
    <?php else: ?>
    <p class="note">এখনো কোনো পোস্ট নেই। শীঘ্রই নতুন লেখা আসছে।</p>
    <?php endif; ?>

    <?php if ($pages > 1): ?>
    <nav class="pager" aria-label="পেজ">
      <?php if ($page > 1): ?><a href="<?= e($link($catId, $page - 1)) ?>">← আগের</a><?php endif; ?>
      <?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e($link($catId, $i)) ?>" class="<?= $i === $page ? 'on' : '' ?>"><?= bn_digits($i) ?></a><?php endfor; ?>
      <?php if ($page < $pages): ?><a href="<?= e($link($catId, $page + 1)) ?>">পরের →</a><?php endif; ?>
    </nav>
    <?php endif; ?>
  </div>
</section>
</main>
<?php page_close(); ?>
