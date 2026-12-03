<?php
require __DIR__ . '/_boot.php';
require __DIR__ . '/_layout.php';
require_once APP_ROOT . '/includes/blog.php';
admin_require();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$post = ['title' => '', 'slug' => '', 'excerpt' => '', 'body' => '', 'cover' => '', 'category_id' => null, 'tags' => '',
    'status' => 'draft', 'published_at' => '', 'meta_title' => '', 'meta_description' => ''];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM blog_posts WHERE id = ?');
    $st->execute([$id]);
    $post = $st->fetch();
    if (!$post) {
        http_response_code(404);
        exit('Not found');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'blog_edit.php' . ($id ? "?id=$id" : '');
    try {
        if (!csrf_check()) {
            throw new RuntimeException('সেশন মেয়াদোত্তীর্ণ, আবার চেষ্টা করুন।');
        }
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 255);
        if ($title === '') {
            throw new RuntimeException('পোস্টের শিরোনাম দিন।');
        }
        $slugIn = trim((string)($_POST['slug'] ?? ''));
        $slug = blog_unique_slug(blog_slugify($slugIn !== '' ? $slugIn : $title), $id);
        $body = blog_sanitize((string)($_POST['body'] ?? ''));
        $status = ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
        $when = trim((string)($_POST['published_at'] ?? ''));
        $ts = $when !== '' ? strtotime($when) : false;
        $publishedAt = $ts ? date('Y-m-d H:i:s', $ts) : ($status === 'published' ? blog_now() : '');
        $cat = (int)($_POST['category_id'] ?? 0);
        $tags = implode(', ', array_slice(array_filter(array_map(function ($t) { return mb_substr(trim($t), 0, 40); }, explode(',', (string)($_POST['tags'] ?? '')))), 0, 15));

        // Cover image: keep, replace or remove.
        $cover = (string)$post['cover'];
        $new = save_image_upload($_FILES['cover'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
        $oldFiles = array_merge([$cover], blog_body_paths((string)$post['body']));
        if ($new) {
            $cover = $new;
        } elseif (!empty($_POST['remove_cover'])) {
            $cover = '';
        }

        $vals = [
            'title' => $title, 'slug' => $slug, 'excerpt' => mb_substr(trim((string)($_POST['excerpt'] ?? '')), 0, 500), 'body' => $body,
            'cover' => $cover, 'category_id' => $cat ?: null, 'tags' => $tags, 'status' => $status, 'published_at' => $publishedAt,
            'meta_title' => mb_substr(trim((string)($_POST['meta_title'] ?? '')), 0, 255),
            'meta_description' => mb_substr(trim((string)($_POST['meta_description'] ?? '')), 0, 255),
            'updated_at' => blog_now(),
        ];
        if ($id) {
            $set = implode(', ', array_map(function ($c) { return "$c = ?"; }, array_keys($vals)));
            $pdo->prepare("UPDATE blog_posts SET $set WHERE id = ?")->execute(array_merge(array_values($vals), [$id]));
        } else {
            $vals['created_at'] = blog_now();
            $cols = array_keys($vals);
            $pdo->prepare('INSERT INTO blog_posts (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($vals));
            $id = (int)$pdo->lastInsertId();
        }
        // Images no longer used by this post (replaced cover, pictures removed from the text).
        foreach (array_diff(array_filter($oldFiles), array_merge([$cover], blog_body_paths($body))) as $gone) {
            delete_upload($gone);
        }
        flash($status === 'published' ? ($publishedAt > blog_now() ? 'সংরক্ষিত — নির্ধারিত সময়ে প্রকাশ হবে।' : 'পোস্ট প্রকাশিত হয়েছে।') : 'ড্রাফট সংরক্ষিত হয়েছে।');
        header('Location: blog_edit.php?id=' . $id);
        exit;
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'err');
        header("Location: $back");
        exit;
    }
}

$cats = $pdo->query('SELECT * FROM blog_categories ORDER BY sort_order, id')->fetchAll();
$whenVal = $post['published_at'] !== '' ? date('Y-m-d\TH:i', strtotime($post['published_at'])) : '';
admin_head($id ? 'পোস্ট এডিট' : 'নতুন পোস্ট');
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css">
<?php if ($id): ?><p><a class="sm" href="../<?= e(blog_url($post['slug'])) ?>" target="_blank">👁 <?= $post['status'] === 'published' ? 'পোস্ট দেখুন' : 'প্রিভিউ দেখুন' ?></a> <a class="sm" href="blog.php">← সব পোস্ট</a></p><?php endif; ?>
<form method="post" class="form blog-form" enctype="multipart/form-data" id="blogForm">
  <?= csrf_field() ?>
  <fieldset><legend>পোস্ট</legend>
    <label>শিরোনাম<input name="title" value="<?= e($post['title']) ?>" required maxlength="255"></label>
    <div class="field"><b>লেখা</b>
      <div id="editor" hidden></div>
      <textarea name="body" id="bodyField" rows="14" placeholder="এখানে লিখুন… (HTML চলবে)" aria-label="লেখা"><?= e($post['body']) ?></textarea>
    </div>
    <small class="hint">টুলবার থেকে হেডিং, বোল্ড, লিস্ট, লিংক ও ছবি দিতে পারবেন। ছবির বাটন চাপলে কম্পিউটার থেকে ছবি আপলোড হবে (২ MB পর্যন্ত)।</small>
    <label>সংক্ষিপ্ত বিবরণ (ঐচ্ছিক; খালি রাখলে লেখার শুরু থেকে নেবে)<textarea name="excerpt" rows="2" maxlength="500"><?= e($post['excerpt']) ?></textarea></label>
  </fieldset>

  <fieldset><legend>প্রকাশ</legend>
    <div class="two-col">
      <label>অবস্থা
        <select name="status"><option value="draft" <?= $post['status'] !== 'published' ? 'selected' : '' ?>>ড্রাফট (সাইটে দেখাবে না)</option><option value="published" <?= $post['status'] === 'published' ? 'selected' : '' ?>>প্রকাশ করুন</option></select>
      </label>
      <label>প্রকাশের তারিখ ও সময় (ভবিষ্যতের সময় দিলে তখন প্রকাশ হবে)<input type="datetime-local" name="published_at" value="<?= e($whenVal) ?>"></label>
      <label>ক্যাটাগরি
        <select name="category_id"><option value="0">— কোনোটি নয় —</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$post['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
        <small><a href="crud.php?t=blog_categories">ক্যাটাগরি যোগ/এডিট করুন</a></small>
      </label>
      <label>ট্যাগ (কমা দিয়ে আলাদা করুন)<input name="tags" value="<?= e($post['tags']) ?>" placeholder="সেন্ট মার্টিন, ভ্রমণ, টিপস"></label>
    </div>
    <label>কভার ছবি
      <?php if ($post['cover']): ?><span class="preview"><img src="../<?= e($post['cover']) ?>" alt=""> <span class="chk"><input type="checkbox" name="remove_cover" value="1"> মুছে ফেলুন</span></span><?php endif; ?>
      <input type="file" name="cover" accept="image/*">
    </label>
  </fieldset>

  <fieldset><legend>SEO (ঐচ্ছিক)</legend>
    <label>URL স্লাগ (খালি রাখলে শিরোনাম থেকে তৈরি হবে)<input name="slug" value="<?= e($post['slug']) ?>" maxlength="80" placeholder="saint-martin-travel-guide"></label>
    <label>মেটা টাইটেল<input name="meta_title" value="<?= e($post['meta_title']) ?>" maxlength="255"></label>
    <label>মেটা ডিসক্রিপশন<textarea name="meta_description" rows="2" maxlength="255"><?= e($post['meta_description']) ?></textarea></label>
  </fieldset>
  <div><button class="btn">সংরক্ষণ করুন</button> <a href="blog.php" class="btn btn--ghost">বাতিল</a></div>
</form>

<script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
<script>
// Rich-text editor. If the editor script cannot load, the plain textarea above keeps working.
(function () {
  if (!window.Quill) return;
  var field = document.getElementById('bodyField'), box = document.getElementById('editor');
  var csrf = document.querySelector('#blogForm input[name="_csrf"]').value;
  box.hidden = false;
  field.hidden = true;
  var quill = new Quill(box, {
    theme: 'snow',
    modules: { toolbar: {
      container: [[{ header: [2, 3, false] }], ['bold', 'italic', 'underline', 'strike'], [{ list: 'ordered' }, { list: 'bullet' }],
        ['blockquote', 'link', 'image'], [{ align: [] }], ['clean']],
      handlers: { image: function () {
        var input = document.createElement('input');
        input.type = 'file'; input.accept = 'image/*';
        input.onchange = function () {
          if (!input.files[0]) return;
          var fd = new FormData(); fd.append('image', input.files[0]); fd.append('_csrf', csrf);
          fetch('blog_upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
              if (!j.url) { alert(j.error || 'ছবি আপলোড ব্যর্থ হয়েছে।'); return; }
              var range = quill.getSelection(true);
              quill.insertEmbed(range.index, 'image', j.url, 'user');
              quill.setSelection(range.index + 1);
            })
            .catch(function () { alert('ছবি আপলোড ব্যর্থ হয়েছে।'); });
        };
        input.click();
      } }
    } }
  });
  quill.clipboard.dangerouslyPasteHTML(field.value);
  document.getElementById('blogForm').addEventListener('submit', function () {
    field.value = quill.root.innerHTML === '<p><br></p>' ? '' : quill.root.innerHTML;
  });
})();
</script>
<?php admin_foot();
