<?php
require __DIR__ . '/_boot.php';
require __DIR__ . '/_layout.php';
require_once APP_ROOT . '/includes/blog.php';
admin_require();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM blog_posts WHERE id = ?');
    $st->execute([$id]);
    if (!csrf_check()) {
        flash('সেশন মেয়াদোত্তীর্ণ।', 'err');
    } elseif ($p = $st->fetch()) {
        $pdo->prepare('DELETE FROM blog_posts WHERE id = ?')->execute([$id]);
        foreach (array_merge([$p['cover']], blog_body_paths((string)$p['body'])) as $path) {
            if ($path) {
                delete_upload($path);
            }
        }
        flash('পোস্ট মুছে ফেলা হয়েছে।');
    }
    header('Location: blog.php');
    exit;
}

$filter = in_array($_GET['s'] ?? '', ['published', 'draft'], true) ? $_GET['s'] : '';
$sql = 'SELECT p.*, c.name AS cat_name FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id'
    . ($filter ? ' WHERE p.status = ?' : '') . ' ORDER BY (p.published_at = \'\') DESC, p.published_at DESC, p.id DESC';
$st = $pdo->prepare($sql);
$st->execute($filter ? [$filter] : []);
$rows = $st->fetchAll();
$now = blog_now();

admin_head('ব্লগ পোস্ট');
?>
<p><a class="btn" href="blog_edit.php">+ নতুন পোস্ট লিখুন</a> <a class="sm" href="crud.php?t=blog_categories">ক্যাটাগরি ম্যানেজ করুন</a></p>
<p class="filters"><a href="blog.php" class="<?= $filter ? '' : 'on' ?>">সব</a> <a href="?s=published" class="<?= $filter === 'published' ? 'on' : '' ?>">প্রকাশিত</a> <a href="?s=draft" class="<?= $filter === 'draft' ? 'on' : '' ?>">ড্রাফট</a></p>
<div class="scroll"><table class="tbl">
  <tr><th>শিরোনাম</th><th>ক্যাটাগরি</th><th>অবস্থা</th><th>তারিখ</th><th>ভিউ</th><th>অ্যাকশন</th></tr>
  <?php foreach ($rows as $p):
      $state = $p['status'] !== 'published' ? ['ড্রাফট', '#8a6d00'] : ($p['published_at'] > $now ? ['নির্ধারিত', '#0b6fa4'] : ['প্রকাশিত', '#12643a']); ?>
  <tr>
    <td><strong><?= e($p['title']) ?></strong></td>
    <td><?= e($p['cat_name'] ?? '—') ?></td>
    <td><span style="color:<?= $state[1] ?>;font-weight:600"><?= e($state[0]) ?></span></td>
    <td><?= e($p['published_at'] !== '' ? bn_date($p['published_at']) : '—') ?></td>
    <td><?= bn_digits((int)$p['views']) ?></td>
    <td class="acts">
      <a class="sm" href="../<?= e(blog_url($p['slug'])) ?>" target="_blank">দেখুন</a>
      <a class="sm" href="blog_edit.php?id=<?= (int)$p['id'] ?>">এডিট</a>
      <form method="post" onsubmit="return confirm('পোস্টটি মুছে ফেলবেন?')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="sm danger">মুছুন</button></form>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6">কোনো পোস্ট নেই। "নতুন পোস্ট লিখুন" চাপুন।</td></tr><?php endif; ?>
</table></div>
<?php admin_foot();
