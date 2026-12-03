<?php
// Blog: posts written in the admin with a rich-text editor, shown at blog.php and blog/<slug>.
require_once __DIR__ . '/helpers.php';

const BLOG_PER_PAGE = 9;

function blog_now(): string
{
    return date('Y-m-d H:i:s');
}

// Live = published and its publish time has come.
function blog_live_sql(string $alias = ''): string
{
    $a = $alias !== '' ? $alias . '.' : '';
    return "{$a}status = 'published' AND {$a}published_at <= ?";
}

// URL-safe slug; Bangla letters are kept (browsers show them, Google reads them).
function blog_slugify(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '-', $s);
    $s = trim((string)$s, '-');
    $s = rtrim(mb_substr($s, 0, 80), '-');
    return $s !== '' ? $s : 'post';
}

function blog_unique_slug(string $slug, int $exceptId = 0): string
{
    $st = db()->prepare('SELECT 1 FROM blog_posts WHERE slug = ? AND id <> ?');
    $base = $slug;
    for ($n = 2; ; $n++) {
        $st->execute([$slug, $exceptId]);
        if (!$st->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $n;
    }
}

// Pretty URL (needs the rewrite rule in .htaccess). Relative to the site root.
function blog_url(string $slug): string
{
    return 'blog/' . rawurlencode($slug);
}

function bn_date(string $datetime): string
{
    $t = strtotime($datetime);
    if (!$t) {
        return '';
    }
    $months = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    return bn_digits(date('j', $t)) . ' ' . $months[(int)date('n', $t) - 1] . ' ' . bn_digits(date('Y', $t));
}

function blog_plain(string $html): string
{
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</li>', '</h2>', '</h3>'], ' ', $html)), ENT_QUOTES, 'UTF-8')));
}

function blog_excerpt(array $p, int $len = 160): string
{
    $x = trim((string)$p['excerpt']);
    if ($x === '') {
        $x = blog_plain((string)$p['body']);
    }
    return mb_strlen($x) > $len ? rtrim(mb_substr($x, 0, $len)) . '…' : $x;
}

function blog_reading_time(string $html): string
{
    $words = count(preg_split('/\s+/u', blog_plain($html), -1, PREG_SPLIT_NO_EMPTY));
    return bn_digits(max(1, (int)ceil($words / 200))) . ' মিনিট পড়া';
}

// Image files referenced inside a post body (uploads made from the editor).
function blog_body_paths(string $html): array
{
    preg_match_all('#uploads/img_[a-f0-9]+\.[a-z]+#', $html, $m);
    return array_values(array_unique($m[0]));
}

function blog_categories(): array
{
    return db()->query('SELECT * FROM blog_categories WHERE active = 1 ORDER BY sort_order, id')->fetchAll();
}

// Keeps only safe formatting from the editor: allowed tags/attributes, safe links and image sources.
function blog_sanitize(string $html): string
{
    $html = trim($html);
    if ($html === '' || !class_exists('DOMDocument')) {
        return $html === '' ? '' : e($html);
    }
    $allowed = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'h2' => [], 'h3' => [], 'h4' => [], 'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [],
        'a' => ['href', 'title', 'target'], 'img' => ['src', 'alt'], 'hr' => [], 'span' => [],
        'pre' => [], 'code' => [], 'sub' => [], 'sup' => [],
    ];
    $drop = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'template', 'noscript', 'link', 'meta', 'base'];
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->getElementsByTagName('div')->item(0);
    if (!$root) {
        return '';
    }
    $clean = function (DOMNode $node) use (&$clean, $allowed, $drop) {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                $node->removeChild($child); // comments, processing instructions, CDATA
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (in_array($tag, $drop, true)) {
                $node->removeChild($child);
                continue;
            }
            $clean($child);
            if (!isset($allowed[$tag])) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child); // keep the text, drop the tag
                }
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                // Browsers ignore control chars/whitespace inside URLs ("java\tscript:"), so check without them.
                $val = preg_replace('/[\x00-\x20\x7f]+/', '', $attr->value);
                $ok = in_array($name, $allowed[$tag], true)
                    || ($name === 'class' && preg_match('/^(ql-[a-z0-9-]+\s*)+$/', trim($attr->value)));
                if ($ok && $name === 'href') {
                    $ok = preg_match('#^(https?://|mailto:|tel:|/|\#)#i', $val) || !preg_match('#^[a-z][a-z0-9+.\-]*:#i', $val);
                }
                if ($ok && $name === 'target') {
                    $ok = $val === '_blank';
                }
                if (!$ok) {
                    $child->removeAttribute($attr->name);
                }
            }
            if ($tag === 'img') {
                $src = preg_replace('/[\x00-\x20\x7f]+/', '', (string)$child->getAttribute('src'));
                if (!preg_match('#^(https?://|/|uploads/)#i', $src)) {
                    $node->removeChild($child);
                    continue;
                }
            }
            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
        }
    };
    $clean($root);
    $out = '';
    foreach ($root->childNodes as $c) {
        $out .= $doc->saveHTML($c);
    }
    return trim($out);
}

// Card for the blog list and the home-page section.
function blog_card(array $p): void
{
    $url = blog_url($p['slug']);
    ?>
<article class="bcard">
  <a class="bcard__img" href="<?= e($url) ?>"<?= $p['cover'] !== '' ? ' style="background-image:url(\'' . e($p['cover']) . '\')"' : '' ?> aria-label="<?= e($p['title']) ?>"><?php if ($p['cover'] === ''): ?><span aria-hidden="true">📝</span><?php endif; ?></a>
  <div class="bcard__body">
    <?php if (!empty($p['cat_name'])): ?><span class="bcard__cat"><?= e($p['cat_name']) ?></span><?php endif; ?>
    <h3><a href="<?= e($url) ?>"><?= e($p['title']) ?></a></h3>
    <p><?= e(blog_excerpt($p, 130)) ?></p>
    <div class="bcard__meta"><span>📅 <?= e(bn_date($p['published_at'])) ?></span><span>⏱ <?= e(blog_reading_time((string)$p['body'])) ?></span></div>
  </div>
</article>
<?php
}
