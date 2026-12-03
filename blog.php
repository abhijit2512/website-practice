<?php
/* Public blog list */
require __DIR__ . '/portal/lib/bootstrap.php';
require __DIR__ . '/partials/site.php';

$perPage = 9;
$page = max(1, (int) ($_GET['page'] ?? 1));
$total = (int) q("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
$posts = q("SELECT slug, title, excerpt, published_at FROM posts WHERE status = 'published' ORDER BY published_at DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage))->fetchAll();
$pages = max(1, (int) ceil($total / $perPage));
$canonical = cfg('pretty_urls', true) ? site_url('blog') : site_url('blog.php');
if ($page > 1) $canonical .= '?page=' . $page;

site_header(
    'Blog: Websites, SEO, Digital Marketing & AI Tips | DigitTech Kolkata',
    'Practical guides on websites, SEO, digital marketing, AI tools, branding and ghostwriting for businesses and professionals, from DigitTech, Kolkata.',
    $canonical,
    ['jsonld' => ['@context' => 'https://schema.org', '@type' => 'Blog', 'name' => 'DigitTech Blog', 'url' => $canonical, 'publisher' => ['@type' => 'Organization', 'name' => 'DigitTech', 'logo' => site_url('assets/img/logo.png')]]]
);
?>
    <section class="hero hero--page">
      <canvas class="scene3d" data-variant="page" aria-hidden="true"></canvas>
      <div class="container">
        <div class="hero-content">
          <nav class="breadcrumb" aria-label="Breadcrumb"><a href="<?= e(site_url()) ?>">Home</a><span>/</span><span>Blog</span></nav>
          <span class="eyebrow"><span class="dot"></span>Guides &amp; insights</span>
          <h1>Ideas to help you <span class="grad-text">grow online</span></h1>
          <p class="lead">Simple, practical guides on websites, SEO, digital marketing, AI and personal branding — written for business owners and professionals.</p>
        </div>
      </div>
    </section>

    <section class="section" style="padding-top:40px">
      <div class="container">
        <div class="post-grid">
        <?php foreach ($posts as $i => $p): ?>
          <a class="card post-card reveal" style="--d:<?= ($i % 3) * 0.08 ?>s" data-tilt="6" href="<?= e(post_url($p['slug'])) ?>">
            <span class="date"><?= e(date('d M Y', strtotime($p['published_at']))) ?></span>
            <h2><?= e($p['title']) ?></h2>
            <p><?= e($p['excerpt']) ?></p>
            <span class="link-arrow">Read article <i data-icon="arrow"></i></span>
          </a>
        <?php endforeach; ?>
        </div>
        <?php if (!$posts): ?><p class="center" style="color:var(--muted)">New articles are coming soon.</p><?php endif; ?>
        <?php if ($pages > 1): ?>
        <div class="hero-actions" style="justify-content:center;margin-top:44px">
          <?php if ($page > 1): ?><a class="btn btn--ghost" href="?page=<?= $page - 1 ?>">← Newer</a><?php endif; ?>
          <?php if ($page < $pages): ?><a class="btn btn--ghost" href="?page=<?= $page + 1 ?>">Older →</a><?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="section--tight">
      <div class="container">
        <div class="cta-band reveal">
          <div><h2>Want results, not just reading?</h2><p>Our team can build your website, run your SEO and grow your brand.</p></div>
          <div class="actions">
            <a class="btn btn--wa" data-wa="Hi DigitTech! I read your blog and want to discuss my project."><i data-icon="whatsapp"></i> WhatsApp Us</a>
            <a href="<?= e(site_url('services.html')) ?>" class="btn btn--ghost">Our Services</a>
          </div>
        </div>
      </div>
    </section>
<?php site_footer(true);
