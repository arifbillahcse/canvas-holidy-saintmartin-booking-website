<?php
// Single blog post, served at blog/<slug> (see the rewrite rule in .htaccess) or post.php?s=<slug>.
require __DIR__ . '/includes/site.php';
$slug = (string)($_GET['s'] ?? '');
$st = db()->prepare('SELECT p.*, c.name AS cat_name FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id WHERE p.slug = ?');
$st->execute([$slug]);
$post = $st->fetch();
$now = blog_now();
$live = $post && $post['status'] === 'published' && $post['published_at'] <= $now;
$preview = $post && !$live && admin_logged_in(); // admins can preview drafts and scheduled posts

// All relative links on this page resolve from the site root, also when the URL is /blog/<slug>.
$root = base_url();
$base = '<base href="' . e($root) . '">';

if (!$live && !$preview) {
    http_response_code(404);
    page_open('পোস্ট পাওয়া যায়নি | ' . brand_name(), '', false, false, '', $base . '<meta name="robots" content="noindex">');
    echo '<main><section class="page-hero"><div class="container"><h1>পোস্টটি পাওয়া যায়নি</h1><p>লেখাটি সরিয়ে ফেলা হয়েছে বা ঠিকানা ভুল।</p></div></section>'
        . '<section class="section"><div class="container" style="text-align:center"><a class="btn btn--primary" href="blog.php">← সব পোস্ট দেখুন</a></div></section></main>';
    page_close();
    return;
}

if ($live && !admin_logged_in()) {
    db()->prepare('UPDATE blog_posts SET views = views + 1 WHERE id = ?')->execute([$post['id']]);
}

$url = site_origin() . $root . blog_url($post['slug']);
$metaTitle = $post['meta_title'] !== '' ? $post['meta_title'] : $post['title'];
$metaDesc = $post['meta_description'] !== '' ? $post['meta_description'] : blog_excerpt($post, 160);
$head = $base
    . '<link rel="canonical" href="' . e($url) . '">'
    . '<meta property="og:type" content="article">'
    . '<meta property="og:title" content="' . e($metaTitle) . '">'
    . '<meta property="og:description" content="' . e($metaDesc) . '">'
    . '<meta property="og:url" content="' . e($url) . '">'
    . ($post['cover'] !== '' ? '<meta property="og:image" content="' . e(site_origin() . $root . $post['cover']) . '">' : '')
    . '<meta name="twitter:card" content="summary_large_image">'
    . ($preview ? '<meta name="robots" content="noindex">' : '');

$rel = db()->prepare('SELECT p.*, c.name AS cat_name FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id
    WHERE ' . blog_live_sql('p') . ' AND p.id <> ? ORDER BY (p.category_id = ?) DESC, p.published_at DESC LIMIT 3');
$rel->execute([$now, $post['id'], (int)$post['category_id']]);
$related = $rel->fetchAll();
$tags = array_filter(array_map('trim', explode(',', (string)$post['tags'])));
$wa = 'আসসালামু আলাইকুম, ' . brand_name() . "।\n\"" . $post['title'] . '" পড়ে সেন্ট মার্টিন ভ্রমণ নিয়ে জানতে চাই।';

page_open($metaTitle . ' | ' . brand_name(), $metaDesc, false, false, 'blog-post-page', $head);
?>
<main>
<?php if ($preview): ?><div class="bpreview">👁 প্রিভিউ — এই পোস্টটি এখনো প্রকাশিত হয়নি (<?= e($post['status'] === 'published' ? 'নির্ধারিত সময়: ' . bn_date($post['published_at']) : 'ড্রাফট') ?>)। শুধু অ্যাডমিন দেখতে পাচ্ছেন।</div><?php endif; ?>
<article class="bpost">
  <header class="bpost__head container container--narrow">
    <a class="bpost__back" href="blog.php">← সব পোস্ট</a>
    <?php if (!empty($post['cat_name'])): ?><a class="bcard__cat" href="blog.php?cat=<?= (int)$post['category_id'] ?>"><?= e($post['cat_name']) ?></a><?php endif; ?>
    <h1><?= e($post['title']) ?></h1>
    <p class="bpost__meta">📅 <?= e(bn_date($post['published_at'] ?: $post['created_at'])) ?> · ⏱ <?= e(blog_reading_time((string)$post['body'])) ?></p>
  </header>
  <?php if ($post['cover'] !== ''): ?><div class="container container--narrow"><img class="bpost__cover" src="<?= e($post['cover']) ?>" alt="<?= e($post['title']) ?>"></div><?php endif; ?>
  <div class="container container--narrow">
    <div class="bpost__body"><?= $post['body'] /* sanitized with blog_sanitize() when saved */ ?></div>

    <?php if ($tags): ?><div class="bpost__tags"><?php foreach ($tags as $t): ?><span>#<?= e($t) ?></span><?php endforeach; ?></div><?php endif; ?>

    <div class="bpost__share">
      <span>শেয়ার করুন:</span>
      <a href="https://www.facebook.com/sharer/sharer.php?u=<?= e(rawurlencode($url)) ?>" target="_blank" rel="noopener">Facebook</a>
      <a href="https://wa.me/?text=<?= e(rawurlencode($post['title'] . ' ' . $url)) ?>" target="_blank" rel="noopener">WhatsApp</a>
      <button type="button" data-copy="<?= e($url) ?>">লিংক কপি</button>
    </div>

    <div class="bpost__cta">
      <div><strong>সেন্ট মার্টিন যেতে চান?</strong><p>সীপ টিকেট ও হোটেল বুকিংয়ে আমাদের সাথে যোগাযোগ করুন।</p></div>
      <div class="bpost__cta-btns">
        <a class="btn btn--wa" href="https://wa.me/<?= e(wa_number()) ?>?text=<?= e(rawurlencode($wa)) ?>" target="_blank" rel="noopener"><?= wa_icon() ?> WhatsApp</a>
        <a class="btn btn--ghost-dark" href="<?= e(tel_href()) ?>">📞 কল করুন</a>
      </div>
    </div>
  </div>
</article>

<?php if ($related): ?>
<section class="section section--alt">
  <div class="container">
    <div class="section__head"><h2>আরও পড়ুন</h2></div>
    <div class="grid grid--3"><?php foreach ($related as $p) { blog_card($p); } ?></div>
  </div>
</section>
<?php endif; ?>
</main>
<?php page_close(); ?>
