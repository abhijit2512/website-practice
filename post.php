<?php
/* Public blog article */
require __DIR__ . '/portal/lib/bootstrap.php';
require __DIR__ . '/partials/site.php';

$slug = (string) ($_GET['slug'] ?? '');
$post = preg_match('/^[a-z0-9-]{1,150}$/', $slug) ? q("SELECT * FROM posts WHERE slug = ? AND status = 'published'", [$slug])->fetch() : false;
if (!$post) {
    http_response_code(404);
    site_header('Article not found | DigitTech', 'This article could not be found.', site_url('blog'));
    echo '<section class="hero hero--page hero--post"><div class="container"><div class="hero-content"><h1>Article not found</h1><p class="lead">It may have been moved or removed.</p><a class="btn" href="' . e(site_url('blog.php')) . '">See all articles</a></div></div></section>';
    site_footer();
    exit;
}

$url = post_url($post['slug']);
$desc = $post['meta_description'] ?: mb_substr(strip_tags((string) $post['excerpt']), 0, 155);
$words = str_word_count(strip_tags($post['body']));
$mins = max(1, (int) round($words / 200));
$more = q("SELECT slug, title, excerpt, published_at FROM posts WHERE status = 'published' AND id <> ? ORDER BY published_at DESC LIMIT 3", [$post['id']])->fetchAll();

site_header($post['title'] . ' | DigitTech', $desc, $url, [
    'og_type' => 'article',
    'jsonld' => [
        '@context' => 'https://schema.org',
        '@type' => 'BlogPosting',
        'headline' => $post['title'],
        'description' => $desc,
        'datePublished' => date('c', strtotime($post['published_at'])),
        'dateModified' => date('c', strtotime($post['updated_at'])),
        'mainEntityOfPage' => $url,
        'author' => ['@type' => 'Organization', 'name' => 'DigitTech', 'url' => site_url()],
        'publisher' => ['@type' => 'Organization', 'name' => 'DigitTech', 'logo' => ['@type' => 'ImageObject', 'url' => site_url('assets/img/logo.png')]],
        'image' => site_url('assets/img/logo.png'),
    ],
]);
?>
    <section class="hero hero--page hero--post bg-grid">
      <div class="container">
        <div class="hero-content" style="max-width:860px">
          <nav class="breadcrumb" aria-label="Breadcrumb"><a href="<?= e(site_url()) ?>">Home</a><span>/</span><a href="<?= e(site_url('blog.php')) ?>">Blog</a></nav>
          <h1><?= e($post['title']) ?></h1>
          <div class="post-meta"><span>📅 <?= e(date('d M Y', strtotime($post['published_at']))) ?></span><span>⏱ <?= $mins ?> min read</span><span>✍ DigitTech Team</span></div>
        </div>
      </div>
    </section>

    <section class="section" style="padding-top:30px">
      <div class="container">
        <article class="article">
<?php if ($post['excerpt']): ?>          <p style="font-size:1.2rem;color:var(--text)"><?= e($post['excerpt']) ?></p>
<?php endif; ?>
<?= render_text($post['body']) ?>
        </article>
      </div>
    </section>

    <section class="section--tight" style="padding-top:0">
      <div class="container">
        <div class="cta-band">
          <div><h2>Need help with this?</h2><p>Talk to DigitTech — websites, SEO, marketing, branding and content under one roof.</p></div>
          <div class="actions">
            <a class="btn btn--wa" data-wa="<?= e('Hi DigitTech! I read "' . $post['title'] . '" and want to know more.') ?>"><i data-icon="whatsapp"></i> WhatsApp Us</a>
            <a href="<?= e(site_url('contact.html')) ?>" class="btn btn--ghost">Contact</a>
          </div>
        </div>
      </div>
    </section>

<?php if ($more): ?>
    <section class="section" style="padding-top:40px">
      <div class="container">
        <div class="sec-head"><span class="kicker">Keep reading</span><h2>More from the blog</h2></div>
        <div class="post-grid">
        <?php foreach ($more as $p): ?>
          <a class="card post-card" data-tilt="6" href="<?= e(post_url($p['slug'])) ?>">
            <span class="date"><?= e(date('d M Y', strtotime($p['published_at']))) ?></span>
            <h2><?= e($p['title']) ?></h2>
            <p><?= e($p['excerpt']) ?></p>
            <span class="link-arrow">Read article <i data-icon="arrow"></i></span>
          </a>
        <?php endforeach; ?>
        </div>
      </div>
    </section>
<?php endif; ?>
<?php site_footer();
